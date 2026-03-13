<?php
session_start();
header('Content-Type: application/json');

// 1. Recebe os dados enviados pelo fetch (JSON) no index.php ou cadastro.php
$json = file_get_contents('php://input');
$data = json_decode($json, true);

// 2. Extrai os dados ou define como vazio se não existirem
$emailLogin = $data['email'] ?? '';
$uid = $data['uid'] ?? '';
$nomeUsuario = isset($data['nome']) ? trim((string) $data['nome']) : null;

// 2b. Salva/atualiza na tabela usuarios (para get_user_info.php exibir o nome correto)
if (!empty($uid) && !empty($emailLogin)) {
    require_once __DIR__ . '/PAINEL/db.php';
    if ($conn && !$conn->connect_error) {
        // Garantir que a tabela usuarios existe
        $chk = $conn->query("SHOW TABLES LIKE 'usuarios'");
        if (!$chk || $chk->num_rows === 0) {
            $create = "CREATE TABLE usuarios (
                id_usuario INT AUTO_INCREMENT PRIMARY KEY,
                firebase_uid VARCHAR(128) UNIQUE NOT NULL,
                nome VARCHAR(100),
                email VARCHAR(100) UNIQUE NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
            if (!$conn->query($create)) {
                error_log("salvar_usuario: falha ao criar tabela usuarios: " . $conn->error);
            }
        }
        $stmt = $conn->prepare("INSERT INTO usuarios (firebase_uid, email, nome) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE email = VALUES(email), nome = COALESCE(NULLIF(VALUES(nome), ''), nome)");
        if ($stmt) {
            $nomeVal = $nomeUsuario ?? '';
            $stmt->bind_param("sss", $uid, $emailLogin, $nomeVal);
            if (!$stmt->execute()) {
                error_log("salvar_usuario: falha ao inserir/atualizar usuario: " . $stmt->error . " | uid=" . $uid . " | email=" . $emailLogin);
            }
            $stmt->close();
        } else {
            error_log("salvar_usuario: falha ao preparar INSERT: " . $conn->error);
        }
    } else {
        error_log("salvar_usuario: conexao com banco indisponivel (conn=" . ($conn ? 'ok' : 'null') . ")");
    }
}

// 3. DEFINIÇÃO DO ADMINISTRADOR ÚNICO
$emailAdmin = "admin@stilodev.com";

// 4. Lógica de perfil: Verifica se o e-mail logado é o do administrador
if (!empty($emailLogin) && $emailLogin === $emailAdmin) {
    $role = 'admin';
} else {
    $role = 'cliente';
}

// 5. Salva os dados na sessão do servidor (PHP)
// Isso impede que usuários acessem páginas restritas apenas digitando a URL
$_SESSION['usuario_email'] = $emailLogin;
$_SESSION['usuario_uid'] = $uid;
$_SESSION['usuario_role'] = $role;
$_SESSION['logado'] = true;

// 6. Retorna a resposta para o JavaScript no index.php
echo json_encode([
    'status' => 'success',
    'role' => $role,
    'message' => 'Sessão iniciada com sucesso'
]);