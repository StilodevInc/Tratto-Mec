<?php
require_once 'db.php';

// helper functions used elsewhere as well
function tableExists($conn, $tableName) {
    $esc = $conn->real_escape_string(strtolower($tableName));
    $res = $conn->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = '$esc' LIMIT 1");
    return $res && $res->num_rows > 0;
}
function getActualTableName($conn, $wantedName) {
    $esc = $conn->real_escape_string(strtolower($wantedName));
    $res = $conn->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = '$esc' LIMIT 1");
    if ($res && $row = $res->fetch_assoc()) return $row['TABLE_NAME'];
    return $wantedName;
}
function columnExists($conn, $tableName, $columnName) {
    $result = $conn->query("SHOW COLUMNS FROM `" . $conn->real_escape_string($tableName) . "` LIKE '" . $conn->real_escape_string($columnName) . "'");
    return $result && $result->num_rows > 0;
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($id <= 0) {
    die("ID da Ordem de Serviço inválido.");
}

// Fetch Main OS info
$sql_os = "SELECT os.*, v.placa, v.marca, v.modelo, v.ano, v.cor, 
           COALESCE(c.nome, u.nome, 'Cliente App') as cliente_nome
           FROM ordem_servico os
           JOIN Veiculo v ON os.id_veiculo = v.id_veiculo
           LEFT JOIN Cliente c ON v.id_cliente = c.id_cliente
           LEFT JOIN usuarios u ON v.firebase_uid = u.firebase_uid
           WHERE os.id_ordem_servico = $id";

$res_os = $conn->query($sql_os);
if (!$res_os || $res_os->num_rows == 0) {
    die("Ordem de Serviço não encontrada.");
}
$os = $res_os->fetch_assoc();

// Fetch Services (only if the relationship table exists)
$servicos = [];
if (tableExists($conn, 'ordem_servico_servicos')) {
    $sql_servicos = "SELECT s.descricao, s.valor, oss.quantidade 
                 FROM ordem_servico_servicos oss
                 JOIN Servico s ON oss.id_servico = s.id_servico
                 WHERE oss.id_ordem_servico = $id";
    $res_servicos = $conn->query($sql_servicos);
    if ($res_servicos) {
        while ($row = $res_servicos->fetch_assoc()) {
            $servicos[] = $row;
        }
    }
}

// Garantir tabela ordem_servico_pecas existe (mesma estrutura de nova_ordem_servico)
if (!$conn->connect_error && !tableExists($conn, 'ordem_servico_pecas')) {
    $conn->query("CREATE TABLE IF NOT EXISTS `ordem_servico_pecas` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `id_ordem_servico` int(11) NOT NULL,
        `id_peca` int(11) NOT NULL,
        `quantidade` int(11) NOT NULL DEFAULT 1,
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

// Fetch Parts - dados da tabela Peca (cadastros Peças & Serviços), mesma lógica dos serviços
$tblOsp = getActualTableName($conn, 'ordem_servico_pecas');
$tblPeca = getActualTableName($conn, 'Peca');
$pecas = [];
if (tableExists($conn, 'ordem_servico_pecas')) {
    $hasIdPeca = columnExists($conn, $tblOsp, 'id_peca');
    $hasLegacy = columnExists($conn, $tblOsp, 'nome_peca');

    // 1) Estrutura nova (id_peca): JOIN com Peca - mesma lógica dos serviços
    if ($hasIdPeca && tableExists($conn, 'Peca')) {
        $hasDescricaoPeca = columnExists($conn, $tblPeca, 'descricao');
        $descricaoExpr = $hasDescricaoPeca ? "COALESCE(NULLIF(TRIM(p.descricao), ''), p.nome)" : "p.nome";
        $precoCol = columnExists($conn, $tblPeca, 'preco') ? 'p.preco' : '0';
        $sql_pecas = "SELECT $descricaoExpr AS descricao, $precoCol AS preco, osp.quantidade 
                      FROM `$tblOsp` osp
                      INNER JOIN `$tblPeca` p ON osp.id_peca = p.id_peca
                      WHERE osp.id_ordem_servico = $id";
        $res_pecas = $conn->query($sql_pecas);
        if ($res_pecas) {
            while ($row = $res_pecas->fetch_assoc()) {
                $pecas[] = $row;
            }
        }
    }

    // 2) Fallback: buscar direto de ordem_servico_pecas e complementar com Peca (evita falha de JOIN)
    if (empty($pecas) && $hasIdPeca && tableExists($conn, 'Peca')) {
        $res_osp = $conn->query("SELECT id_peca, quantidade FROM `$tblOsp` WHERE id_ordem_servico = $id");
        if ($res_osp) {
            $hasDescCol = columnExists($conn, $tblPeca, 'descricao');
            $selPeca = $hasDescCol ? "SELECT nome, COALESCE(NULLIF(TRIM(descricao), ''), nome) AS descricao, preco" : "SELECT nome, nome AS descricao, preco";
            while ($row_osp = $res_osp->fetch_assoc()) {
                $id_peca = (int)$row_osp['id_peca'];
                if ($id_peca <= 0) continue;
                $res_p = $conn->query("$selPeca FROM `$tblPeca` WHERE id_peca = $id_peca LIMIT 1");
                if ($res_p && $p = $res_p->fetch_assoc()) {
                    $pecas[] = [
                        'descricao' => $p['descricao'] ?? $p['nome'] ?? '',
                        'preco' => (float)($p['preco'] ?? 0),
                        'quantidade' => (int)($row_osp['quantidade'] ?? 1),
                    ];
                }
            }
        }
    }

    // 3) Estrutura legada (nome_peca, valor_unitario)
    if (empty($pecas) && $hasLegacy) {
        $sql_legacy = "SELECT nome_peca AS descricao, valor_unitario AS preco, quantidade 
                       FROM `$tblOsp` WHERE id_ordem_servico = $id";
        $res_legacy = $conn->query($sql_legacy);
        if ($res_legacy) {
            while ($row = $res_legacy->fetch_assoc()) {
                $pecas[] = $row;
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
    <title>OS #<?php echo $os['id_ordem_servico']; ?> - Tratto Mecânica</title>
    <link rel="stylesheet" href="styles/imprimir_os.css">
    <link rel="stylesheet" href="styles/responsivo.css">
</head>
<body>
    <div class="no-print-toolbar">
        <button onclick="window.print()" class="btn btn-primary">
            Imprimir Ordem de Serviço
        </button>
        <button onclick="window.close()" class="btn btn-secondary">
            Fechar Janela
        </button>
    </div>

    <div class="container">
        <div class="header" style="margin-top: 40px;">
            <div class="header-logo">
                <h1>Tratto Mecânica</h1>
                <p>Centro Automotivo Especializado</p>
            </div>
            <div class="os-info">
                <p class="os-number">O.S. Nº <?php echo str_pad($os['id_ordem_servico'], 5, '0', STR_PAD_LEFT); ?></p>
                <p>Data: <strong><?php echo date('d/m/Y', strtotime($os['data_emissao'])); ?></strong></p>
                <p>Status: <strong><?php echo strtoupper($os['status']); ?></strong></p>
            </div>
        </div>

        <div class="info-grid">
            <div class="info-group">
                <div class="section-title">Cliente</div>
                <p><strong>Nome:</strong> <?php echo $os['cliente_nome']; ?></p>
            </div>
            <div class="info-group">
                <div class="section-title">Veículo</div>
                <p><strong>Marca/Modelo:</strong> <?php echo $os['marca'] . ' ' . $os['modelo']; ?></p>
                <p><strong>Placa:</strong> <?php echo $os['placa']; ?> | <strong>Ano:</strong> <?php echo $os['ano']; ?></p>
                <p><strong>Cor:</strong> <?php echo $os['cor']; ?></p>
            </div>
        </div>

        <div class="section-title">Relato do Problema / Observações</div>
        <div class="relato-box">
            <?php echo nl2br(htmlspecialchars($os['relato'])); ?>
        </div>

        <div class="section-title">Serviços e Mão de Obra</div>
        <table class="table">
            <thead>
                <tr>
                    <th>Descrição do Serviço</th>
                    <th class="text-right" style="width: 80px;">Qtd</th>
                    <th class="text-right" style="width: 120px;">Unitário</th>
                    <th class="text-right" style="width: 120px;">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php
$total_servicos = 0;
if (!empty($servicos)):
    foreach ($servicos as $s):
        $subtotal = $s['valor'] * $s['quantidade'];
        $total_servicos += $subtotal;
?>
                <tr>
                    <td><?php echo htmlspecialchars($s['descricao']); ?></td>
                    <td class="text-right"><?php echo $s['quantidade']; ?></td>
                    <td class="text-right">R$ <?php echo number_format($s['valor'], 2, ',', '.'); ?></td>
                    <td class="text-right">R$ <?php echo number_format($subtotal, 2, ',', '.'); ?></td>
                </tr>
                <?php
    endforeach;
else: ?>
                <tr>
                    <td colspan="4" style="text-align: center; color: #999;">Nenhum serviço registrado.</td>
                </tr>
                <?php
endif; ?>
            </tbody>
        </table>

        <div class="section-title">Peças e Componentes</div>
        <table class="table">
            <thead>
                <tr>
                    <th>Descrição da Peça</th>
                    <th class="text-right" style="width: 80px;">Qtd</th>
                    <th class="text-right" style="width: 120px;">Unitário</th>
                    <th class="text-right" style="width: 120px;">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php
$total_pecas = 0;
if (!empty($pecas)):
    foreach ($pecas as $p):
        $qtd = (int)($p['quantidade'] ?? 1);
        $unit = (float)($p['preco'] ?? 0);
        $subtotal = $unit * $qtd;
        $total_pecas += $subtotal;
?>
                <tr>
                    <td><?php echo htmlspecialchars($p['descricao'] ?? $p['nome'] ?? ''); ?></td>
                    <td class="text-right"><?php echo $qtd; ?></td>
                    <td class="text-right">R$ <?php echo number_format($unit, 2, ',', '.'); ?></td>
                    <td class="text-right">R$ <?php echo number_format($subtotal, 2, ',', '.'); ?></td>
                </tr>
                <?php
    endforeach;
else: ?>
                <tr>
                    <td colspan="4" style="text-align: center; color: #999;">Nenhuma peça registrada.</td>
                </tr>
                <?php
endif; ?>
            </tbody>
        </table>

        <div class="totals">
            <div class="total-row">
                <span>Subtotal Serviços:</span>
                <span>R$ <?php echo number_format($total_servicos, 2, ',', '.'); ?></span>
            </div>
            <div class="total-row">
                <span>Subtotal Peças:</span>
                <span>R$ <?php echo number_format($total_pecas, 2, ',', '.'); ?></span>
            </div>
            <div class="total-row total-final">
                <span>TOTAL GERAL:</span>
                <span>R$ <?php echo number_format($os['valor_total'], 2, ',', '.'); ?></span>
            </div>
        </div>

        <div class="footer">
            <p><strong>Tratto Mecânica - A solução para o seu veículo</strong></p>
            <p>Este documento é uma representação da Ordem de Serviço registrada no sistema.</p>
            <p>Gerado em <?php echo date('d/m/Y H:i'); ?></p>
        </div>
    </div>
</body>
</html>
