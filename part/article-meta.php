<?php if (post_password_required()) return; ?>
<!-- Article metadata -->
<div class="gdaily-article-meta mt-8 pt-6 border-t border-gray-200 mx-auto max-w-4xl">
    <div class="flex flex-wrap items-center justify-between text-sm text-gray-600">
        <div class="gdaily-meta-category flex items-center">
            <?php
            // 獲取文章分類 (只顯示最後一個)
            $categories = get_the_category();
            if (!empty($categories)) {
                $last_category = end($categories);
                echo '<a href="' . esc_url(get_category_link($last_category->term_id)) . '" class="flex items-center hover:text-gray-800 transition-colors">';
                echo '<span class="gd-icon gd-icon-category w-4 h-4 mr-1" aria-hidden="true"></span>';
                echo esc_html($last_category->name);
                echo '</a>';
            }
            ?>
        </div>
        <div class="gdaily-meta-dates flex items-center text-xs">
            <span class="flex items-center">
                <span class="gd-icon gd-icon-calendar w-4 h-4 mr-1" aria-hidden="true"></span>
                發布：
                <time itemprop="datePublished" datetime="<?php echo get_the_date('c'); ?>" class="ml-1">
                    <?php echo get_the_date('Y年m月d日'); ?>
                </time>
            </span>
            <span class="flex items-center">
                <span class="gd-icon gd-icon-edit w-4 h-4 mr-1" aria-hidden="true"></span>
                更新：
                <time itemprop="dateModified" datetime="<?php echo get_the_modified_date('c'); ?>" class="ml-1">
                    <?php echo get_the_modified_date('Y年m月d日'); ?>
                </time>
            </span>
        </div>
    </div>

    <?php
    if (function_exists('gdaily_editorial_render_info')) {
        echo gdaily_editorial_render_info(get_the_ID(), false);
    }
    ?>

    <!-- Publisher info (hidden structured data) -->
    <span itemprop="publisher" itemscope itemtype="https://schema.org/Organization" style="display: none;">
        <span itemprop="name"><?php bloginfo('name'); ?></span>
        <span itemprop="url"><?php echo home_url(); ?></span>
    </span>
</div>