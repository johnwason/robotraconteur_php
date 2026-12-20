<?php
/**
 * Plugin Name:       Robot Raconteur PHP client test (do not install on a real site)
 * Description:       Final check of robotraconteur_php inside WordPress: REST routes run the client tests against the core's test server on localhost. Test only.
 * Version:           0.1.0
 * Requires PHP:      8.1
 * License:           Apache-2.0
 *
 * Bundled by scripts/test_wordpress.sh:
 *   lib/robotraconteur/   the runtime (src/)
 *   generated/            rrphpgen output for the core's test robdefs
 *   support/              test/support/*.php (the harness and the client tests)
 *   test_vectors.bin      the core's test/data/test_vectors.bin
 *
 * Routes (GET, no authentication: this plugin only runs in the isolated test container):
 *   /wp-json/rr-php-wp-test/v1/run/<group>   one group of client tests, as {group, pass, fail, details};
 *       ?transport=ws runs them over rr+ws through this site's nginx (/robotraconteur), tcp is the default
 *   /wp-json/rr-php-wp-test/v1/groups        the group names
 *   /wp-json/rr-php-wp-test/v1/stress?n=N    N connect/read/disconnect cycles, as {n, ok, ms}
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

function rr_php_wp_test_load(): void
{
    static $loaded = false;
    if ($loaded) {
        return;
    }
    require_once __DIR__ . '/lib/robotraconteur/autoload.php';
    require_once __DIR__ . '/generated/autoload.php';
    require_once __DIR__ . '/support/harness.php';
    require_once __DIR__ . '/support/ClientTests.php';
    TestVectors::$file = __DIR__ . '/test_vectors.bin';
    $loaded = true;
}

/** @return array<string, list<string>> group => client test names (test/support/ClientTests.php) */
function rr_php_wp_test_groups(): array
{
    return [
        'properties' => ['ServiceTestClient TestProperties'],
        'functions' => ['ServiceTestClient TestFunctions', 'ServiceTestClient3 TestProperties', 'ServiceTestClient3 TestFunctions'],
        'objrefs' => ['ServiceTestClient TestObjRefs', 'service information', 'attributes'],
        'values' => ['ServiceTestClient2 TestComplex', 'ServiceTestClient2 TestBools', 'ServiceTestClient2 TestEnums',
            'ServiceTestClient2 TestPods', 'ServiceTestClient2 TestConstants', 'ServiceTestClient2 TestNamedArrays'],
        'wire' => ['ServiceTestClient2 TestWirePeekPoke'],
        'generators' => ['ServiceTestClient2 TestGenerators'],
        'errors' => ['ServiceTestClient2 TestExceptionParams', 'unsupported members', 'connection errors'],
        'auth' => ['authentication', 'object locks', 'object locks need a logged in user', 'monitor lock enter and exit',
            'ServiceTestClient2 TestNoLock'],
    ];
}

add_action('rest_api_init', static function (): void {
    register_rest_route('rr-php-wp-test/v1', '/groups', [
        'methods' => 'GET',
        'permission_callback' => '__return_true',
        'callback' => static function () {
            rr_php_wp_test_load();
            $groups = rr_php_wp_test_groups();
            // Every client test must be in a group
            $missing = array_values(array_diff(array_keys(rr_client_tests()), array_merge(...array_values($groups))));
            return ['groups' => array_keys($groups), 'missing' => $missing];
        },
    ]);
    register_rest_route('rr-php-wp-test/v1', '/run/(?P<group>[a-z0-9_]+)', [
        'methods' => 'GET',
        'permission_callback' => '__return_true',
        'callback' => static function (WP_REST_Request $req) {
            $groups = rr_php_wp_test_groups();
            $group = (string) $req['group'];
            if (!isset($groups[$group])) {
                return new WP_Error('rr_php_wp_test_group', 'unknown group', ['status' => 404]);
            }
            rr_php_wp_test_load();
            rr_test_reset();
            $transport = (string) ($req['transport'] ?? 'tcp');
            if ($transport === 'ws') {
                rr_test_transport('rr+ws://localhost:8080/robotraconteur');
            } elseif ($transport !== 'tcp') {
                return new WP_Error('rr_php_wp_test_transport', 'unknown transport', ['status' => 400]);
            }
            $tests = rr_client_tests();
            $ran = [];
            foreach ($groups[$group] as $name) {
                if (!isset($tests[$name])) {
                    rr_fail("no client test named $name");
                    continue;
                }
                rr_run($name, $tests[$name]);
                $ran[] = $name;
            }
            $t = $GLOBALS['rr_test'];
            return ['group' => $group, 'transport' => $transport, 'tests' => $ran, 'pass' => $t['pass'], 'fail' => $t['fail'], 'details' => $t['details']];
        },
    ]);
    register_rest_route('rr-php-wp-test/v1', '/stress', [
        'methods' => 'GET',
        'permission_callback' => '__return_true',
        'callback' => static function (WP_REST_Request $req) {
            rr_php_wp_test_load();
            $n = max(1, min(200, (int) ($req['n'] ?? 1)));
            $ok = 0;
            $errors = [];
            $t0 = hrtime(true);
            for ($i = 0; $i < $n; $i++) {
                try {
                    $r = rr_connect(rr_test_url(S1), ['timeout' => 5]);
                    try {
                        if ($r->d1 === 12.345 && $r->get_o1()->d1 !== null) {
                            $ok++;
                        }
                    } finally {
                        \RobotRaconteur\RobotRaconteur::disconnect($r);
                    }
                } catch (Throwable $e) {
                    if (count($errors) < 10) {
                        $errors[] = $e::class . ': ' . $e->getMessage();
                    }
                }
            }
            return ['n' => $n, 'ok' => $ok, 'ms' => (hrtime(true) - $t0) / 1e6, 'errors' => $errors, 'pid' => getmypid()];
        },
    ]);
});
