<?php
// Checks for scripts/test_wordpress.sh. Reads a curl response body on stdin; exits 1 with a message if the check
// fails.
//   php check.php group NAME       a /run/<group> result: fail == 0 and pass > 0
//   php check.php groups           the /groups result: no client test outside a group; prints the group names
//   php check.php stress N         a /stress?n=N result: ok == N
//   php check.php telemetry JSON   a /rr-telemetry/v1/read result: values equal the JSON object (floats within 1e-9)
//   php check.php field PATH       print a field (dot path) of the JSON body

declare(strict_types=1);

$body = stream_get_contents(STDIN);
$d = json_decode($body, true);
$fail = static function (string $msg) use ($body): never {
    fwrite(STDERR, "check failed: $msg\nresponse: " . substr($body, 0, 4000) . "\n");
    exit(1);
};
if (!is_array($d)) {
    $fail('not JSON');
}
switch ($argv[1] ?? '') {
    case 'group':
        if (($d['group'] ?? null) !== $argv[2] || !isset($d['pass'], $d['fail'])) {
            $fail('not a group result');
        }
        if ($d['fail'] !== 0 || $d['pass'] <= 0) {
            $fail("group {$argv[2]}: {$d['pass']} passed, {$d['fail']} failed\n" . implode("\n", $d['details']));
        }
        echo "group {$argv[2]}: {$d['pass']} passed, 0 failed (" . implode(', ', $d['tests']) . ")\n";
        break;
    case 'groups':
        if (($d['missing'] ?? null) !== [] || empty($d['groups'])) {
            $fail('client tests not in a group: ' . json_encode($d['missing'] ?? null));
        }
        echo implode(' ', $d['groups']), "\n";
        break;
    case 'stress':
        if (($d['ok'] ?? null) !== (int) $argv[2]) {
            $fail("stress: {$argv[2]} expected ok");
        }
        echo $d['pid'] ?? '', "\n";
        break;
    case 'telemetry':
        $want = json_decode($argv[2], true);
        foreach ($want as $k => $v) {
            $got = $d['values'][$k] ?? null;
            $ok = is_float($v) || is_float($got) ? is_numeric($got) && abs($got - $v) <= 1e-9 : $got === $v;
            if (!$ok) {
                $fail("telemetry $k: got " . json_encode($got) . ', expected ' . json_encode($v));
            }
        }
        echo json_encode($d['cached'] ?? null), "\n";
        break;
    case 'field':
        $v = $d;
        foreach (explode('.', $argv[2]) as $k) {
            $v = is_array($v) ? ($v[$k] ?? null) : null;
        }
        echo is_scalar($v) ? var_export($v, true) : json_encode($v), "\n";
        break;
    default:
        $fail('unknown check');
}
