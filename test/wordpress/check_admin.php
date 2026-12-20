<?php
// Run with "wp eval-file": the example plugin's settings page and its sanitizing, as an administrator.

wp_set_current_user(1);
$fail = static function (string $m): void {
    fwrite(STDERR, "check_admin failed: $m\n");
    exit(1);
};
$admin = new RR_Telemetry_Admin();
$admin->settings();
ob_start();
$admin->page();
$html = ob_get_clean();
foreach (['rr_telemetry_settings[url]', 'rr_telemetry_settings[members]', 'rr_telemetry_settings[password]', 'option_page'] as $want) {
    if (!str_contains($html, $want)) {
        $fail("settings page lacks $want");
    }
}
if (str_contains($html, 'secret-pass')) {
    $fail('settings page shows the stored password');
}
$old = RR_Telemetry::settings();
$s = RR_Telemetry_Admin::sanitize(['url' => 'http://evil.example/', 'members' => 'd1, <script>, x y', 'cache_ms' => '-5', 'timeout' => '99', 'password' => '']);
if ($s['url'] !== $old['url'] || $s['members'] !== 'd1, script, x, y' && $s['members'] !== 'd1, x, y') {
    $fail('sanitize: ' . json_encode($s));
}
if ($s['cache_ms'] !== 0 || $s['timeout'] !== 30.0 || $s['password'] !== $old['password'] || $s['public'] !== false) {
    $fail('sanitize limits: ' . json_encode($s));
}
echo "admin: settings page and sanitize OK\n";
