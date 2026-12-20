<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}
delete_option('rr_telemetry_settings');
delete_transient('rr_telemetry_cache');
delete_transient('rr_telemetry_lock');
