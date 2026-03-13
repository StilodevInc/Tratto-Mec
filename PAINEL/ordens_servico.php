<?php
require_once 'db.php';

// make sure we're connected to the database we think we are
if ($conn->connect_error) {
    // stop execution so you notice the problem right away
    die("Conexão com o banco de dados falhou: " . $conn->connect_error);
}

// helpers for schema introspection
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

// Bind params helper for mysqli prepared statements (compatible without ... by-ref issues)
function bindParams($stmt, $types, $params) {
    $bind = [];
    $bind[] = $types;
    foreach ($params as $k => $v) {
        $bind[] = &$params[$k];
    }
    return call_user_func_array([$stmt, 'bind_param'], $bind);
}

// show current database/host in an HTML comment for debugging
$dbRow = $conn->query("SELECT DATABASE() AS db");
if ($dbRow) {
    $dbInfo = $dbRow->fetch_assoc();
    echo "<!-- conectado em {$dbInfo['db']} em {$conn->host_info} -->\n";
}

// Deletion logic: delete relations and show a visible confirmation then redirect
if (isset($_GET['delete_id'])) {
        $delete_id = intval($_GET['delete_id']);
        if (!$conn->connect_error) {
                // attempt deletes (ignore errors to avoid breaking the flow)
                @$conn->query("DELETE FROM ordem_servico_pecas WHERE id_ordem_servico = $delete_id");
                // only attempt to remove service relations if table exists
                $check = $conn->query("SHOW TABLES LIKE 'ordem_servico_servicos'");
                if ($check && $check->num_rows) {
                    @$conn->query("DELETE FROM ordem_servico_servicos WHERE id_ordem_servico = $delete_id");
                }
                @$conn->query("DELETE FROM ordem_servico WHERE id_ordem_servico = $delete_id");

                // Show a small confirmation page so the user sees feedback, then redirect
                $msg = 'Ordem excluída com sucesso.';
                echo <<<HTML
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <link rel="icon" href="../IMG/favicon.svg" type="image/svg+xml">
    <title>Ordem excluída</title>
    <style>
        body{font-family:Inter,Arial,Helvetica,sans-serif;background:#f3f4f6;margin:0;padding:40px}
        .notice{max-width:680px;margin:60px auto;padding:22px;border-radius:10px;background:#e6ffef;border:1px solid #a7f3d0;color:#064e3b;text-align:center;box-shadow:0 10px 30px rgba(2,6,23,0.06)}
        .notice p{margin:0}
        .btn{display:inline-block;margin-top:14px;padding:8px 16px;background:#10b981;color:white;border-radius:8px;text-decoration:none;font-weight:700}
    </style>
</head>
<body>
    <div class="notice">
        <p style="font-size:18px;font-weight:800">{$msg}</p>
        <p style="color:#065f46;margin-top:8px">Redirecionando para a lista de ordens...</p>
        <a class="btn" href="ordens_servico.php">Voltar agora</a>
    </div>
    <script>setTimeout(function(){window.location.replace('ordens_servico.php');},1200);</script>
</body>
</html>
HTML;
                exit;
        }
}

// Filtro de status (igual ao histórico do painel_adm)
$allowedStatuses = ['Aberto', 'Em execução', 'Aguardando peças', 'Concluído', 'Cancelado'];
$selectedStatuses = [];
if (isset($_GET['status'])) {
    $raw = $_GET['status'];
    if (!is_array($raw)) $raw = [$raw];
    foreach ($raw as $st) {
        $st = trim((string)$st);
        if ($st !== '' && in_array($st, $allowedStatuses, true)) {
            $selectedStatuses[] = $st;
        }
    }
    $selectedStatuses = array_values(array_unique($selectedStatuses));
}

// Fetch all orders
$orders = [];
if (!$conn->connect_error) {
    $search = isset($_GET['q']) ? trim((string)$_GET['q']) : '';
    $hasServiceTables = tableExists($conn, 'ordem_servico_servicos') && tableExists($conn, 'Servico');

    // build base query
    $sql = "SELECT 
            os.id_ordem_servico, 
            os.data_emissao, 
            os.status, 
            COALESCE(c.nome, u.nome, 'Cliente App') as cliente, 
            v.placa, 
            v.marca, 
            v.modelo, 
            os.valor_total,
            os.relato
            " . ($hasServiceTables ? ",
            (
                SELECT GROUP_CONCAT(DISTINCT s.descricao SEPARATOR ', ')
                FROM ordem_servico_servicos oss
                LEFT JOIN Servico s ON s.id_servico = oss.id_servico
                WHERE oss.id_ordem_servico = os.id_ordem_servico
            ) as servicos
            " : "") . "
        FROM ordem_servico os
        LEFT JOIN Veiculo v ON os.id_veiculo = v.id_veiculo
        LEFT JOIN Cliente c ON v.id_cliente = c.id_cliente
        LEFT JOIN usuarios u ON v.firebase_uid = u.firebase_uid";

    $params = [];
    $types = '';
    $where = [];

    if ($search !== '') {
        $like = '%' . $search . '%';
        $conds = [];
        $conds[] = "COALESCE(c.nome, u.nome, 'Cliente App') LIKE ?";
        $params[] = $like; $types .= 's';
        $conds[] = "CONCAT(IFNULL(v.marca,''), ' ', IFNULL(v.modelo,'')) LIKE ?";
        $params[] = $like; $types .= 's';
        $conds[] = "v.placa LIKE ?";
        $params[] = $like; $types .= 's';
        if ($hasServiceTables) {
            $conds[] = "EXISTS (
                SELECT 1
                FROM ordem_servico_servicos oss
                INNER JOIN Servico s ON s.id_servico = oss.id_servico
                WHERE oss.id_ordem_servico = os.id_ordem_servico
                AND s.descricao LIKE ?
            )";
            $params[] = $like; $types .= 's';
        }
        $where[] = "(" . implode(" OR ", $conds) . ")";
    }

    if (!empty($selectedStatuses)) {
        $statusConds = [];
        foreach ($selectedStatuses as $s) {
            $esc = $conn->real_escape_string($s);
            if ($s === 'Em execução') {
                $statusConds[] = "(os.status = '{$esc}' OR os.status = 'Em andamento')";
            } else {
                $statusConds[] = "os.status = '{$esc}'";
            }
        }
        $where[] = "(" . implode(" OR ", $statusConds) . ")";
    }

    if (!empty($where)) {
        $sql .= " WHERE " . implode(" AND ", $where);
    }

    $sql .= " ORDER BY os.id_ordem_servico DESC";

    // make the SQL visible in source for debugging
    echo "<!-- SQL: {$sql} -->\n";

    if ($search !== '') {
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            bindParams($stmt, $types, $params);
            $stmt->execute();
            $res = $stmt->get_result();
        } else {
            $res = false;
        }
    } else {
        $res = $conn->query($sql);
    }

    if ($res) {
        // debugging: log how many rows we got
        $count = $res->num_rows;
        echo "<!-- rows returned: {$count} -->\n";
        error_log("ordens_servico query returned " . $count . " rows");
        while ($row = $res->fetch_assoc()) {
            $orders[] = $row;
        }
    } else {
        $err = $conn->error;
        echo "<!-- query error: {$err} -->\n";
        error_log("ordens_servico error: " . $err);
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="../IMG/favicon.svg" type="image/svg+xml">
    <title>Ordens de Serviço - SISTEMA MECANICA</title>
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="styles/painel_adm.css">
    <link rel="stylesheet" href="styles/ordens_servicos.css">
    <link rel="stylesheet" href="styles/responsivo.css">
    <link rel="stylesheet" href="styles/profile_menu.css">
    <style>
        /* Debug banner (less intrusive, dismissable) */
        .debug-banner{
            position:fixed;
            top:12px;
            right:12px;
            background:rgba(255,243,205,0.98);
            color:#6b3e00;
            border:1px solid #f0c36d;
            padding:6px 10px;
            border-radius:7px;
            font-size:13px;
            z-index:9999;
            box-shadow:0 6px 18px rgba(16,24,40,0.08);
        }
        .debug-close{background:none;border:0;color:inherit;font-weight:700;cursor:pointer;margin-left:8px}

        /* Card visual improvements */
        .order-card{box-shadow:0 8px 20px rgba(2,6,23,0.06);border-radius:12px;padding:22px;margin-bottom:22px}
        .card-header-row{display:flex;justify-content:space-between;align-items:flex-start}
        .total-info{ text-align:right }

        /* Busca */
        .search-row{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin:14px 0 22px}
        .search-row form{display:flex;gap:10px;align-items:center;flex-wrap:wrap;width:100%}
        .search-input{flex:1;min-width:260px;padding:10px 12px;border:1px solid #d1d5db;border-radius:10px;background:#fff}
        .btn-search{padding:10px 14px;border:none;border-radius:10px;background:#111827;color:#fff;font-weight:700;cursor:pointer}
        .btn-search:hover{filter:brightness(1.05)}
        .btn-clear{padding:10px 12px;border:1px solid #d1d5db;border-radius:10px;background:#fff;color:#111827;font-weight:700;text-decoration:none}
        .hint{color:#6b7280;font-size:13px}

        /* Status badges */
        .status-badge{display:inline-block;padding:6px 10px;border-radius:8px;font-weight:700;font-size:12px}
        .status-badge.aberto{background:#eef2ff;color:#3730a3}
        .status-badge.em-andamento{background:#fff4e6;color:#92400e}
        .status-badge.aguardando{background:#fff8e1;color:#7a4b00}
        .status-badge.concluido{background:#e6ffef;color:#065f46}
        .status-badge.cancelado{background:#ffeaea;color:#7f1d1d}

        .actions .btn-print-os i{color:#2563eb}

        /* Filtro de status (igual painel_adm) */
        .orders-filters{display:flex;flex-wrap:wrap;align-items:flex-start;gap:10px;margin:14px 0 22px}
        .status-dropdown{position:relative;min-width:280px;max-width:400px}
        .status-trigger{width:100%;display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 12px;border-radius:8px;border:1px solid rgba(16,185,129,0.55);background:rgba(16,185,129,0.08);cursor:pointer;text-align:left}
        .status-trigger:focus{outline:2px solid rgba(34,197,94,0.35);outline-offset:2px}
        .status-trigger-left{display:flex;flex-direction:column;gap:6px;min-width:0}
        .status-trigger .label{font-size:11px;text-transform:uppercase;letter-spacing:.04em;color:#064e3b;font-weight:800}
        .status-trigger .selected{display:flex;flex-wrap:wrap;gap:6px;align-items:center;min-height:20px}
        .status-trigger .placeholder{font-size:13px;color:rgba(6,78,59,0.75);font-weight:700}
        .status-trigger .chev{font-size:20px;color:#065f46;flex:0 0 auto;transition:transform .12s ease}
        .status-dropdown.open .status-trigger .chev{transform:rotate(180deg)}
        .status-menu{position:absolute;z-index:50;top:calc(100% + 8px);left:0;right:0;background:#fff;border:1px solid rgba(16,185,129,0.35);border-radius:10px;box-shadow:0 18px 40px rgba(15,23,42,0.18);padding:10px;display:none}
        .status-dropdown.open .status-menu{display:block}
        .status-options{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
        .status-option{display:flex;align-items:center;gap:8px;padding:8px 10px;border-radius:8px;border:1px solid rgba(15,23,42,0.08);background:#f8fafc;cursor:pointer;user-select:none}
        .status-option:hover{background:#f1f5f9}
        .status-option input{width:16px;height:16px;accent-color:#16a34a}
        .tag{display:inline-flex;align-items:center;gap:6px;padding:5px 10px;border-radius:6px;font-size:12px;font-weight:800;border:1px solid rgba(16,185,129,0.45);background:rgba(16,185,129,0.12);color:#052e16;white-space:nowrap}
        .tag.cancelado{border-color:rgba(239,68,68,0.5);background:rgba(239,68,68,0.10);color:#7f1d1d}
        .tag.aguardando{border-color:rgba(245,158,11,0.55);background:rgba(245,158,11,0.12);color:#7a4b00}
        .tag.andamento{border-color:rgba(59,130,246,0.55);background:rgba(59,130,246,0.12);color:#1e3a8a}
        .tag.concluido{border-color:rgba(34,197,94,0.55);background:rgba(34,197,94,0.14);color:#065f46}
        .status-pill{font-size:12px;font-weight:900;padding:5px 10px;border-radius:6px;border:1px solid rgba(16,185,129,0.35);background:rgba(16,185,129,0.12);color:#052e16}
        .status-pill.cancelado{border-color:rgba(239,68,68,0.45);background:rgba(239,68,68,0.10);color:#7f1d1d}
        .status-pill.aguardando{border-color:rgba(245,158,11,0.55);background:rgba(245,158,11,0.12);color:#7a4b00}
        .status-pill.andamento{border-color:rgba(59,130,246,0.55);background:rgba(59,130,246,0.12);color:#1e3a8a}
        .status-pill.concluido{border-color:rgba(34,197,94,0.55);background:rgba(34,197,94,0.14);color:#065f46}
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
        <?php
        // show debugging info visibly if available
        if (isset(
            $count
        )) {
            $dbDisplay = isset(
                $dbInfo['db']
            ) ? $dbInfo['db'] : '(desconhecido)';
            echo '<div class="debug-banner" id="debugBanner">DEBUG: banco=' . htmlspecialchars($dbDisplay) . ', ordens retornadas=' . intval($count) . ' <button class="debug-close" onclick="document.getElementById(\'debugBanner\').style.display=\'none\'">×</button></div>';
        }
        ?>
        <div class="header">
            <div class="header-left">
                <h2>Ordens de serviço</h2>
                <p>Bem-Vindo <span id="welcome-name">Usuário</span> à <span>Tratto Mecânica</span></p>
            </div>
            <a href="nova_ordem_servico.php" class="btn-create"><i class='bx bx-plus'></i> Criar O.S.</a>
        </div>

        <div class="orders-filters">
            <form method="get" class="search-row" style="margin:0;flex:1;min-width:260px">
                <?php foreach ($selectedStatuses as $st): ?>
                    <input type="hidden" name="status[]" value="<?php echo htmlspecialchars($st); ?>">
                <?php endforeach; ?>
                <input
                    class="search-input"
                    type="text"
                    name="q"
                    placeholder="Buscar por cliente, veículo (marca/modelo ou placa)"
                    value="<?php echo isset($_GET['q']) ? htmlspecialchars((string)$_GET['q']) : ''; ?>"
                >
                <button type="submit" class="btn-search"><i class='bx bx-search'></i> Buscar</button>
                <?php if (!empty($_GET['q']) || !empty($selectedStatuses)): ?>
                    <a class="btn-clear" href="ordens_servico.php">Limpar</a>
                <?php endif; ?>
            </form>
            <?php
            $tagClass = ['Aberto'=>'','Em execução'=>'andamento','Aguardando peças'=>'aguardando','Concluído'=>'concluido','Cancelado'=>'cancelado'];
            ?>
            <form method="get" class="status-filter-form">
                <input type="hidden" name="q" value="<?php echo htmlspecialchars(isset($_GET['q']) ? (string)$_GET['q'] : ''); ?>">
                <div class="status-dropdown" id="statusDropdown">
                    <button type="button" class="status-trigger" id="statusTrigger" aria-haspopup="listbox" aria-expanded="false">
                        <div class="status-trigger-left">
                            <div class="label">Status</div>
                            <div class="selected" id="statusSelected">
                                <?php if (empty($selectedStatuses)): ?>
                                    <span class="placeholder">Selecione</span>
                                <?php else: ?>
                                    <?php foreach ($selectedStatuses as $st): ?>
                                        <span class="tag <?php echo $tagClass[$st] ?? ''; ?>"><?php echo htmlspecialchars($st); ?></span>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <i class='bx bx-chevron-down chev'></i>
                    </button>
                    <div class="status-menu" role="listbox">
                        <div class="status-options">
                            <?php foreach ($allowedStatuses as $st): ?>
                                <?php $checked = in_array($st, $selectedStatuses, true); ?>
                                <label class="status-option">
                                    <input type="checkbox" name="status[]" value="<?php echo htmlspecialchars($st); ?>" <?php echo $checked ? 'checked' : ''; ?>>
                                    <span class="status-pill <?php echo $tagClass[$st] ?? ''; ?>"><?php echo htmlspecialchars($st); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <div class="orders-list">
            <?php if (empty($orders)): ?>
                <div class="order-card">
                    <p style="text-align: center; color: var(--grey-text);">Nenhuma ordem de serviço encontrada.</p>
                </div>
            <?php
else: ?>
                <?php foreach ($orders as $order): ?>
                    <div class="order-card" data-id="<?php echo $order['id_ordem_servico']; ?>">
                        <?php
        $status_class = '';
        $status_text = $order['status'];

        switch ($order['status']) {
            case 'Concluído':
                $status_class = 'concluido';
                $status_text = 'CONCLUÍDO';
                break;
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
        }
?>
                        <div class="card-header-row">
                            <span class="status-badge <?php echo $status_class; ?>"><?php echo $status_text; ?></span>
                            <div class="total-info">
                                <span>Total</span>
                                <p>R$ <?php echo number_format($order['valor_total'], 2, ',', '.'); ?></p>
                            </div>
                        </div>

                        <h3><?php echo $order['marca'] . ' ' . $order['modelo']; ?></h3>
                        <p class="client-name"><?php echo $order['cliente']; ?></p>

                        <div class="card-footer-bar">
                            <span><?php
                                // just display customer report or fallback text
                                if (!empty($order['relato'])) {
                                    echo $order['relato'];
                                } else {
                                    echo 'Sem descrição';
                                }
                            ?></span>
                            <div class="actions">
                                <a href="imprimir_os.php?id=<?php echo $order['id_ordem_servico']; ?>" target="_blank" class="btn-print-os" title="Imprimir OS"><i class='bx bx-printer'></i></a>
                                <a href="nova_ordem_servico.php?id=<?php echo $order['id_ordem_servico']; ?>" class="btn-edit">Editar</a>
                                <button type="button" class="btn-delete" data-id="<?php echo $order['id_ordem_servico']; ?>" title="Excluir OS"><i class='bx bx-trash'></i></button>
                            </div>
                        </div>
                    </div>
                <?php
    endforeach; ?>
            <?php
endif; ?>
        </div>
    </div>
    
    <?php include 'includes/profile_modal.php'; ?>
    <script src="scripts/sidebar_mobile.js"></script>
    <script type="module" src="scripts/profile_menu.js"></script>
    <script type="module" src="scripts/nome_usuario.js"></script>
    <script>
        // Deletion via AJAX with confirmation and toast
        function showToast(message, success = true) {
            const t = document.createElement('div');
            t.textContent = message;
            t.style.position = 'fixed';
            t.style.right = '14px';
            t.style.bottom = '14px';
            t.style.background = success ? '#10b981' : '#f43f5e';
            t.style.color = '#fff';
            t.style.padding = '10px 14px';
            t.style.borderRadius = '8px';
            t.style.boxShadow = '0 8px 24px rgba(2,6,23,0.12)';
            t.style.zIndex = 99999;
            document.body.appendChild(t);
            setTimeout(()=>{t.style.opacity=0; t.remove();},2500);
        }

        document.addEventListener('click', function(e){
            const btn = e.target.closest('.btn-delete');
            if (!btn) return;
            const id = btn.getAttribute('data-id');
            if (!confirm('Deseja excluir esta ordem?')) return;

            fetch('delete_ordem.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'id=' + encodeURIComponent(id)
            }).then(r=>r.json()).then(js=>{
                if (js.status === 'ok') {
                    // remove card from DOM
                    const card = document.querySelector('.order-card[data-id="'+id+'"]');
                    if (card) card.remove();
                    showToast('Ordem excluída com sucesso.');
                } else {
                    showToast('Erro: ' + (js.message||'Não foi possível excluir'), false);
                }
            }).catch(err=>{
                showToast('Erro de rede', false);
            });
        });

        // Filtro de status (igual painel_adm - submit ao fechar)
        (function(){
            const dd = document.getElementById('statusDropdown');
            const trigger = document.getElementById('statusTrigger');
            const selectedBox = document.getElementById('statusSelected');
            const form = dd ? dd.closest('form') : null;
            if (!dd || !trigger || !selectedBox) return;

            function setOpen(open) {
                dd.classList.toggle('open', open);
                trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
            }

            function signature() {
                const checked = dd.querySelectorAll('input[type="checkbox"][name="status[]"]:checked');
                return Array.from(checked).map(cb => cb.value).sort().join('|');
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
                    selectedBox.innerHTML = '<span class="placeholder">Selecione</span>';
                    return;
                }
                checked.forEach(cb => {
                    const t = document.createElement('span');
                    t.className = 'tag ' + tagClassFromValue(cb.value);
                    t.textContent = cb.value;
                    selectedBox.appendChild(t);
                });
            }

            let sigAtOpen = signature();

            trigger.addEventListener('click', () => {
                sigAtOpen = signature();
                setOpen(!dd.classList.contains('open'));
            });

            document.addEventListener('click', e => {
                if (!dd.contains(e.target)) {
                    if (!dd.classList.contains('open')) return;
                    setOpen(false);
                    if (signature() !== sigAtOpen && form) form.submit();
                }
            });

            dd.addEventListener('change', e => {
                if (e.target && e.target.matches('input[type="checkbox"][name="status[]"]')) renderSelected();
            });

            renderSelected();
        })();
    </script>
</body>
</html>
