(function () {
    'use strict';

    function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        }
        var input = document.createElement('textarea');
        input.value = text;
        input.setAttribute('readonly', '');
        input.style.position = 'fixed';
        input.style.left = '-9999px';
        document.body.appendChild(input);
        input.select();
        var copied = document.execCommand('copy');
        input.remove();
        return copied ? Promise.resolve() : Promise.reject(new Error('copy failed'));
    }

    document.querySelectorAll('.entry-content pre.gdaily-code-block').forEach(function (pre) {
        var code = pre.querySelector(':scope > code');
        if (!code) { return; }

        var shell = document.createElement('div');
        shell.className = 'gdaily-code-shell';
        var toolbar = document.createElement('div');
        toolbar.className = 'gdaily-code-toolbar';
        var heading = document.createElement('div');
        heading.className = 'gdaily-code-heading';
        var label = document.createElement('span');
        label.className = 'gdaily-code-title';
        label.textContent = pre.getAttribute('data-gdaily-title') || '代碼';
        heading.appendChild(label);
        var tagText = pre.getAttribute('data-gdaily-tag');
        if (tagText) {
            var tag = document.createElement('span');
            tag.className = 'gdaily-code-tag';
            tag.textContent = tagText;
            heading.appendChild(tag);
        }
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'gdaily-code-copy';
        button.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="12" height="12" rx="2"></rect><path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1"></path></svg><span>複製</span>';
        var buttonLabel = button.querySelector('span');
        button.setAttribute('aria-label', '複製程式碼');
        button.setAttribute('aria-live', 'polite');
        toolbar.appendChild(heading);
        toolbar.appendChild(button);
        pre.parentNode.insertBefore(shell, pre);
        shell.appendChild(toolbar);
        shell.appendChild(pre);

        if (pre.classList.contains('gdaily-code-numbered')) {
            var gutter = document.createElement('span');
            gutter.className = 'gdaily-code-gutter';
            gutter.setAttribute('aria-hidden', 'true');
            var count = code.textContent.split('\n').length;
            var numbers = [];
            for (var i = 1; i <= count; i++) { numbers.push(i); }
            gutter.textContent = numbers.join('\n');
            pre.insertBefore(gutter, code);
        }

        button.addEventListener('click', function () {
            copyText(code.textContent).then(function () {
                buttonLabel.textContent = '已複製';
                window.setTimeout(function () { buttonLabel.textContent = '複製'; }, 1800);
            }).catch(function () {
                buttonLabel.textContent = '複製失敗';
                window.setTimeout(function () { buttonLabel.textContent = '複製'; }, 1800);
            });
        });
    });
}());
