<?php
namespace WCAI_ImageCleaner;
if (!defined('ABSPATH')) exit;
class Logger {
    public static function info($m,$c=[]){ do_action('wcai_ic_log_info',$m,$c); }
    public static function error($m,$c=[]){ do_action('wcai_ic_log_error',$m,$c); }
}
