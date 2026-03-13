<?php
require_once 'db.php';

function tableExists($conn, $t) {
    $r = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($t) . "'");
    return $r && $r->num_rows > 0;
}

$buscaNome = isset($_GET['q']) ? trim((string) $_GET['q']) : '';

// Busca clientes: Cliente (tradicional) + usuarios (plataforma/app)
$clientes = [];
$erroClientes = null;
if ($conn && !$conn->connect_error) {
    // 1. Clientes tradicionais (tabela Cliente)
    $tabelaCliente = 'Cliente';
    $chk = $conn->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = 'cliente' LIMIT 1");
    if ($chk && $row = $chk->fetch_assoc()) {
        $tabelaCliente = $row['TABLE_NAME'];
    }
    if (tableExists($conn, $tabelaCliente)) {
    $sql = "SELECT id_cliente, nome, cpf, telefone, email, endereco
            FROM `" . $conn->real_escape_string($tabelaCliente) . "`";
    if ($buscaNome !== '') {
        $sql .= " WHERE nome LIKE ?";
    }
    $sql .= " ORDER BY nome ASC";

    if ($buscaNome !== '') {
        $like = '%' . $buscaNome . '%';
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param('s', $like);
            $stmt->execute();
            $res = $stmt->get_result();
        } else {
            $res = false;
        }
    } else {
        $res = $conn->query($sql);
    }

    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $row['tipo'] = 'cliente';
            $row['id_ref'] = $row['id_cliente'];
            $clientes[] = $row;
        }
    } else {
        $erroClientes = $conn->error ?: 'Erro ao buscar clientes.';
    }
    }

    // 2. Clientes da plataforma (tabela usuarios)
    if (tableExists($conn, 'usuarios')) {
        $sqlU = "SELECT firebase_uid, COALESCE(NULLIF(TRIM(nome), ''), email) as nome, email FROM usuarios";
        if ($buscaNome !== '') {
            $sqlU .= " WHERE nome LIKE ? OR email LIKE ?";
        }
        $sqlU .= " ORDER BY nome ASC, email ASC";

        if ($buscaNome !== '') {
            $like = '%' . $buscaNome . '%';
            $stmt = $conn->prepare($sqlU);
            if ($stmt) {
                $stmt->bind_param('ss', $like, $like);
                $stmt->execute();
                $resU = $stmt->get_result();
            } else {
                $resU = false;
            }
        } else {
            $resU = $conn->query($sqlU);
        }

        if ($resU) {
            while ($row = $resU->fetch_assoc()) {
                $clientes[] = [
                    'tipo' => 'usuario',
                    'id_ref' => $row['firebase_uid'],
                    'id_cliente' => null,
                    'nome' => $row['nome'] ?: $row['email'],
                    'cpf' => '—',
                    'telefone' => '—',
                    'email' => $row['email'],
                    'endereco' => 'Cliente da plataforma'
                ];
            }
        }
    }

    // Ordenar todos por nome
    usort($clientes, function ($a, $b) {
        return strcasecmp($a['nome'], $b['nome']);
    });
} elseif (!$conn) {
    $erroClientes = 'Conexão com o banco de dados indisponível.';
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="../IMG/favicon.svg" type="image/svg+xml">
    <title>Clientes - SISTEMA MECANICA</title>
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="styles/painel_adm.css">
    <link rel="stylesheet" href="styles/historico_servicos.css">
    <link rel="stylesheet" href="styles/responsivo.css">
    <link rel="stylesheet" href="styles/clientes.css">
    <link rel="stylesheet" href="styles/profile_menu.css">
    <style>
   
    </style>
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
            <li><a href="agendamentos.php"><i class='bx bx-calendar'></i> Agendamentos</a></li>
            <li><a href="cadastros_itens.php"><i class='bx bx-wrench'></i> Peças & Serviços</a></li>
            <li><a href="clientes.php" class="active"><i class='bx bx-user'></i> Clientes</a></li>
        </ul>
        <div class="sidebar-footer">
            Desenvolvido por StiloDev
        </div>
    </div>

    <div class="main-content">
        <div class="header">
            <div class="header-left">
                <h2>Clientes</h2>
                <p>Lista de clientes cadastrados na plataforma</p>
            </div>
        </div>

        <?php if ($erroClientes): ?>
            <div class="clients-error">
                Erro ao buscar clientes: <?php echo htmlspecialchars($erroClientes); ?>
            </div>
        <?php endif; ?>

        <div class="clients-search">
            <form method="get" action="clientes.php">
                <input
                    type="text"
                    name="q"
                    placeholder="Pesquisar pelo nome do cliente"
                    value="<?php echo htmlspecialchars($buscaNome); ?>"
                    autocomplete="off"
                >
                <button type="submit">
                    <i class='bx bx-search'></i>
                    Pesquisar
                </button>
                <?php if ($buscaNome !== ''): ?>
                    <a href="clientes.php" class="btn-clear-search">
                        <i class='bx bx-x'></i>
                        Limpar
                    </a>
                <?php endif; ?>
            </form>
        </div>

        <div class="clients-list">
            <?php if (empty($clientes)): ?>
                <div class="clients-empty">
                    <?php if ($buscaNome !== ''): ?>
                        Nenhum cliente encontrado para &quot;<?php echo htmlspecialchars($buscaNome); ?>&quot;.
                    <?php else: ?>
                        Nenhum cliente cadastrado ainda.
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <?php foreach ($clientes as $cli): ?>
                    <div class="client-card <?php echo $cli['tipo'] === 'usuario' ? 'client-platform' : ''; ?>">
                        <div class="client-main">
                            <div class="client-name">
                                <?php echo htmlspecialchars($cli['nome']); ?>
                            </div>
                            <div class="client-meta">
                                <span><i class='bx bx-id-card'></i><?php echo htmlspecialchars($cli['cpf']); ?></span>
                                <span><i class='bx bx-phone'></i><?php echo htmlspecialchars($cli['telefone']); ?></span>
                                <span><i class='bx bx-envelope'></i><?php echo htmlspecialchars($cli['email']); ?></span>
                            </div>
                            <div class="client-address">
                                <?php echo htmlspecialchars($cli['endereco']); ?>
                            </div>
                        </div>
                        <div class="client-actions">
                            <?php if ($cli['tipo'] === 'cliente'): ?>
                                <div class="badge-id">ID #<?php echo (int)$cli['id_cliente']; ?></div>
                                <a href="editar_cliente.php?id=<?php echo (int)$cli['id_cliente']; ?>" class="btn-edit-client" title="Visualizar / editar">
                                    <i class='bx bx-pencil'></i>
                                    <span>Editar</span>
                                </a>
                            <?php else: ?>
                                <div class="badge-id badge-platform">Plataforma</div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <?php include 'includes/profile_modal.php'; ?>
    <script src="scripts/sidebar_mobile.js"></script>
    <script type="module" src="scripts/profile_menu.js"></script>
    <script type="module" src="scripts/nome_usuario.js"></script>
</body>
</html>

