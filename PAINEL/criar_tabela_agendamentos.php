<?php
/**
 * Script para criar a tabela agendamentos manualmente.
 * Acesse via navegador: PAINEL/criar_tabela_agendamentos.php
 */
require_once 'db.php';
require_once 'init_agendamentos.php';

header('Content-Type: text/html; charset=utf-8');

echo "<h2>Criação da tabela agendamentos</h2>";

if (!$conn || $conn->connect_error) {
    echo "<p style='color:red'>Erro de conexão com o banco.</p>";
    exit;
}

$res = $conn->query("SHOW TABLES LIKE 'agendamentos'");
if ($res && $res->num_rows > 0) {
    echo "<p style='color:green'>A tabela agendamentos já existe.</p>";
    echo "<p><a href='agendamentos.php'>Ir para Agendamentos</a></p>";
    exit;
}

$sql = "CREATE TABLE agendamentos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cliente_id INT NULL,
    firebase_uid VARCHAR(128) NULL,
    veiculo_id INT NULL,
    servico_id INT NULL,
    mecanico_id INT NULL,
    data_agendamento DATE NOT NULL,
    horario_agendamento TIME NOT NULL,
    status VARCHAR(50) NOT NULL DEFAULT 'agendado',
    observacoes TEXT,
    id_ordem_servico INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql)) {
    echo "<p style='color:green'>Tabela agendamentos criada com sucesso!</p>";
    echo "<p><a href='agendamentos.php'>Ir para Agendamentos</a> | <a href='novo_agendamento.php'>Novo Agendamento</a></p>";
} else {
    echo "<p style='color:red'>Erro ao criar tabela: " . htmlspecialchars($conn->error) . "</p>";
    echo "<p>SQL para executar manualmente no phpMyAdmin ou similar:</p>";
    echo "<pre>" . htmlspecialchars($sql) . "</pre>";
}
