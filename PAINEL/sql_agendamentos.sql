-- Tabela agendamentos - execute no phpMyAdmin ou MySQL
-- Se a tabela não for criada automaticamente ao acessar a página

CREATE TABLE IF NOT EXISTS agendamentos (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
