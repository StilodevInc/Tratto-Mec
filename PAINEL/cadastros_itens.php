<?php
require_once 'db.php';

if (!$pdo) {
    http_response_code(500);
    die("Erro: conexão com o banco indisponível.");
}

function tableExistsPDO(PDO $pdo, string $table): bool {
    $stmt = $pdo->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1");
    $stmt->execute([$table]);
    return (bool) $stmt->fetchColumn();
}

// Garantir tabelas base
$pdo->exec("CREATE TABLE IF NOT EXISTS `Peca` (
    `id_peca` int(11) NOT NULL AUTO_INCREMENT,
    `nome` varchar(255) NOT NULL,
    `descricao` varchar(255) DEFAULT NULL,
    `preco` decimal(10,2) NOT NULL DEFAULT 0.00,
    PRIMARY KEY (`id_peca`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
// Garantir coluna descricao em instalações antigas
try {
    $chk = $pdo->query("SHOW COLUMNS FROM Peca LIKE 'descricao'");
    if ($chk && $chk->rowCount() === 0) {
        $pdo->exec("ALTER TABLE Peca ADD COLUMN descricao VARCHAR(255) DEFAULT NULL AFTER nome");
    }
} catch (Throwable $e) { /* ignora se já existir */ }

$pdo->exec("CREATE TABLE IF NOT EXISTS `Servico` (
    `id_servico` int(11) NOT NULL AUTO_INCREMENT,
    `descricao` varchar(255) NOT NULL,
    `valor` decimal(10,2) NOT NULL DEFAULT 0.00,
    PRIMARY KEY (`id_servico`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// relação OS x Serviços (para a OS imprimir/filtrar corretamente)
$pdo->exec("CREATE TABLE IF NOT EXISTS `ordem_servico_servicos` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `id_ordem_servico` int(11) NOT NULL,
    `id_servico` int(11) NOT NULL,
    `quantidade` int(11) NOT NULL DEFAULT 1,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$flash = isset($_GET['flash']) ? $_GET['flash'] : null;
$flashType = 'success';

// Ações CRUD
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $entity = $_POST['entity'] ?? '';
    $action = $_POST['action'] ?? '';

    try {
        if ($entity === 'peca') {
            if ($action === 'create') {
                $nome = trim((string)($_POST['nome'] ?? ''));
                $preco = (float)($_POST['preco'] ?? 0);
                if ($nome === '') throw new Exception("Nome da peça é obrigatório.");

                $stmt = $pdo->prepare("INSERT INTO Peca (nome, preco) VALUES (?, ?)");
                $stmt->execute([$nome, $preco]);
                $flash = "Peça cadastrada com sucesso.";
            }
            elseif ($action === 'update') {
                $id = (int)($_POST['id'] ?? 0);
                $nome = trim((string)($_POST['nome'] ?? ''));
                $preco = (float)($_POST['preco'] ?? 0);
                if ($id <= 0) throw new Exception("ID inválido.");
                if ($nome === '') throw new Exception("Nome da peça é obrigatório.");

                if ($conn && !$conn->connect_error) {
                    $stmt = $conn->prepare("UPDATE Peca SET nome = ?, preco = ? WHERE id_peca = ?");
                    if ($stmt) {
                        $stmt->bind_param("sdi", $nome, $preco, $id);
                        $stmt->execute();
                        $stmt->close();
                    }
                } else {
                    $stmt = $pdo->prepare("UPDATE Peca SET nome = ?, preco = ? WHERE id_peca = ?");
                    $stmt->execute([$nome, $preco, $id]);
                }
                header("Location: cadastros_itens.php?tab=pecas&flash=" . urlencode("Peça atualizada. As alterações aparecem nas ordens de serviço."));
                exit;
            }
            elseif ($action === 'delete') {
                $id = (int)($_POST['id'] ?? 0);
                if ($id <= 0) throw new Exception("ID inválido.");

                // remove vínculos primeiro (caso exista FK)
                if (tableExistsPDO($pdo, 'ordem_servico_pecas')) {
                    $stmt = $pdo->prepare("DELETE FROM ordem_servico_pecas WHERE id_peca = ?");
                    $stmt->execute([$id]);
                }
                $stmt = $pdo->prepare("DELETE FROM Peca WHERE id_peca = ?");
                $stmt->execute([$id]);
                $flash = "Peça removida.";
            }
        }
        elseif ($entity === 'servico') {
            if ($action === 'create') {
                $descricao = trim((string)($_POST['descricao'] ?? ''));
                $valor = (float)($_POST['valor'] ?? 0);
                if ($descricao === '') throw new Exception("Descrição do serviço é obrigatória.");

                $stmt = $pdo->prepare("INSERT INTO Servico (descricao, valor) VALUES (?, ?)");
                $stmt->execute([$descricao, $valor]);
                $flash = "Serviço cadastrado com sucesso.";
            }
            elseif ($action === 'update') {
                $id = (int)($_POST['id'] ?? 0);
                $descricao = trim((string)($_POST['descricao'] ?? ''));
                $valor = (float)($_POST['valor'] ?? 0);
                if ($id <= 0) throw new Exception("ID inválido.");
                if ($descricao === '') throw new Exception("Descrição do serviço é obrigatória.");

                // Usar mysqli ($conn) para garantir mesma conexão do painel_adm - atualização reflete no histórico
                if ($conn && !$conn->connect_error) {
                    $stmt = $conn->prepare("UPDATE Servico SET descricao = ?, valor = ? WHERE id_servico = ?");
                    if ($stmt) {
                        $stmt->bind_param("sdi", $descricao, $valor, $id);
                        $stmt->execute();
                        $stmt->close();
                    }
                } else {
                    $stmt = $pdo->prepare("UPDATE Servico SET descricao = ?, valor = ? WHERE id_servico = ?");
                    $stmt->execute([$descricao, $valor, $id]);
                }
                header("Location: cadastros_itens.php?tab=servicos&flash=" . urlencode("Serviço atualizado. As alterações aparecem no histórico do Painel."));
                exit;
            }
            elseif ($action === 'delete') {
                $id = (int)($_POST['id'] ?? 0);
                if ($id <= 0) throw new Exception("ID inválido.");

                if (tableExistsPDO($pdo, 'ordem_servico_servicos')) {
                    $stmt = $pdo->prepare("DELETE FROM ordem_servico_servicos WHERE id_servico = ?");
                    $stmt->execute([$id]);
                }
                $stmt = $pdo->prepare("DELETE FROM Servico WHERE id_servico = ?");
                $stmt->execute([$id]);
                $flash = "Serviço removido.";
            }
        }
    }
    catch (Throwable $e) {
        $flash = $e->getMessage();
        $flashType = 'error';
    }
}

$tab = $_GET['tab'] ?? 'pecas';
if ($tab !== 'pecas' && $tab !== 'servicos') $tab = 'pecas';

$buscaPeca = isset($_GET['q_peca']) ? trim((string) $_GET['q_peca']) : '';
$buscaServico = isset($_GET['q_servico']) ? trim((string) $_GET['q_servico']) : '';

// Listagens
$pecas = [];
$servicos = [];
try {
    $sqlPeca = "SELECT id_peca, nome, descricao, preco FROM Peca";
    if ($buscaPeca !== '') {
        $stmt = $pdo->prepare($sqlPeca . " WHERE nome LIKE ? ORDER BY id_peca DESC");
        $stmt->execute(['%' . $buscaPeca . '%']);
        $pecas = $stmt->fetchAll();
    } else {
        $pecas = $pdo->query($sqlPeca . " ORDER BY id_peca DESC")->fetchAll();
    }
} catch (Throwable $e) { $pecas = []; }
try {
    $sqlServico = "SELECT id_servico, descricao, valor FROM Servico";
    if ($buscaServico !== '') {
        $stmt = $pdo->prepare($sqlServico . " WHERE descricao LIKE ? ORDER BY id_servico DESC");
        $stmt->execute(['%' . $buscaServico . '%']);
        $servicos = $stmt->fetchAll();
    } else {
        $servicos = $pdo->query($sqlServico . " ORDER BY id_servico DESC")->fetchAll();
    }
} catch (Throwable $e) { $servicos = []; }
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="../IMG/favicon.svg" type="image/svg+xml">
    <title>Cadastros - Peças & Serviços</title>
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="styles/painel_adm.css">
    <link rel="stylesheet" href="styles/cadastros_itens.css">
    <link rel="stylesheet" href="styles/responsivo.css">
    <link rel="stylesheet" href="styles/profile_menu.css">
</head>
<body class="hidden">
    <div class="sidebar">
        <div class="profile-section profile-dropdown-wrap">
            <div class="profile-trigger">
                <div class="profile-img-container">
                    <span id="user-avatar-initials" class="avatar-initials">?</span>
                </div>
                <div class="profile-info">
                    <h4 id="user-name-display">Carregando...</h4>
                    <p>Administrador</p>
                </div>
            </div>
            <div class="profile-menu">
                <button type="button" class="profile-menu-item" data-action="perfil"><i class='bx bx-user'></i> Perfil</button>
                <button type="button" class="profile-menu-item" data-action="logout"><i class='bx bx-log-out'></i> Sair</button>
                <div class="profile-menu-version">v1.0</div>
            </div>
        </div>
        <ul class="menu">
            <li><a href="painel_adm.php"><i class='bx bxs-grid-alt'></i> Painel</a></li>
            <li><a href="dashboard_financeiro.php"><i class='bx bx-line-chart'></i> Financeiro</a></li>
            <li><a href="ordens_servico.php"><i class='bx bx-list-ul'></i> Ordens de serviço</a></li>
            <li><a href="agendamentos.php"><i class='bx bx-calendar'></i> Agendamentos</a></li>
            <li><a href="cadastros_itens.php" class="active"><i class='bx bx-wrench'></i> Peças & Serviços</a></li>
            <li><a href="clientes.php"><i class='bx bx-user'></i> Clientes</a></li>
        </ul>
        <div class="sidebar-footer">
            Desenvolvido por StiloDev
        </div>
    </div>

    <div class="main-content">
        <div class="page-header">
            <div>
                <h2>Peças & Serviços</h2>
                <p>Cadastre itens para usar nas Ordens de Serviço.</p>
            </div>
            <div class="tabs">
                <a class="tab <?php echo $tab === 'pecas' ? 'active' : ''; ?>" href="?tab=pecas"><i class='bx bx-package'></i> Peças</a>
                <a class="tab <?php echo $tab === 'servicos' ? 'active' : ''; ?>" href="?tab=servicos"><i class='bx bx-wrench'></i> Serviços</a>
            </div>
        </div>

        <?php if ($flash): ?>
            <div class="flash <?php echo $flashType === 'error' ? 'error' : 'success'; ?>">
                <?php echo htmlspecialchars($flash); ?>
            </div>
        <?php endif; ?>

        <?php if ($tab === 'pecas'): ?>
            <div class="grid">
                <div class="card">
                    <div class="card-title">Nova peça</div>
                    <form method="post" class="form">
                        <input type="hidden" name="entity" value="peca">
                        <input type="hidden" name="action" value="create">
                        <label>Nome</label>
                        <input type="text" name="nome" placeholder="Ex: Pastilha de freio" required>
                        <label>Preço (R$)</label>
                        <input type="number" name="preco" step="0.01" value="0.00" required>
                        <button class="btn primary" type="submit"><i class='bx bx-plus'></i> Cadastrar</button>
                    </form>
                </div>

                <div class="card">
                    <div class="card-title">Peças cadastradas</div>
                    <form method="get" class="cadastros-search">
                        <input type="hidden" name="tab" value="pecas">
                        <input type="text" name="q_peca" placeholder="Pesquisar pelo nome da peça" value="<?php echo htmlspecialchars($buscaPeca); ?>" autocomplete="off">
                        <button type="submit"><i class='bx bx-search'></i> Pesquisar</button>
                        <?php if ($buscaPeca !== ''): ?>
                            <a href="?tab=pecas" class="btn-clear-search"><i class='bx bx-x'></i> Limpar</a>
                        <?php endif; ?>
                    </form>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th style="width:90px;">ID</th>
                                    <th>Nome</th>
                                    <th style="width:140px;" class="right">Preço</th>
                                    <th style="width:210px;" class="right">Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$pecas): ?>
                                    <tr><td colspan="4" class="muted center"><?php echo $buscaPeca !== '' ? 'Nenhuma peça encontrada para "' . htmlspecialchars($buscaPeca) . '".' : 'Nenhuma peça cadastrada.'; ?></td></tr>
                                <?php else: ?>
                                    <?php foreach ($pecas as $p): ?>
                                        <tr>
                                            <td>#<?php echo (int)$p['id_peca']; ?></td>
                                            <td><?php echo htmlspecialchars($p['nome']); ?></td>
                                            <td class="right">R$ <?php echo number_format((float)$p['preco'], 2, ',', '.'); ?></td>
                                            <td class="right actions">
                                                <button class="btn ghost btn-editar" type="button" data-entity="peca" data-id="<?php echo (int)$p['id_peca']; ?>" data-nome="<?php echo htmlspecialchars($p['nome'], ENT_QUOTES, 'UTF-8'); ?>" data-preco="<?php echo number_format((float)$p['preco'], 2, '.', ''); ?>">
                                                    <i class='bx bx-edit'></i> Editar
                                                </button>
                                                <form method="post" class="inline" onsubmit="return confirm('Remover esta peça?');">
                                                    <input type="hidden" name="entity" value="peca">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="id" value="<?php echo (int)$p['id_peca']; ?>">
                                                    <button class="btn danger" type="submit"><i class='bx bx-trash'></i></button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="grid">
                <div class="card">
                    <div class="card-title">Novo serviço</div>
                    <form method="post" class="form">
                        <input type="hidden" name="entity" value="servico">
                        <input type="hidden" name="action" value="create">
                        <label>Descrição</label>
                        <input type="text" name="descricao" placeholder="Ex: Troca de óleo" required>
                        <label>Valor (R$)</label>
                        <input type="number" name="valor" step="0.01" value="0.00" required>
                        <button class="btn primary" type="submit"><i class='bx bx-plus'></i> Cadastrar</button>
                    </form>
                </div>

                <div class="card">
                    <div class="card-title">Serviços cadastrados</div>
                    <form method="get" class="cadastros-search">
                        <input type="hidden" name="tab" value="servicos">
                        <input type="text" name="q_servico" placeholder="Pesquisar pelo nome do serviço" value="<?php echo htmlspecialchars($buscaServico); ?>" autocomplete="off">
                        <button type="submit"><i class='bx bx-search'></i> Pesquisar</button>
                        <?php if ($buscaServico !== ''): ?>
                            <a href="?tab=servicos" class="btn-clear-search"><i class='bx bx-x'></i> Limpar</a>
                        <?php endif; ?>
                    </form>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th style="width:90px;">ID</th>
                                    <th>Descrição</th>
                                    <th style="width:140px;" class="right">Valor</th>
                                    <th style="width:210px;" class="right">Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$servicos): ?>
                                    <tr><td colspan="4" class="muted center"><?php echo $buscaServico !== '' ? 'Nenhum serviço encontrado para "' . htmlspecialchars($buscaServico) . '".' : 'Nenhum serviço cadastrado.'; ?></td></tr>
                                <?php else: ?>
                                    <?php foreach ($servicos as $s): ?>
                                        <tr>
                                            <td>#<?php echo (int)$s['id_servico']; ?></td>
                                            <td><?php echo htmlspecialchars($s['descricao']); ?></td>
                                            <td class="right">R$ <?php echo number_format((float)$s['valor'], 2, ',', '.'); ?></td>
                                            <td class="right actions">
                                                <button class="btn ghost btn-editar" type="button" data-entity="servico" data-id="<?php echo (int)$s['id_servico']; ?>" data-descricao="<?php echo htmlspecialchars($s['descricao'], ENT_QUOTES, 'UTF-8'); ?>" data-valor="<?php echo number_format((float)$s['valor'], 2, '.', ''); ?>">
                                                    <i class='bx bx-edit'></i> Editar
                                                </button>
                                                <form method="post" class="inline" onsubmit="return confirm('Remover este serviço?');">
                                                    <input type="hidden" name="entity" value="servico">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="id" value="<?php echo (int)$s['id_servico']; ?>">
                                                    <button class="btn danger" type="submit"><i class='bx bx-trash'></i></button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Tela de edição (abre na frente da tela) -->
    <div class="edit-screen-overlay" id="editModalOverlay" onclick="if(event.target===this)closeEditModal()">
        <div class="edit-screen">
            <div class="edit-screen-header">
                <h3 class="edit-screen-title" id="editModalTitle">Editar</h3>
            </div>
            <form method="post" id="editModalForm" class="edit-screen-form">
                <input type="hidden" name="entity" id="editEntity" value="">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" id="editId" value="">
                <div id="editModalFields" class="edit-screen-fields"></div>
                <div class="edit-screen-buttons">
                    <button type="button" class="btn btn-cancelar" onclick="closeEditModal()">
                        <i class='bx bx-x'></i> Cancelar
                    </button>
                    <button type="submit" class="btn btn-salvar">
                        <i class='bx bx-check'></i> Salvar
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php include 'includes/profile_modal.php'; ?>
    <script src="scripts/sidebar_mobile.js"></script>
    <script type="module" src="scripts/profile_menu.js"></script>
    <script type="module" src="scripts/nome_usuario.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.btn-editar').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    var entity = this.getAttribute('data-entity');
                    var id = this.getAttribute('data-id');
                    var overlay = document.getElementById('editModalOverlay');
                    var title = document.getElementById('editModalTitle');
                    document.getElementById('editEntity').value = entity;
                    document.getElementById('editId').value = id;
                    if (entity === 'peca') {
                        title.textContent = 'Editar peça';
                        document.getElementById('editModalFields').innerHTML = 
                            '<label>Nome</label>' +
                            '<input type="text" name="nome" required value="' + (this.getAttribute('data-nome') || '').replace(/"/g, '&quot;') + '">' +
                            '<label>Preço (R$)</label>' +
                            '<input type="number" name="preco" step="0.01" required value="' + (this.getAttribute('data-preco') || '0') + '">';
                    } else {
                        title.textContent = 'Editar serviço';
                        document.getElementById('editModalFields').innerHTML = 
                            '<label>Descrição</label>' +
                            '<input type="text" name="descricao" required value="' + (this.getAttribute('data-descricao') || '').replace(/"/g, '&quot;') + '">' +
                            '<label>Valor (R$)</label>' +
                            '<input type="number" name="valor" step="0.01" required value="' + (this.getAttribute('data-valor') || '0') + '">';
                    }
                    overlay.classList.add('open');
                });
            });
        });
        window.closeEditModal = function() {
            document.getElementById('editModalOverlay').classList.remove('open');
        };
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') closeEditModal();
        });
    </script>
</body>
</html>

