<?php
session_start();
require_once 'db.php';


/**
 * 1. TRAVA DE SEGURANÇA PHP
 * Verifica se o usuário está logado e se NÃO é o admin.
 * O admin@stilodev.com não deve entrar aqui, ele tem o painel dele.
 */
if (!isset($_SESSION['usuario_role']) || $_SESSION['usuario_role'] !== 'cliente') {
    header("Location: ../index.php?error=acesso_negado");
    exit;
}

// Ajustando as variáveis para baterem com o que salvamos no salvar_usuario.php
$nome_usuario = $_SESSION['usuario_email']; // Usando o e-mail como nome ou ajuste para $_SESSION['nome'] se tiver no banco
$id_usuario = $_SESSION['usuario_uid']; // UID vindo do Firebase
$limite_veiculos = 4; // Máximo de veículos por cliente

/**
 * 1.1 AÇÃO: EXCLUIR VEÍCULO DO CLIENTE
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['acao'], $_POST['id_veiculo'])
    && $_POST['acao'] === 'excluir_veiculo'
) {
    $idVeiculo = (int) $_POST['id_veiculo'];

    if ($idVeiculo > 0) {
        try {
            // Garante que o cliente só consiga apagar veículos dele mesmo (via firebase_uid)
            $stmtDel = $pdo->prepare("DELETE FROM Veiculo WHERE id_veiculo = ? AND firebase_uid = ?");
            $stmtDel->execute([$idVeiculo, $id_usuario]);

            header("Location: painel_cliente.php?msg=veiculo_excluido");
            exit;
        } catch (Exception $e) {
            // Em produção, vale logar o erro
        }
    }
}

/**
 * 2. BUSCA AUTOMÁTICA DE VEÍCULOS
 */
