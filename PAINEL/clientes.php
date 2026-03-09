<?php
require_once 'db.php';

$buscaNome = isset($_GET['q']) ? trim((string) $_GET['q']) : '';

// Busca clientes (com filtro por nome se informado)
$clientes = [];
$erroClientes = null;
if (!$conn->connect_error) {
    $sql = "SELECT id_cliente, nome, cpf, telefone, email, endereco
            FROM Cliente";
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
            $clientes[] = $row;
        }
    } else {
        $erroClientes = $conn->error;
    }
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
            <li><a href="ordens_servico.php"><i class='bx bx-list-ul'></i> Ordens de serviço</a></li>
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
                    <div class="client-card">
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
                            <div class="badge-id">ID #<?php echo (int)$cli['id_cliente']; ?></div>
                            <a href="editar_cliente.php?id=<?php echo (int)$cli['id_cliente']; ?>" class="btn-edit-client" title="Visualizar / editar (em breve)">
                                <i class='bx bx-pencil'></i>
                                <span>Editar</span>
                            </a>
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

