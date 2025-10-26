<?php
namespace WCAI_ImageCleaner;

if (!defined('ABSPATH')) exit;

require_once WCAI_IC_PATH . 'includes/class-settings.php';
require_once WCAI_IC_PATH . 'includes/class-logger.php';
require_once WCAI_IC_PATH . 'modules/sync/class-wc-hooks.php';
require_once WCAI_IC_PATH . 'modules/ui/class-admin-menu.php';
require_once WCAI_IC_PATH . 'modules/ui/class-page-dashboard.php';
require_once WCAI_IC_PATH . 'modules/ui/class-page-scan.php';
require_once WCAI_IC_PATH . 'modules/ui/class-page-results.php';
require_once WCAI_IC_PATH . 'modules/ui/class-page-settings.php';
require_once WCAI_IC_PATH . 'modules/scanning/class-scanner.php';
require_once WCAI_IC_PATH . 'modules/ui/class-results-endpoints.php';

final class Plugin {
    private static $instance;

    public static function instance(){
        if(!self::$instance) self::$instance = new self();
        return self::$instance;
    }

    public function boot(){
        Settings::init();
        add_action('init', [$this,'init_modules']);
        add_action('admin_enqueue_scripts', [$this,'admin_assets']);
    }

    public function init_modules(){
        \WCAI_ImageCleaner\Modules\Sync\WCHooks::init();
        \WCAI_ImageCleaner\Modules\UI\AdminMenu::init();
        \WCAI_ImageCleaner\Modules\Scanning\Scanner::init();
        \WCAI_ImageCleaner\Modules\UI\Results_Endpoints::init();
    }

    public function admin_assets(){
        $screen = isset($_GET['page']) ? sanitize_text_field($_GET['page']) : '';
        if (strpos($screen, 'wcai-ic') === 0){
            wp_enqueue_style('wcai-ic-admin', WCAI_IC_URL.'assets/admin/css/admin.css', [], '0.3.0');
            wp_enqueue_script('wcai-ic-admin', WCAI_IC_URL.'assets/admin/js/admin.js', ['jquery'], '0.3.0', true);
            if ($screen === 'wcai-ic-results') {
                wp_enqueue_script('wcai-ic-results', WCAI_IC_URL.'assets/admin/js/results.js', [], '0.3.0', true);
            }
        }
    }
}
