<?php
/**
 * API para verificar conflito de horário do mecânico (Etapa 8)
 * Retorna JSON: { conflito: true/false, mensagem: "..." }
 */
require_once 'db.php';
require_once 'init_agendamentos.php';

header('Content-Type: application/json; charset=utf-8');

ensureAgendamentosTable($conn);

$mecanico_id = isset($_GET['mecanico_id']) ? intval($_GET['mecanico_id']) : 0;
$data = isset($_GET['data']) ? trim($_GET['data']) : '';
$horario = isset($_GET['horario']) ? trim($_GET['horario']) : '';
$excluir_id = isset($_GET['excluir_id']) ? intval($_GET['excluir_id']) : 0;

if ($mecanico_id <= 0 || empty($data) || empty($horario)) {
    echo json_encode(['conflito' => false, 'mensagem' => '']);
    exit;
}

$dt = DateTime::createFromFormat('Y-m-d', $data);
$ht = DateTime::createFromFormat('H:i', $horario);
if (!$dt || !$ht) {
    echo json_encode(['conflito' => false, 'mensagem' => '']);
    exit;
}

$stmt = $conn->prepare("SELECT id FROM agendamentos 
    WHERE mecanico_id = ? AND data_agendamento = ? AND horario_agendamento = ? 
    AND status NOT IN ('cancelado', 'convertido_os') AND id != ?");
$stmt->bind_param("issi", $mecanico_id, $data, $horario, $excluir_id);
$stmt->execute();
$res = $stmt->get_result();

$conflito = $res && $res->num_rows > 0;
echo json_encode([
    'conflito' => $conflito,
    'mensagem' => $conflito ? 'Este mecânico já possui um agendamento neste horário.' : ''
]);
