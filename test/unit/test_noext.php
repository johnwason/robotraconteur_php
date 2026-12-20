<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// The runtime and the generated thunks load and work under "php -n" (no php.ini, so only the built-in
// extensions): no extension beyond what every PHP build has is needed.

declare(strict_types=1);

require __DIR__ . '/../support/harness.php';

$root = dirname(__DIR__, 2);
$code = <<<'PHP'
require $argv[1] . '/src/autoload.php';
require $argv[1] . '/build/generated/autoload.php';
use RobotRaconteur\{Message, MessageEntry, Pack, TypeRegistry};
$reg = TypeRegistry::default();
$pod = (object) ['i1' => 5, 'i2' => array_fill(0, 15, -1), 'i3' => [1, 2]];
$e = Pack::pack('p', 'com.robotraconteur.testing.TestService3.testpod2', $pod, $reg);
$m = new Message();
$entry = new MessageEntry(1101);
$entry->elements[] = $e;
$m->entries[] = $entry;
$back = Message::deserialize($m->serialize());
$v = Pack::unpack($back->entries[0]->elements[0], 'com.robotraconteur.testing.TestService3.testpod2', $reg);
echo json_encode([$v->i1, $v->i2[14], $v->i3, get_class($v), extension_loaded('mbstring'), extension_loaded('sockets')]);
PHP;
$out = shell_exec(escapeshellarg(PHP_BINARY) . ' -n -d zend.assertions=1 -r ' . escapeshellarg($code) . ' ' . escapeshellarg($root) . ' 2>&1');
rr_group('php -n');
check_eq(json_decode((string) $out, true), [5, -1, [1, 2], 'Com\\Robotraconteur\\Testing\\TestService3\\testpod2', false, false], "output: $out");
rr_test_summary();
