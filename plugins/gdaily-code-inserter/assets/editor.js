(function () {
    'use strict';
    var languages = [['auto','自動偵測'],['plaintext','純文字'],['bash','Shell / Bash'],['c','C'],['cpp','C++'],['csharp','C#'],['css','CSS'],['go','Go'],['java','Java'],['javascript','JavaScript'],['json','JSON'],['php','PHP'],['python','Python'],['rust','Rust'],['sql','SQL'],['typescript','TypeScript'],['xml','HTML / XML'],['yaml','YAML']];
    var formatterFiles = {};
    var formatters = {
        javascript: {parser: 'babel', plugins: ['babel', 'estree']},
        json: {parser: 'json', plugins: ['babel', 'estree']},
        typescript: {parser: 'typescript', plugins: ['typescript', 'estree']},
        css: {parser: 'css', plugins: ['postcss']},
        xml: {parser: 'html', plugins: ['html']},
        yaml: {parser: 'yaml', plugins: ['yaml']}
    };
    function loadFormatterFile(path) {
        if (formatterFiles[path]) { return formatterFiles[path]; }
        formatterFiles[path] = new Promise(function (resolve, reject) {
            var script = document.createElement('script');
            script.src = window.gdailyCodeInserter.formatterUrl + path;
            script.onload = resolve;
            script.onerror = function () { delete formatterFiles[path]; script.remove(); reject(new Error('格式化工具載入失敗')); };
            document.head.appendChild(script);
        });
        return formatterFiles[path];
    }
    tinymce.PluginManager.add('gdaily_code_inserter', function (editor) {
        editor.addButton('gdaily_code_inserter', {
            text: '插入程式碼', icon: false, tooltip: '插入多行程式碼',
            onclick: function () {
                var overlay = document.createElement('div');
                overlay.className = 'gdaily-code-modal';
                overlay.innerHTML = '<div class="gdaily-code-dialog" role="dialog" aria-modal="true" aria-labelledby="gdaily-code-title">' +
                    '<div class="gdaily-code-header"><h2 id="gdaily-code-title">插入程式碼</h2><button type="button" class="gdaily-code-close" aria-label="關閉">×</button></div>' +
                    '<div class="gdaily-code-body"><label for="gdaily-code-title-input">標題</label><input id="gdaily-code-title-input" type="text" maxlength="120" placeholder="例如 schema.prisma（留空顯示「代碼」）">' +
                    '<label for="gdaily-code-tag">標籤</label><input id="gdaily-code-tag" type="text" maxlength="40" placeholder="例如 Prisma（選填）">' +
                    '<label for="gdaily-code-language">高亮語言</label><select id="gdaily-code-language"></select>' +
                    '<label class="gdaily-code-line-option"><input type="checkbox" class="gdaily-code-lines"> 顯示行號</label>' +
                    '<label for="gdaily-code-input">程式碼</label><textarea id="gdaily-code-input" spellcheck="false" placeholder="在此貼上程式碼，保留原有換行與縮排"></textarea>' +
                    '<div class="gdaily-code-format-tools"><button type="button" class="button gdaily-code-format">格式化排版</button><button type="button" class="button gdaily-code-undo-format" disabled>還原格式化</button><span class="gdaily-code-format-status" aria-live="polite">支援 JavaScript、TypeScript、JSON、HTML、CSS、YAML</span></div>' +
                    '<div class="gdaily-code-preview-header"><span>高亮預覽</span><span class="gdaily-code-status" aria-live="polite"></span></div><pre class="gdaily-code-preview"><code></code></pre></div>' +
                    '<div class="gdaily-code-actions"><button type="button" class="button gdaily-code-cancel">取消</button><button type="button" class="button button-primary gdaily-code-insert">插入文章</button></div></div>';
                document.body.appendChild(overlay);
                var input = overlay.querySelector('textarea'), select = overlay.querySelector('select');
                var preview = overlay.querySelector('pre code'), status = overlay.querySelector('.gdaily-code-status');
                var timer, requestId = 0, detected = null, formatUndo = null;
                var formatButton = overlay.querySelector('.gdaily-code-format');
                var undoButton = overlay.querySelector('.gdaily-code-undo-format');
                var formatStatus = overlay.querySelector('.gdaily-code-format-status');
                languages.forEach(function (language) {
                    var option = document.createElement('option');
                    option.value = language[0]; option.textContent = language[1]; select.appendChild(option);
                });
                function close() {
                    clearTimeout(timer); document.removeEventListener('keydown', onKeydown); overlay.remove(); editor.focus();
                }
                function onKeydown(event) { if (event.key === 'Escape') { close(); } }
                function updatePreview() {
                    var id = ++requestId, code = input.value;
                    preview.textContent = code;
                    if (!code) { status.textContent = ''; return; }
                    if (!window.gdailyCodeInserter) { status.textContent = '無法載入預覽設定'; return; }
                    status.textContent = '處理中…';
                    var data = new URLSearchParams({action: 'gdaily_code_highlight', nonce: window.gdailyCodeInserter.nonce, code: code, language: select.value});
                    fetch(window.gdailyCodeInserter.ajaxUrl, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'}, body: data.toString()})
                        .then(function (response) { return response.json(); })
                        .then(function (result) {
                            if (id !== requestId) { return; }
                            if (!result.success) { status.textContent = (result.data && result.data.message) || '預覽失敗'; return; }
                            preview.innerHTML = result.data.html; status.textContent = '語言：' + result.data.language;
                            detected = {code: code, language: result.data.language};
                        }).catch(function () { if (id === requestId) { status.textContent = '預覽失敗'; } });
                }
                function schedulePreview() { clearTimeout(timer); ++requestId; timer = setTimeout(updatePreview, 450); }
                input.addEventListener('input', function () {
                    if (formatUndo && input.value !== formatUndo.formatted) { formatUndo = null; undoButton.disabled = true; }
                    schedulePreview();
                });
                select.addEventListener('change', schedulePreview);
                formatButton.addEventListener('click', function () {
                    var code = input.value;
                    if (!code) { input.focus(); return; }
                    if (!window.gdailyCodeInserter || !window.gdailyCodeInserter.formatterUrl) { formatStatus.textContent = '無法載入格式化設定'; return; }
                    var language = select.value;
                    if (language === 'auto') {
                        if (!detected || detected.code !== code) { formatStatus.textContent = '請等待語言偵測完成，或手動選擇語言'; return; }
                        language = detected.language;
                    }
                    var formatter = formatters[language];
                    if (!formatter) { formatStatus.textContent = '此語言目前不支援格式化，內容未更改'; return; }
                    if (language === 'xml' && /^\s*<\?xml\b/i.test(code)) { formatStatus.textContent = '格式化僅支援 HTML，不支援 XML 文件；內容未更改'; return; }
                    formatButton.disabled = true; input.disabled = true; select.disabled = true; insertButton.disabled = true;
                    formatStatus.textContent = '正在格式化…';
                    loadFormatterFile('standalone.js').then(function () {
                        return Promise.all(formatter.plugins.map(function (plugin) { return loadFormatterFile('plugins/' + plugin + '.js'); }));
                    }).then(function () {
                        return window.prettier.format(code, {parser: formatter.parser, plugins: formatter.plugins.map(function (plugin) { return window.prettierPlugins[plugin]; })});
                    }).then(function (formatted) {
                        if (!overlay.isConnected) { return; }
                        formatUndo = {original: code, formatted: formatted};
                        input.value = formatted; undoButton.disabled = false;
                        formatStatus.textContent = '格式化完成，可還原原始內容';
                        schedulePreview();
                    }).catch(function (error) {
                        if (overlay.isConnected) { formatStatus.textContent = '格式化失敗：' + (error.message || '請檢查程式碼語法').split('\n')[0]; }
                    }).finally(function () {
                        if (overlay.isConnected) { formatButton.disabled = false; input.disabled = false; select.disabled = false; insertButton.disabled = false; }
                    });
                });
                undoButton.addEventListener('click', function () {
                    if (!formatUndo || input.value !== formatUndo.formatted) { return; }
                    input.value = formatUndo.original; formatUndo = null; undoButton.disabled = true;
                    formatStatus.textContent = '已還原格式化前的內容'; schedulePreview();
                });
                overlay.querySelector('.gdaily-code-close').addEventListener('click', close);
                overlay.querySelector('.gdaily-code-cancel').addEventListener('click', close);
                overlay.addEventListener('click', function (event) { if (event.target === overlay) { close(); } });
                document.addEventListener('keydown', onKeydown);
                var insertButton = overlay.querySelector('.gdaily-code-insert');
                insertButton.addEventListener('click', function () {
                    var code = input.value.replace(/\r\n?/g, '\n');
                    if (!code) { input.focus(); return; }
                    if (!window.gdailyCodeInserter) { status.textContent = '無法載入高亮設定，請重新整理頁面'; return; }
                    var language = select.value, showLines = overlay.querySelector('.gdaily-code-lines').checked;
                    var title = overlay.querySelector('#gdaily-code-title-input').value.trim();
                    var tag = overlay.querySelector('#gdaily-code-tag').value.trim();
                    var data = new URLSearchParams({action: 'gdaily_code_highlight', nonce: window.gdailyCodeInserter.nonce, code: code, language: language});
                    insertButton.disabled = true;
                    input.disabled = true;
                    select.disabled = true;
                    overlay.querySelector('.gdaily-code-lines').disabled = true;
                    status.textContent = '正在產生高亮…';
                    fetch(window.gdailyCodeInserter.ajaxUrl, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'}, body: data.toString()})
                        .then(function (response) { return response.json(); })
                        .then(function (result) {
                            if (!overlay.isConnected) { return; }
                            if (!result.success) { throw new Error((result.data && result.data.message) || '高亮處理失敗'); }
                            var pre = document.createElement('pre');
                            pre.className = 'gdaily-code-block' + (showLines ? ' gdaily-code-numbered' : '');
                            if (title) { pre.setAttribute('data-gdaily-title', title); }
                            if (tag) { pre.setAttribute('data-gdaily-tag', tag); }
                            var block = document.createElement('code');
                            block.className = 'language-' + language;
                            block.innerHTML = result.data.html;
                            pre.appendChild(block);
                            close();
                            editor.insertContent(pre.outerHTML);
                        }).catch(function (error) {
                            status.textContent = error.message || '高亮處理失敗，請重試';
                            insertButton.disabled = false; input.disabled = false; select.disabled = false;
                            overlay.querySelector('.gdaily-code-lines').disabled = false;
                        });
                });
                input.focus();
            }
        });
    });
}());
