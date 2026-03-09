<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['usuario_role']) || $_SESSION['usuario_role'] !== 'cliente') {
    header("Location: ../index.php?error=acesso_negado");
    exit;
}

$id_usuario = $_SESSION['usuario_uid'] ?? '';
$nome_usuario = $_SESSION['usuario_email'] ?? 'Cliente';
$id_veiculo_filtro = isset($_GET['id_veiculo']) ? (int)$_GET['id_veiculo'] : 0;

// Buscar ordens dos veículos do cliente
$ordens = [];
if ($conn && !$conn->connect_error && !empty($id_usuario)) {
    $uid = $conn->real_escape_string($id_usuario);
    $where = "v.firebase_uid = '$uid'";
    if ($id_veiculo_filtro > 0) {
        $where .= " AND os.id_veiculo = " . $id_veiculo_filtro;
    }
    $sql = "SELECT os.id_ordem_servico, os.id_veiculo, os.status, os.data_emissao, os.relato, os.valor_total,
                   v.placa, v.marca, v.modelo
            FROM ordem_servico os
            JOIN Veiculo v ON os.id_veiculo = v.id_veiculo
            WHERE $where
            ORDER BY os.id_ordem_servico DESC";
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $ordens[] = $row;
        }
    }
}

$statusLabels = [
    'Aberto' => ['label' => 'ABERTO', 'class' => 'aberto'],
    'Em execução' => ['label' => 'EM EXECUÇÃO', 'class' => 'em-andamento'],
    'Em andamento' => ['label' => 'EM ANDAMENTO', 'class' => 'em-andamento'],
    'Aguardando peças' => ['label' => 'AGUARDANDO PEÇAS', 'class' => 'aguardando'],
    'Concluído' => ['label' => 'CONCLUÍDO', 'class' => 'concluido'],
    'Cancelado' => ['label' => 'CANCELADO', 'class' => 'cancelado'],
];
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="../IMG/favicon.svg" type="image/svg+xml">
    <title>Minhas Ordens - Tratto Mecânica</title>
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="styles/painel_adm.css">
    <link rel="stylesheet" href="styles/painel_cliente.css">
    <link rel="stylesheet" href="styles/responsivo.css">
    <link rel="stylesheet" href="styles/profile_menu.css">
    <style>
        .status-badge { display:inline-block; padding:6px 12px; border-radius:8px; font-weight:700; font-size:12px; transition:all 0.3s ease }
        .status-badge.aberto { background:#eef2ff; color:#3730a3 }
        .status-badge.em-andamento { background:#fff4e6; color:#92400e }
        .status-badge.aguardando { background:#fff8e1; color:#7a4b00 }
        .status-badge.concluido { background:#e6ffef; color:#065f46 }
        .status-badge.cancelado { background:#ffeaea; color:#7f1d1d }
        .status-badge.atualizando { opacity:0.7; animation:pulse 1s infinite }
        @keyframes pulse { 50% { opacity:1 } }
        .contador-ao-vivo { display:flex; flex-wrap:wrap; gap:12px; margin-bottom:24px; padding:16px; background:rgba(16,185,129,0.08); border-radius:12px; border:1px solid rgba(16,185,129,0.25) }
        .contador-item { display:flex; align-items:center; gap:8px; padding:8px 14px; background:#fff; border-radius:10px; box-shadow:0 2px 8px rgba(0,0,0,0.06) }
        .contador-item .num { font-weight:800; font-size:18px; color:#059669 }
        .contador-item .txt { font-size:13px; color:#475569 }
        .contador-item .live-dot { width:8px; height:8px; border-radius:50%; background:#22c55e; animation:blink 2s infinite }
        @keyframes blink { 50% { opacity:0.5 } }
        .order-card { background:#fff; border-radius:12px; padding:20px; margin-bottom:16px; box-shadow:0 4px 12px rgba(0,0,0,0.06); border:1px solid #e2e8f0 }
        .order-card h3 { margin:0 0 8px; font-size:16px }
        .order-card .meta { color:#64748b; font-size:13px; margin-bottom:8px }
        .order-card .relato { font-size:14px; color:#334155; margin:12px 0 }
        .order-card .footer { display:flex; justify-content:space-between; align-items:center; margin-top:16px; padding-top:12px; border-top:1px solid #e2e8f0 }
        .order-card .valor { font-weight:700; color:#059669 }
        .last-update { font-size:12px; color:#94a3b8; margin-top:8px }
    </style>
</head>
<body class="hidden">
    <aside class="sidebar">
        <div class="profile-section profile-dropdown-wrap">
            <div class="profile-trigger">
                <div class="profile-img-container">
                    <span id="user-avatar-initials" class="avatar-initials">?</span>
                </div>
                <div class="profile-info">
                    <h4 id="user-name-display">Cliente</h4>
                    <p>Cliente</p>
                </div>
            </div>
            <div class="profile-menu">
                <button type="button" class="profile-menu-item" data-action="perfil"><i class='bx bx-user'></i> Perfil</button>
                <button type="button" class="profile-menu-item" data-action="logout"><i class='bx bx-log-out'></i> Sair</button>
                <div class="profile-menu-version">v1.0</div>
            </div>
        </div>
        <ul class="menu">
            <li><a href="painel_cliente.php"><i class='bx bxs-car'></i> Meus Veículos</a></li>
            <li><a href="minhas_ordens.php" class="active"><i class='bx bx-list-ul'></i> Minhas Ordens</a></li>
        </ul>
    </aside>

    <div class="main-content">
        <header class="header">
            <div class="header-left">
                <h2>Minhas Ordens de Serviço</h2>
                <p>Acompanhe em tempo real o status do seu veículo</p>
            </div>
            <a href="painel_cliente.php" style="text-decoration:none;color:#059669;font-weight:700;"><i class='bx bx-arrow-back'></i> Voltar</a>
        </header>

        <div class="contador-ao-vivo" id="contadorAoVivo">
            <span class="live-dot"></span>
            <span style="font-weight:700;color:#065f46;">Status ao vivo</span>
            <div class="contador-item"><span class="num" id="cntAberto">0</span><span class="txt">Aberto</span></div>
            <div class="contador-item"><span class="num" id="cntExecucao">0</span><span class="txt">Em execução</span></div>
            <div class="contador-item"><span class="num" id="cntAguardando">0</span><span class="txt">Aguardando peças</span></div>
            <div class="contador-item"><span class="num" id="cntConcluido">0</span><span class="txt">Concluído</span></div>
            <div class="contador-item"><span class="num" id="cntCancelado">0</span><span class="txt">Cancelado</span></div>
        </div>
        <p class="last-update" id="lastUpdate">Atualizando a cada 10 segundos...</p>

        <section class="history-section" id="ordensContainer">
            <?php if (empty($ordens)): ?>
                <p style="text-align:center;color:#64748b;padding:40px;">Você ainda não possui ordens de serviço.</p>
            <?php else: ?>
                <?php foreach ($ordens as $o): ?>
                    <?php
                    $st = $o['status'];
                    $info = $statusLabels[$st] ?? ['label' => strtoupper($st), 'class' => 'aberto'];
                    ?>
                    <div class="order-card" data-id="<?php echo (int)$o['id_ordem_servico']; ?>">
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:12px;">
                            <span class="status-badge <?php echo $info['class']; ?>" data-status="<?php echo htmlspecialchars($st); ?>"><?php echo $info['label']; ?></span>
                            <span style="font-size:13px;color:#64748b;">O.S. #<?php echo str_pad($o['id_ordem_servico'], 5, '0', STR_PAD_LEFT); ?></span>
                        </div>
                        <h3><?php echo htmlspecialchars($o['marca'] . ' ' . $o['modelo']); ?> — <?php echo htmlspecialchars($o['placa']); ?></h3>
                        <p class="meta">Data: <?php echo date('d/m/Y', strtotime($o['data_emissao'])); ?> • Total: R$ <?php echo number_format($o['valor_total'], 2, ',', '.'); ?></p>
                        <?php if (!empty($o['relato'])): ?>
                            <p class="relato"><?php echo nl2br(htmlspecialchars($o['relato'])); ?></p>
                        <?php endif; ?>
                        <div class="footer">
                            <a href="imprimir_os.php?id=<?php echo (int)$o['id_ordem_servico']; ?>" target="_blank" style="color:#2563eb;font-size:13px;text-decoration:none;"><i class='bx bx-printer'></i> Imprimir</a>
                            <span class="valor">R$ <?php echo number_format($o['valor_total'], 2, ',', '.'); ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </div>

    <?php include 'includes/profile_modal.php'; ?>
    <script src="scripts/sidebar_mobile.js"></script>
    <script type="module" src="scripts/profile_menu.js"></script>
    <script type="module" src="scripts/nome_usuario.js"></script>
    <script>
        (function() {
            const map = { 'Aberto':'cntAberto', 'Em execução':'cntExecucao', 'Aguardando peças':'cntAguardando', 'Concluído':'cntConcluido', 'Cancelado':'cntCancelado' };
            const statusClass = { 'Aberto':'aberto', 'Em execução':'em-andamento', 'Em andamento':'em-andamento', 'Aguardando peças':'aguardando', 'Concluído':'concluido', 'Cancelado':'cancelado' };
            const statusLabel = { 'Aberto':'ABERTO', 'Em execução':'EM EXECUÇÃO', 'Em andamento':'EM ANDAMENTO', 'Aguardando peças':'AGUARDANDO PEÇAS', 'Concluído':'CONCLUÍDO', 'Cancelado':'CANCELADO' };

            function atualizarContador(c) {
                document.getElementById('cntAberto').textContent = c.Aberto || 0;
                document.getElementById('cntExecucao').textContent = c['Em execução'] || 0;
                document.getElementById('cntAguardando').textContent = c['Aguardando peças'] || 0;
                document.getElementById('cntConcluido').textContent = c.Concluído || 0;
                document.getElementById('cntCancelado').textContent = c.Cancelado || 0;
            }

            function atualizarCards(orders) {
                const container = document.getElementById('ordensContainer');
                if (!orders.length) {
                    container.innerHTML = '<p style="text-align:center;color:#64748b;padding:40px;">Você ainda não possui ordens de serviço.</p>';
                    return;
                }
                let html = '';
                orders.forEach(o => {
                    const st = o.status;
                    const cls = statusClass[st] || 'aberto';
                    const lbl = statusLabel[st] || st.toUpperCase();
                    const relato = (o.relato || '').replace(/\n/g, '<br>').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                    html += '<div class="order-card" data-id="'+o.id_ordem_servico+'">'+
                        '<div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:12px;">'+
                        '<span class="status-badge '+cls+'" data-status="'+st+'">'+lbl+'</span>'+
                        '<span style="font-size:13px;color:#64748b;">O.S. #'+String(o.id_ordem_servico).padStart(5,'0')+'</span></div>'+
                        '<h3>'+(o.marca+' '+o.modelo)+' — '+o.placa+'</h3>'+
                        '<p class="meta">Data: '+formatDate(o.data_emissao)+' • Total: R$ '+formatMoney(o.valor_total)+'</p>'+
                        (relato ? '<p class="relato">'+relato+'</p>' : '')+
                        '<div class="footer">'+
                        '<a href="imprimir_os.php?id='+o.id_ordem_servico+'" target="_blank" style="color:#2563eb;font-size:13px;text-decoration:none;"><i class=\'bx bx-printer\'></i> Imprimir</a>'+
                        '<span class="valor">R$ '+formatMoney(o.valor_total)+'</span></div></div>';
                });
                container.innerHTML = html;
            }

            function formatDate(s) {
                if (!s) return '—';
                const d = new Date(s);
                return d.toLocaleDateString('pt-BR');
            }
            function formatMoney(n) { return parseFloat(n).toFixed(2).replace('.',',').replace(/\B(?=(\d{3})+(?!\d))/g,'.'); }

            const idVeiculo = new URLSearchParams(window.location.search).get('id_veiculo') || '';
            const apiUrl = idVeiculo ? 'api_status_ordem.php?id_veiculo='+idVeiculo : 'api_status_ordem.php';

            function fetchStatus() {
                fetch(apiUrl)
                    .then(r => r.json())
                    .then(data => {
                        if (data.ok) {
                            atualizarContador(data.contagem);
                            atualizarCards(data.orders);
                            document.getElementById('lastUpdate').textContent = 'Última atualização: ' + new Date().toLocaleTimeString('pt-BR');
                        }
                    })
                    .catch(() => {});
            }

            fetchStatus();
            setInterval(fetchStatus, 10000);
        })();
    </script>
</body>
</html>
