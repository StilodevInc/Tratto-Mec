<?php
require_once 'db.php';
require_once 'init_despesas.php';

ensureDespesasTable($conn);

function tableExists($conn, $t) {
    $r = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($t) . "'");
    return $r && $r->num_rows > 0;
}

// Período: semanal | mensal | anual
$periodo = isset($_GET['periodo']) ? $_GET['periodo'] : 'mensal';
if (!in_array($periodo, ['semanal', 'mensal', 'anual'], true)) {
    $periodo = 'mensal';
}

$hoje = new DateTime('now', new DateTimeZone('America/Sao_Paulo'));
$dataInicio = null;
$dataFim = null;

switch ($periodo) {
    case 'semanal':
        $dataInicio = (clone $hoje)->modify('-7 days')->format('Y-m-d');
        $dataFim = $hoje->format('Y-m-d');
        $labelPeriodo = 'Últimos 7 dias';
        break;
    case 'mensal':
        $dataInicio = (clone $hoje)->modify('first day of this month')->format('Y-m-d');
        $dataFim = $hoje->format('Y-m-d');
        $labelPeriodo = $hoje->format('F Y');
        $labelPeriodo = str_replace(
            ['January','February','March','April','May','June','July','August','September','October','November','December'],
            ['Janeiro','Fevereiro','Março','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'],
            $labelPeriodo
        );
        break;
    case 'anual':
        $dataInicio = (clone $hoje)->modify('first day of January')->format('Y-m-d');
        $dataFim = $hoje->format('Y-m-d');
        $labelPeriodo = 'Ano ' . $hoje->format('Y');
        break;
}

// Ganhos (Receita): ordem_servico Concluído, filtrado por data
$ganhos = 0;
if ($conn && !$conn->connect_error && tableExists($conn, 'ordem_servico')) {
    $hasDataConclusao = false;
    $colChk = $conn->query("SHOW COLUMNS FROM ordem_servico LIKE 'data_conclusao'");
    if ($colChk && $colChk->num_rows > 0) $hasDataConclusao = true;
    $colData = $hasDataConclusao ? 'COALESCE(data_conclusao, data_emissao)' : 'data_emissao';
    $sql = "SELECT COALESCE(SUM(valor_total), 0) as total FROM ordem_servico 
            WHERE status = 'Concluído' 
            AND DATE($colData) >= ? AND DATE($colData) <= ?";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('ss', $dataInicio, $dataFim);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $row = $res->fetch_assoc()) {
            $ganhos = (float)($row['total'] ?? 0);
        }
    }
}

// Gastos (Despesas): tabela despesas
$gastos = 0;
if ($conn && !$conn->connect_error && tableExists($conn, 'despesas')) {
    $sql = "SELECT COALESCE(SUM(valor), 0) as total FROM despesas 
            WHERE data_despesa >= ? AND data_despesa <= ?";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('ss', $dataInicio, $dataFim);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $row = $res->fetch_assoc()) {
            $gastos = (float)($row['total'] ?? 0);
        }
    }
}

