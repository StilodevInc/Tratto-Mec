<?php
/**
 * Converte agendamento em Ordem de Serviço (Etapa 9)
 * Cria nova OS com dados do agendamento e atualiza status para convertido_os
 */
require_once 'db.php';
require_once 'init_agendamentos.php';

header('Content-Type: application/json; charset=utf-8');

$id = isset($_POST['id']) ? intval($_POST['id']) : (isset($_GET['id']) ? intval($_GET['id']) : 0);

if ($id <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'ID inválido']);
    exit;
}

if ($conn->connect_error) {
    echo json_encode(['status' => 'error', 'message' => 'Erro de conexão']);
    exit;
}

ensureAgendamentosTable($conn);

function tableExists($conn, $t) {
    $r = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($t) . "'");
    return $r && $r->num_rows > 0;
}

$stmt = $conn->prepare("SELECT * FROM agendamentos WHERE id = ? AND status NOT IN ('cancelado', 'convertido_os')");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
$ag = $res ? $res->fetch_assoc() : null;

if (!$ag) {
    echo json_encode(['status' => 'error', 'message' => 'Agendamento não encontrado ou já convertido/cancelado']);
    exit;
}

$id_veiculo = (int)($ag['veiculo_id'] ?? 0);
$id_mecanico = (int)($ag['mecanico_id'] ?? 0);
$id_servico = (int)($ag['servico_id'] ?? 0);

if ($id_veiculo <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Agendamento sem veículo vinculado']);
    exit;
}

// Obter valor do serviço
$valor_total = 0;
if (tableExists($conn, 'Servico') && $id_servico > 0) {
    $rs = $conn->query("SELECT valor FROM Servico WHERE id_servico = $id_servico");
    if ($rs && $row = $rs->fetch_assoc()) {
        $valor_total = floatval($row['valor']);
    }
}

$data_emissao = date('Y-m-d');
$status = 'Aberto';
$relato = 'Convertido do agendamento #' . $id . '. ' . ($ag['observacoes'] ?? '');

// Inserir ordem_servico
$cols = [];
$colRes = $conn->query("SHOW COLUMNS FROM ordem_servico");
while ($colRes && $r = $colRes->fetch_assoc()) $cols[] = $r['Field'];
$hasIdMecanico = in_array('id_mecanico', $cols);
$hasValorMaoDeObra = in_array('valor_mao_de_obra', $cols);
$data_conclusao = null;

if ($hasIdMecanico && $hasValorMaoDeObra) {
    $stmt2 = $conn->prepare("INSERT INTO ordem_servico (data_emissao, status, valor_total, id_veiculo, relato, valor_mao_de_obra, data_conclusao, id_mecanico) VALUES (?,?,?,?,?,?,?,?)");
    $stmt2->bind_param("ssdissii", $data_emissao, $status, $valor_total, $id_veiculo, $relato, $valor_total, $data_conclusao, $id_mecanico);
} elseif ($hasIdMecanico) {
    $stmt2 = $conn->prepare("INSERT INTO ordem_servico (data_emissao, status, valor_total, id_veiculo, relato, id_mecanico) VALUES (?,?,?,?,?,?)");
    $stmt2->bind_param("ssdiss", $data_emissao, $status, $valor_total, $id_veiculo, $relato, $id_mecanico);
} else {
    $stmt2 = $conn->prepare("INSERT INTO ordem_servico (data_emissao, status, valor_total, id_veiculo, relato) VALUES (?,?,?,?,?)");
    $stmt2->bind_param("ssdis", $data_emissao, $status, $valor_total, $id_veiculo, $relato);
}

if (!$stmt2 || !$stmt2->execute()) {
    echo json_encode(['status' => 'error', 'message' => 'Erro ao criar ordem de serviço: ' . ($stmt2 ? $stmt2->error : $conn->error)]);
    exit;
}

$id_ordem = $conn->insert_id;

// Vincular serviço na ordem_servico_servicos
if (tableExists($conn, 'ordem_servico_servicos') && $id_servico > 0) {
    $stmt3 = $conn->prepare("INSERT INTO ordem_servico_servicos (id_ordem_servico, id_servico, quantidade) VALUES (?,?,1)");
    if ($stmt3) {
        $stmt3->bind_param("ii", $id_ordem, $id_servico);
        $stmt3->execute();
    }
}

// Atualizar agendamento
$conn->query("UPDATE agendamentos SET status = 'convertido_os', id_ordem_servico = $id_ordem WHERE id = $id");

echo json_encode(['status' => 'ok', 'id_ordem' => $id_ordem, 'redirect' => 'nova_ordem_servico.php?id=' . $id_ordem]);
