<?php
session_start();
header('Content-Type: application/json');

$input = file_get_contents('php://input');
$data = json_decode($input, true);

$uid = $data['uid'] ?? '';
$telefone = isset($data['telefone']) ? trim((string) $data['telefone']) : '';

if (empty($uid)) {
    echo json_encode(['status' => 'error', 'message' => 'UID não fornecido']);
    exit;
}

require_once 'db.php';

if ($conn->connect_error) {
    echo json_encode(['status' => 'error', 'message' => 'Erro de conexão']);
    exit;
}

// Garantir coluna telefone
$chk = $conn->query("SHOW COLUMNS FROM usuarios LIKE 'telefone'");
if (!$chk || $chk->num_rows === 0) {
    $conn->query("ALTER TABLE usuarios ADD COLUMN telefone VARCHAR(20) DEFAULT NULL");
}

$stmt = $conn->prepare("UPDATE usuarios SET telefone = ? WHERE firebase_uid = ?");
$stmt->bind_param("ss", $telefone, $uid);

if ($stmt->execute()) {
    echo json_encode(['status' => 'success']);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Erro ao atualizar']);
}
?>
