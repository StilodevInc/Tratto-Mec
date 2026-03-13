<?php
ob_start();
require_once 'db.php';
require_once 'init_agendamentos.php';

ensureAgendamentosTable($conn);
ensureAgendamentosFirebaseUid($conn);

$edit_mode = false;
$agendamento = [];
$error_msg = '';
$success_msg = '';

// Helpers
function tableExists($conn, $tableName) {
    $res = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($tableName) . "'");
    return $res && $res->num_rows > 0;
}

// Carregar clientes: usuarios (app) + Cliente (tradicional)
$clientes = [];
$veiculos = [];
$servicos = [];
$mecanicos = [];

if ($conn && !$conn->connect_error) {
    // 1. Usuários (clientes do app - tabela usuarios)
    if (tableExists($conn, 'usuarios')) {
        $res = $conn->query("SELECT firebase_uid, COALESCE(NULLIF(TRIM(nome), ''), email) as nome FROM usuarios ORDER BY nome ASC, email ASC");
        while ($res && $row = $res->fetch_assoc()) {
            $clientes[] = ['tipo' => 'usuario', 'id' => $row['firebase_uid'], 'nome' => $row['nome'] ?: $row['firebase_uid']];
        }
    }
    // 2. Clientes tradicionais (tabela Cliente)
    $chk = $conn->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = 'cliente' LIMIT 1");
    $tabelaCliente = ($chk && $row = $chk->fetch_assoc()) ? $row['TABLE_NAME'] : 'Cliente';
    $res = $conn->query("SELECT id_cliente, nome FROM `" . $conn->real_escape_string($tabelaCliente) . "` ORDER BY nome ASC");
    while ($res && $row = $res->fetch_assoc()) {
        $clientes[] = ['tipo' => 'cliente', 'id' => (string)$row['id_cliente'], 'nome' => $row['nome']];
    }

    // Veículos com id_cliente e firebase_uid para filtro
    $chkV = $conn->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = 'veiculo' LIMIT 1");
    $tabelaVeiculo = ($chkV && $rowV = $chkV->fetch_assoc()) ? $rowV['TABLE_NAME'] : 'Veiculo';
    $hasFirebaseUid = false;
    $colChk = $conn->query("SHOW COLUMNS FROM `" . $conn->real_escape_string($tabelaVeiculo) . "` LIKE 'firebase_uid'");
    if ($colChk && $colChk->num_rows > 0) $hasFirebaseUid = true;
    $cols = "v.id_veiculo, v.placa, v.marca, v.modelo, v.id_cliente" . ($hasFirebaseUid ? ", v.firebase_uid" : "");
    $res = $conn->query("SELECT $cols FROM `" . $conn->real_escape_string($tabelaVeiculo) . "` v ORDER BY v.marca, v.modelo");
    while ($res && $row = $res->fetch_assoc()) {
        $row['firebase_uid'] = $row['firebase_uid'] ?? null;
        $veiculos[] = $row;
    }

    if (tableExists($conn, 'Servico')) {
        $res = $conn->query("SELECT id_servico, descricao, valor FROM Servico ORDER BY descricao ASC");
        while ($res && $row = $res->fetch_assoc()) $servicos[] = $row;
    }

    if (tableExists($conn, 'mecanico')) {
        $res = $conn->query("SELECT id_mecanico, nome FROM mecanico ORDER BY nome ASC");
        while ($res && $row = $res->fetch_assoc()) $mecanicos[] = $row;
    }
}

if (empty($mecanicos)) {
    $mecanicos = [['id_mecanico' => 1, 'nome' => 'Jadir Buratto'], ['id_mecanico' => 2, 'nome' => 'José Carlos']];
}

// Modo edição
if (isset($_GET['id'])) {
    $id = intval($_GET['id']);
    if ($id > 0 && !$conn->connect_error && tableExists($conn, 'agendamentos')) {
        $stmt = $conn->prepare("SELECT * FROM agendamentos WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res && $row = $res->fetch_assoc()) {
                $agendamento = $row;
                $edit_mode = true;
            }
        }
    }
}

