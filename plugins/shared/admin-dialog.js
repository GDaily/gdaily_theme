(() => {
    'use strict';
    window.GDailyConfirm = ({title = '請確認操作', message, confirmLabel = '確認', destructive = false}) => new Promise((resolve) => {
        const previous = document.activeElement;
        const dialog = document.createElement('dialog');
        dialog.className = 'gdaily-confirm-dialog';
        dialog.setAttribute('aria-labelledby', 'gdaily-confirm-title');
        dialog.setAttribute('aria-describedby', 'gdaily-confirm-message');
        const heading = document.createElement('h2');
        heading.id = 'gdaily-confirm-title';
        heading.textContent = title;
        const description = document.createElement('p');
        description.id = 'gdaily-confirm-message';
        description.textContent = message;
        const actions = document.createElement('div');
        actions.className = 'gdaily-confirm-actions';
        const cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'button';
        cancel.textContent = '取消';
        const confirm = document.createElement('button');
        confirm.type = 'button';
        confirm.className = destructive ? 'button gdaily-confirm-danger' : 'button button-primary';
        confirm.textContent = confirmLabel;
        actions.append(cancel, confirm);
        dialog.append(heading, description, actions);
        document.body.append(dialog);
        let accepted = false;
        cancel.addEventListener('click', () => dialog.close());
        confirm.addEventListener('click', () => { accepted = true; dialog.close(); });
        dialog.addEventListener('close', () => {
            dialog.remove();
            if (previous && typeof previous.focus === 'function') previous.focus();
            resolve(accepted);
        }, {once: true});
        try {
            dialog.showModal();
            cancel.focus();
        } catch (_) {
            dialog.remove();
            resolve(false);
        }
    });
})();
