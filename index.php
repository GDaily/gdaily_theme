 <?php get_header(); ?>



 <div class="relative">
 	<!-- 背景圖片使用img標籤以獲得更好的載入控制 -->
 	<img src="<?php echo get_template_directory_uri(); ?>/source/img/beams.webp"
        alt=""
 		class="absolute inset-0 w-full h-full object-cover -z-10"
        fetchpriority="low"
 		loading="eager">

 	<div id="gdaily-home-posts" class="relative grid grid-cols-1 px-5 py-16 gap-y-10 gap-x-4 md:grid-cols-2 lg:grid-cols-2 xl:grid-cols-3">



 		<?php
			$catquery = new WP_Query([
				'cat' => '551,1785,1770,1730,1101,562,1529,1661,1534,551,552,560,554,558,559,1528,553,555,556',
				'posts_per_page' => 13,
				'no_found_rows' => true,
			]);

			$post_num = 0;
			while ($catquery->have_posts()) :
				$catquery->the_post();
				++$post_num;

				if ($post_num == 4 || $post_num == 10) {
					get_template_part('part/card', 'web-adsense', get_post_format());


					get_template_part('part/card', 'web', ['home_position' => $post_num]);
				} else {
					get_template_part('part/card', 'web', ['home_position' => $post_num]);
				}


			endwhile;
			wp_reset_postdata();
			?>


 	</div>
 </div>









 <?php
	get_footer();

    if (is_front_page() && $post_num > 0) {
        do_action('gdaily_homepage_rendered');
    }
