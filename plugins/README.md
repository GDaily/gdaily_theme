# 主題附加外掛

每項功能各自放在 `plugins/<slug>/`，不依賴其他附加外掛。`loader.php` 明確列出啟用項目，由主題 functions.php 載入；不會自動執行任意子目錄 PHP，也不需要手動複製到 wp-content/plugins。

```text
plugins/
  loader.php
  gdaily-media-cleaner/
    gdaily-media-cleaner.php  # 唯一入口與 hooks 註冊
    includes/                # 各項服務及後台控制器
    assets/                  # 此功能自己的 JS、CSS
    tests/                   # 只操作自建資料的整合測試
    README.md
```

新增功能請使用自己的命名空間、hook 前綴、資源 handle 與儲存鍵；在 loader.php 註冊 slug，不把業務程式塞進 functions.php。入口只載入程式、註冊 hooks，不在載入階段掃描、刪除、遷移資料或執行耗時工作。設定或清理工作必須由有權限的後台操作觸發。

目前啟用 `gdaily-media-cleaner`、`gdaily-post-media`、`gdaily-thumbnails`、`gdaily-frontend-colors`、`gdaily-code-inserter` 與 `gdaily-related-articles`。附件路徑、引用檢查及後台確認對話框由 `shared/` 提供。可在載入此主題前透過 `gdaily_theme_plugins` filter 將指定 slug 設為 false 停用，其他功能不受影響。換主題後，這些主題附加外掛不會自動執行。

程式、資源與文件一起隨主題 Git 部署；掃描結果及網站資料不提交至 Git。既有下載／文章模組未在本次功能中改動或重新搬移。
