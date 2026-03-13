<?php
require_once 'db.php';
require_once 'init_agendamentos.php';

ensureAgendamentosTable($conn);
ensureAgendamentosFirebaseUid($conn);

function tableExists($conn, $t) {
    $r = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($t) . "'");
    return $r && $r->num_rows > 0;
}

$statusAgendamento = ['agendado', 'confirmado', 'cancelado', 'convertido_os'];
$filtroData = isset($_GET['data']) ? trim($_GET['data']) : '';
$filtroMecanico = isset($_GET['mecanico']) ? trim($_GET['mecanico']) : '';
$filtroStatus = isset($_GET['status']) ? trim($_GET['status']) : '';
$modoVisualizacao = isset($_GET['modo']) ? $_GET['modo'] : 'lista'; // lista | agenda
$msg = isset($_GET['msg']) ? $_GET['msg'] : '';

// Mecânicos para filtro e lookup de nomes
$mecanicos = [];
$mecanicoPorId = []; // id_mecanico => nome (para exibir na lista)
if ($conn && !$conn->connect_error && tableExists($conn, 'mecanico')) {
    $res = $conn->query("SELECT id_mecanico, nome FROM mecanico ORDER BY nome ASC");
    while ($res && $row = $res->fetch_assoc()) {
        $mecanicos[] = $row;
        $mecanicoPorId[(int)$row['id_mecanico']] = $row['nome'];
    }
}
if (empty($mecanicos)) {
    $mecanicos = [['id_mecanico' => 1, 'nome' => 'Jadir Buratto'], ['id_mecanico' => 2, 'nome' => 'José Carlos']];
    $mecanicoPorId = [1 => 'Jadir Buratto', 2 => 'José Carlos'];
}

// Resolver nomes reais das tabelas (MySQL case-sensitive)
function getTableName($conn, $wanted) {
    if (!$conn) return $wanted;
    $esc = $conn->real_escape_string(strtolower($wanted));
    $r = $conn->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = '$esc' LIMIT 1");
    return ($r && $row = $r->fetch_assoc()) ? $row['TABLE_NAME'] : $wanted;
}

// Buscar agendamentos - query simples SEM JOINs (evita falha por tabelas inexistentes)
$agendamentos = [];
if ($conn && !$conn->connect_error && tableExists($conn, 'agendamentos')) {
    $sql = "SELECT * FROM agendamentos WHERE 1=1";
    $params = [];
    $types = '';

    if ($filtroData !== '') {
        $dt = DateTime::createFromFormat('Y-m-d', $filtroData);
        if ($dt) {
            $sql .= " AND data_agendamento = ?";
            $params[] = $filtroData;
            $types .= 's';
        }
    }
    if ($filtroMecanico !== '' && ctype_digit($filtroMecanico)) {
        $sql .= " AND mecanico_id = ?";
        $params[] = $filtroMecanico;
        $types .= 'i';
    }
    if ($filtroStatus !== '' && in_array($filtroStatus, $statusAgendamento, true)) {
        $sql .= " AND status = ?";
        $params[] = $filtroStatus;
        $types .= 's';
    }

    $sql .= " ORDER BY data_agendamento ASC, horario_agendamento ASC";

    if (!empty($params)) {
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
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
            // Enriquecer com dados das tabelas relacionadas (se existirem)
            $row['cliente_nome'] = 'N/A';
            $row['placa'] = $row['marca'] = $row['modelo'] = '';
            $row['servico_descricao'] = 'N/A';
            $row['mecanico_nome'] = 'N/A';

            if (!empty($row['cliente_id']) && (int)$row['cliente_id'] > 0 && tableExists($conn, $tCliente = getTableName($conn, 'cliente'))) {
                $cid = (int)$row['cliente_id'];
                $r2 = $conn->query("SELECT nome FROM `" . $conn->real_escape_string($tCliente) . "` WHERE id_cliente = $cid LIMIT 1");
                if ($r2 && $r2->num_rows > 0) $row['cliente_nome'] = $r2->fetch_assoc()['nome'];
            } elseif (!empty($row['firebase_uid']) && tableExists($conn, $tUsu = getTableName($conn, 'usuarios'))) {
                $uid = $conn->real_escape_string($row['firebase_uid']);
                $r2 = $conn->query("SELECT COALESCE(NULLIF(TRIM(nome), ''), email) as nome FROM `" . $conn->real_escape_string($tUsu) . "` WHERE firebase_uid = '$uid' LIMIT 1");
                if ($r2 && $r2->num_rows > 0) $row['cliente_nome'] = $r2->fetch_assoc()['nome'];
            }

            if (!empty($row['veiculo_id']) && (int)$row['veiculo_id'] > 0 && tableExists($conn, $tV = getTableName($conn, 'veiculo'))) {
                $vid = (int)$row['veiculo_id'];
                $r2 = $conn->query("SELECT placa, marca, modelo FROM `" . $conn->real_escape_string($tV) . "` WHERE id_veiculo = $vid LIMIT 1");
                if ($r2 && $r2->num_rows > 0) {
                    $v = $r2->fetch_assoc();
                    $row['placa'] = $v['placa'] ?? '';
                    $row['marca'] = $v['marca'] ?? '';
                    $row['modelo'] = $v['modelo'] ?? '';
                }
            }

            if (!empty($row['servico_id']) && (int)$row['servico_id'] > 0 && tableExists($conn, $tS = getTableName($conn, 'servico'))) {
                $sid = (int)$row['servico_id'];
                $r2 = $conn->query("SELECT descricao FROM `" . $conn->real_escape_string($tS) . "` WHERE id_servico = $sid LIMIT 1");
                if ($r2 && $r2->num_rows > 0) $row['servico_descricao'] = $r2->fetch_assoc()['descricao'];
            }

            if (!empty($row['mecanico_id']) && (int)$row['mecanico_id'] > 0) {
                $mid = (int)$row['mecanico_id'];
                $row['mecanico_nome'] = $mecanicoPorId[$mid] ?? 'N/A';
            }

            $agendamentos[] = $row;
        }
    }
}