// Salvar (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
    $cliente_ref = trim($_POST['cliente_ref'] ?? '');
    $cliente_id = null;
    $firebase_uid = null;
    if (strpos($cliente_ref, 'c_') === 0) {
        $cliente_id = (int) substr($cliente_ref, 2);
    } elseif (strpos($cliente_ref, 'u_') === 0) {
        $firebase_uid = substr($cliente_ref, 2);
    }
    $veiculo_id = isset($_POST['veiculo_id']) ? intval($_POST['veiculo_id']) : 0;
    $servico_id = isset($_POST['servico_id']) ? intval($_POST['servico_id']) : 0;
    $mecanico_id = isset($_POST['mecanico_id']) ? intval($_POST['mecanico_id']) : 0;
    $data_agendamento = trim($_POST['data_agendamento'] ?? '');
    $horario_agendamento = trim($_POST['horario_agendamento'] ?? '');
    $observacoes = trim($_POST['observacoes'] ?? '');
    $status_agendamento = isset($_POST['status_agendamento']) && in_array($_POST['status_agendamento'], ['agendado', 'confirmado'], true) 
        ? $_POST['status_agendamento'] : 'agendado';

    if (empty($data_agendamento)) {
        $error_msg = "A data do agendamento é obrigatória.";
    } elseif (empty($horario_agendamento)) {
        $error_msg = "O horário é obrigatório.";
    } elseif (empty($cliente_ref) || ($cliente_id <= 0 && empty($firebase_uid))) {
        $error_msg = "Selecione um cliente.";
    } elseif ($veiculo_id <= 0) {
        $error_msg = "Selecione um veículo vinculado ao cliente.";
    } elseif ($servico_id <= 0) {
        $error_msg = "Selecione o tipo de serviço.";
    } elseif ($mecanico_id <= 0) {
        $error_msg = "Selecione o mecânico responsável.";
    } else {
        // Validar conflito de horário (Etapa 8)
        $dt = DateTime::createFromFormat('Y-m-d', $data_agendamento);
        $ht = DateTime::createFromFormat('H:i', $horario_agendamento);
        if (!$dt || !$ht) {
            $error_msg = "Data ou horário inválido.";
        } else {
            $excludeId = $edit_mode ? $id : 0;
            $stmt = $conn->prepare("SELECT id FROM agendamentos 
                WHERE mecanico_id = ? AND data_agendamento = ? AND horario_agendamento = ? 
                AND status NOT IN ('cancelado', 'convertido_os') AND id != ?");
            if ($stmt) {
                $stmt->bind_param("issi", $mecanico_id, $data_agendamento, $horario_agendamento, $excludeId);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res && $res->num_rows > 0) {
                    $error_msg = "Este mecânico já possui um agendamento neste horário.";
                }
            }
        }
    }

    if (empty($error_msg)) {
        if (!$conn || $conn->connect_error) {
            $error_msg = 'Conexão com o banco de dados indisponível.';
        } elseif (!tableExists($conn, 'agendamentos')) {
            $error_msg = 'A tabela de agendamentos não existe. Tente acessar a página novamente para criá-la automaticamente.';
        }
    }
    if (empty($error_msg) && $conn && !$conn->connect_error && tableExists($conn, 'agendamentos')) {
        ensureAgendamentosFirebaseUid($conn);
        $cliente_id_val = $cliente_id ?: null;
        if ($edit_mode && $id > 0) {
            $stmt = $conn->prepare("UPDATE agendamentos SET 
                cliente_id=?, firebase_uid=?, veiculo_id=?, servico_id=?, mecanico_id=?,
                data_agendamento=?, horario_agendamento=?, observacoes=?, status=?
                WHERE id=?");
            if ($stmt) {
                $stmt->bind_param("isiisssssi", $cliente_id_val, $firebase_uid, $veiculo_id, $servico_id, $mecanico_id,
                    $data_agendamento, $horario_agendamento, $observacoes, $status_agendamento, $id);
                if ($stmt->execute()) {
                    ob_end_clean();
                    header("Location: agendamentos.php?modo=lista&msg=atualizado");
                    exit;
                }
                $error_msg = "Erro ao atualizar: " . $stmt->error;
            }
        } else {
            $stmt = $conn->prepare("INSERT INTO agendamentos 
                (cliente_id, firebase_uid, veiculo_id, servico_id, mecanico_id, data_agendamento, horario_agendamento, observacoes, status) 
                VALUES (?,?,?,?,?,?,?,?,'agendado')");
            if ($stmt) {
                $stmt->bind_param("isiiisss", $cliente_id_val, $firebase_uid, $veiculo_id, $servico_id, $mecanico_id,
                    $data_agendamento, $horario_agendamento, $observacoes);
                if ($stmt->execute()) {
                    ob_end_clean();
                    header("Location: agendamentos.php?msg=criado");
                    exit;
                }
                $err = $stmt->error;
                if (strpos($err, 'firebase_uid') !== false || strpos($err, 'Unknown column') !== false) {
                    $stmt = $conn->prepare("INSERT INTO agendamentos 
                        (cliente_id, veiculo_id, servico_id, mecanico_id, data_agendamento, horario_agendamento, observacoes, status) 
                        VALUES (?,?,?,?,?,?,?,'agendado')");
                    if ($stmt) {
                        $stmt->bind_param("iiiisss", $cliente_id_val, $veiculo_id, $servico_id, $mecanico_id,
                            $data_agendamento, $horario_agendamento, $observacoes);
                        if ($stmt->execute()) {
                            ob_end_clean();
                            header("Location: agendamentos.php?modo=lista&msg=criado");
                            exit;
                        }
                    }
                }
                $error_msg = "Erro ao salvar: " . $err;
            } else {
                $error_msg = "Erro ao preparar INSERT: " . $conn->error;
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
    <title><?php echo $edit_mode ? 'Editar' : 'Novo'; ?> Agendamento - SISTEMA MECANICA</title>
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
            <li><a href="ordens_servico.php"><i class='bx bx-list-ul'></i> Ordens de serviço</a></li>
            <li><a href="agendamentos.php" class="active"><i class='bx bx-calendar'></i> Agendamentos</a></li>
            <li><a href="cadastros_itens.php"><i class='bx bx-wrench'></i> Peças & Serviços</a></li>
            <li><a href="clientes.php"><i class='bx bx-user'></i> Clientes</a></li>
        </ul>
        <div class="sidebar-footer">Desenvolvido por StiloDev</div>
    </div>

    <div class="main-content">
        <div class="form-container" style="grid-template-columns: 1fr;">
            <a href="agendamentos.php" class="close-btn">X</a>
            <form method="POST" id="formAgendamento" action="novo_agendamento.php">
                <?php if ($edit_mode): ?>
                    <input type="hidden" name="id" value="<?php echo (int)$agendamento['id']; ?>">
                <?php endif; ?>
                <?php if (!empty($error_msg)): ?>
                    <div class="error-msg" style="background:#fee2e2;color:#ef4444;padding:15px;border-radius:8px;margin-bottom:20px;text-align:center;font-weight:600;">
                        <?php echo htmlspecialchars($error_msg); ?>
                    </div>
                <?php endif; ?>
                <h2 class="form-section-title"><?php echo $edit_mode ? 'EDITAR' : 'NOVO'; ?> AGENDAMENTO</h2>

                <div class="form-group">
                    <label>Cliente <span>*</span></label>
                    <select name="cliente_ref" id="cliente_id" required>
                        <option value="">Selecione o cliente...</option>
                        <?php foreach ($clientes as $c): 
                            $val = ($c['tipo'] === 'usuario' ? 'u_' : 'c_') . $c['id'];
                            $sel = (isset($agendamento['firebase_uid']) && $c['tipo'] === 'usuario' && $c['id'] === $agendamento['firebase_uid'])
                                || (isset($agendamento['cliente_id']) && $c['tipo'] === 'cliente' && (string)$c['id'] === (string)$agendamento['cliente_id']);
                        ?>
                            <option value="<?php echo htmlspecialchars($val); ?>" <?php echo $sel ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($c['nome']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Veículo <span>*</span></label>
                    <select name="veiculo_id" id="veiculo_id" required disabled data-selected-val="<?php echo isset($agendamento['veiculo_id']) ? (int)$agendamento['veiculo_id'] : ''; ?>">
                        <option value="">Selecione primeiro o cliente...</option>
                        <?php foreach ($veiculos as $v): 
                            $vCliente = (isset($v['id_cliente']) && $v['id_cliente'] !== null && $v['id_cliente'] !== '') ? 'c_' . $v['id_cliente'] : '';
                            $vUsuario = (isset($v['firebase_uid']) && $v['firebase_uid'] !== null && $v['firebase_uid'] !== '') ? 'u_' . $v['firebase_uid'] : '';
                            $dataRef = $vUsuario ?: $vCliente;
                        ?>
                            <option value="<?php echo (int)$v['id_veiculo']; ?>" data-cliente-ref="<?php echo htmlspecialchars($dataRef); ?>"
                                <?php echo (isset($agendamento['veiculo_id']) && (int)$agendamento['veiculo_id'] === (int)$v['id_veiculo']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($v['marca'] . ' ' . $v['modelo'] . ' (' . $v['placa'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Data do agendamento <span>*</span></label>
                    <input type="date" name="data_agendamento" id="data_agendamento" required
                        value="<?php echo htmlspecialchars($agendamento['data_agendamento'] ?? ''); ?>">
                </div>

                <div class="form-group">
                    <label>Horário <span>*</span></label>
                    <input type="time" name="horario_agendamento" id="horario_agendamento" required
                        value="<?php echo htmlspecialchars(substr($agendamento['horario_agendamento'] ?? '', 0, 5)); ?>">
                </div>

                <div class="form-group">
                    <label>Tipo de serviço <span>*</span></label>
                    <select name="servico_id" required>
                        <option value="">Selecione o serviço...</option>
                        <?php foreach ($servicos as $s): ?>
                            <option value="<?php echo (int)$s['id_servico']; ?>" <?php echo (isset($agendamento['servico_id']) && (int)$agendamento['servico_id'] === (int)$s['id_servico']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($s['descricao']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Mecânico responsável <span>*</span></label>
                    <select name="mecanico_id" required>
                        <option value="">Selecione o mecânico...</option>
                        <?php foreach ($mecanicos as $m): ?>
                            <option value="<?php echo (int)$m['id_mecanico']; ?>" <?php echo (isset($agendamento['mecanico_id']) && (int)$agendamento['mecanico_id'] === (int)$m['id_mecanico']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($m['nome']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if ($edit_mode): ?>
                <div class="form-group">
                    <label>Status</label>
                    <select name="status_agendamento">
                        <option value="agendado" <?php echo ($agendamento['status'] ?? '') === 'agendado' ? 'selected' : ''; ?>>Agendado</option>
                        <option value="confirmado" <?php echo ($agendamento['status'] ?? '') === 'confirmado' ? 'selected' : ''; ?>>Confirmado</option>
                    </select>
                </div>
                <?php endif; ?>

                <div class="form-group">
                    <label>Observações</label>
                    <textarea name="observacoes" rows="4" placeholder="Informações adicionais..."><?php echo htmlspecialchars($agendamento['observacoes'] ?? ''); ?></textarea>
                </div>

                <div class="form-footer" style="margin-top:24px;">
                    <div class="btn-group">
                        <button type="submit" class="btn-save"><?php echo $edit_mode ? 'Atualizar' : 'Salvar'; ?> Agendamento</button>
                        <a href="agendamentos.php" class="btn-cancel">Cancelar</a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <?php include 'includes/profile_modal.php'; ?>
    <script src="scripts/sidebar_mobile.js"></script>
    <script type="module" src="scripts/profile_menu.js"></script>
    <script>
        (function() {
            const clienteSelect = document.getElementById('cliente_id');
            const veiculoSelect = document.getElementById('veiculo_id');
            if (!clienteSelect || !veiculoSelect) return;

            const allOptions = Array.from(veiculoSelect.options).slice(1).map(opt => ({
                value: opt.value,
                text: opt.textContent,
                dataRef: opt.getAttribute('data-cliente-ref')
            }));

            function filterVeiculos() {
                const clienteRef = clienteSelect.value;
                const phText = clienteRef ? 'Selecione o veículo...' : 'Selecione primeiro o cliente...';
                veiculoSelect.innerHTML = '<option value="">' + phText + '</option>';
                veiculoSelect.disabled = !clienteRef;
                if (clienteRef) {
                    const matching = allOptions.filter(o => o.dataRef === clienteRef);
                    const selectedVal = veiculoSelect.dataset.selectedVal || '';
                    matching.forEach(o => {
                        const opt = document.createElement('option');
                        opt.value = o.value;
                        opt.textContent = o.text;
                        if (o.value === selectedVal) opt.selected = true;
                        veiculoSelect.appendChild(opt);
                    });
                    if (matching.length === 0) {
                        const opt = document.createElement('option');
                        opt.value = '';
                        opt.textContent = 'Nenhum veículo vinculado a este cliente';
                        veiculoSelect.appendChild(opt);
                    }
                }
            }

            clienteSelect.addEventListener('change', filterVeiculos);
            filterVeiculos();
        })();
    </script>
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
                    .then(r => r.json())
                    .then(d => {
                        let n = (d.status === 'success' && d.nome) ? d.nome : (user.displayName || user.email);
                        document.getElementById('user-name-display').innerText = n;
                        updateAvatar(n);
                    })
                    .catch(() => {
                        const n = user.displayName || user.email;
                        document.getElementById('user-name-display').innerText = n;
                        updateAvatar(n);
                    });
                document.body.classList.remove('hidden');
            } else {
                window.location.href = "../index.php";
            }
        });
    </script>
</body>
</html>
