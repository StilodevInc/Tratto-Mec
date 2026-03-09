<?php
// endpoint to save pieces for a given order. returns JSON.
require_once 'db.php';
header('Content-Type: application/json');

function resp($data) {
    echo json_encode($data);
    exit;
}

// schema helpers (mirror logic used elsewhere)
function tableExists($conn, $tableName) {
    $result = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($tableName) . "'");
    return $result && $result->num_rows > 0;
}

function columnExists($conn, $tableName, $columnName) {
    $sql = "SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema = DATABASE()"
         . " AND table_name = '" . $conn->real_escape_string($tableName) . "'"
         . " AND column_name = '" . $conn->real_escape_string($columnName) . "'";
    $res = $conn->query($sql);
    return $res && $res->num_rows > 0;
}

// when legacy scheme (nome_peca/valor_unitario) is detected migrate it to
// our normalized structure; existing rows are copied to a new table and the
// old one is renamed for safety.
function migrateLegacyPecas($conn) {
    // returns true if a migration occurred
    $cols = [];
    $res = $conn->query("SHOW COLUMNS FROM ordem_servico_pecas");
    while ($res && $row = $res->fetch_assoc()) {
        $cols[] = $row['Field'];
    }
    if (!in_array('nome_peca', $cols) || !in_array('valor_unitario', $cols)) {
        return false; // not legacy
    }

    $conn->query("CREATE TABLE IF NOT EXISTS ordem_servico_pecas_new (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        id_ordem_servico INT,
        id_peca INT,
        quantidade INT NOT NULL DEFAULT 1
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $res2 = $conn->query("SELECT * FROM ordem_servico_pecas");
    while ($res2 && $row = $res2->fetch_assoc()) {
        $id_ordem = intval($row['id_ordem_servico']);
        $qtd = intval($row['quantidade']);
        $nome = $row['nome_peca'] ?? '';
        $valor = floatval($row['valor_unitario'] ?? 0);
        $id_peca = intval($row['id_peca'] ?? 0);

        if ($id_peca <= 0 && $nome !== '') {
            $stmtp = $conn->prepare("INSERT INTO Peca (nome, preco) VALUES (?, ?)");
            if ($stmtp) {
                $stmtp->bind_param("sd", $nome, $valor);
                $stmtp->execute();
                $id_peca = $stmtp->insert_id;
            }
        }
        $stmt = $conn->prepare("INSERT INTO ordem_servico_pecas_new (id_ordem_servico, id_peca, quantidade) VALUES (?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("iii", $id_ordem, $id_peca, $qtd);
            $stmt->execute();
        }
    }

    if (!$conn->query("RENAME TABLE ordem_servico_pecas TO ordem_servico_pecas_old, \
                   ordem_servico_pecas_new TO ordem_servico_pecas")) {
        error_log("save_pecas.php: migration rename failed: " . $conn->error);
        // leave table unchanged so callers use legacy handling
        return false;
    }
    return true;
}

if ($conn->connect_error) {
    resp(['status'=>'error','msg'=>'db connection failed: ' . $conn->connect_error]);
}

$id_ordem = isset($_POST['id_ordem']) ? intval($_POST['id_ordem']) : 0;
$nomes = $_POST['peca_nome'] ?? [];
$qtds = $_POST['peca_qtd'] ?? [];
$valores = $_POST['peca_valor'] ?? [];

// immediately migrate legacy table if necessary so the rest of the script
// can assume the newer structure.
$didMigration = false;
if (!$conn->connect_error && tableExists($conn, 'ordem_servico_pecas')) {
    $didMigration = migrateLegacyPecas($conn);
}

if ($id_ordem <= 0) {
    resp(['status'=>'error','msg'=>'ID de ordem inválido']);
}
if (!is_array($nomes) || count($nomes) === 0) {
    resp(['status'=>'error','msg'=>'Nenhuma peça fornecida']);
}

$results = [];
$errors = [];

// ensure relation table exists (attempt silently)
$conn->query("CREATE TABLE IF NOT EXISTS ordem_servico_pecas (
    id INT NOT NULL AUTO_INCREMENT,
    id_ordem_servico INT,
    id_peca INT,
    quantidade INT NOT NULL DEFAULT 1,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// repair any stray `id_item_peca` column. we prefer to drop it completely
// because it isn't used by our code; if a conversion to auto_increment
// fails (due to duplicates or other constraints) we fall back to dropping.
if (tableExists($conn, 'ordem_servico_pecas')) {
    if (columnExists($conn, 'ordem_servico_pecas', 'id_item_peca')) {
        // attempt conversion first
        if (!$conn->query("ALTER TABLE ordem_servico_pecas \
                MODIFY COLUMN id_item_peca INT NOT NULL AUTO_INCREMENT")) {
            error_log("save_pecas.php: could not convert id_item_peca, dropping it: " . $conn->error);
            $conn->query("ALTER TABLE ordem_servico_pecas DROP COLUMN id_item_peca");
        }
        // if it still exists for whatever reason, drop it unconditionally
        if (columnExists($conn, 'ordem_servico_pecas', 'id_item_peca')) {
            $conn->query("ALTER TABLE ordem_servico_pecas DROP COLUMN id_item_peca");
        }
    }
    // make sure canonical `id` column exists with auto_increment
    if (!columnExists($conn, 'ordem_servico_pecas', 'id')) {
        $conn->query("ALTER TABLE ordem_servico_pecas \
            ADD COLUMN id INT NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST");
    }
}

// determine if the table still uses the old columns even after
// running the migration function. if so we will insert into the
// legacy layout instead of relying on id/id_peca.
$cols = [];
$colRes = $conn->query("SHOW COLUMNS FROM ordem_servico_pecas");
while ($colRes && $r = $colRes->fetch_assoc()) {
    $cols[] = $r['Field'];
}
$legacy = in_array('nome_peca', $cols) && in_array('valor_unitario', $cols);
$hasIdPeca = in_array('id_peca', $cols);

for ($i = 0; $i < count($nomes); $i++) {
    $n = trim($nomes[$i]);
    if ($n === '') continue;
    $q = intval($qtds[$i] ?? 1);
    $v = floatval($valores[$i] ?? 0);

    // insert peça (always insert into Peca table; it's harmless even if
    // the linking table doesn't store the id)
    $idp = 0;
    $stmtp = $conn->prepare("INSERT INTO Peca (nome, preco) VALUES (?, ?)");
    if ($stmtp) {
        $stmtp->bind_param("sd", $n, $v);
        if ($stmtp->execute()) {
            $idp = $stmtp->insert_id;
        } else {
            $errors[] = "erro inserir peça '#$n': " . $stmtp->error;
            continue;
        }
    } else {
        $errors[] = "erro preparar inserção de peça: " . $conn->error;
        continue;
    }

    // now link the piece to the order, using whichever schema is present
    if ($legacy) {
        // use the old column names; id_peca may or may not exist
        $fields = ['id_ordem_servico', 'nome_peca', 'quantidade', 'valor_unitario'];
        $types = 'isid';
        $values = [$id_ordem, $n, $q, $v];
        if ($hasIdPeca) {
            $fields[] = 'id_peca';
            $types .= 'i';
            $values[] = $idp;
        }
        $sql = "INSERT INTO ordem_servico_pecas (" . implode(',', $fields) . ") VALUES (" . rtrim(str_repeat('?,', count($fields)), ',') . ")";
        $stmto = $conn->prepare($sql);
        if ($stmto) {
            $stmto->bind_param($types, ...$values);
            if (!$stmto->execute()) {
                $errors[] = "erro associar peça legacy: " . $stmto->error;
            }
        } else {
            $errors[] = "erro preparar associação legacy: " . $conn->error;
        }
    } else {
        // normalized table (our preferred structure)
        $stmto = $conn->prepare("INSERT INTO ordem_servico_pecas (id_ordem_servico, id_peca, quantidade) VALUES (?, ?, ?)");
        if ($stmto) {
            $stmto->bind_param("iii", $id_ordem, $idp, $q);
            if (!$stmto->execute()) {
                $errors[] = "erro associar peça #$idp: " . $stmto->error;
            }
        } else {
            $errors[] = "erro preparar link peça/ordem: " . $conn->error;
        }
    }
    $results[] = ['nome'=>$n,'qtd'=>$q,'valor'=>$v];
}

if (!empty($errors)) {
    $resp = ['status'=>'error','msg'=>'Alguns erros ocorreram','errors'=>$errors,'saved'=>$results];
    if (!empty($didMigration)) {
        $resp['migration'] = 'legacy table converted';
    }
    resp($resp);
}

if (!empty($didMigration)) {
    // inform even on success so the client can see the change
    $extraMigration = ['migration' => 'legacy table converted'];
} else {
    $extraMigration = [];
}

// optionally recalc valor_total and update ordem_servico
$total = 0;
foreach ($results as $r) {
    $total += $r['qtd'] * $r['valor'];
}
// add labor value if provided?
if (isset($_POST['mao_de_obra'])) {
    $total += floatval($_POST['mao_de_obra']);
}
$conn->query("UPDATE ordem_servico SET valor_total = valor_total + $total WHERE id_ordem_servico = $id_ordem");

resp(array_merge(['status'=>'ok','saved'=>$results,'total_added'=>$total], $extraMigration));
