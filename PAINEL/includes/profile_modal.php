<div class="profile-modal-overlay" id="profileModalOverlay">
    <div class="profile-modal" onclick="event.stopPropagation()">
        <div class="profile-modal-header">
            <h3>Perfil</h3>
        </div>
        <div class="profile-modal-body">
            <div class="profile-field">
                <label>Nome</label>
                <input type="text" id="profile-nome" readonly>
            </div>
            <div class="profile-field">
                <label>E-mail</label>
                <input type="text" id="profile-email" readonly>
            </div>
            <div class="profile-field">
                <label>Telefone</label>
                <input type="tel" id="profile-telefone" placeholder="Adicione seu número">
            </div>
        </div>
        <div class="profile-modal-footer">
            <button type="button" class="btn btn-close" id="profileModalClose">Fechar</button>
            <button type="button" class="btn btn-save" id="profileModalSave">Salvar</button>
        </div>
    </div>
</div>
