<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="IMG/favicon.svg" type="image/svg+xml">
    <title>Login - TRATTO MECÂNICA</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html, body { width: 100%; height: 100%; font-family: 'Segoe UI', Tahoma, sans-serif; overflow: hidden; }
        body { display: flex; min-height: 100vh; }
        .login-wrap { display: flex; width: 100%; min-width: 100%; min-height: 100vh; height: 100vh; }
        .login-left { flex: 0 0 50%; width: 50%; min-height: 100vh; position: relative; overflow: hidden; background-image: url('IMG/logindimg.png' );height: 100vh; background-size: cover; background-position: center; background-repeat: no-repeat; }
        .login-left::before { content: ''; position: absolute; inset: 0; background: linear-gradient(to bottom, rgba(45, 90, 61, 0.35) 0%, transparent 30%, transparent 70%, rgba(45, 90, 61, 0.35) 100%); pointer-events: none; }
        .login-right { flex: 0 0 50%; width: 50%; min-height: 100%; background: #FCFBFD; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 48px 56px; }
        .login-right .brand-block { text-align: center; margin-bottom: 32px; }
        .login-right .logo { margin: 0 auto 16px; background: #FCFBFD; padding: 20px; border-radius: 16px; display: inline-block; }
        .login-right .logo img { height: 120px; width: auto; display: block; object-fit: contain; }
        .login-right .brand-name { font-size: 2rem; font-weight: 700; color: #1a472a; text-transform: uppercase; letter-spacing: 0.02em; margin-bottom: 6px; line-height: 1.2; }
        .login-right .login-title { font-size: 1.5rem; font-weight: 600; color: #2d3748; text-transform: uppercase; letter-spacing: 0.02em; margin-bottom: 32px; }
        .login-form { width: 100%; max-width: 380px; }
        .login-form .form-group { margin-bottom: 16px; }
        .login-form input { width: 100%; padding: 14px 16px; border: 1px solid #cbd5e0; border-radius: 8px; font-size: 1rem; background: #fff; }
        .login-form input::placeholder { color: #a0aec0; }
        .login-form input:focus { outline: none; border-color: #2d5a3d; }
        #message { padding: 10px; border-radius: 6px; margin-bottom: 16px; text-align: center; font-size: 14px; display: none; }
        .error { background: #fdeaea; color: #e74c3c; border: 1px solid #e74c3c; }
        .success { background: #e9f7ef; color: #2ecc71; border: 1px solid #2ecc71; }
        .btn-acessar { width: 100%; padding: 14px; border: none; border-radius: 8px; background: #2d5a3d; color: #fff; font-size: 1rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.03em; cursor: pointer; margin-bottom: 12px; }
        .btn-acessar:hover { background: #234a30; }
        .btn-acessar:disabled { opacity: 0.6; cursor: not-allowed; }
        .btn-cadastrar { display: block; width: 46%; padding: 14px; border-radius: 8px; background: #718096; color: #fff; font-size: 1rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.03em; text-align: center; text-decoration: none; }
        .btn-cadastrar:hover { background: #4a5568; color: #fff; }
        @media (max-width: 960px) {
            .login-left { display: none; }
            .login-right { flex: 1 1 100%; width: 100%; max-width: none; min-width: 0; }
        }
    </style>
</head>
<body>

<div class="login-wrap">
    <div class="login-left"></div>
    <div class="login-right">
        <div class="brand-block">
            <div class="logo"><img src="IMG/logomec.png" alt="TRATTO MECÂNICA"></div>
            <div class="brand-name">TRATTO MECÂNICA</div>
            <div class="login-title">Login</div>
        </div>
        <div id="message"></div>
        <form id="loginForm" class="login-form">
            <div class="form-group">
                <input type="email" id="email" required placeholder="E-mail">
            </div>
            <div class="form-group">
                <input type="password" id="password" required placeholder="Senha">
            </div>
            <button type="submit" id="btnEntrar" class="btn-acessar">Acessar</button>
        </form>
        <a href="cadastro.php" class="btn-cadastrar">Cadastrar</a>
    </div>
</div>

<script type="module">
  import { initializeApp } from "https://www.gstatic.com/firebasejs/10.9.0/firebase-app.js";
  import { getAuth, signInWithEmailAndPassword } from "https://www.gstatic.com/firebasejs/10.9.0/firebase-auth.js";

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

  const loginForm = document.getElementById('loginForm');
  const messageDiv = document.getElementById('message');
  const btnEntrar = document.getElementById('btnEntrar');

  loginForm.addEventListener('submit', (e) => {
    e.preventDefault();
    
    const email = document.getElementById('email').value;
    const password = document.getElementById('password').value;

    btnEntrar.disabled = true;
    btnEntrar.innerText = "Verificando...";
    messageDiv.style.display = "none";

    signInWithEmailAndPassword(auth, email, password)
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
                nome: user.displayName || ''
            })
        });
      })
      .then(response => {
          if (!response.ok) throw new Error('Falha na resposta do servidor');
          return response.json();
      })
      .then(data => {
        messageDiv.className = "success";
        messageDiv.innerText = "Login realizado! Entrando...";
        messageDiv.style.display = "block";
        
        setTimeout(() => {
            if (data.role === 'admin') {
                window.location.href = "PAINEL/painel_adm.php"; 
            } else {
                window.location.href = "PAINEL/painel_cliente.php"; 
            }
        }, 1200);
      })
      .catch((error) => {
        messageDiv.className = "error";
        messageDiv.style.display = "block";
        btnEntrar.disabled = false;
        btnEntrar.innerText = "Acessar";

        if (error.code === 'auth/invalid-credential' || error.code === 'auth/invalid-login-credentials' || error.code === 'auth/wrong-password') {
            messageDiv.innerText = "E-mail ou senha incorretos.";
        } else if (error.code === 'auth/user-not-found') {
            messageDiv.innerText = "Usuário não encontrado.";
        } else {
            messageDiv.innerText = "Erro: " + error.message;
        }
      });
  });
</script>

</body>
</html>