// Agrupar por dia para visualização em agenda
$agendaPorDia = [];
foreach ($agendamentos as $a) {
    $dia = $a['data_agendamento'];
    if (!isset($agendaPorDia[$dia])) $agendaPorDia[$dia] = [];
    $agendaPorDia[$dia][] = $a;
}
ksort($agendaPorDia);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="../IMG/favicon.svg" type="image/svg+xml">
    <title>Agendamentos - SISTEMA MECANICA</title>
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="styles/painel_adm.css">
    <link rel="stylesheet" href="styles/ordens_servicos.css">
    <link rel="stylesheet" href="styles/agendamentos.css">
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
        <div class="header">
            <div class="header-left">
                <h2>Agendamentos</h2>
                <p>Agenda da oficina — organize os atendimentos futuros</p>
            </div>
            <a href="novo_agendamento.php" class="btn-create"><i class='bx bx-plus'></i> Novo Agendamento</a>
        </div>

        <?php if ($msg === 'criado'): ?>
            <div class="agendamento-toast success">Agendamento criado com sucesso.</div>
        <?php elseif ($msg === 'atualizado'): ?>
            <div class="agendamento-toast success">Agendamento atualizado com sucesso.</div>
        <?php endif; ?>

        <div class="agendamentos-filters">
            <form method="get" class="filters-form">
                <input type="hidden" name="modo" value="<?php echo htmlspecialchars($modoVisualizacao); ?>">
                <div class="filter-group">
                    <label>Data</label>
                    <input type="date" name="data" value="<?php echo htmlspecialchars($filtroData); ?>">
                </div>
                <div class="filter-group">
                    <label>Mecânico</label>
                    <select name="mecanico">
                        <option value="">Todos</option>
                        <?php foreach ($mecanicos as $m): ?>
                            <option value="<?php echo (int)$m['id_mecanico']; ?>" <?php echo $filtroMecanico === (string)$m['id_mecanico'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($m['nome']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Status</label>
                    <select name="status">
                        <option value="">Todos</option>
                        <option value="agendado" <?php echo $filtroStatus === 'agendado' ? 'selected' : ''; ?>>Agendado</option>
                        <option value="confirmado" <?php echo $filtroStatus === 'confirmado' ? 'selected' : ''; ?>>Confirmado</option>
                        <option value="cancelado" <?php echo $filtroStatus === 'cancelado' ? 'selected' : ''; ?>>Cancelado</option>
                        <option value="convertido_os" <?php echo $filtroStatus === 'convertido_os' ? 'selected' : ''; ?>>Convertido em OS</option>
                    </select>
                </div>
                <button type="submit" class="btn-filter"><i class='bx bx-filter-alt'></i> Filtrar</button>
                <?php if ($filtroData || $filtroMecanico || $filtroStatus): ?>
                    <a href="agendamentos.php" class="btn-clear-filter">Limpar</a>
                <?php endif; ?>
            </form>
        </div>

        <div class="view-toggle">
            <a href="?modo=lista<?php echo $filtroData ? '&data='.urlencode($filtroData) : ''; ?><?php echo $filtroMecanico ? '&mecanico='.urlencode($filtroMecanico) : ''; ?><?php echo $filtroStatus ? '&status='.urlencode($filtroStatus) : ''; ?>" 
               class="toggle-btn <?php echo $modoVisualizacao === 'lista' ? 'active' : ''; ?>">
                <i class='bx bx-list-ul'></i> Lista
            </a>
            <a href="?modo=agenda<?php echo $filtroData ? '&data='.urlencode($filtroData) : ''; ?><?php echo $filtroMecanico ? '&mecanico='.urlencode($filtroMecanico) : ''; ?><?php echo $filtroStatus ? '&status='.urlencode($filtroStatus) : ''; ?>" 
               class="toggle-btn <?php echo $modoVisualizacao === 'agenda' ? 'active' : ''; ?>">
                <i class='bx bx-calendar-alt'></i> Agenda diária
            </a>
        </div>

        <?php if ($modoVisualizacao === 'agenda'): ?>
            <div class="agenda-diaria">
                <?php if (empty($agendaPorDia)): ?>
                    <div class="agenda-empty">Nenhum agendamento encontrado.</div>
                <?php else: ?>
                    <?php foreach ($agendaPorDia as $dia => $itens): ?>
                        <?php
                        $dt = DateTime::createFromFormat('Y-m-d', $dia);
                        $diaFormatado = $dt ? $dt->format('d/m/Y') : $dia;
                        ?>
                        <div class="agenda-dia">
                            <h3 class="agenda-dia-titulo"><?php echo htmlspecialchars($diaFormatado); ?></h3>
                            <div class="agenda-horarios">
                                <?php foreach ($itens as $item): ?>
                                    <?php
                                    $hora = substr($item['horario_agendamento'], 0, 5);
                                    $statusClass = str_replace('_', '-', $item['status']);
                                    $podeAcao = !in_array($item['status'], ['cancelado', 'convertido_os'], true);
                                    ?>
                                    <div class="agenda-item" data-id="<?php echo (int)$item['id']; ?>">
                                        <span class="agenda-hora"><?php echo htmlspecialchars($hora); ?></span>
                                        <span class="agenda-sep">—</span>
                                        <span class="agenda-servico"><?php echo htmlspecialchars($item['servico_descricao'] ?? 'N/A'); ?></span>
                                        <span class="agenda-cliente"><?php echo htmlspecialchars($item['cliente_nome'] ?? 'N/A'); ?></span>
                                        <span class="agenda-veiculo"><?php echo htmlspecialchars(($item['marca'] ?? '') . ' ' . ($item['modelo'] ?? '') . ' (' . ($item['placa'] ?? '') . ')'); ?></span>
                                        <span class="status-badge status-<?php echo $statusClass; ?>"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $item['status']))); ?></span>
                                        <?php if ($podeAcao): ?>
                                            <div class="agenda-actions">
                                                <a href="novo_agendamento.php?id=<?php echo (int)$item['id']; ?>" class="btn-edit" title="Editar"><i class='bx bx-pencil'></i></a>
                                                <button type="button" class="btn-cancelar" data-id="<?php echo (int)$item['id']; ?>" title="Cancelar"><i class='bx bx-x-circle'></i></button>
                                                <button type="button" class="btn-converter" data-id="<?php echo (int)$item['id']; ?>" title="Converter em OS"><i class='bx bx-file'></i></button>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="agendamentos-list">
                <?php if (empty($agendamentos)): ?>
                    <div class="agendamento-card empty">
                        <p>Nenhum agendamento encontrado.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($agendamentos as $a): ?>
                        <?php
                        $statusClass = str_replace('_', '-', $a['status']);
                        $podeAcao = !in_array($a['status'], ['cancelado', 'convertido_os'], true);
                        $hora = substr($a['horario_agendamento'], 0, 5);
                        $dt = DateTime::createFromFormat('Y-m-d', $a['data_agendamento']);
                        $dataFmt = $dt ? $dt->format('d/m/Y') : $a['data_agendamento'];
                        ?>
                        <div class="agendamento-card" data-id="<?php echo (int)$a['id']; ?>">
                            <div class="card-header-row">
                                <span class="status-badge status-<?php echo $statusClass; ?>"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $a['status']))); ?></span>
                                <span class="agendamento-data-hora"><?php echo htmlspecialchars($dataFmt . ' às ' . $hora); ?></span>
                            </div>
                            <h3><?php echo htmlspecialchars($a['cliente_nome'] ?? 'N/A'); ?></h3>
                            <p class="veiculo-info"><?php echo htmlspecialchars(($a['marca'] ?? '') . ' ' . ($a['modelo'] ?? '') . ' — ' . ($a['placa'] ?? '')); ?></p>
                            <p class="servico-info"><?php echo htmlspecialchars($a['servico_descricao'] ?? 'N/A'); ?></p>
                            <p class="mecanico-info">Mecânico: <?php echo htmlspecialchars($a['mecanico_nome'] ?? 'N/A'); ?></p>
                            <?php if ($podeAcao): ?>
                                <div class="card-actions">
                                    <a href="novo_agendamento.php?id=<?php echo (int)$a['id']; ?>" class="btn-edit">Editar</a>
                                    <button type="button" class="btn-cancelar" data-id="<?php echo (int)$a['id']; ?>">Cancelar</button>
                                    <button type="button" class="btn-converter" data-id="<?php echo (int)$a['id']; ?>">Converter em OS</button>
                                </div>
                            <?php elseif (!empty($a['id_ordem_servico'])): ?>
                                <div class="card-actions">
                                    <a href="nova_ordem_servico.php?id=<?php echo (int)$a['id_ordem_servico']; ?>" class="btn-edit">Ver O.S.</a>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php include 'includes/profile_modal.php'; ?>
    <script src="scripts/sidebar_mobile.js"></script>
    <script type="module" src="scripts/profile_menu.js"></script>
    <script type="module" src="scripts/nome_usuario.js"></script>
    <script>
        function showToast(msg, ok) {
            const t = document.createElement('div');
            t.className = 'agendamento-toast ' + (ok ? 'success' : 'error');
            t.textContent = msg;
            t.style.position = 'fixed';
            t.style.right = '14px';
            t.style.bottom = '14px';
            t.style.zIndex = 99999;
            document.body.appendChild(t);
            setTimeout(() => { t.remove(); }, 3000);
        }

        document.addEventListener('click', function(e) {
            const btnCancel = e.target.closest('.btn-cancelar');
            if (btnCancel) {
                const id = btnCancel.getAttribute('data-id');
                if (!confirm('Deseja cancelar este agendamento?')) return;
                fetch('api_agendamento_cancelar.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'id=' + id
                }).then(r => r.json()).then(js => {
                    if (js.status === 'ok') {
                        const card = document.querySelector('.agendamento-card[data-id="'+id+'"], .agenda-item[data-id="'+id+'"]');
                        if (card) card.remove();
                        showToast('Agendamento cancelado.', true);
                    } else {
                        showToast('Erro: ' + (js.message || 'Não foi possível cancelar'), false);
                    }
                }).catch(() => showToast('Erro de rede', false));
            }

            const btnConv = e.target.closest('.btn-converter');
            if (btnConv) {
                const id = btnConv.getAttribute('data-id');
                if (!confirm('Converter este agendamento em Ordem de Serviço?')) return;
                fetch('converter_agendamento_os.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'id=' + id
                }).then(r => r.json()).then(js => {
                    if (js.status === 'ok') {
                        showToast('Ordem de serviço criada. Redirecionando...', true);
                        setTimeout(() => {
                            window.location.href = js.redirect || 'nova_ordem_servico.php?id=' + js.id_ordem;
                        }, 800);
                    } else {
                        showToast('Erro: ' + (js.message || 'Não foi possível converter'), false);
                    }
                }).catch(() => showToast('Erro de rede', false));
            }
        });
    </script>
</body>
</html>