try {
    // Certifique-se que na sua tabela 'veiculos' a coluna 'firebase_uid' exista e armazene o UID
    // Correção: Buscando por firebase_uid já que id_cliente é INT no schema e UID é string
    $stmt = $pdo->prepare("SELECT * FROM Veiculo WHERE firebase_uid = ?");
    $stmt->execute([$id_usuario]);
    $veiculos = $stmt->fetchAll(PDO::FETCH_OBJ);
}
catch (Exception $e) {
    $veiculos = [];
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="../IMG/favicon.svg" type="image/svg+xml">
    <title>Painel do Cliente - Tratto Mecânica</title>
    
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="styles/painel_adm.css">
    <link rel="stylesheet" href="styles/painel_cliente.css">
    <link rel="stylesheet" href="styles/responsivo.css">
    <link rel="stylesheet" href="styles/profile_menu.css">

    <style>
        /* Dropdown de ações na tabela de veículos */
        .acoes-dropdown {
            position: relative;
            display: inline-block;
        }

        .acoes-toggle {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 999px;
            border: 1px solid #d1d5db;
            background: #fff;
            color: #111827;
            font-size: 13px;
            cursor: pointer;
            transition: background 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
        }

        .acoes-toggle i {
            font-size: 16px;
        }

        .acoes-toggle:hover {
            background: #f3f4f6;
            border-color: #9ca3af;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.12);
        }

        .acoes-menu {
            position: absolute;
            right: 0;
            top: 110%;
            min-width: 180px;
            background: #fff;
            border-radius: 10px;
            box-shadow: 0 12px 30px rgba(15, 23, 42, 0.18);
            padding: 6px;
            z-index: 30;
            display: none;
        }

        .acoes-dropdown.aberto .acoes-menu {
            display: block;
        }

        .acoes-item {
            width: 100%;
            border: none;
            background: transparent;
            text-align: left;
            padding: 8px 10px;
            border-radius: 8px;
            font-size: 13px;
            color: #111827;
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            text-decoration: none;
        }

        .acoes-item i {
            font-size: 15px;
        }

        .acoes-item:hover {
            background: #f3f4f6;
        }

        .acoes-item.excluir {
            color: #b91c1c;
        }

        .acoes-item.excluir:hover {
            background: #fee2e2;
        }
    </style>

</head>

<body class="hidden">

    <aside class="sidebar">
        <div class="profile-section profile-dropdown-wrap">
            <div class="profile-trigger">
                <div class="profile-img-container">
                    <span id="user-avatar-initials" class="avatar-initials">?</span>
                </div>
                <div class="profile-info">
                    <h4 id="user-name-display">Cliente</h4>
                    <p>Cliente</p>
                </div>
            </div>
            <div class="profile-menu">
                <button type="button" class="profile-menu-item" data-action="perfil"><i class='bx bx-user'></i> Perfil</button>
                <button type="button" class="profile-menu-item" data-action="logout"><i class='bx bx-log-out'></i> Sair</button>
                <div class="profile-menu-version">v1.0</div>
            </div>
        </div>
    <ul class="menu">
        <li><a href="painel_cliente.php" class="active"><i class='bx bxs-car'></i> Meus Veículos</a></li>
        <li><a href="minhas_ordens.php"><i class='bx bx-list-ul'></i> Minhas Ordens</a></li>
    </ul>
    </aside>

    <div class="main-content">
        <header class="header">
            <div class="header-left">
                <h2>Meus Veículos</h2>
                <p>Bem-vindo <span id="welcome-name">Usuário</span> à <span>Tratto Mecânica</span></p>
            </div>
            
            <div style="display: flex; gap: 15px; align-items: center; flex-wrap: wrap;">
                <a href="minhas_ordens.php" class="status-counter-link" id="statusCounterLink" style="display:flex;align-items:center;gap:10px;padding:10px 16px;background:rgba(16,185,129,0.12);border:1px solid rgba(16,185,129,0.35);border-radius:10px;text-decoration:none;color:#065f46;font-weight:700;font-size:13px;">
                    <span class="live-dot" style="width:8px;height:8px;border-radius:50%;background:#22c55e;animation:blink 2s infinite"></span>
                    <span id="statusCounterText">Carregando...</span>
                </a>
                <?php
                $pode_adicionar = count($veiculos) < $limite_veiculos;
                ?>
                <?php if ($pode_adicionar): ?>
                <button onclick="openModal()" style="background: #4a90e2; color: white; border: none; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-weight: bold;">
                    <i class='bx bx-plus'></i> Novo Veículo
                </button>
                <?php else: ?>
                <span style="padding: 10px 16px; background: #f1f5f9; color: #64748b; border-radius: 8px; font-size: 13px;" title="Limite de <?php echo $limite_veiculos; ?> veículos atingido">
                    <i class='bx bx-lock'></i> Limite de <?php echo $limite_veiculos; ?> veículos
                </span>
                <?php endif; ?>
            </div>
        </header>
        <style>@keyframes blink{50%{opacity:0.5}}</style>

        <section class="history-section" style="margin-top: 20px;">
            <table>
                <thead>
                    <tr>
                        <th>Placa</th>
                        <th>Marca/Modelo</th>
                        <th>Ano</th>
                        <th>Cor</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($veiculos) > 0): ?>
                        <?php foreach ($veiculos as $v): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($v->placa); ?></strong></td>
                            <td><?php echo htmlspecialchars($v->marca . " " . $v->modelo); ?></td>
                            <td><?php echo $v->ano; ?></td>
                            <td><?php echo htmlspecialchars($v->cor); ?></td>
                            <td>
                                <div class="acoes-dropdown">
                                    <button type="button" class="acoes-toggle">
                                        Ações
                                        <i class='bx bx-chevron-down'></i>
                                    </button>
                                    <div class="acoes-menu">
                                        <form method="post" style="margin: 0;" onsubmit="return confirm('Deseja realmente apagar este veículo? Esta ação não pode ser desfeita.');">
                                            <input type="hidden" name="acao" value="excluir_veiculo">
                                            <input type="hidden" name="id_veiculo" value="<?php echo isset($v->id_veiculo) ? (int)$v->id_veiculo : 0; ?>">
                                            <button type="submit" class="acoes-item excluir">
                                                <i class='bx bx-trash'></i>
                                                Apagar veículo
                                            </button>
                                        </form>
                                        <a href="minhas_ordens.php?id_veiculo=<?php echo (int)($v->id_veiculo ?? 0); ?>" class="acoes-item">
                                            <i class='bx bx-file-find'></i>
                                            Ver status da ordem
                                        </a>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php
    endforeach; ?>
                    <?php
else: ?>
                        <tr>
                            <td colspan="5" style="text-align: center; padding: 40px; color: #888;">Nenhum veículo na sua garagem.</td>
                        </tr>
                    <?php
