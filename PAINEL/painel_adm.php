<?php
require_once 'db.php';

// Evitar cache para que edições em cadastros_itens apareçam atualizadas no histórico
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

// helpers for optional schema
function tableExists($conn, $tableName) {
    $result = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($tableName) . "'");
    return $result && $result->num_rows > 0;
}

function columnExists($conn, $tableName, $columnName) {
    $sql = "SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema = DATABASE()"
         . " AND table_name = '" . $conn->real_escape_string($tableName) . "'"
         . " AND column_name = '" . $conn->real_escape_string($columnName) . "'";
    $res = $conn->query($sql);
    return $res && $res->num_rows > 0;
}

// Debug: mostrar em qual banco estamos conectados
if (!$conn->connect_error) {
    $dbRow = $conn->query("SELECT DATABASE() AS db");
    if ($dbRow) {
        $dbInfo = $dbRow->fetch_assoc();
        echo "<!-- painel_adm conectado em {$dbInfo['db']} em {$conn->host_info} -->\n";
    }
}

// Filtro de período para a dashboard (datas em que as O.S. foram registradas)
$startDate = '';
$endDate = '';
$startDateSql = null;
$endDateSql = null;

// Filtro de status do histórico (multi-seleção)
$allowedHistoryStatuses = [
    'Aberto',
    'Em execução',
    'Aguardando peças',
    'Concluído',
    'Cancelado',
];
$selectedHistoryStatuses = [];
if (isset($_GET['status'])) {
    $raw = $_GET['status'];
    if (!is_array($raw)) {
        $raw = [$raw];
    }
    foreach ($raw as $st) {
        $st = trim((string)$st);
        if ($st !== '' && in_array($st, $allowedHistoryStatuses, true)) {
            $selectedHistoryStatuses[] = $st;
        }
    }
    $selectedHistoryStatuses = array_values(array_unique($selectedHistoryStatuses));
}

// Filtro de mecânico do histórico
$selectedMecanicoId = '';
$mecanicoOptions = [];
if (!$conn->connect_error) {
    if (tableExists($conn, 'mecanico')) {
        $res = $conn->query("SELECT id_mecanico, nome FROM mecanico ORDER BY nome ASC");
        while ($res && $row = $res->fetch_assoc()) {
            $mecanicoOptions[] = $row;
        }
    }
}
if (empty($mecanicoOptions)) {
    $mecanicoOptions = [
        ['id_mecanico' => 1, 'nome' => 'Jadir Buratto'],
        ['id_mecanico' => 2, 'nome' => 'José Carlos'],
    ];
}
if (isset($_GET['mecanico'])) {
    $selectedMecanicoId = trim((string)$_GET['mecanico']);
    if ($selectedMecanicoId !== '' && !ctype_digit($selectedMecanicoId)) {
        $selectedMecanicoId = '';
    }
}

if (!$conn->connect_error) {
    if (!empty($_GET['data_inicio'])) {
        $dt = DateTime::createFromFormat('Y-m-d', $_GET['data_inicio']);
        if ($dt) {
            $startDate = $dt->format('Y-m-d');
            $startDateSql = $startDate;
        }
    }
    if (!empty($_GET['data_fim'])) {
        $dt = DateTime::createFromFormat('Y-m-d', $_GET['data_fim']);
        if ($dt) {
            $endDate = $dt->format('Y-m-d');
            $endDateSql = $endDate;
        }
    }

    echo "<!-- painel_adm filtro datas: inicio={$startDateSql} fim={$endDateSql} -->\n";
}

// Helper para montar condição de data reutilizável
function buildDateWhere($startSql, $endSql, $column = 'data_emissao', $prefix = 'AND') {
    $conds = [];
    if ($startSql) {
        $conds[] = "DATE($column) >= '" . $startSql . "'";
    }
    if ($endSql) {
        $conds[] = "DATE($column) <= '" . $endSql . "'";
    }
    if (!$conds) {
        return '';
    }
    return ' ' . $prefix . ' ' . implode(' AND ', $conds);
}

// Fetch Indicators
$faturamento = 0;
$aguardando_pecas = 0;
$servicos_aberto = 0;

