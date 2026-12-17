<?php
defined('ABSPATH') || exit;
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php wp_head(); ?>
    <?php gdaily_print_theme_stylesheet('gdaily-file/download-design.css', 'gdaily-file-template-css'); ?>
</head>
<body class="file-library" data-file-template="single">
<a class="file-skip" href="#file-content">跳至內容</a>
<header class="topbar">
    <span class="crumb"><span aria-hidden="true">📁</span> 檔案庫</span>
  </header>

  <main id="file-content" class="wrap">
    <?php while (have_posts()) : the_post(); ?>
    <article class="card">

      <h1 class="title"><?php the_title(); ?></h1>

      <hr class="divider">

      <div class="entry-content">
        <?php
        the_content();
        wp_link_pages(['before' => '<nav aria-label="文章分頁">', 'after' => '</nav>']);
        ?>
      </div>

      <div class="ad-slot"><?php require __DIR__ . '/ad.php'; ?></div>
    </article>
    <?php endwhile; ?>

    <section class="tips" aria-labelledby="file-tips-heading">
      <h2 id="file-tips-heading">下載前先確認</h2>
      <div class="tips-grid">
        <div class="tip">
          <div class="icon" aria-hidden="true">🧸</div>
          <h3>確認版本</h3>
          <p>先核對原文的版本、作業系統與安裝說明,再選擇適用的檔案。</p>
        </div>
        <div class="tip">
          <div class="icon" aria-hidden="true">🍑</div>
          <h3>檢查檔案來源</h3>
          <p>從本文提供的連結下載,若發布者提供校驗碼或數位簽章,可在開啟檔案前比對。</p>
        </div>
        <div class="tip">
          <div class="icon" aria-hidden="true">🍃</div>
          <h3>連結失效時</h3>
          <p>回到原作者提供下載連結的文章,查看是否已有新版或替代載點。</p>
        </div>
      </div>
    </section>

    <footer class="footer">
      <span>GDaily 檔案庫</span>
      <a href="https://www.gdaily.org/">前往 GDaily 主站 →</a>
    </footer>
  </main>
<?php wp_footer(); ?>
</body>
</html>
