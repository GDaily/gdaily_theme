(() => {
    'use strict';
    const root = document.getElementById('gdaily-media-cleaner');
    if (!root) return;
    const config = window.GDailyMediaCleaner;
    const el = (id) => document.getElementById('gdaily-mc-' + id);
    let token = config.token || '', page = 1, pages = 1, busy = false, totalCandidates = 0;
    const status = (message) => { el('status').textContent = message; };
    const log = (message) => { const item = document.createElement('li'); item.textContent = message; el('log').prepend(item); };
    const selected = () => [...root.querySelectorAll('input[data-media-id]:checked')].map((input) => Number(input.dataset.mediaId));
    function controls() {
        const count = selected().length;
        el('delete').disabled = busy || !count;
        el('delete').textContent = count ? `永久刪除已勾選媒體（${count}）` : '永久刪除已勾選媒體';
        el('delete-all').disabled = busy || !totalCandidates;
        el('delete-all').textContent = totalCandidates ? `永久刪除全部掃描結果（${totalCandidates}）` : '永久刪除全部掃描結果';
        el('scan').disabled = busy;
        el('filter').disabled = busy;
        el('search').disabled = busy;
        el('prev').disabled = busy || page <= 1;
        el('next').disabled = busy || page >= pages;
        el('all').disabled = busy;
        root.querySelectorAll('input[data-media-id]').forEach((input) => { input.disabled = busy || input.dataset.blocked === '1'; });
    }
    async function request(action, data = {}) {
        const body = new URLSearchParams({action: 'gdaily_mc_' + action, nonce: config.nonce, token, ...data});
        const response = await fetch(config.url, {method: 'POST', credentials: 'same-origin', body});
        let result;
        try { result = await response.json(); } catch (_) { throw new Error('無法取得結果，請重新登入或重新整理頁面。'); }
        if (!response.ok || !result.success) throw new Error(result.data?.message || '操作失敗，請重新整理頁面後再試。');
        return result.data;
    }
    function progress(result) {
        el('progress').hidden = false;
        el('progress').value = result.percent;
        status(result.done ? `掃描完成：${result.total} 個媒體，${result.count} 個未找到引用（${result.started}）` : `正在檢查${result.stage}，已處理 ${result.processed} 筆資料…`);
    }
    async function listing() {
        const result = await request('list', {search: el('search').value, page: String(page)});
        progress(result);
        totalCandidates = result.done ? result.count : 0;
        el('results').hidden = !result.done;
        if (!result.done) { status('上次掃描尚未完成，請點選開始掃描重新掃描。'); return; }
        page = result.page; pages = result.pages;
        const body = el('body'); body.replaceChildren(); el('all').checked = false;
        result.rows.forEach((item) => {
            const row = document.createElement('tr');
            const checkCell = document.createElement('th'); checkCell.className = 'check-column'; checkCell.scope = 'row';
            const checkbox = document.createElement('input'); checkbox.type = 'checkbox'; checkbox.dataset.mediaId = String(item.id); checkbox.dataset.blocked = item.blocked ? '1' : '0'; checkbox.disabled = !!item.blocked; checkbox.setAttribute('aria-label', '選取媒體 ' + item.title); checkCell.append(checkbox); row.append(checkCell);
            const media = document.createElement('td'); media.className = 'gdaily-mc-media';
            const image = document.createElement('img'); image.src = item.thumbnail; image.alt = ''; image.loading = 'lazy';
            const info = document.createElement('div'); const link = document.createElement('a'); link.href = item.edit; link.target = '_blank'; link.rel = 'noopener'; link.textContent = item.title;
            const id = document.createElement('small'); id.textContent = '#' + item.id; info.append(link, id); media.append(image, info); row.append(media);
            const file = document.createElement('td'); file.textContent = item.file;
            if (item.blocked) { const note = document.createElement('p'); note.className = 'gdaily-mc-protected'; note.textContent = item.blocked; file.append(note); }
            if (item.shared?.length) {
                const attachments = document.createElement('ul');
                for (const shared of item.shared) {
                    const entry = document.createElement('li');
                    const label = `${shared.title} (#${shared.id})`;
                    if (shared.edit) {
                        const edit = document.createElement('a');
                        edit.href = shared.edit;
                        edit.target = '_blank';
                        edit.rel = 'noopener';
                        edit.textContent = label;
                        entry.append(edit);
                    } else {
                        entry.textContent = label;
                    }
                    for (const path of shared.paths) {
                        const line = document.createElement('div');
                        line.textContent = path;
                        entry.append(line);
                    }
                    attachments.append(entry);
                }
                file.append(attachments);
            }
            row.append(file);
            const size = document.createElement('td'); size.textContent = `${item.files} 個檔案 / ${item.size}`; row.append(size);
            const date = document.createElement('td'); date.textContent = item.date; row.append(date); body.append(row);
        });
        if (!result.rows.length) { const row = document.createElement('tr'); const cell = document.createElement('td'); cell.colSpan = 5; cell.textContent = '沒有符合條件的未使用媒體。'; row.append(cell); body.append(row); }
        el('page').textContent = `第 ${page} / ${pages} 頁，共 ${result.matches} 筆`;
        controls();
    }
    el('scan').addEventListener('click', async () => {
        busy = true; controls(); el('results').hidden = true; el('log').replaceChildren();
        try {
            let result = await request('start'); token = result.token; page = 1; progress(result);
            while (!result.done) { result = await request('step'); progress(result); }
            await listing();
        } catch (error) { status(error.message); log(error.message); }
        finally { busy = false; controls(); }
    });
    el('all').addEventListener('change', () => { root.querySelectorAll('input[data-media-id]:not(:disabled)').forEach((input) => { input.checked = el('all').checked; }); controls(); });
    el('body').addEventListener('change', controls);
    const filter = async () => { if (busy) return; page = 1; try { await listing(); } catch (error) { status(error.message); } };
    el('filter').addEventListener('click', filter);
    el('search').addEventListener('keydown', (event) => { if (event.key === 'Enter') { event.preventDefault(); filter(); } });
    el('prev').addEventListener('click', async () => { page--; try { await listing(); } catch (error) { status(error.message); } });
    el('next').addEventListener('click', async () => { page++; try { await listing(); } catch (error) { status(error.message); } });
    async function deleteItems(ids) {
        busy = true; controls();
        let deleted = 0, skipped = 0;
        try {
            for (const [index, id] of ids.entries()) {
                status(`刪除前重新檢查引用：${index + 1} / ${ids.length}…`);
                try { const result = await request('delete', {id: String(id)}); log(result.message); if (result.status === 'deleted') deleted++; else skipped++; }
                catch (error) { skipped++; log(`#${id}：${error.message}`); }
            }
            await listing();
            log(`本次完成：${deleted} 個媒體已刪除，${skipped} 個略過或需要檢查。`);
        } catch (error) { status(error.message); }
        finally { busy = false; controls(); }
    }
    el('delete').addEventListener('click', async () => {
        const ids = selected();
        if (busy || !ids.length) return;
        busy = true; controls();
        try {
            if (!await window.GDailyConfirm({title: '永久刪除已勾選媒體', message: `確定永久刪除這 ${ids.length} 個媒體？原始檔、各尺寸圖片與附件資料都會移除，無法還原。`, confirmLabel: '永久刪除', destructive: true})) return;
            await deleteItems(ids);
        } finally { busy = false; controls(); }
    });
    el('delete-all').addEventListener('click', async () => {
        if (busy || !totalCandidates) return;
        busy = true; controls();
        try {
            const plan = await request('plan');
            if (!plan.count) { await listing(); return; }
            if (!await window.GDailyConfirm({title: '永久刪除全部掃描結果', message: `確定永久刪除本次掃描的全部 ${plan.count} 個候選媒體？包含所有頁面，不受目前搜尋條件或勾選影響。每筆仍會重新檢查引用，已使用或受保護的媒體會略過。原始檔、各尺寸圖片與附件資料將永久刪除，無法還原。`, confirmLabel: '永久刪除全部', destructive: true})) return;
            await deleteItems(plan.ids);
        } catch (error) { status(error.message); log(error.message); }
        finally { busy = false; controls(); }
    });
    controls();
    if (token) listing().catch(() => { token = ''; status('上次掃描已過期，請開始新的掃描。'); });
})();