if (!$conn->connect_error) {
    $res = $conn->query(
        "SELECT SUM(valor_total) as total FROM ordem_servico WHERE status = 'Concluído'"
        . buildDateWhere($startDateSql, $endDateSql)
    );
    if ($res) {
        $row = $res->fetch_assoc();
        $faturamento = $row['total'] ?? 0;
    }

    $res = $conn->query(
        "SELECT COUNT(*) as total FROM ordem_servico WHERE status = 'Aguardando peças'"
        . buildDateWhere($startDateSql, $endDateSql)
    );
    if ($res) {
        $row = $res->fetch_assoc();
        $aguardando_pecas = $row['total'] ?? 0;
    }

    $res = $conn->query(
        "SELECT COUNT(*) as total FROM ordem_servico WHERE status IN ('Aberto', 'Em andamento')"
        . buildDateWhere($startDateSql, $endDateSql)
    );
    if ($res) {
        $row = $res->fetch_assoc();
        $servicos_aberto = $row['total'] ?? 0;
    }
}

// helper to get all services for an order (used in history table)
function getServicesForOrder($conn, $orderId) {
    $sql = "SELECT GROUP_CONCAT(s.descricao SEPARATOR ', ') as servicos
            FROM ordem_servico_servicos oss
            LEFT JOIN Servico s ON oss.id_servico = s.id_servico
            WHERE oss.id_ordem_servico = " . intval($orderId);
    $res = $conn->query($sql);
    if ($res) {
        $row = $res->fetch_assoc();
        return !empty($row['servicos']) ? $row['servicos'] : 'N/A';
    }
    return 'N/A';
}

