<?php
mysqli_report(MYSQLI_REPORT_OFF);

define('DB_HOST', 'blackbird.kangaroo.srv.br');
define('DB_USER', 'stilodev_firebase');
define('DB_PASS', 'firebase123');
define('DB_NAME', 'stilodev_mec');

$conn = null;
$pdo = null;

// Mantém mysqli e PDO apontando para o MESMO banco.
$candidates = [
    [
        'label' => 'remote',
        'host' => DB_HOST,
        'user' => DB_USER,
        'pass' => DB_PASS,
        'db' => DB_NAME,
    ],
    [
        'label' => 'localhost',
        'host' => 'localhost',
        'user' => 'root',
        'pass' => '',
        'db' => DB_NAME,
    ],
    // compat: alguns ambientes antigos usam esse nome local
    [
        'label' => 'localhost-mecanica',
        'host' => 'localhost',
        'user' => 'root',
        'pass' => '',
        'db' => 'mecanica',
    ],
];

$errors = [];

foreach ($candidates as $c) {
    $host = $c['host'];
    $user = $c['user'];
    $pass = $c['pass'];
    $db = $c['db'];

    $mysqli = @new mysqli($host, $user, $pass, $db);
    if ($mysqli->connect_error) {
        $errors[] = "{$c['label']} mysqli: {$mysqli->connect_error}";
        continue;
    }

    // charset consistente
    @$mysqli->set_charset('utf8mb4');

    try {
        $pdoTmp = new PDO(
            "mysql:host={$host};dbname={$db};charset=utf8mb4",
            $user,
            $pass,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
    }
    catch (PDOException $e) {
        $errors[] = "{$c['label']} pdo: {$e->getMessage()}";
        // evita ficar com conexões divergentes
        try { $mysqli->close(); } catch (Throwable $t) {}
        continue;
    }

    $conn = $mysqli;
    $pdo = $pdoTmp;
    error_log("db.php: conectado ({$c['label']}) em {$host}/{$db}");
    break;
}

if (!$conn || !$pdo) {
    error_log("db.php: falha ao conectar (mysqli+PDO). Tentativas: " . implode(" | ", $errors));
}
