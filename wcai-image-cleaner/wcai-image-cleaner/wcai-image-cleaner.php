<?php
/*
Plugin Name: WCAI Image Cleaner
Description: Scan WooCommerce product images with AI to detect, flag, and clean unwanted visuals
Version: 0.3.0
Author: Sadig Najafov
Text Domain: wcai-image-cleaner
Domain Path: /languages
*/
if (!defined('ABSPATH')) exit;
define('WCAI_IC_FILE', __FILE__);
define('WCAI_IC_PATH', plugin_dir_path(__FILE__));
define('WCAI_IC_URL', plugin_dir_url(__FILE__));
define('WCAI_IC_BASENAME', plugin_basename(__FILE__));
require_once WCAI_IC_PATH.'includes/class-plugin.php';
require_once WCAI_IC_PATH.'includes/class-install.php';
register_activation_hook(__FILE__, ['WCAI_ImageCleaner\Install','activate']);
register_deactivation_hook(__FILE__, ['WCAI_ImageCleaner\Install','deactivate']);
WCAI_ImageCleaner\Plugin::instance()->boot();
