<?php
namespace WCAI_ImageCleaner\Modules\UI;
use WCAI_ImageCleaner\Settings;
if (!defined('ABSPATH')) exit;
class Page_Settings {
    public static function render(){
        echo '<div class="wrap"><h1>Settings</h1><p class="wcai-sub">Configure API credentials and thresholds.</p>';
        echo '<div class="wcai-card"><div class="wcai-section-title">General</div><hr class="wcai-sep">';
        echo '<form method="post" action="options.php">';
        settings_fields('wcai_ic');
        do_settings_sections('wcai_ic');
        echo '<div class="wcai-actions">';
        submit_button('Save Settings','primary','submit',false);
        echo '</div></form></div></div>';
    }
}
