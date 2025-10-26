<?php
namespace WCAI_ImageCleaner\Modules\UI;

if (!defined('ABSPATH')) exit;
require_once plugin_dir_path(__FILE__) . '/../actions/class-deleter.php';

use WCAI_ImageCleaner\Modules\Actions\Deleter;

class Results_Endpoints {
    public static function init(){
        add_action('wp_ajax_wcai_ic_fetch_results', [__CLASS__, 'fetch_results']);
        add_action('wp_ajax_wcai_ic_delete_selected', [__CLASS__, 'delete_selected']);
    }

    private static function can_access(){
        return ( current_user_can('manage_woocommerce') || current_user_can('manage_options') );
    }

    private static function counts_for_job($job_id){
        global $wpdb;
        $t = $wpdb->prefix . 'wcai_scan_results';
        return array(
            'all'      => (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t} WHERE job_id=%d", $job_id)),
            'flagged'  => (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t} WHERE job_id=%d AND flagged=1", $job_id)),
            'deleted'  => (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t} WHERE job_id=%d AND status='deleted'", $job_id)),
            'ignored'  => (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t} WHERE job_id=%d AND status='ignored'", $job_id)),
            'restored' => (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t} WHERE job_id=%d AND status='restored'", $job_id)),
        );
    }

    public static function fetch_results(){
        if (function_exists('ob_get_level')) { while (ob_get_level()) { @ob_end_clean(); } }
        if (!self::can_access()) { wp_send_json_error(['message'=>'Forbidden'], 403); }

        $nonce = isset($_POST['security']) ? sanitize_text_field(wp_unslash($_POST['security'])) : '';
        if (!wp_verify_nonce($nonce, 'wcai_ic_results')) { wp_send_json_error(['message'=>'Invalid nonce'], 400); }

        global $wpdb;
        $results_table = $wpdb->prefix . 'wcai_scan_results';

        $job_id = isset($_POST['job_id']) ? absint($_POST['job_id']) : 0;
        if (!$job_id) {
            nocache_headers();
            header('Content-Type: application/json; charset=' . get_option('blog_charset'));
            wp_send_json_success([
                'rows_html'=>'<tr><td colspan="8">No job selected.</td></tr>',
                'pagination_html'=>'',
                'counts'=>['all'=>0,'flagged'=>0,'deleted'=>0,'ignored'=>0,'restored'=>0],
                'debug'=>['job_id'=>0,'note'=>'no job_id in POST']
            ]);
        }

        $img_scope     = isset($_POST['img_scope']) ? sanitize_text_field(wp_unslash($_POST['img_scope'])) : 'all';
        $only_flagged  = !empty($_POST['only_flagged']) ? 1 : 0;
        $hide_deleted  = !empty($_POST['hide_deleted']) ? 1 : 0;
        $status        = isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : '';
        $sort          = isset($_POST['sort']) ? sanitize_text_field(wp_unslash($_POST['sort'])) : 'score_desc';
        $page          = isset($_POST['page']) ? max(1, absint($_POST['page'])) : 1;
        $per_page      = 20;
        $offset        = ($page - 1) * $per_page;

        $where = ['job_id = %d'];
        $args  = [$job_id];

        if ($img_scope === 'featured') {
            $where[] = "usage_snapshot_json LIKE %s";
            $args[]  = '%featured%';
        } elseif ($img_scope === 'gallery') {
            $where[] = "usage_snapshot_json LIKE %s";
            $args[]  = '%gallery%';
        }

        if ($only_flagged) $where[] = "flagged = 1";
        if ($hide_deleted) $where[] = "status <> 'deleted'";
        if ($status !== '') $where[] = $wpdb->prepare("status = %s", sanitize_key($status));

        $order = "confidence DESC";
        if ($sort === 'score_asc') $order = "confidence ASC";
        elseif ($sort === 'date_desc') $order = "created_at DESC";
        elseif ($sort === 'date_asc') $order = "created_at ASC";
        elseif ($sort === 'product_asc') $order = "product_id ASC";
        elseif ($sort === 'product_desc') $order = "product_id DESC";

        $where_sql = 'WHERE ' . implode(' AND ', $where);

        $total_for_job = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$results_table} WHERE job_id=%d", $job_id));
        $total_flagged_col = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$results_table} WHERE job_id=%d AND flagged=1", $job_id));
        $total_status_flagged = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$results_table} WHERE job_id=%d AND status='flagged'", $job_id));

        $total = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$results_table} {$where_sql}", $args));
        if (!empty($wpdb->last_error)) {
            wp_send_json_error(['message'=>'DB error (count): '.$wpdb->last_error, 'query'=>$wpdb->last_query]);
        }

        $sql = "SELECT id, job_id, product_id, attachment_id, image_url, type, confidence, flagged, status, usage_snapshot_json, detected_text, created_at
                FROM {$results_table}
                {$where_sql}
                ORDER BY {$order}
                LIMIT %d OFFSET %d";
        $args_paged = array_merge($args, [$per_page, $offset]);

        $rows = $wpdb->get_results($wpdb->prepare($sql, $args_paged));
        if (!empty($wpdb->last_error)) {
            wp_send_json_error(['message'=>'DB error (select): '.$wpdb->last_error, 'query'=>$wpdb->last_query]);
        }

        ob_start();
        if ($rows) {
            foreach ($rows as $r) {
                $product_name = get_the_title((int)$r->product_id);
                if (!$product_name) $product_name = '#'.(int)$r->product_id;

                $thumb = '';
                if (!empty($r->attachment_id)) {
                    $thumb = wp_get_attachment_image_url((int)$r->attachment_id, 'thumbnail');
                }
                if (!$thumb) $thumb = $r->image_url;

                $role = '';
                if (!empty($r->usage_snapshot_json)) {
                    $u = json_decode($r->usage_snapshot_json, true);
                    if (is_array($u)) {
                        if (!empty($u['role'])) $role = (string)$u['role'];
                        elseif (!empty($u['type'])) $role = (string)$u['type'];
                        elseif (!empty($u['slot'])) $role = (string)$u['slot'];
                        elseif (!empty($u['featured'])) $role = 'featured';
                        elseif (!empty($u['gallery'])) $role = 'gallery';
                    }
                }
                if ($role === '') $role = 'image';

                echo '<tr>';
                echo '<td><input type="checkbox" name="select[]" value="'.esc_attr((string)$r->id).'"></td>';
                echo '<td><img src="'.esc_url($thumb).'" style="width:48px;height:48px;object-fit:cover;border-radius:6px;"></td>';
                echo '<td>'.esc_html($product_name).'</td>';
                echo '<td><a href="'.esc_url($r->image_url).'" target="_blank" rel="noopener">'.esc_html($r->image_url).'</a></td>';
                echo '<td>'.esc_html($role).'</td>';
                echo '<td>'.esc_html(number_format_i18n((float)$r->confidence, 2)).'</td>';
                echo '<td>'.esc_html($r->status).'</td>';
                echo '<td></td>';
                echo '</tr>';
            }
        } else {
            echo '<tr><td colspan="8">No matching images.</td></tr>';
        }
        $rows_html = ob_get_clean();

        $pages = max(1, (int)ceil($total / $per_page));
        ob_start();
        if ($pages > 1) {
            echo '<div class="wcai-pages">';
            for ($p = 1; $p <= $pages; $p++) {
                $cls = $p === $page ? 'wcai-page-link current' : 'wcai-page-link';
                echo '<a href="#" class="'.esc_attr($cls).'" data-page="'.esc_attr((string)$p).'">'.esc_html((string)$p).'</a>';
            }
            echo '</div>';
        }
        $pagination_html = ob_get_clean();

        $debug = [
            'job_id' => $job_id,
            'img_scope' => $img_scope,
            'only_flagged' => (int)$only_flagged,
            'hide_deleted' => (int)$hide_deleted,
            'status' => $status,
            'sort' => $sort,
            'where_sql' => $where_sql,
            'args' => $args,
            'total_for_job' => $total_for_job,
            'total_flagged_col' => $total_flagged_col,
            'total_status_flagged' => $total_status_flagged,
            'total_matching' => $total,
        ];

        $counts = self::counts_for_job($job_id);

        nocache_headers();
        header('Content-Type: application/json; charset=' . get_option('blog_charset'));
        wp_send_json_success([
            'rows_html' => $rows_html,
            'pagination_html' => $pagination_html,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'counts' => $counts,
            'debug' => $debug
        ]);
    }

    public static function delete_selected(){
        if (function_exists('ob_get_level')) { while (ob_get_level()) { @ob_end_clean(); } }
        if (!self::can_access()) { wp_send_json_error(['message'=>'Forbidden'], 403); }

        $nonce = isset($_POST['security']) ? sanitize_text_field(wp_unslash($_POST['security'])) : '';
        if (!wp_verify_nonce($nonce, 'wcai_ic_results')) { wp_send_json_error(['message'=>'Invalid nonce'], 400); }

        $job_id = isset($_POST['job_id']) ? absint($_POST['job_id']) : 0;
        $selected = isset($_POST['selected']) ? (array) $_POST['selected'] : [];
        $selected = array_values(array_filter(array_map('absint', $selected)));

        if (!$job_id || empty($selected)) {
            wp_send_json_error(['message'=>'Missing job_id or selection']);
        }

        $processed = 0;
        $detached_only = 0;
        $trashed = 0;
        $skipped = 0;
        $errors = [];

        foreach ($selected as $rid){
            $res = \WCAI_ImageCleaner\Modules\Actions\Deleter::delete_result($rid);
            if (!empty($res['error'])) {
                $skipped++;
                $errors[] = ['id'=>$rid,'error'=>$res['error']];
                continue;
            }
            $processed++;
            if ($res['action'] === 'trashed') $trashed++; else $detached_only++;
        }

        $counts = self::counts_for_job($job_id);

        nocache_headers();
        header('Content-Type: application/json; charset=' . get_option('blog_charset'));
        wp_send_json_success([
            'summary'=>[
                'processed'=>$processed,
                'detached_only'=>$detached_only,
                'trashed'=>$trashed,
                'skipped'=>$skipped,
                'errors'=>$errors
            ],
            'counts'=>$counts
        ]);
    }
}
