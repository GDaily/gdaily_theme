 <?php






    $thumbnail_id = get_post_thumbnail_id(get_the_ID());

    /*  獲取縮圖 ID */
    $thumbnail_url = wp_get_attachment_image_src($thumbnail_id, array(400, 200, true))[0];
    $home_position = is_array($args ?? null) ? (int) ($args['home_position'] ?? 0) : 0;



    // 獲取 hex 顏色欄位
    $tailwind_hex_base_color = carbon_get_post_meta(get_the_ID(), 'tailwind_hex_base_color');
    $tailwind_hex_light_color = carbon_get_post_meta(get_the_ID(), 'tailwind_hex_light_color');
    $tailwind_hex_base_color_custom = carbon_get_post_meta(get_the_ID(), 'tailwind_hex_base_color_custom');
    $tailwind_hex_light_color_custom = carbon_get_post_meta(get_the_ID(), 'tailwind_hex_light_color_custom');

    // 決定最終使用的顏色值
    $final_base_color = !empty($tailwind_hex_base_color_custom) ? $tailwind_hex_base_color_custom : $tailwind_hex_base_color;
    $final_light_color = !empty($tailwind_hex_light_color_custom) ? $tailwind_hex_light_color_custom : $tailwind_hex_light_color;

    // 檢查是否為預設值（空值或 #ffffff），如果是則不使用顏色樣式
    $should_render_base_style = !empty($final_base_color) && $final_base_color !== '#ffffff' && $final_base_color !== '#FFFFFF';
    $should_render_light_style = !empty($final_light_color) && $final_light_color !== '#ffffff' && $final_light_color !== '#FFFFFF';

    $meta_data = wp_get_attachment_metadata($thumbnail_id);





    // 获取当前文章的分类信息
    $category_id = wp_get_post_categories(get_the_ID(), array('fields' => 'ids'))[0] ?? null;

    if ($category_id) {
        $category = get_category($category_id);
        $category_name = $category->name;
        $category_url = get_category_link($category_id);
    }

    ?>


 <a href="<?php the_permalink(); ?>"
     class="group gdaily-card-web mb-12 overflow-hidden shadow rounded-xl max-w-[400px] mx-auto relative"
     <?php if ($should_render_light_style): ?>
     style="background-color: <?php echo esc_attr($final_light_color); ?>; background-opacity: 0.3;" <?php endif; ?>>

     <div class="gdaily-card-web__media m-3 overflow-hidden rounded-md" style="border-radius: 8px; aspect-ratio: 2 / 1;">

         <img onerror="this.hidden=true;this.nextElementSibling.hidden=false"
             class="object-cover w-full h-full scale-100 transition-transform duration-300 ease-in-out group-hover:scale-110"
             width="400" height="200" decoding="async"<?php if ($home_position): ?> loading="<?php echo $home_position <= 3 ? 'eager' : 'lazy'; ?>"<?php if ($home_position === 1): ?> fetchpriority="high"<?php endif; ?><?php endif; ?>
             src="<?php echo esc_url($thumbnail_url); ?>"
             alt="<?php echo esc_attr(get_the_title() . ' - ' . $category_name); ?>">
         <span class="gdaily-card-web__fallback" hidden>圖片暫時無法載入</span>
     </div>


     <div class="px-6 pt-3 mt-6 mb-4">
         <h2 class="gdaily-card-web__title font-semibold text-center text-gray-500 text-xxl">
             <?php the_title(); ?>
         </h2>
     </div>

     <div class="gdaily-card-web__meta flex items-center justify-center pb-5 font-extrabold">
         <div class="w-1/2 text-left">

             <span class="inline-block px-3 py-1 ml-4 rounded-xl" <?php if ($should_render_base_style): ?>
                 style="color: <?php echo esc_attr($final_base_color); ?>;" <?php endif; ?>>
                 <span class="gd-icon gd-icon-tag inline w-4 h-4" aria-hidden="true"></span>


                 <?php echo esc_html($category_name ?: '未分類'); ?>
             </span>

         </div>
         <time class="w-1/2 text-xs text-center text-gray-600 no-copy">
             <?php echo esc_html(get_the_date()); ?>
         </time>
     </div>
 </a>
