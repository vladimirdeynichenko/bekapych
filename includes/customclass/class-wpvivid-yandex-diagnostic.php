<?php

if (!defined('WPVIVID_PLUGIN_DIR')) {
    die;
}

final class WPvivid_Yandex_Diagnostic
{
    const ACTION = 'wpvivid_yandex_diagnostic';

    public static function handle()
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Access denied.'), 403);
            return;
        }
        if (!isset($_POST['nonce']) || !is_string($_POST['nonce']) || !wp_verify_nonce(wp_unslash($_POST['nonce']), self::ACTION)) {
            wp_send_json_error(array('message' => 'Invalid security token.'), 403);
            return;
        }
        if (!isset($_POST['token']) || !is_string($_POST['token'])) {
            wp_send_json_error(array('message' => 'Invalid OAuth token.'), 400);
            return;
        }
        try {
            require_once WPVIVID_PLUGIN_DIR . '/includes/customclass/class-wpvivid-yandex-api.php';
            $api = new WPvivid_Yandex_API(wp_unslash($_POST['token']));
            $api->test_connection();
        } catch (Throwable $e) {
            wp_send_json_error(array('message' => 'Connection check failed.'), 400);
            return;
        }
        wp_send_json_success(array('message' => 'Account API is accessible. Backup and write access were not tested.'));
    }
}
