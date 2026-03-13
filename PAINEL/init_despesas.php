<?php
/**
 * Garante que a tabela despesas existe para o Dashboard Financeiro.
 */
function ensureDespesasTable($conn) {
    if (!$conn || $conn->connect_error) return false;
    $res = $conn->query("SHOW TABLES LIKE 'despesas'");
    if ($res && $res->num_rows > 0) return true;

    $sql = "CREATE TABLE despesas (
        id INT AUTO_INCREMENT PRIMARY KEY,
        descricao VARCHAR(255) NOT NULL,
        valor DECIMAL(10,2) NOT NULL,
        data_despesa DATE NOT NULL,
        categoria VARCHAR(50) DEFAULT 'outros',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    return (bool) $conn->query($sql);
}
