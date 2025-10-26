<?php
namespace WCAI_ImageCleaner\Modules\UI;
if (!defined('ABSPATH')) exit;
class Page_Scan {
    public static function render(){
        if (!current_user_can('manage_woocommerce')) wp_die('forbidden');
        $nonce = wp_create_nonce('wcai_ic_scan');
        $cats = get_terms(['taxonomy'=>'product_cat','hide_empty'=>false]);
        $products = get_posts([
            'post_type'=>'product',
            'posts_per_page'=>200,
            'post_status'=>'publish',
            'orderby'=>'title',
            'order'=>'ASC',
            'fields'=>'ids'
        ]);
        echo '<div class="wrap"><h1>Scan</h1><p class="wcai-sub">Queue a background scan and monitor progress below.</p>';
        echo '<div class="wcai-card"><div class="wcai-section-title">Scope</div><hr class="wcai-sep"><form id="wcai-scan-form" method="post" action="'.admin_url('admin-post.php').'">';
        echo '<input type="hidden" name="action" value="wcai_ic_start_scan">';
        echo '<input type="hidden" name="_wpnonce" value="'.$nonce.'">';
        echo '<div class="wcai-row wcai-row-inline">';
        echo '<label class="wcai-radio"><input type="radio" name="scope" value="all_products" checked> All products</label>';
        echo '<label class="wcai-radio"><input type="radio" name="scope" value="by_category"> By category</label>';
        echo '<label class="wcai-radio"><input type="radio" name="scope" value="by_product"> By product</label>';
        echo '</div>';
        echo '<div class="wcai-row" id="wcai-scope-category" style="display:none">';
        echo '<div class="wcai-stack">';
        echo '<input type="text" class="wcai-search" data-target="#wcai-scope-category select" placeholder="Search categories">';
        echo '<select name="category_ids[]" class="wcai-select" multiple size="8">';
        foreach($cats as $c){
            echo '<option value="'.$c->term_id.'">'.esc_html($c->name).'  ·  #'.$c->term_id.'</option>';
        }
        echo '</select></div></div>';
        echo '<div class="wcai-row" id="wcai-scope-product" style="display:none">';
        echo '<div class="wcai-stack">';
        echo '<input type="text" class="wcai-search" data-target="#wcai-scope-product select" placeholder="Search products">';
        echo '<select name="product_ids[]" class="wcai-select" multiple size="8">';
        foreach($products as $pid){
            $title = get_the_title($pid);
            $label = $title ? $title : ('#'.$pid);
            echo '<option value="'.$pid.'">'.esc_html($label).'  ·  #'.$pid.'</option>';
        }
        echo '</select></div></div>';
        echo '<div class="wcai-row wcai-row-inline">';
        echo '<label class="wcai-check"><input type="checkbox" name="include_featured" value="1" checked> Include featured images</label>';
        echo '<label class="wcai-check"><input type="checkbox" name="include_gallery" value="1" checked> Include gallery images</label>';
        echo '</div>';
        echo '<div class="wcai-actions"><button type="submit" id="wcai-queue-scan" class="button button-primary">Queue Scan</button>';
        echo ' <a href="'.admin_url('admin.php?page=wcai-ic-results').'" class="button">View Results</a></div>';
        echo '</form></div>';
        $job_id = isset($_GET['job_id']) ? intval($_GET['job_id']) : 0;
        echo '<div id="wcai-scan-feedback" class="wcai-feedback" data-job="'.$job_id.'"'.($job_id? '': ' style="display:none"').'>';
        echo '<div class="wcai-progress"><div class="wcai-progress-bar" style="width:0%"></div></div>';
        echo '<div class="wcai-progress-text"><span class="wcai-pct">0%</span> <span class="wcai-count">(0/0)</span> <span class="wcai-status"></span></div>';
        echo '<div class="wcai-log" id="wcai-log"></div>';
        echo '<div class="wcai-done" style="display:none"><a class="button button-primary" href="'.admin_url('admin.php?page=wcai-ic-results').'">See Results</a></div>';
        echo '</div>';
        echo '</div>';
    }
}
