(function () {
    'use strict';

    tinymce.PluginManager.add('gd_url_box', function (editor) {
        editor.addButton('gd_url_box_button', {
            text: '相關文章', icon: false, tooltip: '插入相關文章',
            onclick: function () {
                var overlay = document.createElement('div');
                overlay.className = 'gdaily-related-modal';
                overlay.innerHTML = '<div class="gdaily-related-dialog" role="dialog" aria-modal="true" aria-labelledby="gdaily-related-title">' +
                    '<div class="gdaily-related-header"><h2 id="gdaily-related-title">插入相關文章</h2><button type="button" class="gdaily-related-close" aria-label="關閉">×</button></div>' +
                    '<div class="gdaily-related-body"><label for="gdaily-related-input">文章網址或 ID</label>' +
                    '<input id="gdaily-related-input" type="text" autocomplete="off" placeholder="貼上 GDaily 文章網址，或輸入文章 ID">' +
                    '<p class="gdaily-related-help">僅支援本站已公開的文章，輸入後會自動辨識。</p>' +
                    '<div class="gdaily-related-result" aria-live="polite">輸入文章網址或 ID 後顯示文章標題</div></div>' +
                    '<div class="gdaily-related-actions"><button type="button" class="button gdaily-related-cancel">取消</button>' +
                    '<button type="button" class="button button-primary gdaily-related-insert" disabled>插入文章</button></div></div>';
                document.body.appendChild(overlay);
                var input = overlay.querySelector('#gdaily-related-input');
                var resultBox = overlay.querySelector('.gdaily-related-result');
                var insert = overlay.querySelector('.gdaily-related-insert');
                var timer, requestId = 0, selectedId = 0;

                function close() {
                    clearTimeout(timer);
                    ++requestId;
                    document.removeEventListener('keydown', onKeydown);
                    overlay.remove();
                    editor.focus();
                }
                function onKeydown(event) { if (event.key === 'Escape') { close(); } }
                function reset(message) {
                    selectedId = 0;
                    insert.disabled = true;
                    resultBox.textContent = message;
                    resultBox.classList.remove('is-found');
                }
                function lookup() {
                    var query = input.value.trim(), id = ++requestId;
                    if (!query) { reset('輸入文章網址或 ID 後顯示文章標題'); return; }
                    if (!window.gdailyRelatedArticles) { reset('無法載入設定，請重新整理頁面'); return; }
                    reset('正在辨識文章…');
                    var data = new URLSearchParams({action: 'gdaily_related_lookup', nonce: window.gdailyRelatedArticles.nonce, input: query});
                    fetch(window.gdailyRelatedArticles.ajaxUrl, {
                        method: 'POST', credentials: 'same-origin',
                        headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'}, body: data.toString()
                    }).then(function (response) { return response.json(); }).then(function (result) {
                        if (id !== requestId || !overlay.isConnected) { return; }
                        if (!result.success) { reset((result.data && result.data.message) || '無法取得文章'); return; }
                        selectedId = Number(result.data.id);
                        if (!Number.isSafeInteger(selectedId) || selectedId <= 0) { reset('無法辨識文章 ID'); return; }
                        resultBox.textContent = result.data.title || '（無標題）';
                        resultBox.classList.add('is-found');
                        insert.disabled = false;
                    }).catch(function () {
                        if (id === requestId && overlay.isConnected) { reset('文章查詢失敗，請稍後再試'); }
                    });
                }
                input.addEventListener('input', function () {
                    clearTimeout(timer);
                    ++requestId;
                    reset('輸入文章網址或 ID 後顯示文章標題');
                    timer = setTimeout(lookup, 450);
                });
                input.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter') { event.preventDefault(); clearTimeout(timer); lookup(); }
                });
                overlay.querySelector('.gdaily-related-close').addEventListener('click', close);
                overlay.querySelector('.gdaily-related-cancel').addEventListener('click', close);
                overlay.addEventListener('click', function (event) { if (event.target === overlay) { close(); } });
                document.addEventListener('keydown', onKeydown);
                insert.addEventListener('click', function () {
                    if (!selectedId) { return; }
                    var shortcode = '[url_box postid="' + selectedId + '"]';
                    close();
                    editor.insertContent(shortcode);
                });
                input.focus();
            }
        });
    });
}());
