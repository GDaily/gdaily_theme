(() => {
    'use strict';
    const config = window.GDailyFrontendColors;
    const dialog = document.getElementById('gdaily-colors-dialog');
    if (!config || !dialog) return;
    const form = document.getElementById('gdaily-colors-form');
    const close = document.getElementById('gdaily-colors-close');
    const reset = document.getElementById('gdaily-colors-reset');
    const save = document.getElementById('gdaily-colors-save');
    const status = document.getElementById('gdaily-colors-status');
    const style = document.getElementById('gdaily-article-colors');
    const exampleTitle = document.getElementById('gdaily-colors-example-title');
    const exampleBackground = document.getElementById('gdaily-colors-example-bg');
    const fields = {};
    for (const name of ['base', 'light']) fields[name] = {
        text: document.getElementById(`gdaily-colors-${name}-text`),
        picker: document.getElementById(`gdaily-colors-${name}-picker`),
        autoButton: document.getElementById(`gdaily-colors-${name}-auto`),
        autoSwatch: document.getElementById(`gdaily-colors-${name}-auto-swatch`),
        autoLabel: document.getElementById(`gdaily-colors-${name}-auto-label`),
        autoAction: document.getElementById(`gdaily-colors-${name}-auto-action`),
        nodes: [...document.querySelectorAll(`[data-gdaily-color-${name}]`)],
        swatches: [...dialog.querySelectorAll(`[data-gdaily-palette="${name}"]`)],
    };
    let values = {...config.values};
    let version = config.version;
    let busy = false;
    let snapshot;
    function normalize(value) {
        value = String(value || '').trim();
        if (!value) return '';
        if (!/^#[0-9a-f]{6}$/i.test(value)) return null;
        return value.toLowerCase() === '#ffffff' ? '' : value.toLowerCase();
    }
    function rawAuto(name) {
        const value = String(values[name] || '').trim();
        return /^#[0-9a-f]{6}$/i.test(value) ? value.toLowerCase() : '';
    }
    function auto(name) { return normalize(rawAuto(name)) || ''; }
    function updateAuto(name, custom) {
        const field = fields[name];
        const color = rawAuto(name);
        field.autoSwatch.style.background = color || 'repeating-conic-gradient(#dcdcde 0% 25%, #fff 0% 50%) 0 / 8px 8px';
        field.autoLabel.textContent = color === '#ffffff' ? '#ffffff（不套用）' : (color || '尚未偵測到顏色');
        const active = custom === '';
        field.autoButton.setAttribute('aria-pressed', String(active));
        field.autoAction.textContent = active ? '使用中' : '還原';
    }
    function capture() {
        const nodes = {};
        for (const name of ['base', 'light']) nodes[name] = fields[name].nodes.map((node) => name === 'base' ? node.style.color : node.style.backgroundColor);
        return {nodes, css: style ? style.textContent : ''};
    }
    function restore() {
        if (!snapshot) return;
        for (const name of ['base', 'light']) fields[name].nodes.forEach((node, i) => {
            if (name === 'base') node.style.color = snapshot.nodes[name][i];
            else node.style.backgroundColor = snapshot.nodes[name][i];
        });
        if (style) style.textContent = snapshot.css;
    }
    function setup() {
        for (const name of ['base', 'light']) {
            const field = fields[name];
            const custom = normalize(values[`${name}_custom`]);
            field.text.value = custom === null ? values[`${name}_custom`] : custom;
            field.text.placeholder = auto(name) ? `自動 ${auto(name)}` : '使用自動色';
            field.picker.value = custom || auto(name) || (name === 'base' ? '#334155' : '#f8fafc');
            updateAuto(name, custom);
            field.swatches.forEach((button) => button.setAttribute('aria-pressed', String((custom || auto(name)) === button.dataset.color.toLowerCase())));
            field.text.setCustomValidity('');
        }
        exampleTitle.style.color = normalize(values.base_custom) || auto('base');
        exampleBackground.style.backgroundColor = normalize(values.light_custom) || auto('light');
    }
    function preview() {
        const colors = {};
        for (const name of ['base', 'light']) {
            const field = fields[name];
            const value = normalize(field.text.value);
            field.text.setCustomValidity(value === null ? '請輸入六位色碼，例如 #2563eb。' : '');
            if (value === null) {
                status.textContent = '請輸入六位色碼，例如 #2563eb。';
                return false;
            }
            colors[name] = value || auto(name);
        }
        for (const name of ['base', 'light']) {
            const field = fields[name];
            field.picker.value = colors[name] || (name === 'base' ? '#334155' : '#f8fafc');
            updateAuto(name, normalize(field.text.value));
            field.swatches.forEach((button) => button.setAttribute('aria-pressed', String(colors[name] === button.dataset.color.toLowerCase())));
            field.nodes.forEach((node) => {
                if (name === 'base') node.style.color = colors[name];
                else node.style.backgroundColor = colors[name];
            });
        }
        if (style) style.textContent = colors.base && colors.light
            ? `h2 { background-color: ${colors.light} !important; color: ${colors.base} !important; padding: 0.25rem 0.5rem; border-radius: 0.375rem; } h3 { color: ${colors.base} !important; }`
            : '';
        status.textContent = '預覽中，尚未儲存。';
        return true;
    }
    function setBusy(value) {
        busy = value;
        close.disabled = reset.disabled = save.disabled = value;
        for (const name of ['base', 'light']) {
            fields[name].text.disabled = fields[name].picker.disabled = value;
            fields[name].autoButton.disabled = value;
            fields[name].swatches.forEach((button) => { button.disabled = value; });
        }
    }
    document.addEventListener('click', (event) => {
        const link = event.target.closest('#wp-admin-bar-gdaily-frontend-colors a, #gdaily-colors-admin-open');
        if (!link) return;
        event.preventDefault();
        if (dialog.open) { dialog.focus(); return; }
        snapshot = capture();
        setup();
        status.textContent = '';
        dialog.show();
        fields.base.text.focus();
    });
    close.addEventListener('click', () => { if (!busy) { restore(); dialog.close(); } });
    dialog.addEventListener('cancel', (event) => { event.preventDefault(); if (!busy) close.click(); });
    reset.addEventListener('click', () => {
        for (const name of ['base', 'light']) fields[name].text.value = '';
        preview();
    });
    for (const name of ['base', 'light']) {
        fields[name].text.addEventListener('input', preview);
        fields[name].picker.addEventListener('input', () => { fields[name].text.value = fields[name].picker.value; preview(); });
        fields[name].autoButton.addEventListener('click', () => { fields[name].text.value = ''; preview(); });
        fields[name].swatches.forEach((button) => button.addEventListener('click', () => { fields[name].text.value = button.dataset.color; preview(); }));
    }
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy || !preview() || !form.reportValidity()) return;
        setBusy(true);
        status.textContent = '正在儲存…';
        try {
            const body = new URLSearchParams({action: 'gdaily_frontend_colors_save', post: config.post, nonce: config.nonce, version,
                base: normalize(fields.base.text.value), light: normalize(fields.light.text.value)});
            const response = await fetch(config.url, {method: 'POST', credentials: 'same-origin', body});
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.data?.message || '儲存失敗，請重新載入文章後再試。');
            values = result.data.values;
            version = result.data.version;
            setup();
            preview();
            snapshot = capture();
            status.textContent = result.data.changed && !result.data.purged
                ? '已儲存；未能自動清除頁面快取，訪客可能稍後才看到更新。'
                : '配色已儲存。';
        } catch (error) { status.textContent = error.message || '儲存失敗，請重新載入文章後再試。'; }
        finally { setBusy(false); }
    });
})();
