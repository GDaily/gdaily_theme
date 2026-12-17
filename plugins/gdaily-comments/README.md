# GDaily 原生留言

文章使用 WordPress 原生留言查詢、表單、審核、分頁和父子關係。主題負責呈現留言、回覆按鈕和階層縮排。啟用本模組的環境須停用 wpDiscuz，既有 WordPress 留言會繼續顯示。

本地在 Web 根目錄與主題 Git 倉庫之外保存 `.env`。由 WSL 的 FPM Quadlet drop-in 讀取，檔案權限為 `600`。需要以下變數：

- `GDAILY_COMMENTS_ENABLED=1`
- `GOOGLE_CLIENT_ID`
- `GOOGLE_CLIENT_SECRET`
- `TELEGRAM_BOT_TOKEN`

用獨立的本地測試站網址完成社群登入。Google OAuth client 須登記該站 `/wp-admin/admin-post.php?action=gdaily_comment_callback` 的完整網址。Telegram BotFather 須放行測試站網域。回呼成功會用供應商的帳號識別值對應 WordPress 訂閱者，並跳回文章留言。Google 和 Telegram 身分各自建立帳號。

回復本地原本介面時，停用此模組並重新啟用 wpDiscuz。