// Fetch History (limited)
$history = [];
if (!$conn->connect_error) {
    $hasMecanicoTable = tableExists($conn, 'mecanico');
    $hasIdMecanico = columnExists($conn, 'ordem_servico', 'id_mecanico');
    $fallbackMecanicoExpr = "CASE os.id_mecanico WHEN 1 THEN 'Jadir Buratto' WHEN 2 THEN 'José Carlos' ELSE '—' END";

    $sql = "SELECT 
                os.id_ordem_servico,
                v.placa, 
                COALESCE(c.nome, u.nome, 'Cliente App') as cliente, 
                os.status, 
                v.marca,
                v.modelo as veiculo_modelo,
                " . ($hasMecanicoTable
                    ? "COALESCE(m.nome, $fallbackMecanicoExpr)"
                    : ($hasIdMecanico ? $fallbackMecanicoExpr : "'—'")) . " as mecanico_nome
            FROM ordem_servico os
            LEFT JOIN Veiculo v ON os.id_veiculo = v.id_veiculo
            LEFT JOIN Cliente c ON v.id_cliente = c.id_cliente
            LEFT JOIN usuarios u ON v.firebase_uid = u.firebase_uid
            " . ($hasMecanicoTable ? "LEFT JOIN mecanico m ON os.id_mecanico = m.id_mecanico" : "");

    // filtros do histórico (data + status)
    $where = [];
    if ($startDateSql) {
        $where[] = "DATE(os.data_emissao) >= '" . $startDateSql . "'";
    }
    if ($endDateSql) {
        $where[] = "DATE(os.data_emissao) <= '" . $endDateSql . "'";
    }
    if (!empty($selectedHistoryStatuses)) {
        $in = array_map(fn($s) => "'" . $s . "'", $selectedHistoryStatuses);
        $where[] = "os.status IN (" . implode(',', $in) . ")";
    }
    if ($selectedMecanicoId !== '' && $hasIdMecanico) {
        $where[] = "os.id_mecanico = " . intval($selectedMecanicoId);
    }
    if (!empty($where)) {
        $sql .= " WHERE " . implode(" AND ", $where);
    }
    $sql .= " ORDER BY os.id_ordem_servico DESC LIMIT 10";
    $res = $conn->query($sql);
    if ($res) {
        $count = $res->num_rows;
        error_log("painel_adm history query returned " . $count . " rows");
        echo "<!-- painel_adm history rows returned: {$count} -->\n";
        while ($row = $res->fetch_assoc()) {
            $history[] = $row;
        }
    } else {
        $err = $conn->error;
        error_log("painel_adm history query error: " . $err);
        echo "<!-- painel_adm history query error: {$err} -->\n";
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="../IMG/favicon.svg" type="image/svg+xml">
    <title>Painel Administrativo - SISTEMA MECANICA</title>
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="styles/painel_adm.css">
    <link rel="stylesheet" href="styles/ordens_servicos.css">
    <!-- table styles for history preview -->
    <link rel="stylesheet" href="styles/historico_servicos.css">
    <link rel="stylesheet" href="styles/responsivo.css">
    <link rel="stylesheet" href="styles/profile_menu.css">
    <style>
        .filters-wrapper{
            margin:18px 0 16px;
        }
        .filters-title{
            font-family: 'Poppins', sans-serif;
            font-size: 15px;
            font-weight: 700;
            color: var(--dark-text);
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 8px;
            letter-spacing: -0.01em;
        }
        .filters-title i{
            font-size: 20px;
            color: var(--green);
        }
        .filters-bar{
            display: flex;
            flex-wrap: wrap;
            gap: 14px;
            align-items: flex-end;
            padding: 18px 20px;
            border-radius: 14px;
            background: var(--white);
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.06);
            border: 1px solid rgba(16, 185, 129, 0.15);
        }
        .filters-bar .date-group{
            display: flex;
            flex-direction: column;
            gap: 6px;
            min-width: 170px;
        }
        .filters-bar label{
            font-family: 'Poppins', sans-serif;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--grey-text);
        }
        .filters-bar input[type="date"]{
            font-family: 'Poppins', sans-serif;
            background: #f8fafc;
            border: 1px solid rgba(15, 23, 42, 0.12);
            border-radius: 10px;
            padding: 10px 14px;
            color: var(--dark-text);
            font-size: 14px;
            font-weight: 500;
            outline: none;
            transition: border-color .15s ease, box-shadow .15s ease, background .15s ease;
        }
        .filters-bar input[type="date"]:focus{
            border-color: var(--green);
            background: var(--white);
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.15);
        }
        .filters-bar input[type="date"]::-webkit-calendar-picker-indicator{
            opacity: 0.6;
            cursor: pointer;
        }
        .filters-bar select{
            font-family: 'Poppins', sans-serif;
            background: #f8fafc;
            border: 1px solid rgba(15, 23, 42, 0.12);
            border-radius: 10px;
            padding: 10px 36px 10px 14px;
            color: var(--dark-text);
            font-size: 14px;
            font-weight: 500;
            outline: none;
            min-height: 42px;
            appearance: none;
            -webkit-appearance: none;
            -moz-appearance: none;
            background-image: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 20 20' fill='none'><path d='M5 7l5 6 5-6' stroke='%2364748b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'/></svg>");
            background-repeat: no-repeat;
            background-position: right 12px center;
            background-size: 14px 14px;
            transition: border-color .15s ease, box-shadow .15s ease, background .15s ease;
        }
        .filters-bar select:focus{
            border-color: var(--green);
            background: var(--white);
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.15);
        }
        .filters-bar .btn-refresh{
            font-family: 'Poppins', sans-serif;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            border: 1px solid var(--green);
            border-radius: 10px;
            background: var(--green);
            color: white;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            white-space: nowrap;
            transition: background .12s ease, box-shadow .12s ease, transform .12s ease;
        }
        .filters-bar .btn-refresh i{
            font-size: 20px;
        }
        .filters-bar .btn-refresh:hover{
            background: #059669;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
        }
        .filters-bar .btn-refresh:active{
            background: #047857;
            transform: translateY(0);
        }

        /* Filtro de status (dropdown do histórico) */
        .history-header{
            display:flex;
            flex-wrap:wrap;
            align-items:flex-start;
            justify-content:space-between;
            gap:10px;
        }
        .history-filters{
            display:flex;
            flex-wrap:wrap;
            align-items:center;
            gap:10px;
        }
        .status-dropdown{
            position:relative;
            min-width:340px;
            max-width:720px;
            flex:1;
        }
        .status-trigger{
            width:100%;
            display:flex;
            align-items:center;
            justify-content:space-between;
            gap:10px;
            padding:10px 12px;
            border-radius:8px;
            border:1px solid rgba(16,185,129,0.55);
            background:rgba(16,185,129,0.08);
            cursor:pointer;
            text-align:left;
        }
        .status-trigger:focus{
            outline:2px solid rgba(34,197,94,0.35);
            outline-offset:2px;
        }
        .status-trigger-left{
            display:flex;
            flex-direction:column;
            gap:6px;
            min-width:0;
        }
        .status-trigger .label{
            font-size:11px;
            text-transform:uppercase;
            letter-spacing:.04em;
            color:#064e3b;
            font-weight:800;
        }
        .status-trigger .selected{
            display:flex;
            flex-wrap:wrap;
            gap:6px;
            align-items:center;
            min-height:20px;
        }
        .status-trigger .placeholder{
            font-size:13px;
            color:rgba(6,78,59,0.75);
            font-weight:700;
        }
        .tag{
            display:inline-flex;
            align-items:center;
            gap:6px;
            padding:5px 10px;
            border-radius:6px;
            font-size:12px;
            font-weight:800;
            border:1px solid rgba(16,185,129,0.45);
            background:rgba(16,185,129,0.12);
            color:#052e16;
            white-space:nowrap;
        }
        .tag.cancelado{ border-color:rgba(239,68,68,0.5); background:rgba(239,68,68,0.10); color:#7f1d1d; }
        .tag.aguardando{ border-color:rgba(245,158,11,0.55); background:rgba(245,158,11,0.12); color:#7a4b00; }
        .tag.andamento{ border-color:rgba(59,130,246,0.55); background:rgba(59,130,246,0.12); color:#1e3a8a; }
        .tag.concluido{ border-color:rgba(34,197,94,0.55); background:rgba(34,197,94,0.14); color:#065f46; }

        .status-trigger .chev{
            font-size:20px;
            color:#065f46;
            flex:0 0 auto;
            transition:transform .12s ease;
        }
        .status-dropdown.open .status-trigger .chev{
            transform:rotate(180deg);
        }

        .status-menu{
            position:absolute;
            z-index:50;
            top:calc(100% + 8px);
            left:0;
            right:0;
            background:#ffffff;
            border:1px solid rgba(16,185,129,0.35);
            border-radius:10px;
            box-shadow:0 18px 40px rgba(15,23,42,0.18);
            padding:10px;
            display:none;
        }
        .status-dropdown.open .status-menu{
            display:block;
        }
        .status-options{
            display:grid;
            grid-template-columns:repeat(2, minmax(0, 1fr));
            gap:8px;
        }
        .status-option{
            display:flex;
            align-items:center;
            gap:8px;
            padding:8px 10px;
            border-radius:8px;
            border:1px solid rgba(15,23,42,0.08);
            background:#f8fafc;
            cursor:pointer;
            user-select:none;
        }
        .status-option:hover{
            background:#f1f5f9;
        }
        .status-option input{
            width:16px;
            height:16px;
            accent-color:#16a34a;
        }
        .status-pill{
            font-size:12px;
            font-weight:900;
            padding:5px 10px;
            border-radius:6px;
            border:1px solid rgba(16,185,129,0.35);
            background:rgba(16,185,129,0.12);
            color:#052e16;
        }
        .status-pill.cancelado{ border-color:rgba(239,68,68,0.45); background:rgba(239,68,68,0.10); color:#7f1d1d; }
        .status-pill.aguardando{ border-color:rgba(245,158,11,0.55); background:rgba(245,158,11,0.12); color:#7a4b00; }
        .status-pill.andamento{ border-color:rgba(59,130,246,0.55); background:rgba(59,130,246,0.12); color:#1e3a8a; }
        .status-pill.concluido{ border-color:rgba(34,197,94,0.55); background:rgba(34,197,94,0.14); color:#065f46; }

        /* Dropdown Ações (Exportar) */
        .history-actions{ display:flex; flex-wrap:wrap; align-items:center; gap:10px; }
        .actions-dropdown{ position:relative; }
        .actions-trigger{
            display:inline-flex; align-items:center; gap:8px;
            padding:10px 14px; border-radius:8px;
            border:1px solid rgba(16,185,129,0.55);
            background:rgba(16,185,129,0.08);
            color:#065f46; font-weight:700; font-size:13px;
            cursor:pointer; transition:background .15s, border-color .15s;
        }
        .actions-trigger:hover{ background:rgba(16,185,129,0.15); border-color:rgba(16,185,129,0.7); }
        .actions-trigger .chev{ font-size:16px; transition:transform .15s; }
        .actions-dropdown.open .actions-trigger .chev{ transform:rotate(180deg); }
        .actions-menu{
            position:absolute; z-index:60; top:calc(100% + 6px); right:0;
            min-width:200px; background:#fff; border:1px solid rgba(16,185,129,0.35);
            border-radius:10px; box-shadow:0 12px 28px rgba(15,23,42,0.15);
            padding:6px; display:none;
        }
        .actions-dropdown.open .actions-menu{ display:block; }
        .action-item{
            display:flex; align-items:center; gap:10px;
            width:100%; padding:10px 12px; border:none; border-radius:8px;
            background:transparent; color:#0f172a; font-size:13px; font-weight:600;
            cursor:pointer; text-decoration:none; text-align:left;
            transition:background .12s;
        }
        .action-item:hover{ background:rgba(16,185,129,0.12); }
        .action-item i{ font-size:18px; color:#065f46; }

        /* sem botões: filtra ao fechar o dropdown */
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
            <li><a href="painel_adm.php" class="active"><i class='bx bxs-grid-alt'></i> Painel</a></li>
            <li><a href="dashboard_financeiro.php"><i class='bx bx-line-chart'></i> Financeiro</a></li>
            <li><a href="ordens_servico.php"><i class='bx bx-list-ul'></i> Ordens de serviço</a></li>
            <li><a href="agendamentos.php"><i class='bx bx-calendar'></i> Agendamentos</a></li>
            <li><a href="cadastros_itens.php"><i class='bx bx-wrench'></i> Peças & Serviços</a></li>
            <li><a href="clientes.php"><i class='bx bx-user'></i> Clientes</a></li>
        </ul>
        <div class="sidebar-footer">
            Desenvolvido por StiloDev
        </div>
    </div>

    <div class="main-content">
        <div class="header">
            <div class="header-left">
                <h2>Painel</h2>
                <p>Bem-Vindo <span id="welcome-name">Usuário</span> à <span>Tratto Mecânica</span></p>
            </div>
        </div>

        <div class="filters-wrapper">
            <div class="filters-title">
                <i class='bx bx-calendar-alt'></i>
                <span>Filtrar indicadores pelo período das ordens</span>
            </div>
            <form method="get" class="filters-bar">
                <?php if (!empty($selectedHistoryStatuses)): ?>
                    <?php foreach ($selectedHistoryStatuses as $st): ?>
                        <input type="hidden" name="status[]" value="<?php echo htmlspecialchars($st); ?>">
                    <?php endforeach; ?>
                <?php endif; ?>
                <div class="date-group">
                    <label for="data_inicio">Data de início</label>
                    <input
                        type="date"
                        id="data_inicio"
                        name="data_inicio"
                        value="<?php echo htmlspecialchars($startDate); ?>"
                    >
                </div>
                <div class="date-group">
                    <label for="data_fim">Data de término</label>
                    <input
                        type="date"
                        id="data_fim"
                        name="data_fim"
                        value="<?php echo htmlspecialchars($endDate); ?>"
                    >
                </div>
                <div class="date-group">
                    <label for="mecanico">Mecânico</label>
                    <select id="mecanico" name="mecanico">
                        <option value="">Todos</option>
                        <?php foreach ($mecanicoOptions as $m): ?>
                            <option value="<?php echo (int)$m['id_mecanico']; ?>" <?php echo ($selectedMecanicoId !== '' && (int)$selectedMecanicoId === (int)$m['id_mecanico']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($m['nome']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn-refresh">
                    <i class='bx bx-refresh'></i>
                    <span>Atualizar</span>
                </button>
            </form>
        </div>

        <div class="dashboard-cards">
            <div class="card revenue">
                <h3>Faturamento (Concluído)</h3>
                <p class="value green">R$ <?php echo number_format($faturamento, 2, ',', '.'); ?></p>
            </div>
            <div class="card waiting">
                <h3>Aguardando peça</h3>
                <p class="value"><?php echo str_pad($aguardando_pecas, 2, '0', STR_PAD_LEFT); ?></p>
            </div>
            <div class="card open">
                <h3>Serviços em aberto</h3>
                <p class="value"><?php echo str_pad($servicos_aberto, 2, '0', STR_PAD_LEFT); ?></p>
            </div>
        </div>

        <div class="history-section">
            <div class="history-header">
                <h3>Histórico de serviços</h3>
                <div class="history-actions">
                    <div class="actions-dropdown" id="actionsDropdown">
                        <button type="button" class="actions-trigger" id="actionsTrigger" aria-haspopup="true" aria-expanded="false">
                            <i class='bx bx-dots-vertical-rounded'></i>
                            <span>Ações</span>
                            <i class='bx bx-chevron-down chev'></i>
                        </button>
                        <div class="actions-menu" id="actionsMenu">
                            <a href="<?php
                                $exportParams = [];
                                if ($startDate) $exportParams['data_inicio'] = $startDate;
                                if ($endDate) $exportParams['data_fim'] = $endDate;
                                if (!empty($selectedHistoryStatuses)) foreach ($selectedHistoryStatuses as $s) $exportParams['status'][] = $s;
                                if ($selectedMecanicoId !== '') $exportParams['mecanico'] = $selectedMecanicoId;
                                echo 'export_historico.php?' . http_build_query($exportParams);
                            ?>" class="action-item" download>
                                <i class='bx bx-download'></i>
                                Exportar planilha
                            </a>
                        </div>
                    </div>
                    <form method="get" class="history-filters">
                    <input type="hidden" name="data_inicio" value="<?php echo htmlspecialchars($startDate); ?>">
                    <input type="hidden" name="data_fim" value="<?php echo htmlspecialchars($endDate); ?>">
                    <input type="hidden" name="mecanico" value="<?php echo htmlspecialchars($selectedMecanicoId); ?>">

                    <?php
                        $tagClass = [
                            'Aberto' => '',
                            'Em execução' => 'andamento',
                            'Aguardando peças' => 'aguardando',
                            'Concluído' => 'concluido',
                            'Cancelado' => 'cancelado',
                        ];
                    ?>

                    <div class="status-dropdown" id="historyStatusDropdown">
                        <button type="button" class="status-trigger" id="historyStatusTrigger" aria-haspopup="listbox" aria-expanded="false">
                            <div class="status-trigger-left">
                                <div class="label">Status</div>
                                <div class="selected" id="historyStatusSelected">
                                    <?php if (empty($selectedHistoryStatuses)): ?>
                                        <span class="placeholder">Selecione</span>
                                    <?php else: ?>
                                        <?php foreach ($selectedHistoryStatuses as $st): ?>
                                            <span class="tag <?php echo htmlspecialchars($tagClass[$st] ?? ''); ?>">
                                                <?php echo htmlspecialchars($st); ?>
                                            </span>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <i class='bx bx-chevron-down chev'></i>
                        </button>

                        <div class="status-menu" role="listbox" aria-labelledby="historyStatusTrigger">
                            <div class="status-options">
                                <?php foreach ($allowedHistoryStatuses as $st): ?>
                                    <?php $checked = in_array($st, $selectedHistoryStatuses, true); ?>
                                    <label class="status-option">
                                        <input type="checkbox" name="status[]" value="<?php echo htmlspecialchars($st); ?>" <?php echo $checked ? 'checked' : ''; ?>>
                                        <span class="status-pill <?php echo htmlspecialchars($tagClass[$st] ?? ''); ?>">
                                            <?php echo htmlspecialchars($st); ?>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </form>
                </div>
            </div>
            <div class="history-list">
                    <div class="table-wrapper">
                        <table class="history-table">
                            <thead>
                                <tr>
                                    <th>Placa</th>
                                    <th>Cliente</th>
                                    <th>Serviço</th>
                                    <th>Status</th>
                                    <th>Mecânico</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($history)): ?>
                                    <tr>
                                        <td colspan="5" style="text-align: center; color: #9ca3af;">
                                            Nenhuma ordem encontrada.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($history as $item): ?>
                                        <?php
                                            $status_class = '';
                                            $status_text = $item['status'];
                                            switch ($item['status']) {
                                                case 'Concluído':
                                                    $status_class = 'concluido';
                                                    $status_text = 'CONCLUÍDO';
                                                    break;
                                                case 'Em execução':
                                                case 'Em andamento':
                                                    $status_class = 'em-andamento';
                                                    $status_text = 'EM ANDAMENTO';
                                                    break;
                                                case 'Aguardando peças':
                                                    $status_class = 'aguardando';
                                                    $status_text = 'AGUARDANDO PEÇAS';
                                                    break;
                                                case 'Cancelado':
                                                    $status_class = 'cancelado';
                                                    $status_text = 'CANCELADO';
                                                    break;
                                                default:
                                                    $status_class = 'aberto';
                                                    $status_text = 'ABERTO';
                                            }
                                            $servicos = getServicesForOrder($conn, $item['id_ordem_servico']);
                                            $mecanico_nome = $item['mecanico_nome'] ?? '—';
                                        ?>
                                        <tr>
                                            <td class="placa-cell"><span class="placa-badge"><?php echo htmlspecialchars($item['placa']); ?></span></td>
                                            <td class="cliente-cell">
                                                <div class="cliente-info">
                                                    <div class="cliente-name"><?php echo htmlspecialchars($item['cliente']); ?></div>
                                                    <div class="veiculo-info"><?php echo htmlspecialchars($item['marca'] . ' ' . $item['veiculo_modelo']); ?></div>
                                                </div>
                                            </td>
                                            <td class="servico-cell"><span class="servico-text"><?php echo htmlspecialchars($servicos); ?></span></td>
                                            <td class="status-cell"><span class="status-badge <?php echo $status_class; ?>"><?php echo $status_text; ?></span></td>
                                            <td class="mecanico-cell"><span class="mecanico-name"><?php echo htmlspecialchars($mecanico_nome); ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
            </div>
        </div>
    </div>

    <?php include 'includes/profile_modal.php'; ?>

    <script src="scripts/sidebar_mobile.js"></script>
    <script type="module" src="scripts/profile_menu.js"></script>
    <script type="module" src="scripts/nome_usuario.js"></script>
    <script>
        (function () {
            const dd = document.getElementById('historyStatusDropdown');
            const trigger = document.getElementById('historyStatusTrigger');
            const selectedBox = document.getElementById('historyStatusSelected');
            const form = dd ? dd.closest('form') : null;
            if (!dd || !trigger || !selectedBox) return;

            function setOpen(open) {
                dd.classList.toggle('open', open);
                trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
            }

            function signature() {
                const checked = dd.querySelectorAll('input[type="checkbox"][name="status[]"]:checked');
                const vals = Array.from(checked).map((cb) => cb.value).sort();
                return vals.join('|');
            }

            function tagClassFromValue(v) {
                v = (v || '').toLowerCase();
                if (v.includes('cancel')) return 'cancelado';
                if (v.includes('aguard')) return 'aguardando';
                if (v.includes('andamento') || v.includes('execu')) return 'andamento';
                if (v.includes('concl')) return 'concluido';
                return '';
            }

            function renderSelected() {
                const checked = dd.querySelectorAll('input[type="checkbox"][name="status[]"]:checked');
                selectedBox.innerHTML = '';
                if (!checked.length) {
                    const ph = document.createElement('span');
                    ph.className = 'placeholder';
                    ph.textContent = 'Selecione';
                    selectedBox.appendChild(ph);
                    return;
                }
                checked.forEach((cb) => {
                    const t = document.createElement('span');
                    t.className = 'tag ' + tagClassFromValue(cb.value);
                    t.textContent = cb.value;
                    selectedBox.appendChild(t);
                });
            }

            let sigAtOpen = signature();

            trigger.addEventListener('click', () => {
                const willOpen = !dd.classList.contains('open');
                if (willOpen) {
                    sigAtOpen = signature();
                }
                setOpen(willOpen);
            });

            document.addEventListener('click', (e) => {
                if (!dd.contains(e.target)) {
                    const wasOpen = dd.classList.contains('open');
                    if (!wasOpen) return;
                    setOpen(false);
                    const sigNow = signature();
                    if (sigNow !== sigAtOpen && form) {
                        form.submit();
                    }
                }
            });

            dd.addEventListener('change', (e) => {
                if (e.target && e.target.matches('input[type="checkbox"][name="status[]"]')) {
                    renderSelected();
                }
            });

            renderSelected();
        })();

        // Dropdown Ações (Exportar)
        (function() {
            const dd = document.getElementById('actionsDropdown');
            const trigger = document.getElementById('actionsTrigger');
            if (!dd || !trigger) return;
            trigger.addEventListener('click', (e) => {
                e.stopPropagation();
                dd.classList.toggle('open');
            });
            document.addEventListener('click', () => dd.classList.remove('open'));
        })();

    </script>
</body>
</html>
