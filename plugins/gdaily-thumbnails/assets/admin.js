(() => {
    const clear = document.getElementById('gdaily-thumb-clear');
    const regenerate = document.getElementById('gdaily-thumb-regenerate');
    const orphans = document.getElementById('gdaily-thumb-orphans');
    const progress = document.getElementById('gdaily-thumb-progress');
    const status = document.getElementById('gdaily-thumb-status');
    if (!clear || !regenerate || !orphans || !progress || !status) return;
    async function request(action, fields) {
        const body = new URLSearchParams({action, nonce: GDailyThumbnails.nonce, ...fields});
        const response = await fetch(GDailyThumbnails.url, {method: 'POST', credentials: 'same-origin', body});
        const data = await response.json();
        if (!response.ok || !data.success) throw new Error(data.data?.message || '處理失敗，請重新開始。');
        return data.data;
    }
    function display(result) {
        progress.hidden = false;
        progress.value = result.percent;
        const prefix = result.done ? '已完成' : '處理中';
        status.textContent = result.mode === 'regenerate' && result.phase === 'estimate'
            ? `估算中：${result.percent}%，已檢查 ${result.processed} / ${result.total} 篇文章。`
            : result.mode === 'regenerate' && result.phase === 'ready'
            ? `估算完成：一般文章 ${result.general} 篇，App 文章 ${result.app} 篇。`
            : result.mode === 'orphans'
            ? `${prefix}：${result.percent}%，已清除 ${result.processed} 個孤兒快取；${result.unknown} 個快取來源不明，已保留。`
            : result.mode === 'clear'
            ? `${prefix}：${result.percent}%，已清除 ${result.processed} 個圖片快取。`
            : `${prefix}：${result.percent}%，已處理 ${result.processed} / 約 ${result.total} 篇文章；${result.fallbacks} 個尺寸未產生快取。`;
    }
    async function run(mode) {
        const question = mode === 'orphans' ? '確定清除原附件已不存在的圖片快取？來源不明的快取會保留。' : '確定清除 GDaily 自訂圖片快取？';
        clear.disabled = regenerate.disabled = orphans.disabled = true;
        try {
            if (mode !== 'regenerate' && !await window.GDailyConfirm({title: '清除圖片快取', message: question, confirmLabel: '確認清除', destructive: true})) return;
            let result = await request('gdaily_thumbnails_start', {mode});
            const token = result.token;
            display(result);
            while (result.phase === 'estimate') {
                result = await request('gdaily_thumbnails_step', {token});
                display(result);
            }
            if (result.phase === 'ready') {
                const max = result.general * 2 + result.app * 3;
                if (!await window.GDailyConfirm({title: '確認預先產生圖片', message: `估算：一般文章 ${result.general} 篇、App 文章 ${result.app} 篇，最多檢查 ${max} 個尺寸。已有快取會沿用，共用圖片可能重複計算。確定開始？`, confirmLabel: '開始產生'})) {
                    status.textContent += ' 已取消產生。';
                    return;
                }
                result = await request('gdaily_thumbnails_confirm', {token});
                display(result);
            }
            while (!result.done) {
                result = await request('gdaily_thumbnails_step', {token});
                display(result);
            }
        } catch (error) {
            status.textContent = error.message || '處理失敗，請重新開始。';
        } finally { clear.disabled = regenerate.disabled = orphans.disabled = false; }
    }
    clear.addEventListener('click', () => run('clear'));
    orphans.addEventListener('click', () => run('orphans'));
    regenerate.addEventListener('click', () => run('regenerate'));
})();
