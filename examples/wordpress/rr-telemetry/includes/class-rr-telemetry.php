<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/** REST route, shortcode and the Robot Raconteur read for the example telemetry plugin */
final class RR_Telemetry
{
    private const CACHE_KEY = 'rr_telemetry_cache';
    private const LOCK_KEY = 'rr_telemetry_lock';

    private static ?RR_Telemetry $instance = null;
    private string $file;
    private bool $loaded = false;

    public static function instance(string $file = ''): self
    {
        return self::$instance ??= new self($file);
    }

    private function __construct(string $file)
    {
        $this->file = $file;
    }

    /** @return array{url: string, members: string, cache_ms: int, timeout: float, username: string, password: string, public: bool} */
    public static function settings(): array
    {
        $o = get_option(RR_TELEMETRY_OPTION, []);
        $o = is_array($o) ? $o : [];
        return [
            'url' => (string) ($o['url'] ?? ''),
            'members' => (string) ($o['members'] ?? ''),
            'cache_ms' => max(0, (int) ($o['cache_ms'] ?? 1000)),
            'timeout' => min(30.0, max(0.5, (float) ($o['timeout'] ?? 3.0))),
            'username' => (string) ($o['username'] ?? ''),
            'password' => (string) ($o['password'] ?? ''),
            'public' => (bool) ($o['public'] ?? true),
        ];
    }

    public function register(): void
    {
        add_action('rest_api_init', [$this, 'registerRoutes']);
        add_shortcode('rr_telemetry', [$this, 'shortcode']);
        add_action('wp_enqueue_scripts', [$this, 'registerAssets']);
    }

    /** Load the runtime and the generated thunks only when a request needs them */
    private function loadClient(): void
    {
        if ($this->loaded) {
            return;
        }
        $dir = dirname($this->file);
        $runtime = $dir . '/lib/robotraconteur/autoload.php';
        $generated = $dir . '/generated/autoload.php';
        if (!is_file($runtime) || !is_file($generated)) {
            throw new RuntimeException('The plugin is not bundled: lib/robotraconteur and generated/ are missing');
        }
        require_once $runtime;
        require_once $generated;
        $this->loaded = true;
    }

    public function registerRoutes(): void
    {
        register_rest_route('rr-telemetry/v1', '/read', [
            'methods' => 'GET',
            'callback' => [$this, 'restRead'],
            'permission_callback' => static fn () => self::settings()['public'] || current_user_can('read'),
        ]);
    }

    /** @return WP_REST_Response|WP_Error */
    public function restRead(WP_REST_Request $request)
    {
        $s = self::settings();
        if ($s['url'] === '' || self::memberList($s['members']) === []) {
            return new WP_Error('rr_telemetry_not_configured', __('The robot URL and members are not set.', 'rr-telemetry'), ['status' => 503]);
        }
        $now = (int) floor(microtime(true) * 1000);
        $cached = get_transient(self::CACHE_KEY);
        if (is_array($cached) && $now - (int) $cached['time_ms'] < $s['cache_ms']) {
            return self::response($cached, true);
        }
        // One request refreshes; others in the same moment get the stale value rather than all connecting
        if (is_array($cached) && get_transient(self::LOCK_KEY)) {
            return self::response($cached, true);
        }
        set_transient(self::LOCK_KEY, 1, max(1, (int) ceil($s['timeout'] * 2)));
        try {
            $data = ['time_ms' => $now, 'values' => $this->read($s)];
            set_transient(self::CACHE_KEY, $data, max(1, (int) ceil($s['cache_ms'] / 1000)) + 60);
            return self::response($data, false);
        } catch (Throwable $e) {
            error_log('rr-telemetry: ' . get_class($e) . ': ' . $e->getMessage());
            return new WP_Error('rr_telemetry_read_failed', __('Could not read the robot telemetry.', 'rr-telemetry'), ['status' => 502]);
        } finally {
            delete_transient(self::LOCK_KEY);
        }
    }

    private static function response(array $data, bool $cached): WP_REST_Response
    {
        $r = new WP_REST_Response($data + ['cached' => $cached]);
        $r->header('Cache-Control', 'no-store');
        return $r;
    }

    /** @return list<string> */
    public static function memberList(string $members): array
    {
        $out = [];
        foreach (preg_split('/[\s,]+/', $members, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $m) {
            if (preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $m)) {
                $out[] = $m;
            }
        }
        return array_values(array_unique($out));
    }

    /**
     * Connect, read each member (a property, or the in value of a readable wire), and disconnect.
     *
     * @return array<string, mixed>
     */
    public function read(array $s): array
    {
        $this->loadClient();
        $options = ['timeout' => $s['timeout'], 'requestTimeout' => $s['timeout']];
        if ($s['username'] !== '') {
            $options['username'] = $s['username'];
            $options['credentials'] = ['password' => new \RobotRaconteur\VarValue($s['password'], 'string')];
        }
        $robot = \RobotRaconteur\RobotRaconteur::connect($s['url'], $options);
        try {
            $members = $robot::RR_MEMBERS;
            $values = [];
            foreach (self::memberList($s['members']) as $name) {
                $kind = $members[$name][0] ?? null;
                if ($kind === 'property') {
                    $values[$name] = self::plain($robot->$name);
                } elseif ($kind === 'wire') {
                    $values[$name] = self::plain($robot->$name->peekInValue()->value);
                } else {
                    $values[$name] = null;
                }
            }
            return $values;
        } finally {
            \RobotRaconteur\RobotRaconteur::disconnect($robot);
        }
    }

    /** A value as plain arrays and scalars for JSON */
    public static function plain(mixed $v): mixed
    {
        if ($v instanceof \RobotRaconteur\Complex) {
            return ['real' => $v->real, 'imag' => $v->imag];
        }
        if ($v instanceof \RobotRaconteur\MultiDimArray) {
            return ['dims' => $v->dims, 'data' => self::plain($v->data)];
        }
        if ($v instanceof \RobotRaconteur\VarValue) {
            return self::plain($v->data);
        }
        if ($v instanceof \RobotRaconteur\TimeSpec) {
            return $v->seconds + $v->nanoseconds / 1e9;
        }
        if (is_object($v)) {
            $v = get_object_vars($v);
        }
        if (is_array($v)) {
            return array_map([self::class, 'plain'], $v);
        }
        if (is_float($v) && !is_finite($v)) {
            return is_nan($v) ? 'NaN' : ($v > 0 ? 'Infinity' : '-Infinity');
        }
        return $v;
    }

    public function registerAssets(): void
    {
        wp_register_script('rr-telemetry', plugins_url('assets/rr-telemetry.js', $this->file), [], RR_TELEMETRY_VERSION, true);
    }

    /** [rr_telemetry interval="1000"] */
    public function shortcode($atts): string
    {
        $a = shortcode_atts(['interval' => 1000], is_array($atts) ? $atts : [], 'rr_telemetry');
        $interval = min(60000, max(250, (int) $a['interval']));
        wp_enqueue_script('rr-telemetry');
        $members = self::memberList(self::settings()['members']);
        $rows = '';
        foreach ($members as $m) {
            $rows .= sprintf('<tr><th scope="row">%s</th><td data-member="%s">&hellip;</td></tr>', esc_html($m), esc_attr($m));
        }
        return sprintf(
            '<div class="rr-telemetry" data-url="%s" data-interval="%d"><table class="rr-telemetry-table">%s</table><p class="rr-telemetry-status" aria-live="polite"></p></div>',
            esc_url(rest_url('rr-telemetry/v1/read')),
            $interval,
            $rows
        );
    }
}
