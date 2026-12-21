(() => {
    'use strict';
    const el = (name) => document.getElementById('gdaily-pm-' + name);
    if (!el('dialog')) return;

    const config = window.GDailyPostMedia;
    const dialog = el('dialog');
    const form = document.getElementById('post');
    const content = document.getElementById('content');
    const title = document.getElementById('title');
    const featured = () => document.getElementById('_thumbnail_id')?.value;
    const initialFeatured = featured();
    let version = '', busy = false, changed = false, needsReload = false, loaded = false;
    let cleanup = [];

    function settings() {
        return {width: el('width').value, webp: el('webp').checked ? '1' : '0', quality: el('quality').value};
    }

    async function request(operation, data = {}) {
        const body = new URLSearchParams({action: 'gdaily_post_media', post: config.post, nonce: config.nonce, operation, ...data});
        const response = await fetch(config.url, {method: 'POST', credentials: 'same-origin', body});
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.data?.message || '操作失敗，請重新載入。');
        return result.data;
    }

    const choices = () => [...el('list').querySelectorAll('input[type=checkbox]:not([data-unavailable])')];
    const selected = () => choices().filter((input) => input.checked);
    const status = (message) => { el('status').textContent = message; };

    function controls() {
        const disabled = !dialog.open || busy || needsReload || !loaded;
        choices().forEach((input) => { input.disabled = disabled; });
        el('all').disabled = disabled || !choices().length;
        el('all').checked = choices().length > 0 && selected().length === choices().length;
        el('all').indeterminate = selected().length > 0 && !el('all').checked;
        el('apply').disabled = disabled || !selected().length;
        el('delete-old').hidden = !cleanup.length;
        el('delete-old').disabled = busy;
        el('delete-old').textContent = `刪除已替換的原圖（${cleanup.length}）`;
        el('close').disabled = busy;
        for (const name of ['width', 'webp', 'quality']) el(name).disabled = disabled;
        el('reload').hidden = !needsReload;
    }

    function render(rows) {
        el('list').replaceChildren();
        for (const row of rows) {
            const item = document.createElement('li');
            const label = document.createElement('label');
            const input = document.createElement('input');
            input.type = 'checkbox';
            input.value = row.id;
            if (!row.available) {
                input.disabled = true;
                input.dataset.unavailable = '1';
            }
            label.append(input);
            if (row.thumbnail) {
                const preview = document.createElement('img');
                preview.src = row.thumbnail;
                preview.width = 44;
                preview.height = 44;
                preview.alt = '';
                preview.loading = 'lazy';
                label.append(preview);
            }
            const description = [row.width ? row.width + ' px' : '', row.featured ? '特色圖片' : '', row.available ? '' : '無法處理'].filter(Boolean);
            const text = document.createElement('span');
            text.className = 'gdaily-pm-item-text';
            const name = document.createElement('span');
            name.className = 'gdaily-pm-item-name';
            name.textContent = row.title;
            const meta = document.createElement('span');
            meta.className = 'gdaily-pm-item-meta';
            meta.textContent = [`#${row.id}`, ...description].join(' · ');
            text.append(name, meta);
            label.append(text);
            item.append(label);
            el('list').append(item);
        }
    }

    function dirty() {
        return changed || featured() !== initialFeatured || window.tinymce?.get('content')?.isDirty() ||
            (content && content.value !== content.defaultValue) || (title && title.value !== title.defaultValue);
    }

    form?.addEventListener('change', (event) => {
        if (!dialog.contains(event.target)) changed = true;
    });
    el('open').addEventListener('click', async () => {
        dialog.showModal();
        if (needsReload) return;
        busy = true;
        loaded = false;
        cleanup = [];
        render([]);
        controls();
        status('正在載入文章媒體…');
        try {
            const result = await request('list');
            version = result.version;
            cleanup = result.cleanup;
            el('width').value = result.settings.width;
            el('webp').checked = result.settings.webp;
            el('quality').value = result.settings.quality;
            render(result.rows);
            loaded = true;
            status(result.rows.length ? '' : '這篇文章沒有原始寬度大於 800 px 的可列出圖片。');
        } catch (error) {
            status(error.message);
        } finally {
            busy = false;
            controls();
        }
    });
    async function remember() {
        if (!loaded || needsReload || !el('width').checkValidity() || !el('quality').checkValidity() ||
            !el('width').value || !el('quality').value) return;
        await request('settings', settings());
    }
    // A modal's backdrop dispatches pointer events to the dialog itself.
    // Require both press and release outside to avoid closing after a drag.
    const outsideDialog = (event) => {
        const rect = dialog.getBoundingClientRect();
        return event.target === dialog && (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom);
    };
    let pressedBackdrop = false;
    dialog.addEventListener('pointerdown', (event) => { pressedBackdrop = outsideDialog(event); });
    dialog.addEventListener('pointercancel', () => { pressedBackdrop = false; });
    dialog.addEventListener('click', (event) => {
        const shouldClose = pressedBackdrop && outsideDialog(event);
        pressedBackdrop = false;
        if (shouldClose && !busy) el('close').click();
    });
    dialog.addEventListener('cancel', (event) => {
        event.preventDefault();
        if (!busy) el('close').click();
    });
    el('close').addEventListener('click', async () => {
        if (needsReload) {
            window.location.reload();
            return;
        }
        const save = remember();
        busy = true;
        controls();
        try {
            await save;
            dialog.close();
        } catch (error) {
            status(error.message);
        } finally {
            busy = false;
            controls();
        }
    });
    el('reload').addEventListener('click', () => window.location.reload());
    el('all').addEventListener('change', () => {
        choices().forEach((input) => { input.checked = el('all').checked; });
        controls();
    });
    el('list').addEventListener('change', controls);
    controls();

    el('delete-old').addEventListener('click', async () => {
        if (dirty()) {
            status('請先儲存目前的文章變更，再刪除原圖。');
            return;
        }
        if (busy || !cleanup.length) return;
        busy = true;
        controls();
        if (!await window.GDailyConfirm({title: '刪除已替換的原圖', message: `要檢查並永久刪除這 ${cleanup.length} 張已替換的原圖嗎？會一併刪除原附件與縮圖。本文章的舊修訂可能無法再顯示原圖。`, confirmLabel: '永久刪除', destructive: true})) {
            busy = false;
            controls();
            return;
        }
        if (dirty()) {
            status('請先儲存目前的文章變更，再刪除原圖。');
            busy = false;
            controls();
            return;
        }
        const messages = [];
        for (const replacement of [...cleanup]) {
            try {
                const result = await request('delete_old', {version, attachment: replacement});
                messages.push(result.message);
                cleanup = cleanup.filter((id) => id !== replacement);
                needsReload = true;
            } catch (error) {
                messages.push(`新版 #${replacement}：${error.message}`);
            }
        }
        status(messages.join(' '));
        busy = false;
        controls();
    });

    el('apply').addEventListener('click', async () => {
        if (dirty()) {
            status('請先儲存目前的文章變更，再執行批次處理。');
            return;
        }
        if (!el('width').value || !el('quality').value ||
            !el('width').reportValidity() || !el('quality').reportValidity()) {
            status('請輸入有效的寬度及品質。');
            return;
        }
        const ids = selected().map((input) => input.value);
        const options = settings();
        let completed = 0;
        busy = true;
        controls();
        const errors = [];
        for (const [index, id] of ids.entries()) {
            status(`正在處理 ${index + 1} / ${ids.length}…`);
            try {
                const result = await request('convert', {...options, version, attachment: id});
                version = result.version;
                cleanup = result.cleanup;
                completed++;
            } catch (error) {
                errors.push(`#${id} ${error.message}`);
            }
        }
        needsReload = completed > 0;
        busy = false;
        status([`完成 ${completed} / ${ids.length} 張。`, ...errors, needsReload ? '請重新載入文章以查看新版圖片。' : ''].filter(Boolean).join(' '));
        controls();
    });
})();
