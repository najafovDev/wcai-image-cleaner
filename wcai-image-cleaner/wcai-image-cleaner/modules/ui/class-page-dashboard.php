<?php
namespace WCAI_ImageCleaner\Modules\UI;
if (!defined('ABSPATH')) exit;
class Page_Dashboard {
    public static function render(){
        echo '<div class="wrap"><h1>Image Cleaner</h1>';
        echo '<p>Use the left sub-menus: <strong>Scan</strong>, <strong>Results</strong>, <strong>Settings</strong>.</p>';
        echo '<p><a class="button button-primary" href="'.admin_url('admin.php?page=wcai-ic-settings').'">Open Settings</a></p>';
        echo '</div>';
    }
}
