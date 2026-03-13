<?php
ob_start();
// show all errors so we can diagnose HTTP 500
ini_set('display_errors', '1');
error_reporting(E_ALL);

// global handlers to make problems visible in log/page
set_exception_handler(function($e){ error_log("nova_ordem exception: " . $e->getMessage()); die("Exception: " . $e->getMessage()); });
set_error_handler(function($errno,$errstr){ error_log("nova_ordem error [$errno]: $errstr"); /* let normal error handling continue */ });

error_log("nova_ordem: start");

require_once 'db.php';
// log which database we're actually connected to
$dbn = $conn->query("SELECT DATABASE() AS db");
if ($dbn) {
    $info = $dbn->fetch_assoc();
    error_log("nova_ordem_servico: connected to database " . $info['db'] . " on host " . $conn->host_info);
}
// debug: log schema of status column and ensure it's wide enough
$dd = $conn->query("SHOW COLUMNS FROM ordem_servico LIKE 'status'");
if ($dd) {
    $row = $dd->fetch_assoc();
    if ($row) {
        error_log("nova_ordem_servico: status column type=" . $row['Type']);
        // regardless of current definition, try to modify to varchar(100)
        if (!$conn->query("ALTER TABLE ordem_servico MODIFY status VARCHAR(100) NOT NULL")) {
            error_log("nova_ordem_servico: failed to alter status column: " . $conn->error);
        } else {
            error_log("nova_ordem_servico: status column altered to VARCHAR(100)");
        }
    }
}

// helper functions for schema checks (similar to ordens_servico.php)
function tableExists($conn, $tableName) {
    $esc = $conn->real_escape_string(strtolower($tableName));
    $res = $conn->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = '$esc' LIMIT 1");
    return $res && $res->num_rows > 0;
}

function columnExists($conn, $tableName, $columnName) {
    $sql = "SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema = DATABASE()"
         . " AND LOWER(table_name) = '" . $conn->real_escape_string(strtolower($tableName)) . "'"
         . " AND column_name = '" . $conn->real_escape_string($columnName) . "'";
    $res = $conn->query($sql);
    return $res && $res->num_rows > 0;
}
function getActualTableName($conn, $wantedName) {
    $esc = $conn->real_escape_string(strtolower($wantedName));
    $res = $conn->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = '$esc' LIMIT 1");
    if ($res && $row = $res->fetch_assoc()) return $row['TABLE_NAME'];
    return $wantedName;
}

