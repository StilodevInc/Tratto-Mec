import { initializeApp } from "https://www.gstatic.com/firebasejs/10.9.0/firebase-app.js";
import { getAuth, onAuthStateChanged } from "https://www.gstatic.com/firebasejs/10.9.0/firebase-auth.js";

function getInitials(name) {
    if (!name || typeof name !== 'string') return '?';
    const parts = name.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) return '?';
    if (parts.length === 1) return parts[0].charAt(0).toUpperCase();
    return (parts[0].charAt(0) + parts[parts.length - 1].charAt(0)).toUpperCase();
}

function updateAvatar(name) {
    const el = document.getElementById('user-avatar-initials');
    if (el) el.textContent = getInitials(name || '');
}

function takeuser(){

        const firebaseConfig = {
            apiKey: "AIzaSyC642PXZVjV96ORWO3qMcuEYe0lIMdIE9Q",
            authDomain: "mec-projeto-65861.firebaseapp.com",
            projectId: "mec-projeto-65861",
            storageBucket: "mec-projeto-65861.firebasestorage.app",
            messagingSenderId: "625687541988",
            appId: "1:625687541988:web:fc82f6cb314ecc380c14f1"
        };

        const app = initializeApp(firebaseConfig);
        const auth = getAuth(app);
        
        onAuthStateChanged(auth, (user) => {
            if (user) {
                // Fetch user name from MySQL
                fetch(`get_user_info.php?uid=${user.uid}`)
                    .then(response => response.json())
                    .then(data => {
                        let displayName = '';
                        if (data.status === 'success' && data.nome) {
                            displayName = data.nome;
                        } else {
                            displayName = user.displayName || user.email;
                        }
                        document.getElementById('user-name-display').innerText = displayName;
                        if (document.getElementById('welcome-name')) {
                            document.getElementById('welcome-name').innerText = displayName;
                        }
                        updateAvatar(displayName);
                    })
                    .catch(() => {
                        const fallback = user.displayName || user.email;
                        document.getElementById('user-name-display').innerText = fallback;
                        if (document.getElementById('welcome-name')) {
                            document.getElementById('welcome-name').innerText = fallback;
                        }
                        updateAvatar(fallback);
                    });
                
                document.body.classList.remove('hidden');
            } else {
                window.location.href = "../index.php";
            }
        });

        // Logout é tratado pelo profile_menu.js
}
takeuser();