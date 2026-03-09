<?php
require_once 'db.php';

try {
    // Adiciona a coluna firebase_uid na tabela Veiculo se ela não existir
    $sql = "ALTER TABLE Veiculo ADD COLUMN IF NOT EXISTS firebase_uid VARCHAR(128) AFTER id_cliente";
    $pdo->exec($sql);

    echo "<h1>Sucesso!</h1>";
    echo "<p>A coluna 'firebase_uid' foi adicionada com sucesso na tabela Veiculo.</p>";
    echo "<p>Agora você pode tentar cadastrar o veículo novamente.</p>";
    echo "<br><a href='painel_cliente.php'>Voltar para o Painel</a>";

}
catch (PDOException $e) {
    echo "<h1>Erro</h1>";
    echo "<p>Erro ao atualizar o banco de dados: " . $e->getMessage() . "</p>";
}
?>
