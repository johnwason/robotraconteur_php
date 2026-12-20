<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/** Settings page: Settings > Robot telemetry */
final class RR_Telemetry_Admin
{
    public function register(): void
    {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_init', [$this, 'settings']);
    }

    public function menu(): void
    {
        add_options_page(__('Robot telemetry', 'rr-telemetry'), __('Robot telemetry', 'rr-telemetry'), 'manage_options', 'rr-telemetry', [$this, 'page']);
    }

    public function settings(): void
    {
        register_setting('rr_telemetry', RR_TELEMETRY_OPTION, [
            'type' => 'array',
            'sanitize_callback' => [self::class, 'sanitize'],
            'default' => [],
        ]);
        add_settings_section('rr_telemetry_main', '', '__return_false', 'rr-telemetry');
        $fields = [
            'url' => [__('Robot URL', 'rr-telemetry'), 'text', 'rr+tcp://192.168.1.10:2354?service=robot'],
            'members' => [__('Members to read', 'rr-telemetry'), 'text', 'joint_position, status'],
            'cache_ms' => [__('Cache time (ms)', 'rr-telemetry'), 'number', '1000'],
            'timeout' => [__('Timeout (s)', 'rr-telemetry'), 'number', '3'],
            'username' => [__('Username (optional)', 'rr-telemetry'), 'text', ''],
            'password' => [__('Password (optional)', 'rr-telemetry'), 'password', ''],
            'public' => [__('Visitors may read', 'rr-telemetry'), 'checkbox', ''],
        ];
        foreach ($fields as $key => [$label, $type, $placeholder]) {
            add_settings_field($key, $label, [$this, 'field'], 'rr-telemetry', 'rr_telemetry_main',
                ['key' => $key, 'type' => $type, 'placeholder' => $placeholder, 'label_for' => 'rr_telemetry_' . $key]);
        }
    }

    public static function sanitize($in): array
    {
        $in = is_array($in) ? $in : [];
        $old = RR_Telemetry::settings();
        $url = trim((string) ($in['url'] ?? ''));
        if ($url !== '' && !preg_match('#^(rr\+tcp|tcp|rr\+ws|rr\+wss)://#', $url)) {
            add_settings_error(RR_TELEMETRY_OPTION, 'url', __('The URL must start with rr+tcp://, rr+ws:// or rr+wss://', 'rr-telemetry'));
            $url = $old['url'];
        }
        $password = (string) ($in['password'] ?? '');
        return [
            'url' => sanitize_text_field($url),
            'members' => implode(', ', RR_Telemetry::memberList((string) ($in['members'] ?? ''))),
            'cache_ms' => max(0, min(3600000, (int) ($in['cache_ms'] ?? 1000))),
            'timeout' => max(0.5, min(30.0, (float) ($in['timeout'] ?? 3))),
            'username' => sanitize_text_field((string) ($in['username'] ?? '')),
            // An empty password field keeps the stored password
            'password' => $password !== '' ? $password : $old['password'],
            'public' => !empty($in['public']),
        ];
    }

    public function field(array $args): void
    {
        $s = RR_Telemetry::settings();
        $key = $args['key'];
        $name = RR_TELEMETRY_OPTION . '[' . $key . ']';
        if ($args['type'] === 'checkbox') {
            printf('<input type="checkbox" id="%s" name="%s" value="1" %s>', esc_attr($args['label_for']), esc_attr($name), checked($s[$key], true, false));
            return;
        }
        $value = $args['type'] === 'password' ? '' : (string) $s[$key];
        printf('<input class="regular-text" type="%s" id="%s" name="%s" value="%s" placeholder="%s"%s>',
            esc_attr($args['type']), esc_attr($args['label_for']), esc_attr($name), esc_attr($value), esc_attr($args['placeholder']),
            $args['type'] === 'number' ? ' step="any" min="0"' : '');
    }

    public function page(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        echo '<div class="wrap"><h1>' . esc_html__('Robot telemetry', 'rr-telemetry') . '</h1>';
        echo '<p>' . esc_html__('Show the values on a page with the [rr_telemetry] shortcode.', 'rr-telemetry') . '</p>';
        echo '<form action="options.php" method="post">';
        settings_fields('rr_telemetry');
        do_settings_sections('rr-telemetry');
        submit_button();
        echo '</form></div>';
    }
}