endif; ?>
                </tbody>
            </table>
        </section>
    </div>

    <div id="modalVeiculo" class="modal">
        <div class="modal-content">
            <h3>Cadastrar Veículo</h3>
            <form id="formVeiculo">
                <div class="grid-form">
                    <div class="full-width">
                        <label>Proprietário</label>
                        <input type="text" value="<?php echo htmlspecialchars($nome_usuario); ?>" readonly>
                    </div>
                    <div>
                        <label>Placa</label>
                        <input type="text" id="placa" required maxlength="7">
                    </div>
                    <div>
                        <label>Marca</label>
                        <input type="text" id="marca" required>
                    </div>
                    <div>
                        <label>Modelo</label>
                        <input type="text" id="modelo" required>
                    </div>
                    <div>
                        <label>Ano</label>
                        <input type="number" id="ano" required>
                    </div>
                    <div class="full-width">
                        <label>Cor</label>
                        <input type="text" id="cor" required>
                    </div>
                </div>
                <button type="submit" class="btn-salvar" style="margin-top:20px;">Salvar Veículo</button>
                <button type="button" onclick="closeModal()" style="width:100%; background:none; border:none; margin-top:10px; cursor:pointer;">Cancelar</button>
            </form>
        </div>
    </div>

    <?php include 'includes/profile_modal.php'; ?>
    <script src="scripts/sidebar_mobile.js"></script>
    <script type="module" src="scripts/profile_menu.js"></script>
    <script type="module" src="scripts/nome_usuario.js"></script>

    <script>
        const modal = document.getElementById("modalVeiculo");
        const form = document.getElementById("formVeiculo");
        const btnSalvar = form.querySelector(".btn-salvar");

        function openModal() {
            modal.style.display = "block";
            // Previne scroll no body quando modal abre
            document.body.style.overflow = "hidden";
        }

        function closeModal() {
            modal.style.display = "none";
            document.body.style.overflow = "auto";
            form.reset();
        }

        // Fechar modal clicando fora
        window.onclick = function(event) {
            if (event.target == modal) {
                closeModal();
            }
        }

        form.addEventListener('submit', function(e) {
            e.preventDefault();

            const originalText = btnSalvar.innerText;
            btnSalvar.disabled = true;
            btnSalvar.innerText = "Salvando...";

            const jsonData = {
                placa: document.getElementById('placa').value,
                marca: document.getElementById('marca').value,
                modelo: document.getElementById('modelo').value,
                ano: document.getElementById('ano').value,
                cor: document.getElementById('cor').value
            };

            fetch('adicionar_veiculo.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(jsonData)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert("Veículo cadastrado com sucesso!");
                    window.location.reload();
                } else {
                    alert(data.error || "Erro desconhecido");
                }
            })
            .catch(error => {
                console.error("Erro:", error);
                alert("Erro de conexão ao salvar veículo.");
            })
            .finally(() => {
                btnSalvar.disabled = false;
                btnSalvar.innerText = originalText;
            });
        });

        // Contador de status ao vivo (atualiza quando o mecânico muda)
        (function() {
            const el = document.getElementById('statusCounterText');
            if (!el) return;
            function atualizar() {
                fetch('api_status_ordem.php')
                    .then(r => r.json())
                    .then(data => {
                        if (data.ok && data.contagem) {
                            const c = data.contagem;
                            const parts = [];
                            if ((c['Em execução'] || 0) > 0) parts.push(c['Em execução'] + ' em execução');
                            if ((c['Aguardando peças'] || 0) > 0) parts.push(c['Aguardando peças'] + ' aguardando peças');
                            if ((c['Aberto'] || 0) > 0) parts.push(c['Aberto'] + ' aberto(s)');
                            if ((c['Concluído'] || 0) > 0) parts.push(c['Concluído'] + ' concluído(s)');
                            el.textContent = parts.length ? parts.join(' • ') : 'Nenhuma ordem ativa';
                        } else {
                            el.textContent = 'Minhas ordens';
                        }
                    })
                    .catch(() => { el.textContent = 'Minhas ordens'; });
            }
            atualizar();
            setInterval(atualizar, 10000);
        })();

        // Controle do dropdown de ações dos veículos
        document.addEventListener('click', function(e) {
            const toggle = e.target.closest('.acoes-toggle');
            const dropdowns = document.querySelectorAll('.acoes-dropdown');

            dropdowns.forEach(function(dd) {
                if (!toggle || dd !== toggle.closest('.acoes-dropdown')) {
                    dd.classList.remove('aberto');
                }
            });

            if (toggle) {
                const dd = toggle.closest('.acoes-dropdown');
                if (dd) {
                    dd.classList.toggle('aberto');
                }
            }
        });
    </script>
</body>
</html>