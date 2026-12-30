<?php
if (!defined('WPVIVID_PLUGIN_DIR')) { die; }

require_once WPVIVID_PLUGIN_DIR . '/includes/customclass/class-wpvivid-yandex-cas-token-store.php';

final class WPvivid_Yandex_CAS_Admin
{
    const ACTION = 'wpvivid_yandex_cas';

    private static function version($raw)
    {
        return $raw === null ? 'absent' : hash('sha256', $raw['raw']);
    }

    public static function handle()
    {
        if (!current_user_can('manage_options') || !isset($_POST['nonce']) || !is_string($_POST['nonce']) || !wp_verify_nonce(wp_unslash($_POST['nonce']), self::ACTION)) {
            wp_send_json_error(array('code' => 'forbidden'), 403);
            return;
        }
        global $wpdb;
        $previous = $wpdb->suppress_errors(true);
        try {
            $store = new WPvivid_Yandex_CAS_Token_Store($wpdb);
            $operation = isset($_POST['operation']) && is_string($_POST['operation']) ? wp_unslash($_POST['operation']) : '';
            $raw = $store->read_raw();
            $version = self::version($raw);
            if ($operation === 'status') {
                try {
                    $store->check_environment();
                    $snapshot = $raw === null ? null : $store->decode_snapshot($raw);
                    $result = array('code' => 'status', 'state' => $snapshot === null ? 'absent' : $snapshot['state'], 'version' => $version);
                } catch (WPvivid_Yandex_CAS_Unreadable_Exception $e) {
                    $result = array('code' => 'status', 'state' => 'unreadable', 'version' => $version);
                } catch (WPvivid_Yandex_CAS_Environment_Exception $e) {
                    $result = array('code' => 'status', 'state' => 'environment_unavailable', 'version' => $version);
                }
            } else {
                $expected = isset($_POST['version']) && is_string($_POST['version']) ? wp_unslash($_POST['version']) : '';
                if (!in_array($operation, array('save', 'disable', 'recover_save', 'recover_disable', 'test'), true)) {
                    $result = array('code' => 'invalid');
                } elseif (!hash_equals($version, $expected)) {
                    $result = array('code' => 'conflict');
                } elseif ($operation === 'test') {
                    try {
                        $store->check_environment();
                        $snapshot = $raw === null ? null : $store->decode_snapshot($raw);
                        if ($snapshot === null) {
                            $result = array('code' => 'absent');
                        } elseif ($snapshot['state'] === 'disabled') {
                            $result = array('code' => 'disabled');
                        } else {
                            if (!class_exists('WPvivid_Yandex_API', false)) {
                                require_once WPVIVID_PLUGIN_DIR . '/includes/customclass/class-wpvivid-yandex-api.php';
                            }
                            try {
                                $api = new WPvivid_Yandex_API($snapshot['token']);
                                $ok = $api->test_connection() === true;
                            } catch (Throwable $e) {
                                $ok = false;
                            }
                            $result = array('code' => self::version($store->read_raw()) !== $version ? 'conflict' : ($ok ? 'test_success' : 'test_failed'));
                        }
                    } catch (WPvivid_Yandex_CAS_Unreadable_Exception $e) {
                        $result = array('code' => 'unreadable');
                    }
                } else {
                    $token = null;
                    if ($operation === 'save' || $operation === 'recover_save') {
                        $token = isset($_POST['token']) && is_string($_POST['token']) ? wp_unslash($_POST['token']) : '';
                        if (!preg_match('/\A[\x21-\x7e]{1,4096}\z/D', $token)) {
                            throw new InvalidArgumentException();
                        }
                    }
                    if (strpos($operation, 'recover_') === 0) {
                        $outcome = $store->recover($raw, $token);
                    } else {
                        $snapshot = $raw === null ? null : $store->decode_snapshot($raw);
                        if (self::version($snapshot) !== $version) {
                            $outcome = 'conflict';
                        } elseif ($snapshot === null && $token === null) {
                            $outcome = 'invalid';
                        } else {
                            $outcome = $store->write($snapshot, $token);
                        }
                    }
                    $result = array('code' => $outcome);
                }
            }
        } catch (WPvivid_Yandex_CAS_Environment_Exception $e) {
            $result = array('code' => 'environment_unavailable');
        } catch (WPvivid_Yandex_CAS_Unreadable_Exception $e) {
            $result = array('code' => 'unreadable');
        } catch (InvalidArgumentException $e) {
            $result = array('code' => 'invalid');
        } catch (Throwable $e) {
            $result = array('code' => 'unknown');
        } finally {
            $wpdb->suppress_errors($previous);
        }
        wp_send_json_success($result);
    }
}
