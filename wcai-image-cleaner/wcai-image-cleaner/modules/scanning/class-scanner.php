<?php
namespace WCAI_ImageCleaner\Modules\Scanning;

use WCAI_ImageCleaner\Settings;

if (!defined('ABSPATH')) exit;

class Scanner {
    protected static $job_group = 'wcai-ic';
    protected static $notice_key = 'wcai_ic_last_notice';

    public static function init(){
        // Ensure schema is healthy (no UI change)
        add_action('admin_init', [__CLASS__, 'maybe_repair_schema']);

        add_action('admin_post_wcai_ic_start_scan', [__CLASS__,'handle_start_scan']);
        add_action('admin_post_wcai_ic_queue_scan', [__CLASS__,'handle_start_scan']);
        add_action('wp_ajax_wcai_ic_job_status', [__CLASS__,'ajax_job_status']);
        add_action('wp_ajax_wcai_ic_job_logs', [__CLASS__,'ajax_job_logs']);
        add_action('wcai_ic_scan_batch', [__CLASS__,'run_batch'], 10, 1);
        add_action('admin_notices', [__CLASS__,'debug_notice']);
    }

    // ---------- Schema repair ----------
    public static function maybe_repair_schema(){
        if (!current_user_can('manage_woocommerce')) return;
        global $wpdb;
        $jobs = $wpdb->prefix.'wcai_scan_jobs';
        $logs = $wpdb->prefix.'wcai_scan_logs';
        $results = $wpdb->prefix.'wcai_scan_results';

        // Helper to check column existence
        $has_col = function($table, $col) use ($wpdb){
            $row = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table} LIKE %s", $col));
            return !empty($row);
        };

