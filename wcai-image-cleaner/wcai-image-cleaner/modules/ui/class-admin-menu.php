<?php
namespace WCAI_ImageCleaner\Modules\UI;
if (!defined('ABSPATH')) exit;
class AdminMenu {
    public static function init(){
        add_action('admin_menu',[__CLASS__,'menu']);
        if (defined('WCAI_IC_BASENAME')) {
            add_filter('plugin_action_links_'.WCAI_IC_BASENAME,[__CLASS__,'action_links']);
        }
    }
    public static function menu(){
        add_menu_page('Image Cleaner','Image Cleaner','manage_woocommerce','wcai-ic',[Page_Dashboard::class,'render'],'dashicons-format-image',58);
        add_submenu_page('wcai-ic','Scan','Scan','manage_woocommerce','wcai-ic-scan',[Page_Scan::class,'render']);
        add_submenu_page('wcai-ic','Results','Results','manage_woocommerce','wcai-ic-results',[Page_Results::class,'render']);
        add_submenu_page('wcai-ic','Settings','Settings','manage_woocommerce','wcai-ic-settings',[Page_Settings::class,'render']);
    }
    public static function action_links($links){
        $url = admin_url('admin.php?page=wcai-ic-settings');
        array_unshift($links, '<a href="'.$url.'">Settings</a>');
        return $links;
    }
}
