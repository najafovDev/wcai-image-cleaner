<?php
namespace WCAI_ImageCleaner\Modules\Actions;

if (!defined('ABSPATH')) exit;

class Deleter {
    public static function delete_result($result_id){
        global $wpdb;
        $results_table = $wpdb->prefix . 'wcai_scan_results';
        $row = $wpdb->get_row($wpdb->prepare("SELECT id, job_id, product_id, attachment_id FROM {$results_table} WHERE id=%d", absint($result_id)));
        if (!$row) return ['result_id'=>$result_id,'action'=>'skipped','error'=>'not_found'];

        $product_id = absint($row->product_id);
        $attachment_id = absint($row->attachment_id);

        if ($product_id > 0 && $attachment_id > 0) {
            self::detach_from_product($product_id, $attachment_id);
        }

        $trashed = false;
        if ($attachment_id > 0) {
            $usage = self::count_attachment_usage($attachment_id);
            if (($usage['total'] <= 1) && ($product_id > 0)) {
                $trashed = self::trash_attachment_safe($attachment_id);
            }
        }

        $wpdb->update(
            $results_table,
            ['status'=>'deleted','flagged'=>0,'deleted_at'=>current_time('mysql')],
            ['id'=>absint($row->id)],
            ['%s','%d','%s'],
            ['%d']
        );

        if ($product_id > 0) {
            if (function_exists('wc_delete_product_transients')) {
                wc_delete_product_transients($product_id);
            }
            clean_post_cache($product_id);
        }

        return [
            'result_id'=>$result_id,
            'product_id'=>$product_id,
            'attachment_id'=>$attachment_id,
            'action'=>$trashed ? 'trashed' : 'detached_only',
            'error'=>null
        ];
    }

    public static function count_attachment_usage($attachment_id){
        global $wpdb;
        $attachment_id = absint($attachment_id);

        $thumb_count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %d",
            $attachment_id
        ));

        $like_mid = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_product_image_gallery' AND (meta_value = %s OR meta_value LIKE %s OR meta_value LIKE %s OR meta_value LIKE %s)",
            (string)$attachment_id,
            $wpdb->esc_like($attachment_id).',%',
            '%,' . $wpdb->esc_like($attachment_id).',%',
            '%,' . $wpdb->esc_like($attachment_id)
        ));

        return [
            'featured'=>$thumb_count,
            'gallery'=>$like_mid,
            'total'=>$thumb_count + $like_mid
        ];
    }

    public static function detach_from_product($product_id, $attachment_id){
        $product_id = absint($product_id);
        $attachment_id = absint($attachment_id);

        $thumb_id = (int) get_post_thumbnail_id($product_id);
        if ($thumb_id === $attachment_id) {
            delete_post_thumbnail($product_id);
        }

        $gallery = get_post_meta($product_id, '_product_image_gallery', true);
        if (is_string($gallery) && $gallery !== '') {
            $ids = array_filter(array_map('absint', explode(',', $gallery)));
            $filtered = array_values(array_diff($ids, [$attachment_id]));
            if (count($filtered) !== count($ids)) {
                update_post_meta($product_id, '_product_image_gallery', implode(',', $filtered));
            }
        }
    }

    public static function trash_attachment_safe($attachment_id){
        $attachment_id = absint($attachment_id);
        if (!$attachment_id) return false;
        if (get_post_status($attachment_id) === 'trash') return true;
        $r = wp_delete_attachment($attachment_id, false);
        return $r !== false;
    }
}