        // Ensure created_at & updated_at on jobs
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $jobs)) === $jobs){
            $changed = false;
            if (!$has_col($jobs, 'created_at')){
                $wpdb->query("ALTER TABLE {$jobs} ADD COLUMN created_at datetime NULL");
                $changed = true;
            }
            if (!$has_col($jobs, 'updated_at')){
                $wpdb->query("ALTER TABLE {$jobs} ADD COLUMN updated_at datetime NULL");
                $changed = true;
            }
            if ($changed){
                error_log('WCAI_IC SCHEMA: jobs table columns ensured (created_at/updated_at)');
            }
        }

        // Ensure created_at on logs/results (not strictly needed for bug, ama garanti)
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $logs)) === $logs && !$has_col($logs, 'created_at')){
            $wpdb->query("ALTER TABLE {$logs} ADD COLUMN created_at datetime NULL");
            error_log('WCAI_IC SCHEMA: logs.created_at ensured');
        }
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $results)) === $results && !$has_col($results, 'created_at')){
            $wpdb->query("ALTER TABLE {$results} ADD COLUMN created_at datetime NULL");
            error_log('WCAI_IC SCHEMA: results.created_at ensured');
        }
    }

    protected static function table_jobs(){ global $wpdb; return $wpdb->prefix.'wcai_scan_jobs'; }
    protected static function table_logs(){ global $wpdb; return $wpdb->prefix.'wcai_scan_logs'; }
    protected static function table_results(){ global $wpdb; return $wpdb->prefix.'wcai_scan_results'; }

    public static function handle_start_scan(){
        error_log('WCAI_IC START handle_start_scan POST_KEYS='.implode(',', array_keys($_POST)));
        if (!current_user_can('manage_woocommerce')) { error_log('WCAI_IC FAIL caps'); wp_die('forbidden'); }
        if (!isset($_POST['_wpnonce'])) { error_log('WCAI_IC WARN missing _wpnonce'); }
        check_admin_referer('wcai_ic_scan');

        $scope = isset($_POST['scope']) ? sanitize_text_field($_POST['scope']) : 'all_products';
        $category_ids = isset($_POST['category_ids']) ? array_map('intval', (array)$_POST['category_ids']) : [];
        $product_ids = isset($_POST['product_ids']) ? array_map('intval', (array)$_POST['product_ids']) : [];
        $include_featured = isset($_POST['include_featured']) ? (int)$_POST['include_featured'] : 1;
        $include_gallery = isset($_POST['include_gallery']) ? (int)$_POST['include_gallery'] : 1;

        error_log('WCAI_IC INPUT scope='.$scope.' products='.json_encode($product_ids).' categories='.json_encode($category_ids));

        $targets = self::resolve_targets($scope, $product_ids, $category_ids);
        $attachments = self::collect_attachments($targets, $include_featured, $include_gallery);

        $filters = [
            'scope'=>$scope,
            'category_ids'=>$category_ids,
            'product_ids'=>$product_ids,
            'include_featured'=>$include_featured,
            'include_gallery'=>$include_gallery
        ];

        $job_id = self::create_job($scope, $filters, count($attachments));
        error_log('WCAI_IC CREATE_JOB id='.$job_id.' total='.count($attachments));

        if (!$job_id){
            global $wpdb;
            error_log('WCAI_IC DB ERROR: '.$wpdb->last_error);
            self::set_notice('error','Job could not be created. DB: '.$wpdb->last_error);
            $redirect = self::detect_referer();
            wp_redirect(add_query_arg(['error'=>'job'], $redirect));
            exit;
        }

        self::log($job_id,'info','queued',['total'=>count($attachments)]);
        self::queue_batches($job_id, $attachments);
        self::set_notice('updated','Scan queued. job_id='.$job_id.' total='.count($attachments));

        $redirect = self::detect_referer();
        $redirect = add_query_arg(['job_id'=>$job_id], remove_query_arg(['error','job_id'], $redirect));
        error_log('WCAI_IC REDIRECT_TO '.$redirect);
        wp_redirect($redirect);
        exit;
    }

    protected static function detect_referer(){
        $ref = wp_get_referer();
        if (!$ref && isset($_POST['_wp_http_referer'])) {
            $maybe = admin_url(ltrim($_POST['_wp_http_referer'], '/'));
            $ref = $maybe;
        }
        if (!$ref) $ref = admin_url('admin.php');
        return $ref;
    }

    protected static function resolve_targets($scope, $product_ids, $category_ids){
        if ($scope === 'by_product' && $product_ids){
            return array_unique(array_map('intval',$product_ids));
        }
        if ($scope === 'by_category' && $category_ids){
            $q = new \WP_Query([
                'post_type'=>'product',
                'posts_per_page'=>-1,
                'fields'=>'ids',
                'tax_query'=>[[ 'taxonomy'=>'product_cat','field'=>'term_id','terms'=>$category_ids ]]
            ]);
            return array_map('intval', $q->posts);
        }
        $q = new \WP_Query([
            'post_type'=>'product',
            'posts_per_page'=>-1,
            'fields'=>'ids',
            'post_status'=>'publish'
        ]);
        return array_map('intval', $q->posts);
    }

    protected static function collect_attachments($product_ids, $include_featured, $include_gallery){
        $out = [];
        foreach ($product_ids as $pid){
            if ($include_featured){
                $thumb_id = get_post_thumbnail_id($pid);
                if ($thumb_id) $out[] = ['product_id'=>$pid,'attachment_id'=>intval($thumb_id)];
            }
            if ($include_gallery){
                $gallery = get_post_meta($pid, '_product_image_gallery', true);
                if ($gallery){
                    foreach (array_filter(array_map('intval', explode(',', $gallery))) as $aid){
                        $out[] = ['product_id'=>$pid,'attachment_id'=>$aid];
                    }
                }
            }
            $attached = get_attached_media('image', $pid);
            foreach ($attached as $m){
                $out[] = ['product_id'=>$pid,'attachment_id'=>intval($m->ID)];
            }
        }
        $dedup = [];
        $seen = [];
        foreach ($out as $row){
            $k = $row['product_id'].':'.$row['attachment_id'];
            if (isset($seen[$k])) continue;
            $seen[$k] = 1;
            $url = wp_get_attachment_url($row['attachment_id']);
            if (!$url) continue;
            $dedup[] = ['product_id'=>$row['product_id'],'attachment_id'=>$row['attachment_id'],'url'=>$url];
        }
        return $dedup;
    }

    protected static function create_job($scope, $filters, $total){
        global $wpdb;
        $wpdb->insert(self::table_jobs(),[
            'status'=>'queued',
            'scope'=>$scope,
            'filters_json'=>wp_json_encode($filters),
            'total'=>intval($total),
            'processed'=>0,
            'flagged'=>0,
            'created_at'=>current_time('mysql'),
            'updated_at'=>current_time('mysql'),
        ]);
        return intval($wpdb->insert_id);
    }

    protected static function queue_batches($job_id, $attachments){
        $batch_size = max(1, intval(self::get_setting('batch_size', 25)));
        $rate_per_min = max(1, intval(self::get_setting('rate_limit', 20)));
        $delay = 0;
        $i = 0;
        foreach (array_chunk($attachments, $batch_size) as $batch){
            if (function_exists('as_schedule_single_action')){
                as_schedule_single_action(time()+$delay, 'wcai_ic_scan_batch', [['job_id'=>$job_id,'batch'=>$batch]], self::$job_group);
            } else {
                do_action('wcai_ic_scan_batch', ['job_id'=>$job_id,'batch'=>$batch]);
            }
            $i++;
            $step = max(1, floor($rate_per_min / max(1, $batch_size)));
            if ($i % $step === 0) $delay += 60;
        }
    }

    public static function run_batch($args){
        if (!is_array($args) || empty($args['job_id']) || empty($args['batch'])) return;
        $job_id = intval($args['job_id']);
        $batch = $args['batch'];
        $api_key = trim(strval(self::get_setting('api_key', '')));
        $dry = intval(self::get_setting('dry_run', 1)) === 1;
        $thresholds = self::thresholds();

        foreach ($batch as $row){
            $pid = intval($row['product_id']);
            $aid = intval($row['attachment_id']);
            $url = esc_url_raw($row['url']);
            $flag = 0;
            $conf = 0.0;
            $meta = [];

            if (!$dry && $api_key && $url){
                $r = self::call_openai($api_key, $url);
                if (is_wp_error($r)){
                    self::log($job_id,'error','api_error',['attachment_id'=>$aid,'message'=>$r->get_error_message()]);
                } else {
                    $data = json_decode(wp_remote_retrieve_body($r), true);
                    $eval = self::extract_eval($data);
                    if ($eval){
                        $conf = isset($eval['confidence']) ? floatval($eval['confidence']) : 0.0;
                        $flag = !empty($eval['watermark']) && $conf >= floatval($thresholds['watermark']) ? 1 : 0;
                        $meta = $eval;
                    }
                }
            }

            self::store_result($job_id,$pid,$aid,$url,$flag,$conf,$meta);
            self::increment_job($job_id,$flag);
        }
    }

    protected static function call_openai($api_key, $image_url){
    $uploads = wp_upload_dir();
    $under_uploads = is_string($uploads['baseurl']) && strpos($image_url, $uploads['baseurl']) === 0;

    $image_part = null;

    if ($under_uploads) {
        $path = str_replace($uploads['baseurl'], $uploads['basedir'], $image_url);
        if (file_exists($path) && is_readable($path)) {
            $bytes = file_get_contents($path);
            if ($bytes !== false) {
                $mime = 'application/octet-stream';
                $ft = wp_check_filetype($path);
                if (!empty($ft['type'])) {
                    $mime = $ft['type'];
                } elseif (function_exists('mime_content_type')) {
                    $m = @mime_content_type($path);
                    if ($m) $mime = $m;
                }
                $b64 = base64_encode($bytes);
                $image_part = ['type' => 'image_url', 'image_url' => ['url' => "data:$mime;base64,$b64"]];
            }
        }
    }

    if ($image_part === null) {
        $image_part = ['type' => 'image_url', 'image_url' => ['url' => $image_url]];
    }

    $payload = [
        'model' => 'gpt-4o-mini',
        'response_format' => ['type' => 'json_object'],
        'messages' => [
            [
                'role' => 'system',
                'content' => 'You analyze product images and detect if there is any visible watermark, logo stamp, or text overlay added by sellers. Respond in JSON with keys: watermark (boolean), confidence (0..1), reasons (array of short strings).'
            ],
            [
                'role' => 'user',
                'content' => [
                    ['type' => 'text', 'text' => 'Does this image contain a watermark, logo stamp, or any text overlay? Return JSON.'],
                    $image_part
                ]
            ]
        ],
        'max_tokens' => 300
    ];

    $args = [
        'headers' => [
            'Authorization' => 'Bearer ' . $api_key,
            'Content-Type'  => 'application/json'
        ],
        'body'    => wp_json_encode($payload),
        'timeout' => 45
    ];

    $resp = wp_remote_post('https://api.openai.com/v1/chat/completions', $args);

    if (is_wp_error($resp)) {
        error_log('[WCAI OPENAI ERROR] ' . $resp->get_error_message());
        return $resp;
    }

    $body = wp_remote_retrieve_body($resp);
    $dump_path = WP_CONTENT_DIR . '/wcai-openai-logs.jsonl';
    file_put_contents($dump_path, gmdate('c') . ' ' . $body . PHP_EOL, FILE_APPEND | LOCK_EX);
    error_log('[WCAI OPENAI RAW BODY] ' . $body);

    return $resp;
}





    protected static function extract_eval($data){
        if (!is_array($data)) return null;
        if (isset($data['choices'][0]['message']['content'])){
            $raw = $data['choices'][0]['message']['content'];
            $j = json_decode($raw, true);
            if (is_array($j)) return $j;
        }
        return null;
    }

    protected static function store_result($job_id,$product_id,$attachment_id,$url,$flag,$confidence,$meta){
        global $wpdb;
        $wpdb->insert(self::table_results(),[
            'job_id'=>intval($job_id),
            'product_id'=>intval($product_id),
            'attachment_id'=>intval($attachment_id),
            'image_url'=>$url,
            'type'=>'watermark',
            'confidence'=>$confidence,
            'flagged'=>intval($flag),
            'meta_json'=>wp_json_encode($meta),
            'created_at'=>current_time('mysql')
        ]);
        if ($flag) self::log($job_id,'info','flagged',['product_id'=>$product_id,'attachment_id'=>$attachment_id,'confidence'=>$confidence]);
    }

    protected static function increment_job($job_id,$flag){
        global $wpdb;
        $jobs = self::table_jobs();
        $wpdb->query($wpdb->prepare(
            "UPDATE {$jobs} SET processed=processed+1, flagged=flagged+%d, updated_at=%s WHERE id=%d",
            intval($flag), current_time('mysql'), intval($job_id)
        ));
        $row = $wpdb->get_row($wpdb->prepare("SELECT processed,total FROM {$jobs} WHERE id=%d", intval($job_id)), ARRAY_A);
        if ($row && intval($row['processed']) >= intval($row['total'])){
            $wpdb->update($jobs,['status'=>'finished','updated_at'=>current_time('mysql')],['id'=>intval($job_id)]);
            self::log($job_id,'info','finished',[]);
        } else {
            $wpdb->update($jobs,['status'=>'running','updated_at'=>current_time('mysql')],['id'=>intval($job_id)]);
        }
    }

    public static function ajax_job_status(){
        if (!current_user_can('manage_woocommerce')) wp_send_json_error(['message'=>'forbidden'],403);
        $job_id = isset($_GET['job_id']) ? intval($_GET['job_id']) : 0;
        if (!$job_id) wp_send_json_error(['message'=>'missing'],400);
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare("SELECT status,total,processed,flagged FROM ".self::table_jobs()." WHERE id=%d",$job_id), ARRAY_A);
        if (!$row) wp_send_json_error(['message'=>'not_found'],404);
        wp_send_json_success($row);
    }

