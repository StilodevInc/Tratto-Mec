function initProfileMenu() {
    const wrap = document.querySelector('.profile-dropdown-wrap');
    if (!wrap) return;

    const trigger = wrap.querySelector('.profile-trigger');
    const menu = wrap.querySelector('.profile-menu');
    if (!trigger || !menu) return;

    // Toggle menu on avatar click
    trigger.addEventListener('click', (e) => {
        e.stopPropagation();
        menu.classList.toggle('open');
    });

    // Close on outside click
    document.addEventListener('click', () => menu.classList.remove('open'));

    // Perfil - open modal
    const perfilBtn = menu.querySelector('[data-action="perfil"]');
    if (perfilBtn) {
        perfilBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            menu.classList.remove('open');
            document.body.classList.remove('sidebar-open');
            openProfileModal();
        });
    }

    // Sair - logout via Firebase
    const sairBtn = menu.querySelector('[data-action="logout"]');
    if (sairBtn) {
        sairBtn.id = 'btnLogout';
        sairBtn.addEventListener('click', async (e) => {
            e.stopPropagation();
            menu.classList.remove('open');
            document.body.classList.remove('sidebar-open');
            try {
                const { initializeApp, getApp } = await import("https://www.gstatic.com/firebasejs/10.9.0/firebase-app.js");
                const { getAuth, signOut } = await import("https://www.gstatic.com/firebasejs/10.9.0/firebase-auth.js");
                const firebaseConfig = { apiKey: "AIzaSyC642PXZVjV96ORWO3qMcuEYe0lIMdIE9Q", authDomain: "mec-projeto-65861.firebaseapp.com", projectId: "mec-projeto-65861", storageBucket: "mec-projeto-65861.firebasestorage.app", messagingSenderId: "625687541988", appId: "1:625687541988:web:fc82f6cb314ecc380c14f1" };
                let app; try { app = getApp(); } catch (_) { app = null; }
                app = app || initializeApp(firebaseConfig);
                await signOut(getAuth(app));
                window.location.href = "../index.php";
            } catch (_) {
                window.location.href = "logout.php";
            }
        });
    }
}

function openProfileModal() {
    const overlay = document.getElementById('profileModalOverlay');
    if (!overlay) return;

    overlay.classList.add('open');
    loadProfileData();
}

function closeProfileModal() {
    const overlay = document.getElementById('profileModalOverlay');
    if (overlay) overlay.classList.remove('open');
}

async function loadProfileData() {
    try {
        const { initializeApp, getApp } = await import("https://www.gstatic.com/firebasejs/10.9.0/firebase-app.js");
        const { getAuth } = await import("https://www.gstatic.com/firebasejs/10.9.0/firebase-auth.js");
        const firebaseConfig = { apiKey: "AIzaSyC642PXZVjV96ORWO3qMcuEYe0lIMdIE9Q", authDomain: "mec-projeto-65861.firebaseapp.com", projectId: "mec-projeto-65861", storageBucket: "mec-projeto-65861.firebasestorage.app", messagingSenderId: "625687541988", appId: "1:625687541988:web:fc82f6cb314ecc380c14f1" };
        let app; try { app = getApp(); } catch (_) { app = null; }
        app = app || initializeApp(firebaseConfig);
        const user = getAuth(app).currentUser;
        if (!user) return;
        const r = await fetch(`get_user_info.php?uid=${user.uid}`);
        const data = await r.json();
        const nomeEl = document.getElementById('profile-nome');
        const emailEl = document.getElementById('profile-email');
        const telEl = document.getElementById('profile-telefone');
        if (nomeEl) nomeEl.value = (data.nome || user.displayName || document.getElementById('user-name-display')?.innerText || '').trim();
        if (emailEl) emailEl.value = (user.email || data.email || '').trim();
        if (telEl) telEl.value = (data.telefone || '').trim();
    } catch (e) {
        const nomeEl = document.getElementById('profile-nome');
        const emailEl = document.getElementById('profile-email');
        if (nomeEl) nomeEl.value = document.getElementById('user-name-display')?.innerText || '';
        if (emailEl) emailEl.value = '';
    }
}

async function saveProfile() {
    try {
        const { initializeApp, getApp } = await import("https://www.gstatic.com/firebasejs/10.9.0/firebase-app.js");
        const { getAuth } = await import("https://www.gstatic.com/firebasejs/10.9.0/firebase-auth.js");
        const app = getApp() || initializeApp({
            apiKey: "AIzaSyC642PXZVjV96ORWO3qMcuEYe0lIMdIE9Q",
            authDomain: "mec-projeto-65861.firebaseapp.com",
            projectId: "mec-projeto-65861",
            storageBucket: "mec-projeto-65861.firebasestorage.app",
            messagingSenderId: "625687541988",
            appId: "1:625687541988:web:fc82f6cb314ecc380c14f1"
        });
        const user = getAuth(app).currentUser;
        if (!user) return;
        const telefone = document.getElementById('profile-telefone')?.value?.trim() || '';
        const r = await fetch('update_profile.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ uid: user.uid, telefone })
        });
        const data = await r.json();
        if (data.status === 'success') closeProfileModal();
        else alert(data.message || 'Erro ao salvar');
    } catch (e) {
        alert('Erro ao salvar');
    }
}

document.addEventListener('DOMContentLoaded', () => {
    initProfileMenu();

    // Profile modal close
    document.getElementById('profileModalOverlay')?.addEventListener('click', (e) => {
        if (e.target === e.currentTarget) closeProfileModal();
    });
    document.getElementById('profileModalClose')?.addEventListener('click', closeProfileModal);
    document.getElementById('profileModalSave')?.addEventListener('click', saveProfile);
});

export { closeProfileModal, openProfileModal };
