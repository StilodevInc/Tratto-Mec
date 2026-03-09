<?php
/**
 * Exporta histórico de serviços em CSV
 * Colunas: PLACA | CLIENTE | SERVIÇO | STATUS | MECÂNICO
 * Respeita filtros: data_inicio, data_fim, status[], mecanico
 */
require_once 'db.php';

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

function getServicesForOrder($conn, $orderId) {
    if (!tableExists($conn, 'ordem_servico_servicos')) {
        return 'N/A';
    }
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

$startDateSql = null;
$endDateSql = null;
$selectedHistoryStatuses = [];
$selectedMecanicoId = '';
$allowedHistoryStatuses = ['Aberto', 'Em execução', 'Aguardando peças', 'Concluído', 'Cancelado'];

if (isset($_GET['data_inicio'])) {
    $dt = DateTime::createFromFormat('Y-m-d', $_GET['data_inicio']);
    if ($dt) $startDateSql = $dt->format('Y-m-d');
}
if (isset($_GET['data_fim'])) {
    $dt = DateTime::createFromFormat('Y-m-d', $_GET['data_fim']);
    if ($dt) $endDateSql = $dt->format('Y-m-d');
}
if (isset($_GET['status'])) {
    $raw = is_array($_GET['status']) ? $_GET['status'] : [$_GET['status']];
    foreach ($raw as $st) {
        $st = trim((string)$st);
        if ($st !== '' && in_array($st, $allowedHistoryStatuses, true)) {
            $selectedHistoryStatuses[] = $st;
        }
    }
    $selectedHistoryStatuses = array_values(array_unique($selectedHistoryStatuses));
}
if (isset($_GET['mecanico']) && ctype_digit((string)$_GET['mecanico'])) {
    $selectedMecanicoId = trim($_GET['mecanico']);
}

function buildDateWhere($conn, $startSql, $endSql, $column = 'data_emissao') {
    $conds = [];
    if ($startSql) $conds[] = "DATE($column) >= '" . $conn->real_escape_string($startSql) . "'";
    if ($endSql) $conds[] = "DATE($column) <= '" . $conn->real_escape_string($endSql) . "'";
    return $conds ? ' AND ' . implode(' AND ', $conds) : '';
}

$faturamento = 0;
$aguardando_pecas = 0;
$servicos_aberto = 0;

if (!$conn->connect_error) {
    $dateWhere = buildDateWhere($conn, $startDateSql, $endDateSql);
    $res = $conn->query("SELECT SUM(valor_total) as total FROM ordem_servico WHERE status = 'Concluído'" . $dateWhere);
    if ($res && $row = $res->fetch_assoc()) $faturamento = $row['total'] ?? 0;
    $res = $conn->query("SELECT COUNT(*) as total FROM ordem_servico WHERE status = 'Aguardando peças'" . $dateWhere);
    if ($res && $row = $res->fetch_assoc()) $aguardando_pecas = $row['total'] ?? 0;
    $res = $conn->query("SELECT COUNT(*) as total FROM ordem_servico WHERE status IN ('Aberto', 'Em andamento')" . $dateWhere);
    if ($res && $row = $res->fetch_assoc()) $servicos_aberto = $row['total'] ?? 0;
}

$history = [];
if (!$conn->connect_error) {
    $hasMecanicoTable = tableExists($conn, 'mecanico');
    $hasIdMecanico = columnExists($conn, 'ordem_servico', 'id_mecanico');
    $fallbackMecanicoExpr = "CASE os.id_mecanico WHEN 1 THEN 'Jadir Buratto' WHEN 2 THEN 'José Carlos' ELSE '—' END";

    $sql = "SELECT 
                os.id_ordem_servico,
                os.data_emissao,
                v.placa, 
                COALESCE(c.nome, u.nome, 'Cliente App') as cliente, 
                os.status, 
                " . ($hasMecanicoTable
                    ? "COALESCE(m.nome, $fallbackMecanicoExpr)"
                    : ($hasIdMecanico ? $fallbackMecanicoExpr : "'—'")) . " as mecanico_nome
            FROM ordem_servico os
            LEFT JOIN Veiculo v ON os.id_veiculo = v.id_veiculo
            LEFT JOIN Cliente c ON v.id_cliente = c.id_cliente
            LEFT JOIN usuarios u ON v.firebase_uid = u.firebase_uid
            " . ($hasMecanicoTable ? "LEFT JOIN mecanico m ON os.id_mecanico = m.id_mecanico" : "");

    $where = [];
    if ($startDateSql) $where[] = "DATE(os.data_emissao) >= '" . $conn->real_escape_string($startDateSql) . "'";
    if ($endDateSql) $where[] = "DATE(os.data_emissao) <= '" . $conn->real_escape_string($endDateSql) . "'";
    if (!empty($selectedHistoryStatuses)) {
        $in = array_map(fn($s) => "'" . $conn->real_escape_string($s) . "'", $selectedHistoryStatuses);
        $where[] = "os.status IN (" . implode(',', $in) . ")";
    }
    if ($selectedMecanicoId !== '' && $hasIdMecanico) {
        $where[] = "os.id_mecanico = " . intval($selectedMecanicoId);
    }
    if (!empty($where)) $sql .= " WHERE " . implode(" AND ", $where);
    $sql .= " ORDER BY os.data_emissao DESC, os.id_ordem_servico DESC";

    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $row['servicos'] = getServicesForOrder($conn, $row['id_ordem_servico']);
            $history[] = $row;
        }
    }
}

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="historico_servicos_' . date('Y-m-d_H-i') . '.csv"');
header('Pragma: no-cache');
header('Expires: 0');

$out = fopen('php://output', 'w');
fprintf($out, "\xEF\xBB\xBF"); // BOM UTF-8

// Cabeçalho
fputcsv($out, [
    'FATURAMENTO',
    'AGUARDANDO_PEÇAS',
    'SERVICOS_ABERTO',
    'PLACA',
    'CLIENTE',
    'SERVIÇO',
    'STATUS',
    'MECÂNICO',
    'DATA_EMISSAO'
], ';');

foreach ($history as $item) {
    fputcsv($out, [
        'R$ ' . number_format($faturamento, 2, ',', '.'),
        $aguardando_pecas,
        $servicos_aberto,
        $item['placa'] ?? '',
        $item['cliente'] ?? '',
        $item['servicos'] ?? 'N/A',
        $item['status'] ?? '',
        $item['mecanico_nome'] ?? '—',
        $item['data_emissao'] ?? ''
    ], ';');
}

fclose($out);
exit;