public static function ajax_job_logs(){
    if (!current_user_can('manage_woocommerce')) wp_send_json_error(['message'=>'forbidden'],403);
    $job_id = isset($_GET['job_id']) ? intval($_GET['job_id']) : 0;
    if (!$job_id) wp_send_json_error(['message'=>'missing'],400);

    $cursor = isset($_GET['cursor']) ? intval($_GET['cursor']) : 0;

    global $wpdb;
    $logs_table = self::table_logs();

    if ($cursor > 0){
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, created_at, level, message FROM {$logs_table} WHERE job_id=%d AND id > %d ORDER BY id ASC LIMIT 200",
                $job_id, $cursor
            ),
            ARRAY_A
        );
    } else {
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, created_at, level, message FROM {$logs_table} WHERE job_id=%d ORDER BY id ASC LIMIT 200",
                $job_id
            ),
            ARRAY_A
        );
    }

    $next_cursor = $cursor;
    $items = [];
    if ($rows){
        foreach ($rows as $r){
            $items[] = [
                'time'    => $r['created_at'],
                'level'   => $r['level'],
                'message' => $r['message'],
            ];
            $next_cursor = (int)$r['id'];
        }
    }

    wp_send_json_success([
        'items'  => $items,
        'cursor' => $next_cursor,
    ]);
}


    protected static function log($job_id,$level,$message,$context=[]){
        global $wpdb;
        $wpdb->insert(self::table_logs(),[
            'job_id'=>intval($job_id),
            'level'=>sanitize_text_field($level),
            'message'=>wp_strip_all_tags(is_string($message)?$message:json_encode($message)),
            'context_json'=>wp_json_encode($context),
            'created_at'=>current_time('mysql')
        ]);
    }

    protected static function get_setting($key, $default=null){
        $o = get_option(Settings::OPTION, []);
        if (isset($o[$key])) return $o[$key];
        return $default;
    }

    protected static function thresholds(){
        $defaults = ['watermark'=>0.6,'text_overlay'=>0.6,'stock_like'=>0.6,'nudity'=>0.9];
        $saved = get_option(Settings::OPTION, []);
        if (isset($saved['thresholds']) && is_array($saved['thresholds'])){
            foreach ($defaults as $k=>$v){
                if (isset($saved['thresholds'][$k])) $defaults[$k] = floatval($saved['thresholds'][$k]);
            }
        }
        return $defaults;
    }

    protected static function set_notice($type,$msg){
        $u = get_current_user_id();
        if ($u) update_user_meta($u, self::$notice_key, wp_kses_post($type.':'.$msg));
    }

    public static function debug_notice(){
        $u = get_current_user_id();
        if (!$u) return;
        $val = get_user_meta($u, self::$notice_key, true);
        if (!$val) return;
        delete_user_meta($u, self::$notice_key);
        $pos = strpos($val, ':');
        $type = $pos !== false ? substr($val,0,$pos) : 'updated';
        $msg = $pos !== false ? substr($val,$pos+1) : $val;
        echo '<div class="'.esc_attr($type).'"><p>'.esc_html($msg).'</p></div>';
    }
}
