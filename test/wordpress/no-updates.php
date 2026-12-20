<?php
// Test environment only (mu-plugin): the container has no network, so turn off WordPress's update checks, which
// otherwise log warnings that the final check treats as errors.
remove_action('admin_init', '_maybe_update_core');
remove_action('admin_init', '_maybe_update_plugins');
remove_action('admin_init', '_maybe_update_themes');
remove_action('wp_version_check', 'wp_version_check');
remove_action('wp_update_plugins', 'wp_update_plugins');
remove_action('wp_update_themes', 'wp_update_themes');
remove_action('wp_maybe_auto_update', 'wp_maybe_auto_update');
// Anything that still asks api.wordpress.org gets an empty answer (an error would be logged as a warning)
add_filter('pre_http_request', static fn ($pre, $args, $url) => str_contains((string) $url, 'api.wordpress.org')
    ? ['headers' => [], 'body' => '{"plugins":[],"themes":[],"translations":[],"no_update":[],"offers":[]}',
       'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null]
    : $pre, 10, 3);
