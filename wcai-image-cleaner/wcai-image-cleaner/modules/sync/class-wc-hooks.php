<?php
namespace WCAI_ImageCleaner\Modules\Sync;
if (!defined('ABSPATH')) exit;
class WCHooks {
    public static function init(){
        add_action('updated_postmeta', [__CLASS__,'on_meta'], 10, 4);
    }
    public static function on_meta($meta_id,$object_id,$meta_key,$_meta_value){}
}
