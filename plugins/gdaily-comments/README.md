# GDaily 原生留言

文章使用 WordPress 原生留言查詢、表單、審核、分頁和父子關係。主題負責呈現留言、回覆按鈕和階層縮排。啟用本模組的環境須停用 wpDiscuz，既有 WordPress 留言會繼續顯示。

本地在 Web 根目錄與主題 Git 倉庫之外保存 `.env`。由 WSL 的 FPM Quadlet drop-in 讀取，檔案權限為 `600`。需要以下變數：

- `GDAILY_COMMENTS_ENABLED=1`
- `GOOGLE_CLIENT_ID`
- `GOOGLE_CLIENT_SECRET`
- `TELEGRAM_BOT_TOKEN`

用獨立的本地測試站網址完成社群登入。Google OAuth client 須登記該站 `/wp-admin/admin-post.php?action=gdaily_comment_callback` 的完整網址。Telegram BotFather 須放行測試站網域。回呼成功會用供應商的帳號識別值對應 WordPress 訂閱者，並跳回文章留言。Google 和 Telegram 身分各自建立帳號。

回復本地原本介面時，停用此模組並重新啟用 wpDiscuz。

## Telegram 掃碼登入

保留 Login Widget 網頁入口，另以 Bot deep link 提供 QR 登入。手機掃碼後在私訊確認，電腦用獨立 HttpOnly cookie 查詢登入狀態，確認後以 POST 建立登入。兩種入口沿用相同 Telegram 身分對應。驗證碼五分鐘到期並只能完成一次登入。

啟用設定為 `GDAILY_TELEGRAM_QR_ENABLED=1` 與隨機 `TELEGRAM_WEBHOOK_SECRET`。部署後須將 Bot webhook 設為 `https://www.gdaily.org/wp-json/gdaily-comments/v1/telegram`，並以 Bot API 的 `secret_token` 設定相同 secret。註冊之前檢查現有 webhook，避免覆寫其他服務。WSL 沒有公開 webhook，因此本地尚未接收真人 Bot 確認事件。

QRCode.js 1.0.0 為本地提供的 MIT 授權程式，授權見 assets/qrcode.LICENSE。QR 內容由瀏覽器產生。

## Telegram 官方 OAuth

設定 `TELEGRAM_CLIENT_ID`、`TELEGRAM_CLIENT_SECRET` 後，網頁與 QR 入口優先使用官方 OIDC，登入程式使用 Authorization Code、PKCE、nonce，並以官方 JWKS 的 RS256 公鑰驗證 ID token。BotFather 的 Redirect URI 為 `https://www.gdaily.org/wp-admin/admin-post.php?action=gdaily_comment_callback`，Trusted Origin 為 `https://www.gdaily.org`，Signing Algorithm 保持 RS256。官方頁面處理手機確認與桌面回呼。

QR 入口使用官方授權頁面自身 QR 選項使用的 `force_qr=1` 參數。此參數可於目前頁面驗證，尚未列於公開 OIDC 參數表，後續須隨官方介面變更驗收。身分對應使用簽章驗證後的 profile `id`，沿用舊 Widget 和 Bot QR 建立的帳號。既有 Bot webhook 仍可完成部署前未過期的驗證。

## GitHub 登入

在倉庫外的環境設定加入 `GITHUB_CLIENT_ID`、`GITHUB_CLIENT_SECRET`，留言表單就會顯示 GitHub 登入。OAuth App 的 Authorization callback URL 為 `https://www.gdaily.org/wp-admin/admin-post.php?action=gdaily_comment_callback`。使用 state、PKCE 和伺服器端 token 交換，再查詢 GitHub /user，以穩定的數字 id 對應本站訂閱者。授權 scope 為空，使用公開個人資料；access token 僅用於本次身分查詢。
