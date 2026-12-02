<dialog
    class="admin-logout-dialog"
    data-admin-logout-dialog
    aria-labelledby="admin-logout-title"
    aria-describedby="admin-logout-description"
>
    <div class="admin-logout-dialog-card">
        <div class="admin-logout-dialog-top">
            <span class="admin-logout-icon-tile" aria-hidden="true">
                <svg viewBox="0 0 24 24"><path d="M10 4H5.5A1.5 1.5 0 0 0 4 5.5v13A1.5 1.5 0 0 0 5.5 20H10"/><path d="M14 16l4-4-4-4M18 12H9"/></svg>
            </span>
            <button class="admin-logout-close" type="button" data-close-admin-logout aria-label="Tutup dialog">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </div>
        <div class="admin-logout-dialog-copy">
            <h2 id="admin-logout-title">Keluar dari BeliPas Admin?</h2>
            <p id="admin-logout-description">Anda akan mengakhiri sesi administrator saat ini.</p>
        </div>
        <div class="admin-logout-dialog-actions">
            <button class="admin-button admin-button-outline" type="button" data-close-admin-logout>Batal</button>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="admin-button admin-button-danger" type="submit">Ya, Logout</button>
            </form>
        </div>
    </div>
</dialog>
