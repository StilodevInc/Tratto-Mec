<?php
require_once 'db.php';

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$cliente = null;

if ($id > 0 && !$conn->connect_error) {
    $sql = "SELECT id_cliente, nome, cpf, telefone, email, endereco
            FROM Cliente
            WHERE id_cliente = $id";
    $res = $conn->query($sql);
    if ($res && $res->num_rows) {
        $cliente = $res->fetch_assoc();
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="../IMG/favicon.svg" type="image/svg+xml">
    <title>Cliente - detalhes</title>
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="styles/painel_adm.css">
    <link rel="stylesheet" href="styles/responsivo.css">
    <link rel="stylesheet" href="styles/profile_menu.css">
    <style>
        .client-detail-wrapper{
            max-width:720px;
            margin:40px auto;
        }
        .client-detail-card{
            padding:24px 24px 20px;
            border-radius:16px;
            background:#020617;
            border:1px solid #111827;
            box-shadow:0 18px 40px rgba(15,23,42,0.7);
        }
        .client-detail-header{
            display:flex;
            justify-content:space-between;
            align-items:flex-start;
            gap:12px;
            margin-bottom:18px;
        }
        .client-detail-header h2{
            margin:0;
            font-size:20px;
            color:#f9fafb;
        }
        .badge-id{
            font-size:11px;
            letter-spacing:.08em;
            text-transform:uppercase;
            color:#9ca3af;
        }
        .client-fields{
            display:grid;
            grid-template-columns:repeat(2,minmax(0,1fr));
            gap:10px 18px;
            margin-bottom:18px;
        }
        .client-field label{
            display:block;
            font-size:11px;
            text-transform:uppercase;
            letter-spacing:.06em;
            color:#6b7280;
            margin-bottom:2px;
        }
        .client-field div{
            font-size:14px;
            color:#e5e7eb;
            padding:7px 10px;
            border-radius:8px;
            background:#020617;
            border:1px solid #1f2933;
        }
        .client-field.full{
            grid-column:1/-1;
        }
        .info-note{
            font-size:12px;
            color:#9ca3af;
            margin-bottom:14px;
        }
        .actions{
            display:flex;
            justify-content:space-between;
            gap:10px;
            margin-top:4px;
        }
        .btn-back{
            display:inline-flex;
            align-items:center;
            gap:6px;
            padding:8px 14px;
            border-radius:999px;
            border:1px solid #4b5563;
            background:#020617;
            color:#e5e7eb;
            font-size:13px;
            text-decoration:none;
        }
        .pill-disabled{
            font-size:11px;
            padding:4px 10px;
            border-radius:999px;
            background:#fee2e2;
            color:#7f1d1d;
            font-weight:700;
        }
        @media (max-width:640px){
            .client-fields{
                grid-template-columns:1fr;
            }
        }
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
        <div class="client-detail-wrapper">
            <?php if (!$cliente): ?>
                <div class="client-detail-card">
                    <p style="color:#fecaca;margin:0 0 10px;font-weight:700;">Cliente não encontrado.</p>
                    <a href="clientes.php" class="btn-back">
                        <i class='bx bx-arrow-back'></i>
                        Voltar para lista de clientes
                    </a>
                </div>
            <?php else: ?>
                <div class="client-detail-card">
                    <div class="client-detail-header">
                        <div>
                            <h2><?php echo htmlspecialchars($cliente['nome']); ?></h2>
                            <div class="badge-id">ID #<?php echo (int)$cliente['id_cliente']; ?></div>
                        </div>
                        <span class="pill-disabled">Edição em breve (somente leitura)</span>
                    </div>
                    <p class="info-note">
                        Esta tela ainda é apenas visual. Em breve será possível editar os dados do cliente diretamente aqui.
                    </p>
                    <div class="client-fields">
                        <div class="client-field">
                            <label>CPF</label>
                            <div><?php echo htmlspecialchars($cliente['cpf']); ?></div>
                        </div>
                        <div class="client-field">
                            <label>Telefone</label>
                            <div><?php echo htmlspecialchars($cliente['telefone']); ?></div>
                        </div>
                        <div class="client-field">
                            <label>E-mail</label>
                            <div><?php echo htmlspecialchars($cliente['email']); ?></div>
                        </div>
                        <div class="client-field full">
                            <label>Endereço</label>
                            <div><?php echo htmlspecialchars($cliente['endereco']); ?></div>
                        </div>
                    </div>
                    <div class="actions">
                        <a href="clientes.php" class="btn-back">
                            <i class='bx bx-arrow-back'></i>
                            Voltar para lista de clientes
                        </a>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php include 'includes/profile_modal.php'; ?>
    <script src="scripts/sidebar_mobile.js"></script>
    <script type="module" src="scripts/profile_menu.js"></script>
    <script type="module" src="scripts/nome_usuario.js"></script>
</body>
</html>

