<?php defined('ABSPATH') || exit; ?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php wp_head(); ?>
    <?php gdaily_print_theme_stylesheet('gdaily-file/single.css', 'gdaily-file-template-css'); ?>
</head>
<body class="file-library" data-file-template="archive">
<a class="file-skip" href="#file-content">跳至內容</a>
<header class="file-top">
    <div class="file-top-inner">
        <a class="file-brand" href="https://file.gdaily.org/"><span class="file-brand-icon" aria-hidden="true"></span>檔案庫</a>
    </div>
</header>
<main id="file-content" class="file-main">
    <section class="file-sheet">
        <header class="file-sheet-header"><h1>檔案庫</h1></header>
        <?php if (have_posts()) : ?>
            <ul class="file-list">
                <?php while (have_posts()) : the_post(); ?>
                    <li>
                        <a href="<?php echo esc_url(get_permalink()); ?>"><?php the_title(); ?></a>
                        <time datetime="<?php echo esc_attr(get_the_date(DATE_W3C)); ?>">
                            <?php echo esc_html(get_the_date('Y.m.d')); ?>
                        </time>
                    </li>
                <?php endwhile; ?>
            </ul>
            <?php
            $links = paginate_links([
                'base' => 'https://file.gdaily.org/%_%',
                'format' => 'page/%#%/',
                'current' => max(1, (int) get_query_var('paged')),
                'type' => 'list',
                'prev_text' => '上一頁',
                'next_text' => '下一頁',
            ]);
            if ($links) :
                ?>
                <nav class="file-pages" aria-label="檔案庫分頁"><?php echo wp_kses_post($links); ?></nav>
            <?php endif; ?>
        <?php else : ?>
            <p>目前沒有檔案。</p>
        <?php endif; ?>
        <?php require __DIR__ . '/ad.php'; ?>
    </section>
</main>
<?php wp_footer(); ?>
</body>
</html>
