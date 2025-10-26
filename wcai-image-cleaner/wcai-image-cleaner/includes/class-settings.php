<?php
namespace WCAI_ImageCleaner;
if (!defined('ABSPATH')) exit;
class Settings {
    const OPTION = 'wcai_ic_settings';
    public static function init(){
        add_action('admin_init', [__CLASS__,'register']);
    }
    public static function register(){
        register_setting('wcai_ic', self::OPTION);
        add_settings_section('wcai_ic_main','',function(){},'wcai_ic');
        add_settings_field('api_key','OpenAI API Key',[__CLASS__,'field_text'],'wcai_ic','wcai_ic_main',['key'=>'api_key','type'=>'text']);
        add_settings_field('rate_limit','Rate Limit / minute',[__CLASS__,'field_number'],'wcai_ic','wcai_ic_main',['key'=>'rate_limit','min'=>1,'default'=>20]);
        add_settings_field('batch_size','Batch Size',[__CLASS__,'field_number'],'wcai_ic','wcai_ic_main',['key'=>'batch_size','min'=>1,'default'=>25]);
        add_settings_field('dry_run','Dry Run',[__CLASS__,'field_checkbox'],'wcai_ic','wcai_ic_main',['key'=>'dry_run','default'=>1]);
        add_settings_field('thresholds','Policy Thresholds',[__CLASS__,'field_thresholds'],'wcai_ic','wcai_ic_main',[]);
    }
    public static function get_all(){
        $d = ['api_key'=>'','rate_limit'=>20,'batch_size'=>25,'dry_run'=>1,'thresholds'=>['watermark'=>0.6,'text_overlay'=>0.7,'stock_like'=>0.65,'nudity'=>0.2]];
        $o = get_option(self::OPTION, []);
        if (!is_array($o)) $o = [];
        if (!isset($o['thresholds']) || !is_array($o['thresholds'])) $o['thresholds'] = [];
        $o['thresholds'] = array_merge($d['thresholds'], $o['thresholds']);
        return array_merge($d, $o);
    }
    public static function get($key, $default=''){
        $o = self::get_all();
        return isset($o[$key]) ? $o[$key] : $default;
    }
    public static function field_text($args){
        $o = self::get_all();
        $k = esc_attr($args['key']);
        $v = isset($o[$k]) ? esc_attr($o[$k]) : '';
        echo '<input type="text" name="'.self::OPTION.'['.$k.']" value="'.$v.'" class="regular-text">';
    }
    public static function field_number($args){
        $o = self::get_all();
        $k = esc_attr($args['key']);
        $min = isset($args['min']) ? intval($args['min']) : 0;
        $def = isset($args['default']) ? $args['default'] : '';
        $v = isset($o[$k]) ? esc_attr($o[$k]) : $def;
        echo '<input type="number" min="'.$min.'" name="'.self::OPTION.'['.$k.']" value="'.$v.'" class="small-text">';
    }
public static function field_checkbox($args){
    $o = self::get_all();
    $k = isset($args['key']) ? $args['key'] : '';
    $def = isset($args['default']) ? intval($args['default']) : 0;
    $v = isset($o[$k]) ? intval($o[$k]) : $def;
    echo '<input type="hidden" name="'.self::OPTION.'['.$k.']" value="0">';
    echo '<label><input type="checkbox" name="'.self::OPTION.'['.$k.']" value="1" '.checked(1,$v,false).'> Enable</label>';
}

    public static function field_thresholds(){
        $t = self::get('thresholds', []);
        echo '<table class="form-table"><tbody>';
        foreach (['watermark','text_overlay','stock_like','nudity'] as $k){
            $v = isset($t[$k]) ? esc_attr($t[$k]) : '';
            echo '<tr><th>'.esc_html($k).'</th><td><input step="0.01" type="number" min="0" max="1" name="'.self::OPTION.'[thresholds]['.$k.']" value="'.$v.'" class="small-text"></td></tr>';
        }
        echo '</tbody></table>';
    }
}