$saldo = $ganhos - $gastos;
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="../IMG/favicon.svg" type="image/svg+xml">
    <title>Dashboard Financeiro - SISTEMA MECANICA</title>
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="styles/painel_adm.css">
    <link rel="stylesheet" href="styles/dashboard_financeiro.css">
    <link rel="stylesheet" href="styles/responsivo.css">
    <link rel="stylesheet" href="styles/profile_menu.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
            <li><a href="dashboard_financeiro.php" class="active"><i class='bx bx-line-chart'></i> Financeiro</a></li>
            <li><a href="ordens_servico.php"><i class='bx bx-list-ul'></i> Ordens de serviço</a></li>
            <li><a href="agendamentos.php"><i class='bx bx-calendar'></i> Agendamentos</a></li>
            <li><a href="cadastros_itens.php"><i class='bx bx-wrench'></i> Peças & Serviços</a></li>
            <li><a href="clientes.php"><i class='bx bx-user'></i> Clientes</a></li>
        </ul>
        <div class="sidebar-footer">Desenvolvido por StiloDev</div>
    </div>

    <div class="main-content">
        <div class="header">
            <div class="header-left">
                <h2>Dashboard Financeiro</h2>
                <p>Desempenho da oficina — <?php echo htmlspecialchars($labelPeriodo); ?></p>
            </div>
        </div>

        <div class="fin-period-toggle">
            <a href="?periodo=semanal" class="fin-toggle-btn <?php echo $periodo === 'semanal' ? 'active' : ''; ?>">
                <i class='bx bx-calendar-week'></i> Semanal
            </a>
            <a href="?periodo=mensal" class="fin-toggle-btn <?php echo $periodo === 'mensal' ? 'active' : ''; ?>">
                <i class='bx bx-calendar'></i> Mensal
            </a>
            <a href="?periodo=anual" class="fin-toggle-btn <?php echo $periodo === 'anual' ? 'active' : ''; ?>">
                <i class='bx bx-calendar-heart'></i> Anual
            </a>
        </div>

        <div class="fin-cards">
            <div class="fin-card fin-card-ganhos">
                <div class="fin-card-icon"><i class='bx bx-trending-up'></i></div>
                <div class="fin-card-content">
                    <h3>Ganhos (Receita)</h3>
                    <p class="fin-value fin-value-green">R$ <?php echo number_format($ganhos, 2, ',', '.'); ?></p>
                    <span class="fin-hint">Serviços e peças concluídos</span>
                </div>
            </div>
            <div class="fin-card fin-card-gastos">
                <div class="fin-card-icon"><i class='bx bx-trending-down'></i></div>
                <div class="fin-card-content">
                    <h3>Gastos (Despesas)</h3>
                    <p class="fin-value fin-value-red">R$ <?php echo number_format($gastos, 2, ',', '.'); ?></p>
                    <span class="fin-hint">Despesas da oficina</span>
                </div>
            </div>
            <div class="fin-card fin-card-saldo">
                <div class="fin-card-icon"><i class='bx bx-wallet'></i></div>
                <div class="fin-card-content">
                    <h3>Saldo</h3>
                    <p class="fin-value <?php echo $saldo >= 0 ? 'fin-value-green' : 'fin-value-red'; ?>">
                        R$ <?php echo number_format($saldo, 2, ',', '.'); ?>
                    </p>
                    <span class="fin-hint">Ganhos − Gastos</span>
                </div>
            </div>
        </div>

        <div class="fin-chart-section">
            <div class="fin-chart-card">
                <h3><i class='bx bx-bar-chart-alt-2'></i> Ganhos vs Gastos</h3>
                <div class="fin-chart-wrap">
                    <canvas id="finChart"></canvas>
                </div>
            </div>
        </div>

        <?php if ($gastos == 0): ?>
        <div class="fin-info-box">
            <i class='bx bx-info-circle'></i>
            <p>Para registrar despesas, cadastre-as na tabela <code>despesas</code> (descricao, valor, data_despesa, categoria). O dashboard exibirá os valores automaticamente.</p>
        </div>
        <?php endif; ?>
    </div>

    <?php include 'includes/profile_modal.php'; ?>
    <script src="scripts/sidebar_mobile.js"></script>
    <script type="module" src="scripts/profile_menu.js"></script>
    <script type="module" src="scripts/nome_usuario.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const ctx = document.getElementById('finChart');
            if (!ctx) return;
            new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: ['Ganhos (Receita)', 'Gastos (Despesas)'],
                    datasets: [{
                        label: 'Valor (R$)',
                        data: [<?php echo $ganhos; ?>, <?php echo $gastos; ?>],
                        backgroundColor: ['rgba(16, 185, 129, 0.7)', 'rgba(239, 68, 68, 0.7)'],
                        borderColor: ['#10b981', '#ef4444'],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: function(ctx) {
                                    return 'R$ ' + ctx.raw.toLocaleString('pt-BR', {minimumFractionDigits: 2});
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(v) {
                                    return 'R$ ' + v.toLocaleString('pt-BR');
                                }
                            }
                        }
                    }
                }
            });
        });
    </script>
</body>
</html>
