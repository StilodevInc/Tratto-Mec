<?php
/**
 * Cancela um agendamento (altera status para cancelado)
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

$stmt = $conn->prepare("UPDATE agendamentos SET status = 'cancelado' WHERE id = ?");
if ($stmt) {
    $stmt->bind_param("i", $id);
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        echo json_encode(['status' => 'ok']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Agendamento não encontrado ou já cancelado']);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => $conn->error]);
}
