<?php
/**
 * API para o cliente acompanhar status das ordens em tempo real.
 * Retorna ordens dos veículos do cliente (firebase_uid) e contagem por status.
 */
session_start();
require_once 'db.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['usuario_role']) || $_SESSION['usuario_role'] !== 'cliente') {
    echo json_encode(['ok' => false, 'error' => 'Acesso negado']);
    exit;
}

$firebase_uid = $_SESSION['usuario_uid'] ?? '';
if (empty($firebase_uid)) {
    echo json_encode(['ok' => false, 'error' => 'Usuário não identificado']);
    exit;
}

$id_veiculo = isset($_GET['id_veiculo']) ? (int)$_GET['id_veiculo'] : 0;

$orders = [];
$contagem = [
    'Aberto' => 0,
    'Em execução' => 0,
    'Em andamento' => 0,
    'Aguardando peças' => 0,
    'Concluído' => 0,
    'Cancelado' => 0,
];

if ($conn && !$conn->connect_error) {
    $where = "v.firebase_uid = '" . $conn->real_escape_string($firebase_uid) . "'";
    if ($id_veiculo > 0) {
        $where .= " AND os.id_veiculo = " . $id_veiculo;
    }

    $sql = "SELECT os.id_ordem_servico, os.id_veiculo, os.status, os.data_emissao, os.relato, os.valor_total,
                   v.placa, v.marca, v.modelo
            FROM ordem_servico os
            JOIN Veiculo v ON os.id_veiculo = v.id_veiculo
            WHERE $where
            ORDER BY os.id_ordem_servico DESC";

    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $st = $row['status'];
            if (!isset($contagem[$st])) $contagem[$st] = 0;
            $contagem[$st]++;
            $orders[] = [
                'id_ordem_servico' => (int)$row['id_ordem_servico'],
                'id_veiculo' => (int)$row['id_veiculo'],
                'placa' => $row['placa'],
                'marca' => $row['marca'],
                'modelo' => $row['modelo'],
                'status' => $st,
                'data_emissao' => $row['data_emissao'],
                'relato' => $row['relato'] ?? '',
                'valor_total' => (float)$row['valor_total'],
            ];
        }
    }
}

// Unificar Em execução e Em andamento na contagem exibida
$contagemExibir = [
    'Aberto' => $contagem['Aberto'] ?? 0,
    'Em execução' => ($contagem['Em execução'] ?? 0) + ($contagem['Em andamento'] ?? 0),
    'Aguardando peças' => $contagem['Aguardando peças'] ?? 0,
    'Concluído' => $contagem['Concluído'] ?? 0,
    'Cancelado' => $contagem['Cancelado'] ?? 0,
];

echo json_encode([
    'ok' => true,
    'orders' => $orders,
    'contagem' => $contagemExibir,
    'total' => count($orders),
]);
