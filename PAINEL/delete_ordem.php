<?php
require_once 'db.php';

header('Content-Type: application/json; charset=utf-8');

$id = 0;
// accept POST or application/x-www-form-urlencoded
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
} else {
    $id = isset($_GET['id']) ? intval($_GET['id']) : 0;
}

if ($id <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'ID inválido']);
    exit;
}

if ($conn->connect_error) {
    echo json_encode(['status' => 'error', 'message' => 'Erro de conexão']);
    exit;
}

function tableExists($conn, $tableName) {
    $tbl = $conn->real_escape_string($tableName);
    $sql = "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '$tbl' LIMIT 1";
    $res = $conn->query($sql);
    return $res && $res->num_rows > 0;
}

$errors = [];

// delete from ordem_servico_pecas if table exists
if (tableExists($conn, 'ordem_servico_pecas')) {
    if (!$conn->query("DELETE FROM ordem_servico_pecas WHERE id_ordem_servico = $id")) {
        $errors[] = $conn->error;
    }
}

// delete from ordem_servico_servicos if table exists
if (tableExists($conn, 'ordem_servico_servicos')) {
    if (!$conn->query("DELETE FROM ordem_servico_servicos WHERE id_ordem_servico = $id")) {
        $errors[] = $conn->error;
    }
}

// finally delete main row
if (!$conn->query("DELETE FROM ordem_servico WHERE id_ordem_servico = $id")) {
    $errors[] = $conn->error;
}

if (!empty($errors)) {
    // return the first error for simplicity
    echo json_encode(['status' => 'error', 'message' => $errors[0]]);
} else {
    echo json_encode(['status' => 'ok']);
}
