const settingsRoot = document.querySelector('[data-user-settings]');

if (settingsRoot) {
    const initialTrackedIds = JSON.parse(settingsRoot.dataset.initialTracked || '[]');
    let trackedIds = new Set(initialTrackedIds);
    let savedTrackedIds = new Set(initialTrackedIds);
    let savedHorizon = ['3', '7'].includes(settingsRoot.dataset.initialHorizon) ? settingsRoot.dataset.initialHorizon : '3';
    let draftTrackedIds = new Set(trackedIds);
    const chips = [...settingsRoot.querySelectorAll('[data-watch-chip]')];
    const options = [...document.querySelectorAll('[data-watch-option]')];
    const countLabel = settingsRoot.querySelector('[data-watch-count]');
    const liveMessage = settingsRoot.querySelector('[data-settings-live]');
    const dialogLiveMessage = document.querySelector('[data-dialog-live]');
    const dialog = document.querySelector('[data-commodity-dialog]');

    const announce = (message, target = liveMessage) => {
        if (!target) return;

        target.textContent = message;
        target.hidden = false;
    };

    const syncOptions = (selectedIds) => {
        options.forEach((option) => {
            option.checked = selectedIds.has(option.value);
        });
    };

    const render = () => {
        chips.forEach((chip) => {
            chip.hidden = !trackedIds.has(chip.dataset.watchChip);
        });

        if (countLabel) countLabel.textContent = `${trackedIds.size} Dipilih`;
        syncOptions(trackedIds);
    };

    const closeDialog = () => {
        if (dialog?.open) dialog.close();
        draftTrackedIds = new Set(trackedIds);
        syncOptions(draftTrackedIds);
        if (dialogLiveMessage) dialogLiveMessage.hidden = true;
    };

    settingsRoot.querySelectorAll('[data-watch-chip]').forEach((chip) => {
        chip.addEventListener('click', () => {
            if (trackedIds.size <= 1) {
                announce('Pilih minimal satu komoditas pantauan.');
                return;
            }

            trackedIds.delete(chip.dataset.watchChip);
            render();
            announce(`${chip.querySelector('span')?.textContent ?? 'Komoditas'} dilepas dari daftar pantauan. Simpan untuk menerapkan perubahan.`);
        });
    });

    settingsRoot.querySelector('[data-open-commodity-dialog]')?.addEventListener('click', () => {
        if (!dialog) return;

        draftTrackedIds = new Set(trackedIds);
        syncOptions(draftTrackedIds);
        if (dialogLiveMessage) dialogLiveMessage.hidden = true;
        dialog.showModal();
    });

    options.forEach((option) => {
        option.addEventListener('change', () => {
            if (option.checked) draftTrackedIds.add(option.value);
            else draftTrackedIds.delete(option.value);
        });
    });

    document.querySelector('[data-apply-watch]')?.addEventListener('click', () => {
        if (draftTrackedIds.size < 1) {
            announce('Pilih minimal satu komoditas sebelum menerapkan pilihan.', dialogLiveMessage);
            return;
        }

        trackedIds = new Set(draftTrackedIds);
        render();
        closeDialog();
        announce('Pilihan komoditas diterapkan. Simpan Pengaturan untuk menyimpan perubahan.');
    });

    document.querySelectorAll('[data-close-commodity-dialog]').forEach((button) => {
        button.addEventListener('click', closeDialog);
    });

    dialog?.addEventListener('click', (event) => {
        if (event.target === dialog) closeDialog();
    });

    settingsRoot.querySelector('[data-reset-tracked]')?.addEventListener('click', () => {
        trackedIds = new Set(savedTrackedIds);
        draftTrackedIds = new Set(trackedIds);
        const horizonSelect = settingsRoot.querySelector('[data-forecast-horizon]');
        if (horizonSelect) horizonSelect.value = savedHorizon;
        render();
        announce('Perubahan yang belum disimpan telah dibatalkan.');
    });

    const saveSettings = async (event) => {
        event.preventDefault();
        const settingsEndpoint = settingsRoot.dataset.settingsEndpoint;
        const csrf = settingsRoot.dataset.settingsCsrf;
        const horizonSelect = settingsRoot.querySelector('[data-forecast-horizon]');
        const saveButton = settingsRoot.querySelector('[data-preview-save]');
        const endpoint = settingsRoot.dataset.watchlistEndpoint;
        const token = csrf || settingsRoot.dataset.watchlistCsrf;

        if (!['3', '7'].includes(horizonSelect?.value)) {
            announce('Pilih jangka waktu 3 atau 7 hari.');
            return;
        }

        if (saveButton) saveButton.disabled = true;
        try {
            const settingsResponse = await fetch(settingsEndpoint, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': token,
                },
                body: JSON.stringify({ forecast_horizon: Number(horizonSelect.value) }),
            });
            const settingsPayload = await settingsResponse.json().catch(() => ({}));
            if (!settingsResponse.ok) throw new Error(settingsPayload.message ?? Object.values(settingsPayload.errors ?? {}).flat()[0] ?? 'Gagal menyimpan jangka waktu perkiraan.');
            savedHorizon = horizonSelect.value;

            if (endpoint && token) {
                const watchlistResponse = await fetch(endpoint, {
                    method: 'PUT',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({ commodity_codes: [...trackedIds] }),
                });
                const watchlistPayload = await watchlistResponse.json().catch(() => ({}));
                if (!watchlistResponse.ok) throw new Error(`${settingsPayload.message} Namun daftar pantauan gagal disimpan: ${watchlistPayload.message ?? 'silakan coba lagi.'}`);
                savedTrackedIds = new Set(trackedIds);
            }

            announce(endpoint ? 'Pengaturan dan komoditas pantauan berhasil disimpan.' : `${settingsPayload.message} Komoditas pantauan masih berupa pratinjau karena penyimpanannya belum tersedia.`);
        } catch (error) {
            announce(error instanceof Error ? error.message : 'Terjadi kesalahan saat menyimpan pengaturan. Periksa koneksi, lalu coba lagi.');
        } finally {
            if (saveButton) saveButton.disabled = false;
        }
    };

    settingsRoot.querySelector('[data-settings-form]')?.addEventListener('submit', saveSettings);

    settingsRoot.querySelector('[data-settings-support]')?.addEventListener('click', () => {
        announce('Kontak pendamping belum tersedia pada MVP v1.');
    });

    render();
}
