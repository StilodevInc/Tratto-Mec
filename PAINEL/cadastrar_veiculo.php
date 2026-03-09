<?php
include 'db.php';
session_start();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $placa   = $_POST['placa'];
    $marca   = $_POST['marca'];
    $modelo  = $_POST['modelo'];
    $ano     = $_POST['ano'];
    $cor     = $_POST['cor'];
    $id_cli  = $_POST['id_cliente'];

    $sql = "INSERT INTO Veiculo (placa, marca, modelo, ano, cor, id_cliente) 
            VALUES (:placa, :marca, :modelo, :ano, :cor, :id_cli)";
    
    $stmt = $pdo->prepare($sql);
    
    try {
        $stmt->execute([
            ':placa'  => $placa,
            ':marca'  => $marca,
            ':modelo' => $modelo,
            ':ano'    => $ano,
            ':cor'    => $cor,
            ':id_cli' => $id_cli
        ]);
        header("Location: painel_cliente.php?sucesso=1");
    } catch (PDOException $e) {
        echo "Erro ao cadastrar: " . $e->getMessage();
    }
}
?>