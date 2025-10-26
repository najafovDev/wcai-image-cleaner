<?php
namespace WCAI_ImageCleaner\Modules\UI;

if (!defined('ABSPATH')) exit;

class Page_Results {
    public static function render(){
        global $wpdb;
        $nonce = wp_create_nonce('wcai_ic_results');
        $jobs_table    = $wpdb->prefix . 'wcai_scan_jobs';
        $results_table = $wpdb->prefix . 'wcai_scan_results';

        $requested_job = isset($_GET['job']) ? absint($_GET['job']) : 0;
        $latest_job_id = (int) $wpdb->get_var("SELECT id FROM {$jobs_table} WHERE status='completed' ORDER BY finished_at DESC LIMIT 1");
        $active_job_id = $requested_job ? $requested_job : $latest_job_id;

        $jobs = $wpdb->get_results("SELECT id, status, finished_at, flagged, processed, total FROM {$jobs_table} ORDER BY COALESCE(finished_at, created_at) DESC LIMIT 20");

        $status_counts = array('flagged'=>0,'all'=>0,'deleted'=>0,'ignored'=>0,'restored'=>0);
        if ($active_job_id) {
            $status_counts['all'] = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$results_table} WHERE job_id=%d",$active_job_id));
            $status_counts['flagged'] = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$results_table} WHERE job_id=%d AND flagged=1",$active_job_id));
            $status_counts['deleted'] = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$results_table} WHERE job_id=%d AND status='deleted'",$active_job_id));
            $status_counts['ignored'] = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$results_table} WHERE job_id=%d AND status='ignored'",$active_job_id));
            $status_counts['restored'] = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$results_table} WHERE job_id=%d AND status='restored'",$active_job_id));
        }

        $base_url = admin_url('admin.php?page=wcai-ic-results');

        echo '<div class="wrap wcai-results wcai-results-screen"><h1>Results</h1><p class="wcai-sub">Filter, review, and take action on detected images.</p>';

        echo '<div class="wcai-card"><div class="wcai-section-title">Scan</div><hr class="wcai-sep"><div class="wcai-row">';
        echo '<div class="wcai-field"><label class="wcai-label">Job</label><select id="wcai-job-select" class="wcai-select">';
        if (!$active_job_id) echo '<option value="">No completed scans</option>';
        foreach ($jobs as $j){
            $label = '#'.(int)$j->id.' • '.esc_html($j->status);
            if (!empty($j->finished_at)) $label .= ' • '.esc_html($j->finished_at);
            $sel = ($active_job_id && (int)$j->id===(int)$active_job_id)?' selected':'';
            echo '<option value="'.esc_attr(add_query_arg(array('job'=>(int)$j->id),$base_url)).'"'.$sel.'>'.esc_html($label).'</option>';
        }
        echo '</select></div>';

        echo '<div class="wcai-field wcai-counters"><div class="wcai-chips">';
        echo '<span class="wcai-chip">Flagged: <strong id="wcai-count-flagged">'.esc_html((string)$status_counts['flagged']).'</strong></span>';
        echo '<span class="wcai-chip">Deleted: <strong id="wcai-count-deleted">'.esc_html((string)$status_counts['deleted']).'</strong></span>';
        echo '<span class="wcai-chip">All: <strong id="wcai-count-all">'.esc_html((string)$status_counts['all']).'</strong></span>';
        echo '</div></div></div></div>';

        echo '<div class="wcai-card"><div class="wcai-section-title">Filters</div><hr class="wcai-sep"><form id="wcai-results-filters">';
        echo '<input type="hidden" name="job_id" value="'.esc_attr((string)$active_job_id).'">';

        echo '<div class="wcai-row wcai-toolbar">';
        echo '<label class="wcai-radio"><input type="radio" name="img_scope" value="all" checked> All</label>';
        echo '<label class="wcai-radio"><input type="radio" name="img_scope" value="featured"> Featured only</label>';
        echo '<label class="wcai-radio"><input type="radio" name="img_scope" value="gallery"> Gallery only</label>';
        echo '<label class="wcai-check"><input type="checkbox" name="only_flagged" value="1" checked> Only flagged</label>';
        echo '<label class="wcai-check"><input type="checkbox" name="hide_deleted" value="1"> Hide deleted</label>';
        echo '<label class="wcai-inline"><span class="wcai-label-inline">Status</span><select name="status" class="wcai-select"><option value="" selected>All</option><option value="flagged">Flagged</option><option value="deleted">Deleted</option><option value="ignored">Ignored</option><option value="restored">Restored</option></select></label>';
        echo '<label class="wcai-inline"><span class="wcai-label-inline">Sort</span><select name="sort" class="wcai-select"><option value="score_desc" selected>Confidence desc</option><option value="score_asc">Confidence asc</option><option value="date_desc">Date desc</option><option value="date_asc">Date asc</option><option value="product_asc">Product A–Z</option><option value="product_desc">Product Z–A</option></select></label>';
        echo '<button type="button" id="wcai-apply-filters" class="button">Apply Filters</button>';
        echo '</div>';

        echo '</form></div>';

        echo '<div class="wcai-card"><div class="wcai-section-title">List</div><hr class="wcai-sep"><form id="wcai-results-table">';
        echo '<input type="hidden" name="wcai_results_nonce" value="'.$nonce.'"><input type="hidden" name="job_id" value="'.esc_attr((string)$active_job_id).'">';
        echo '<table class="widefat fixed striped"><thead><tr>';
        echo '<th style="width:24px"><input type="checkbox" id="wcai-select-all"></th>';
        echo '<th>Thumbnail</th><th>Product</th><th>Image</th><th>Type</th><th>Confidence</th><th>Status</th><th>Usage</th>';
        echo '</tr></thead><tbody id="wcai-results-body"><tr><td colspan="8">Use filters and click “Apply Filters”.</td></tr></tbody></table>';
        echo '<div class="wcai-actions"><button type="button" id="wcai-delete-selected" class="button button-secondary">Delete Selected</button></div>';
        echo '<div class="wcai-pagination" id="wcai-results-pagination"></div>';
        echo '</form></div>';

        echo '<div id="wcai-results-feedback" class="wcai-feedback" style="display:none"></div>';

        echo '</div>';
    }
}
