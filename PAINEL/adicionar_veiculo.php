<?php
session_start();
require_once 'db.php';

header('Content-Type: application/json');

// Verifica se o usuário está logado
if (!isset($_SESSION['usuario_uid'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Usuário não autenticado']);
    exit;
}

$uid_usuario = $_SESSION['usuario_uid'];

// Recebe os dados JSON
$json = file_get_contents('php://input');
$data = json_decode($json, true);

if (!$data) {
    http_response_code(400);
    echo json_encode(['error' => 'Dados inválidos']);
    exit;
}

// Validação básica
$placa = $data['placa'] ?? '';
$marca = $data['marca'] ?? '';
$modelo = $data['modelo'] ?? '';
$ano = $data['ano'] ?? '';
$cor = $data['cor'] ?? '';

if (empty($placa) || empty($marca) || empty($modelo) || empty($ano) || empty($cor)) {
    http_response_code(400);
    echo json_encode(['error' => 'Todos os campos são obrigatórios']);
    exit;
}

// Limite de 4 veículos por cliente
define('LIMITE_VEICULOS_CLIENTE', 4);
$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM Veiculo WHERE firebase_uid = ?");
$stmtCount->execute([$uid_usuario]);
$total = (int) $stmtCount->fetchColumn();
if ($total >= LIMITE_VEICULOS_CLIENTE) {
    http_response_code(403);
    echo json_encode(['error' => 'Você atingiu o limite de ' . LIMITE_VEICULOS_CLIENTE . ' veículos. Remova um veículo para cadastrar outro.']);
    exit;
}

try {
    // Insere o veículo vinculado ao firebase_uid
    $sql = "INSERT INTO Veiculo (placa, marca, modelo, ano, cor, firebase_uid) VALUES (?, ?, ?, ?, ?, ?)";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$placa, $marca, $modelo, $ano, $cor, $uid_usuario]);

    echo json_encode(['success' => true, 'message' => 'Veículo cadastrado com sucesso!']);
}
catch (PDOException $e) {
    // Verifica erro de duplicidade (placa única)
    if ($e->getCode() == 23000) {
        http_response_code(409);
        echo json_encode(['error' => 'Já existe um veículo cadastrado com esta placa.']);
    }
    else {
        http_response_code(500);
        echo json_encode(['error' => 'Erro ao salvar veículo: ' . $e->getMessage()]);
    }
}
?>
