<?php
require_once 'db.php';

header('Content-Type: application/json');

$uid = $_GET['uid'] ?? null;

if ($uid) {
    if (!$conn->connect_error) {
        // Garantir coluna telefone existe (MySQL 8.0+)
        $chk = $conn->query("SHOW COLUMNS FROM usuarios LIKE 'telefone'");
        if (!$chk || $chk->num_rows === 0) {
            @$conn->query("ALTER TABLE usuarios ADD COLUMN telefone VARCHAR(20) DEFAULT NULL");
        }
        $stmt = $conn->prepare("SELECT nome, COALESCE(email,'') as email, COALESCE(telefone,'') as telefone FROM usuarios WHERE firebase_uid = ?");
        $stmt->bind_param("s", $uid);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($user = $result->fetch_assoc()) {
            $nome = trim((string)($user['nome'] ?? ''));
            if ($nome !== '' && strpos($nome, '@') !== false) $nome = '';
            $email = trim((string)($user['email'] ?? ''));
            $telefone = trim((string)($user['telefone'] ?? ''));
            echo json_encode([
                'status' => 'success',
                'nome' => $nome,
                'email' => $email,
                'telefone' => $telefone
            ]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Usuário não encontrado']);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Erro de conexão']);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'UID não fornecido']);
}
?>