// Garantir tabelas para cadastro e vínculo de serviços (sem quebrar installs antigos)
function ensureServicoTables($conn) {
    if ($conn->connect_error) return;

    // tabela principal
    $conn->query("CREATE TABLE IF NOT EXISTS `Servico` (
        `id_servico` int(11) NOT NULL AUTO_INCREMENT,
        `descricao` varchar(255) NOT NULL,
        `valor` decimal(10,2) NOT NULL DEFAULT 0.00,
        PRIMARY KEY (`id_servico`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // relação OS x Serviços (qtd default 1)
    $conn->query("CREATE TABLE IF NOT EXISTS `ordem_servico_servicos` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `id_ordem_servico` int(11) NOT NULL,
        `id_servico` int(11) NOT NULL,
        `quantidade` int(11) NOT NULL DEFAULT 1,
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
// migrate a legacy piece table into the normalized design, just like
// the function in save_pecas.php. this is executed both before loading
// existing rows and before any save attempt.
function migrateLegacyPecas($conn) {
    if (!tableExists($conn, 'ordem_servico_pecas')) {
        return;
    }
    $cols = [];
    $res = $conn->query("SHOW COLUMNS FROM ordem_servico_pecas");
    while ($res && $row = $res->fetch_assoc()) {
        $cols[] = $row['Field'];
    }
    if (!in_array('nome_peca', $cols) || !in_array('valor_unitario', $cols)) {
        return;
    }

    $conn->query("CREATE TABLE IF NOT EXISTS ordem_servico_pecas_new (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        id_ordem_servico INT,
        id_peca INT,
        quantidade INT NOT NULL DEFAULT 1
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $res2 = $conn->query("SELECT * FROM ordem_servico_pecas");
    while ($res2 && $row = $res2->fetch_assoc()) {
        $id_ordem = intval($row['id_ordem_servico']);
        $qtd = intval($row['quantidade']);
        $nome = $row['nome_peca'] ?? '';
        $valor = floatval($row['valor_unitario'] ?? 0);
        $id_peca = intval($row['id_peca'] ?? 0);

        if ($id_peca <= 0 && $nome !== '') {
            $stmtp = $conn->prepare("INSERT INTO Peca (nome, preco) VALUES (?, ?)");
            if ($stmtp) {
                $stmtp->bind_param("sd", $nome, $valor);
                $stmtp->execute();
                $id_peca = $stmtp->insert_id;
            }
        }
        $stmt = $conn->prepare("INSERT INTO ordem_servico_pecas_new (id_ordem_servico, id_peca, quantidade) VALUES (?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("iii", $id_ordem, $id_peca, $qtd);
            $stmt->execute();
        }
    }

    if (!$conn->query("RENAME TABLE ordem_servico_pecas TO ordem_servico_pecas_old, \
                   ordem_servico_pecas_new TO ordem_servico_pecas")) {
        error_log("nova_ordem_servico.php: migration rename failed: " . $conn->error);
        return false;
    }
    return true;
}
// ensure relational table has the correct structure; return array with status/message
// fixPecasTable removed: no automatic schema changes here anymore


$edit_mode = false;
$os_data = [];
$os_pecas = [];
$os_servicos = [];

$peca_schema_msg = '';

// Fetch Vehicles
$vehicles = [];
if (!$conn->connect_error) {
    $res = $conn->query("SELECT v.id_veiculo, v.marca, v.modelo, v.placa, COALESCE(c.nome, u.nome, 'Cliente App') as cliente 
                         FROM Veiculo v 
                         LEFT JOIN Cliente c ON v.id_cliente = c.id_cliente 
                         LEFT JOIN usuarios u ON v.firebase_uid = u.firebase_uid");
    while ($res && $row = $res->fetch_assoc())
        $vehicles[] = $row;
}

// Fetch Services
$services = [];
if (!$conn->connect_error) {
    ensureServicoTables($conn);
    if (tableExists($conn, 'Servico')) {
        $res = $conn->query("SELECT id_servico, descricao, valor FROM Servico ORDER BY descricao ASC");
        while ($res && $row = $res->fetch_assoc()) {
            $services[] = $row;
        }
    }
}

// Fetch Peças (cadastradas em Peças & Serviços)
$pecas_cadastro = [];
if (!$conn->connect_error && tableExists($conn, 'Peca')) {
    $res = $conn->query("SELECT id_peca, nome, preco FROM Peca ORDER BY nome ASC");
    while ($res && $row = $res->fetch_assoc()) {
        $pecas_cadastro[] = $row;
    }
}

// Mecânicos para seleção (Jadir Buratto, José Carlos)
$mecanicos = [];
if (!$conn->connect_error && tableExists($conn, 'mecanico')) {
    $res = $conn->query("SELECT id_mecanico, nome FROM mecanico ORDER BY nome ASC");
    while ($res && $row = $res->fetch_assoc()) {
        $mecanicos[] = $row;
    }
}
if (empty($mecanicos)) {
    $mecanicos = [['id_mecanico' => 1, 'nome' => 'Jadir Buratto'], ['id_mecanico' => 2, 'nome' => 'José Carlos']];
}


// Load existing OS if editing
if (isset($_GET['id'])) {
    $id_os = intval($_GET['id']);
    if (!$conn->connect_error) {
        $res = $conn->query("SELECT * FROM ordem_servico WHERE id_ordem_servico = $id_os");
        if ($res && $row = $res->fetch_assoc()) {
            $os_data = $row;
            $edit_mode = true;

            // Load pieces. support both new and legacy schemas so editing old orders
            // still shows the data.
            if (tableExists($conn, 'ordem_servico_pecas')) {
                $isNorm = columnExists($conn,'ordem_servico_pecas','id_peca');
                if ($isNorm) {
                    $res_p = $conn->query("SELECT p.id_peca, p.nome, p.preco, osp.quantidade FROM ordem_servico_pecas osp JOIN Peca p ON osp.id_peca = p.id_peca WHERE osp.id_ordem_servico = $id_os");
                    while ($res_p && $row_p = $res_p->fetch_assoc())
                        $os_pecas[] = $row_p;
                } else {
                    $res_p = $conn->query("SELECT nome_peca AS nome, valor_unitario AS preco, quantidade FROM ordem_servico_pecas WHERE id_ordem_servico = $id_os");
                    while ($res_p && $row_p = $res_p->fetch_assoc()) {
                        $nome = $row_p['nome'] ?? '';
                        $preco = floatval($row_p['preco'] ?? 0);
                        $res_match = $conn->query("SELECT id_peca FROM Peca WHERE nome = '" . $conn->real_escape_string($nome) . "' LIMIT 1");
                        if ($res_match && $r = $res_match->fetch_assoc()) {
                            $row_p['id_peca'] = (int)$r['id_peca'];
                        } else {
                            $stmt_ins = $conn->prepare("INSERT INTO Peca (nome, preco) VALUES (?, ?)");
                            if ($stmt_ins) {
                                $stmt_ins->bind_param("sd", $nome, $preco);
                                $stmt_ins->execute();
                                $row_p['id_peca'] = (int)$conn->insert_id;
                            } else {
                                $row_p['id_peca'] = null;
                            }
                        }
                        $os_pecas[] = $row_p;
                    }
                }
            }

            // Load services
            if (tableExists($conn, 'ordem_servico_servicos')) {
                $res_s = $conn->query("SELECT id_servico FROM ordem_servico_servicos WHERE id_ordem_servico = $id_os");
                while ($res_s && $row_s = $res_s->fetch_assoc())
                    $os_servicos[] = $row_s['id_servico'];
            }
        }
    }
}

// Save logic
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $error_msg = '';
    $id_veiculo = $_POST['id_veiculo'] ?? '';

    // no automatic schema fixes; assume table structure is correct

    // before doing anything, repair/migrate the pieces table if necessary
    if (!$conn->connect_error) {
        migrateLegacyPecas($conn);
    }

    // make sure the auxiliary tables exist so inserts don't fail
    if (!$conn->connect_error && empty($error_msg)) {
        // ensure service tables too (so the UI can store selections)
        ensureServicoTables($conn);
        $tablesToCreate = [
            "ordem_servico_pecas" => "CREATE TABLE IF NOT EXISTS `ordem_servico_pecas` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `id_ordem_servico` int(11) NOT NULL,
            `id_peca` int(11) NOT NULL,
            `quantidade` int(11) NOT NULL DEFAULT 1,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "Peca" => "CREATE TABLE IF NOT EXISTS `Peca` (
            `id_peca` int(11) NOT NULL AUTO_INCREMENT,
            `nome` varchar(255) NOT NULL,
            `preco` decimal(10,2) NOT NULL DEFAULT 0.00,
            PRIMARY KEY (`id_peca`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        ];
        foreach ($tablesToCreate as $name => $sqlCreate) {
            if (!$conn->query($sqlCreate)) {
                $error_msg = "Não foi possível criar/verificar a tabela $name: " . $conn->error;
                // stop trying further, user needs to run SQL manualmente
                break;
            }
        }

        // repair stray id_item_peca column as above
        if (tableExists($conn, 'ordem_servico_pecas')) {
            if (columnExists($conn, 'ordem_servico_pecas', 'id_item_peca')) {
                if (!$conn->query("ALTER TABLE ordem_servico_pecas \
                        MODIFY COLUMN id_item_peca INT NOT NULL AUTO_INCREMENT")) {
                    error_log("nova_ordem_servico.php: could not convert id_item_peca, dropping: " . $conn->error);
                    $conn->query("ALTER TABLE ordem_servico_pecas DROP COLUMN id_item_peca");
                }
                if (columnExists($conn, 'ordem_servico_pecas', 'id_item_peca')) {
                    $conn->query("ALTER TABLE ordem_servico_pecas DROP COLUMN id_item_peca");
                }
            }
            if (!columnExists($conn, 'ordem_servico_pecas', 'id')) {
                $conn->query("ALTER TABLE ordem_servico_pecas \
                    ADD COLUMN id INT NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST");
            }
        }
    }

    if (empty($id_veiculo)) {
        $error_msg = "O veículo é obrigatório. Por favor, selecione um veículo.";
    }
    else {
        $status = $_POST['status'];
        // ensure status fits column; log for debugging
        if (!is_string($status)) {
            error_log("nova_ordem_servico: status is not string, type=" . gettype($status));
            $status = '';
        }
        error_log("nova_ordem_servico: received status='" . $status . "' length=" . strlen($status));
        if (strlen($status) > 50) {
            error_log("nova_ordem_servico: truncating status to 50 chars");
            $status = substr($status, 0, 50);
        }
        $relato = $_POST['relato'] ?? '';
        $id_mecanico = isset($_POST['id_mecanico']) && $_POST['id_mecanico'] !== '' ? (int) $_POST['id_mecanico'] : 0;

        // Peças: da seção PEÇAS (tabela à direita) - salva na ordem e aparece na ficha de impressão
        $pecas_id = is_array($_POST['peca_id'] ?? null) ? $_POST['peca_id'] : [];
        $pecas_qtd = is_array($_POST['peca_qtd'] ?? null) ? $_POST['peca_qtd'] : [];
        $pecas_id = array_values(array_filter($pecas_id, fn($v)=> (int)$v > 0));
        while (count($pecas_qtd) < count($pecas_id)) {
            $pecas_qtd[] = 1;
        }
        $servicos_sel = is_array($_POST['servicos'] ?? null) ? $_POST['servicos'] : [];

        if (!empty($services) && empty($servicos_sel)) {
            $error_msg = "Selecione pelo menos um tipo de serviço.";
        }

        // Total = serviços (mão de obra) + peças — sem campo separado de mão de obra
        $valor_total = 0;
        $mao_de_obra = 0;
        foreach ($pecas_cadastro as $pc) {
            for ($i = 0; $i < count($pecas_id); $i++) {
                if ((int)$pecas_id[$i] === (int)$pc['id_peca']) {
                    $valor_total += floatval($pc['preco']) * intval($pecas_qtd[$i] ?? 1);
                    break;
                }
            }
        }
        foreach ($servicos_sel as $id_s) {
            foreach ($services as $serv) {
                if ($serv['id_servico'] == $id_s) {
                    $val = floatval($serv['valor']);
                    $valor_total += $val;
                    $mao_de_obra += $val;
                    break;
                }
            }
        }

        if (empty($error_msg) && !$conn->connect_error) {
            // Garantir que a coluna id_mecanico existe (migração)
            if (!columnExists($conn, 'ordem_servico', 'id_mecanico')) {
                @$conn->query("ALTER TABLE ordem_servico ADD COLUMN id_mecanico INT NULL");
            }

            $has_id_mecanico = columnExists($conn, 'ordem_servico', 'id_mecanico');

            // Logic for data_conclusao
            $data_conclusao = null;
            if ($status == 'Concluído') {
                $data_conclusao = !empty($os_data['data_conclusao']) ? $os_data['data_conclusao'] : date('Y-m-d');
            }
            if ($edit_mode) {
                if ($has_id_mecanico) {
                    $stmt = $conn->prepare("UPDATE ordem_servico SET status = ?, valor_total = ?, id_veiculo = ?, relato = ?, valor_mao_de_obra = ?, data_conclusao = ?, id_mecanico = NULLIF(?, 0) WHERE id_ordem_servico = ?");
                    if ($stmt) {
                        $stmt->bind_param("sdisdsii", $status, $valor_total, $id_veiculo, $relato, $mao_de_obra, $data_conclusao, $id_mecanico, $id_os);
                        if (!$stmt->execute()) {
                            die("Erro ao atualizar ordem de serviço: " . $stmt->error);
                        }
                    } else {
                        die("Erro ao preparar UPDATE (ordem_servico): " . $conn->error);
                    }
                } else {
                    $stmt = $conn->prepare("UPDATE ordem_servico SET status = ?, valor_total = ?, id_veiculo = ?, relato = ?, valor_mao_de_obra = ?, data_conclusao = ? WHERE id_ordem_servico = ?");
                    if ($stmt) {
                        $stmt->bind_param("sdisdsi", $status, $valor_total, $id_veiculo, $relato, $mao_de_obra, $data_conclusao, $id_os);
                        if (!$stmt->execute()) {
                            die("Erro ao atualizar ordem de serviço: " . $stmt->error);
                        }
                    } else {
                        die("Erro ao preparar UPDATE (ordem_servico): " . $conn->error);
                    }
                }
                $id_ordem = $id_os;

                // Clean old relations
                $conn->query("DELETE FROM ordem_servico_pecas WHERE id_ordem_servico = $id_ordem");
                if (tableExists($conn, 'ordem_servico_servicos')) {
                    $conn->query("DELETE FROM ordem_servico_servicos WHERE id_ordem_servico = $id_ordem");
                }
            }
            else {
                $data_emissao = date('Y-m-d');
                if ($has_id_mecanico) {
                    $stmt = $conn->prepare("INSERT INTO ordem_servico (data_emissao, status, valor_total, id_veiculo, relato, valor_mao_de_obra, data_conclusao, id_mecanico) VALUES (?, ?, ?, ?, ?, ?, ?, NULLIF(?, 0))");
                    if ($stmt) {
                        $stmt->bind_param("ssdisdsi", $data_emissao, $status, $valor_total, $id_veiculo, $relato, $mao_de_obra, $data_conclusao, $id_mecanico);
                        if (!$stmt->execute()) {
                            die("Erro ao criar ordem de serviço: " . $stmt->error . " (status='" . addslashes($status) . "')");
                        }
                        $id_ordem = $stmt->insert_id;
                    } else {
                        die("Erro ao preparar INSERT (ordem_servico): " . $conn->error);
                    }
                } else {
                    $stmt = $conn->prepare("INSERT INTO ordem_servico (data_emissao, status, valor_total, id_veiculo, relato, valor_mao_de_obra, data_conclusao) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    if ($stmt) {
                        $stmt->bind_param("ssdisds", $data_emissao, $status, $valor_total, $id_veiculo, $relato, $mao_de_obra, $data_conclusao);
                        if (!$stmt->execute()) {
                            die("Erro ao criar ordem de serviço: " . $stmt->error . " (status='" . addslashes($status) . "')");
                        }
                        $id_ordem = $stmt->insert_id;
                    } else {
                        die("Erro ao preparar INSERT (ordem_servico): " . $conn->error);
                    }
                }
            }

            // Insert parts. support both legacy and normalized table layouts.
            $tblOsp = getActualTableName($conn, 'ordem_servico_pecas');
            $cols = [];
            $colRes = $conn->query("SHOW COLUMNS FROM `" . $conn->real_escape_string($tblOsp) . "`");
            while ($colRes && $r = $colRes->fetch_assoc()) {
                $cols[] = $r['Field'];
            }
            $hasIdPeca = in_array('id_peca', $cols);

            for ($i = 0; $i < count($pecas_id); $i++) {
                $id_peca = (int)($pecas_id[$i] ?? 0);
                $qtd = max(1, intval($pecas_qtd[$i] ?? 1));
                if ($id_peca <= 0) continue;

                if (tableExists($conn, 'ordem_servico_pecas') && $hasIdPeca) {
                    $stmt_osp = $conn->prepare("INSERT INTO `" . $conn->real_escape_string($tblOsp) . "` (id_ordem_servico, id_peca, quantidade) VALUES (?, ?, ?)");
                    if ($stmt_osp) {
                        $stmt_osp->bind_param("iii", $id_ordem, $id_peca, $qtd);
                        if (!$stmt_osp->execute()) {
                            $error_msg = 'Erro ao associar peça à ordem: ' . $stmt_osp->error;
                            error_log("nova_ordem_servico: INSERT peça falhou - " . $stmt_osp->error);
                        }
                    } else {
                        error_log("nova_ordem_servico: prepare INSERT peça falhou - " . $conn->error);
                    }
                }
            }

            // Insert services (only if auxiliary table exists)
            if (tableExists($conn, 'ordem_servico_servicos')) {
                foreach ($servicos_sel as $id_s) {
                    $stmt_oss = $conn->prepare("INSERT INTO ordem_servico_servicos (id_ordem_servico, id_servico) VALUES (?, ?)");
                    if ($stmt_oss) {
                        $stmt_oss->bind_param("ii", $id_ordem, $id_s);
                        $stmt_oss->execute();
                    } else {
                        error_log("nova_ordem_servico: falha prepare ordem_servico_servicos - " . $conn->error);
                    }
                }
            }

            // final migration attempt in case we wrote to legacy layout above
            if (!$conn->connect_error && tableExists($conn, 'ordem_servico_pecas')) {
                migrateLegacyPecas($conn);
            }

            if (empty($error_msg)) {
                header("Location: painel_adm.php");
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="../IMG/favicon.svg" type="image/svg+xml">
    <title><?php echo $edit_mode ? 'Editar' : 'Nova'; ?> Ordem de Serviço - SISTEMA MECANICA</title>
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="styles/painel_adm.css">
    <link rel="stylesheet" href="styles/nova_ordem_servico.css">
    <link rel="stylesheet" href="styles/responsivo.css">
    <link rel="stylesheet" href="styles/profile_menu.css">
</head>
<body class="hidden">
    <div class="sidebar">
        <div class="profile-section profile-dropdown-wrap">
            <div class="profile-trigger">
                <div class="profile-img-container">
                    <span id="user-avatar-initials" class="avatar-initials">?</span>
                </div>
                <div class="profile-info">
                    <h4 id="user-name-display">Carregando...</h4>
                    <p>Administrador</p>
                </div>
            </div>
            <div class="profile-menu">
                <button type="button" class="profile-menu-item" data-action="perfil"><i class='bx bx-user'></i> Perfil</button>
                <button type="button" class="profile-menu-item" data-action="logout"><i class='bx bx-log-out'></i> Sair</button>
                <div class="profile-menu-version">v1.0</div>
            </div>
        </div>
        <ul class="menu">
            <li><a href="painel_adm.php"><i class='bx bxs-grid-alt'></i> Painel</a></li>
            <li><a href="dashboard_financeiro.php"><i class='bx bx-line-chart'></i> Financeiro</a></li>
            <li><a href="ordens_servico.php" class="active"><i class='bx bx-list-ul'></i> Ordens de serviço</a></li>
            <li><a href="agendamentos.php"><i class='bx bx-calendar'></i> Agendamentos</a></li>
            <li><a href="cadastros_itens.php"><i class='bx bx-wrench'></i> Peças & Serviços</a></li>
            <li><a href="clientes.php"><i class='bx bx-user'></i> Clientes</a></li>
        </ul>
        <div class="sidebar-footer">
            Desenvolvido por StiloDev
        </div>
    </div>

    <div class="main-content">
        <div class="form-container">
            <a href="ordens_servico.php" class="close-btn">X</a>
            <form id="osForm" method="POST" style="display:contents;">
                <?php if ($edit_mode): ?>
                    <input type="hidden" name="id_ordem" value="<?php echo intval($id_os); ?>">
                <?php endif; ?>
            <div class="left-section">
                <?php if (!empty($error_msg)): ?>
                    <div class="error-msg" style="background: #fee2e2; color: #ef4444; padding: 15px; border-radius: 8px; margin-bottom: 20px; text-align: center; font-weight: 600;">
                        <?php echo $error_msg; ?>
                    </div>
                <?php endif; ?>
                <h2 class="form-section-title">DADOS DO VEÍCULO</h2>
                
                <div class="form-group">
                    <label>Selecione o Veículo <span>*</span></label>
                    <select name="id_veiculo" required>
                        <option value="">Buscar Veículo...</option>
                        <?php foreach ($vehicles as $v): ?>
                            <option value="<?php echo $v['id_veiculo']; ?>" <?php echo(isset($os_data['id_veiculo']) && $os_data['id_veiculo'] == $v['id_veiculo']) ? 'selected' : ''; ?>>
                                <?php echo $v['marca'] . ' ' . $v['modelo'] . ' (' . $v['placa'] . ') - ' . $v['cliente']; ?>
                            </option>
                        <?php
endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Status da OS</label>
                    <select name="status">
                        <?php
$statuses = ['Aberto', 'Em execução', 'Aguardando peças', 'Concluído', 'Cancelado'];
foreach ($statuses as $s):
?>
                            <option value="<?php echo $s; ?>" <?php echo(isset($os_data['status']) && ($os_data['status'] == $s || ($s == 'Em execução' && $os_data['status'] == 'Em andamento'))) ? 'selected' : ''; ?>>
                                <?php echo $s; ?>
                            </option>
                        <?php
endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Mecânico responsável</label>
                    <select name="id_mecanico">
                        <option value="">Selecione...</option>
                        <?php foreach ($mecanicos as $m): ?>
                            <option value="<?php echo (int)$m['id_mecanico']; ?>" <?php echo (isset($os_data['id_mecanico']) && (int)$os_data['id_mecanico'] === (int)$m['id_mecanico']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($m['nome']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Tipo de serviço <span>*</span></label>
                    <select name="servicos[]" id="servicosSelect" multiple onchange="calculateTotal()" <?php echo empty($services) ? 'disabled' : ''; ?>>
                        <?php if (empty($services)): ?>
                            <option value="" disabled>Nenhum serviço cadastrado</option>
                        <?php else: ?>
                            <?php foreach ($services as $s): ?>
                                <option value="<?php echo $s['id_servico']; ?>" data-valor="<?php echo $s['valor']; ?>" <?php echo in_array($s['id_servico'], $os_servicos) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($s['descricao']); ?> — R$ <?php echo number_format($s['valor'], 2, ',', '.'); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Relato do Cliente (Defeito)</label>
                    <textarea name="relato" rows="6" placeholder="Ex: Barulho ao frear..."><?php echo $os_data['relato'] ?? ''; ?></textarea>
                </div>
            </div>

            <div class="right-section">
                <div class="pecas-box">
                    <table class="pecas-table">
                        <thead>
                            <tr>
                                <th>Peça</th>
                                <th>Preço</th>
                                <th>Quantidade</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr class="pecas-add-row">
                                <td>
                                    <select id="pecaSelect" <?php echo empty($pecas_cadastro) ? 'disabled' : ''; ?>>
                                        <option value=""><?php echo empty($pecas_cadastro) ? 'Nenhuma peça cadastrada' : 'Selecione a peça...'; ?></option>
                                        <?php foreach ($pecas_cadastro as $pc): ?>
                                            <option value="<?php echo (int)$pc['id_peca']; ?>" data-nome="<?php echo htmlspecialchars($pc['nome'], ENT_QUOTES); ?>" data-preco="<?php echo number_format((float)$pc['preco'], 2, '.', ''); ?>">
                                                <?php echo htmlspecialchars($pc['nome']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <span id="pecaPrecoDisplay" class="peca-preco-display">—</span>
                                </td>
                                <td>
                                    <input type="number" id="pecaQtdInput" value="1" min="1" placeholder="Qtd">
                                </td>
                                <td>
                                    <button type="button" class="btn-add-peca" onclick="addPecaFromSelect()"><i class='bx bx-plus'></i> Adicionar</button>
                                </td>
                            </tr>
                            <tr class="no-peca-row" id="noPecaRow" style="<?php echo !empty($os_pecas) ? 'display:none' : ''; ?>">
                                <td colspan="4" class="no-peca">Nenhuma peça adicionada</td>
                            </tr>
                            <?php foreach ($os_pecas as $p): ?>
                                <?php $id_peca = (int)($p['id_peca'] ?? 0); if ($id_peca <= 0) continue; ?>
                                <tr class="peca-item" data-id="<?php echo $id_peca; ?>" data-preco="<?php echo number_format((float)($p['preco'] ?? 0), 2, '.', ''); ?>">
                                    <td>
                                        <input type="hidden" name="peca_id[]" value="<?php echo $id_peca; ?>">
                                        <span class="peca-nome"><?php echo htmlspecialchars($p['nome'] ?? 'Peça'); ?></span>
                                    </td>
                                    <td><span class="peca-preco">R$ <?php echo number_format($p['preco'] ?? 0, 2, ',', '.'); ?></span></td>
                                    <td><input type="number" name="peca_qtd[]" value="<?php echo (int)($p['quantidade'] ?? 1); ?>" min="1" oninput="calculateTotal()" class="peca-qtd-input"></td>
                                    <td><span class="remove-peca" onclick="removePeca(this)"><i class='bx bx-x'></i></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="form-footer">
                    <div class="btn-group">
                        <button type="submit" class="btn-save">Salvar Ordem</button>
                                                <a href="ordens_servico.php" class="btn-cancel">Cancelar</a>
                    </div>
                </div>
                
                <div class="total-box">
                    <span>Total estimado</span>
                    <span class="total-value" id="totalValue">R$ <?php echo number_format($os_data['valor_total'] ?? 0, 2, ',', '.'); ?></span>
                </div>
                </form>
            </div>
        </div>
    </div>

    <script type="module">
        import { initializeApp } from "https://www.gstatic.com/firebasejs/10.9.0/firebase-app.js";
        import { getAuth, onAuthStateChanged } from "https://www.gstatic.com/firebasejs/10.9.0/firebase-auth.js";

        const firebaseConfig = {
            apiKey: "AIzaSyC642PXZVjV96ORWO3qMcuEYe0lIMdIE9Q",
            authDomain: "mec-projeto-65861.firebaseapp.com",
            projectId: "mec-projeto-65861",
            storageBucket: "mec-projeto-65861.firebasestorage.app",
            messagingSenderId: "625687541988",
            appId: "1:625687541988:web:fc82f6cb314ecc380c14f1"
        };

        const app = initializeApp(firebaseConfig);
        const auth = getAuth(app);

        function updateAvatar(name) {
            const el = document.getElementById('user-avatar-initials');
            if (!el) return;
            if (!name || typeof name !== 'string') { el.textContent = '?'; return; }
            const parts = name.trim().split(/\s+/).filter(Boolean);
            if (parts.length === 0) { el.textContent = '?'; return; }
            if (parts.length === 1) { el.textContent = parts[0].charAt(0).toUpperCase(); return; }
            el.textContent = (parts[0].charAt(0) + parts[parts.length - 1].charAt(0)).toUpperCase();
        }
        onAuthStateChanged(auth, (user) => {
            if (user) {
                fetch(`get_user_info.php?uid=${user.uid}`)
                    .then(response => response.json())
                    .then(data => {
                        let displayName = (data.status === 'success' && data.nome) ? data.nome : (user.displayName || user.email);
                        document.getElementById('user-name-display').innerText = displayName;
                        updateAvatar(displayName);
                    })
                    .catch(() => {
                        const fallback = user.displayName || user.email;
                        document.getElementById('user-name-display').innerText = fallback;
                        updateAvatar(fallback);
                    });
                document.body.classList.remove('hidden');
            } else {
                window.location.href = "../index.php";
            }
        });
    </script>

    <?php include 'includes/profile_modal.php'; ?>
    <script src="scripts/sidebar_mobile.js"></script>
    <script type="module" src="scripts/profile_menu.js"></script>

    <script>
        var pecaSelectEl = document.getElementById('pecaSelect');
        if (pecaSelectEl) pecaSelectEl.addEventListener('change', function() {
            const opt = this.options[this.selectedIndex];
            const precoDisplay = document.getElementById('pecaPrecoDisplay');
            if (opt && opt.value) {
                const preco = opt.getAttribute('data-preco') || '0';
                precoDisplay.textContent = 'R$ ' + parseFloat(preco).toLocaleString('pt-BR', {minimumFractionDigits: 2});
            } else {
                precoDisplay.textContent = '—';
            }
        });

        function addPecaFromSelect() {
            const select = document.getElementById('pecaSelect');
            const qtdInput = document.getElementById('pecaQtdInput');
            if (!select || select.disabled || !select.value) return;
            const opt = select.options[select.selectedIndex];
            const id = opt.value;
            const nome = opt.getAttribute('data-nome') || opt.text;
            const preco = opt.getAttribute('data-preco') || '0';
            const qtd = Math.max(1, parseInt(qtdInput.value) || 1);

            const noPecaRow = document.getElementById('noPecaRow');
            if (noPecaRow) noPecaRow.style.display = 'none';

            const tbody = document.querySelector('.pecas-table tbody');
            const tr = document.createElement('tr');
            tr.className = 'peca-item';
            tr.setAttribute('data-id', id);
            tr.setAttribute('data-preco', preco);
            tr.innerHTML = '<td><input type="hidden" name="peca_id[]" value="' + id + '"><span class="peca-nome">' + (nome.replace(/</g, '&lt;').replace(/>/g, '&gt;')) + '</span></td>' +
                '<td><span class="peca-preco">R$ ' + parseFloat(preco).toLocaleString('pt-BR', {minimumFractionDigits: 2}) + '</span></td>' +
                '<td><input type="number" name="peca_qtd[]" value="' + qtd + '" min="1" oninput="calculateTotal()" class="peca-qtd-input"></td>' +
                '<td><span class="remove-peca" onclick="removePeca(this)"><i class=\'bx bx-x\'></i></span></td>';
            tbody.insertBefore(tr, noPecaRow);
            select.value = '';
            qtdInput.value = '1';
            document.getElementById('pecaPrecoDisplay').textContent = '—';
            calculateTotal();
        }

        function removePeca(el) {
            el.closest('tr.peca-item').remove();
            if (document.querySelectorAll('tr.peca-item').length === 0) {
                const noPecaRow = document.getElementById('noPecaRow');
                if (noPecaRow) noPecaRow.style.display = '';
            }
            calculateTotal();
        }

        function calculateTotal() {
            let total = 0;
            document.querySelectorAll('tr.peca-item').forEach(function(tr) {
                const preco = parseFloat(tr.getAttribute('data-preco')) || 0;
                const qtdInput = tr.querySelector('.peca-qtd-input');
                const qtd = parseInt(qtdInput ? qtdInput.value : 0) || 0;
                total += preco * qtd;
            });
            const sel = document.getElementById('servicosSelect');
            if (sel && !sel.disabled) {
                Array.from(sel.selectedOptions).forEach(function(opt) {
                    total += parseFloat(opt.getAttribute('data-valor')) || 0;
                });
            }
            document.getElementById('totalValue').innerText = 'R$ ' + total.toLocaleString('pt-BR', { minimumFractionDigits: 2 });
        }
    </script>
</body>
</html>
