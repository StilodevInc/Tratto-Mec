<?php
/**
 * Garante que a coluna firebase_uid existe em agendamentos (para clientes da tabela usuarios)
 */
function ensureAgendamentosFirebaseUid($conn) {
    if (!$conn || $conn->connect_error) return;
    $chk = $conn->query("SHOW COLUMNS FROM agendamentos LIKE 'firebase_uid'");
    if (!$chk || $chk->num_rows === 0) {
        @$conn->query("ALTER TABLE agendamentos ADD COLUMN firebase_uid VARCHAR(128) NULL AFTER cliente_id");
    }
}

/**
 * Inicializa a tabela agendamentos se não existir.
 * Usa estrutura sem FK para garantir criação em qualquer ambiente.
 */
function ensureAgendamentosTable($conn) {
    if (!$conn || $conn->connect_error) return false;
    $res = $conn->query("SHOW TABLES LIKE 'agendamentos'");
    if ($res && $res->num_rows > 0) return true;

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
    return (bool) $conn->query($sql);
}
