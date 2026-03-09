<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="IMG/favicon.svg" type="image/svg+xml">
    <title>Cadastro - TRATTO MECÂNICA</title>
    <style>
        * {margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Tahoma, sans-serif; min-height: 100vh; display: flex; overflow: hidden; }
        .cadastro-wrap { display: flex; width: 100%; min-height: 100vh; }
        .cadastro-left { flex: 1; background: url('IMG/Esquerda_lado.png') center/cover no-repeat; }
        .cadastro-center { width: 420px; min-width: 380px; background: #FCFBFD; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 40px; flex-shrink: 0; }
        .cadastro-right { flex: 1; background: url('IMG/Direita_lado.png') center/cover no-repeat;}
        .cadastro-center .logo { margin-bottom: 12px; background: #FCFBFD; padding: 16px; border-radius: 12px; }
        .cadastro-center .logo img { height: 72px; display: block; }
        .cadastro-center .brand-name { font-size: 1.35rem; font-weight: 700; color: #2d3748; text-transform: uppercase; letter-spacing: 0.02em; margin-bottom: 8px; }
        .cadastro-center h1 { font-size: 1.35rem; font-weight: 600; color: #2d3748; text-transform: uppercase; letter-spacing: 0.02em; margin-bottom: 28px; }
        .cadastro-form { width: 100%; max-width: 320px; }
        .cadastro-form .form-group { margin-bottom: 16px; }
        .cadastro-form input { width: 100%; padding: 14px 16px; border: 1px solid #cbd5e0; border-radius: 8px; font-size: 1rem; background: #fff; }
        .cadastro-form input::placeholder { color: #a0aec0; }
        .cadastro-form input:focus { outline: none; border-color: #2d5a3d; }
        #message { padding: 10px; border-radius: 6px; margin-bottom: 16px; text-align: center; font-size: 14px; display: none; }
        .error { background: #fdeaea; color: #e74c3c; border: 1px solid #e74c3c; }
        .success { background: #e9f7ef; color: #2ecc71; border: 1px solid #2ecc71; }
        .btn-cadastrar { width: 100%; padding: 14px; border: none; border-radius: 8px; background: #2d5a3d; color: #fff; font-size: 1rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.03em; cursor: pointer; margin-top: 8px; }
        .btn-cadastrar:hover { background: #234a30; }
        .btn-cadastrar:disabled { opacity: 0.6; cursor: not-allowed; }
        .btn-link { display: block; text-align: center; margin-top: 16px; color: #4a5568; text-decoration: none; font-size: 14px; }
        .btn-link:hover { color: #2d3748; }
        .btn-ir-login { display: block; width: 100%; padding: 14px; border-radius: 8px; background: #718096; color: #fff !important; font-weight: 700; text-transform: uppercase; letter-spacing: 0.03em; text-align: center; text-decoration: none; margin-top: 12px; }
        .btn-ir-login:hover { background: #4a5568; color: #fff !important; }
        .hidden { display: none !important; }
        @media (max-width: 900px) {
            .cadastro-left, .cadastro-right { display: none; }
            .cadastro-center { width: 100%; min-width: 0; }
        }
    </style>
</head>
<body>

<div class="cadastro-wrap">
    <div class="cadastro-left"></div>
    <div class="cadastro-center">
        <div class="logo"><img src="IMG/logomec.png" alt="TRATTO MECÂNICA"></div>
        <div class="brand-name">TRATTO MECÂNICA</div>
        <h1>Cadastro</h1>
        <div id="message"></div>
        <form id="registerForm" class="cadastro-form">
            <div class="form-group">
                <input type="text" id="nome" required placeholder="Nome Completo">
            </div>
            <div class="form-group">
                <input type="email" id="email" required placeholder="E-mail">
            </div>
            <div class="form-group">
                <input type="password" id="password" required placeholder="Senha de acesso" minlength="6">
            </div>
            <button type="submit" id="btnCadastrar" class="btn-cadastrar">Cadastrar</button>
        </form>
        <a href="index.php" id="btnIrParaLogin" class="btn-ir-login hidden">Cadastrado com Sucesso! Ir para o Login</a>
        <a href="index.php" id="linkVoltar" class="btn-link">Já tem uma conta? Entrar</a>
    </div>
    <div class="cadastro-right"></div>
</div>

<script type="module">
  import { initializeApp } from "https://www.gstatic.com/firebasejs/10.9.0/firebase-app.js";
  import { getAuth, createUserWithEmailAndPassword } from "https://www.gstatic.com/firebasejs/10.9.0/firebase-auth.js";

  const firebaseConfig = {
    apiKey: "AIzaSyC642PXZVjV96ORWO3qMcuEYe0lIMdIE9Q",
    authDomain: "mec-projeto-65861.firebaseapp.com",
    projectId: "mec-projeto-65861",
    storageBucket: "mec-projeto-65861.firebasestorage.app",
    messagingSenderId: "625687541988",
    appId: "1:625687541988:web:fc82f6cb314ecc380c14f1",
    measurementId: "G-0B2C05WQ0H"
  };

  const app = initializeApp(firebaseConfig);
  const auth = getAuth(app);

  const registerForm = document.getElementById('registerForm');
  const messageDiv = document.getElementById('message');
  const btnCadastrar = document.getElementById('btnCadastrar');
  const btnIrParaLogin = document.getElementById('btnIrParaLogin');
  const linkVoltar = document.getElementById('linkVoltar');

  registerForm.addEventListener('submit', (e) => {
    e.preventDefault();
    
    const nome = document.getElementById('nome').value;
    const email = document.getElementById('email').value;
    const password = document.getElementById('password').value;

    btnCadastrar.disabled = true;
    btnCadastrar.innerText = "Processando...";
    messageDiv.style.display = "none";

    createUserWithEmailAndPassword(auth, email, password)
      .then((userCredential) => {
        const user = userCredential.user;
        return fetch('salvar_usuario.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                uid: user.uid,
                email: user.email,
                nome: nome
            })
        });
      })
      .then(response => response.json())
      .then(data => {
        messageDiv.className = "success";
        messageDiv.innerText = "Conta criada e salva com sucesso!";
        messageDiv.style.display = "block";
        
        registerForm.classList.add('hidden');
        linkVoltar.classList.add('hidden');
        btnIrParaLogin.classList.remove('hidden');
      })
      .catch((error) => {
        messageDiv.className = "error";
        messageDiv.style.display = "block";
        btnCadastrar.disabled = false;
        btnCadastrar.innerText = "Cadastrar";

        switch (error.code) {
            case 'auth/email-already-in-use':
                messageDiv.innerText = "Este e-mail já está em uso.";
                break;
            case 'auth/weak-password':
                messageDiv.innerText = "A senha deve ter pelo menos 6 caracteres.";
                break;
            default:
                messageDiv.innerText = "Erro: " + error.message;
        }
      });
  });
</script>

</body>
</html>
