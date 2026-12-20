<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// Loads the Robot Raconteur PHP client runtime. Then require the autoload.php that rrphpgen generated.

declare(strict_types=1);

// Several plugins may each bundle a copy of the runtime: the first one loaded is used
if (class_exists(\RobotRaconteur\ServiceStub::class, false)) {
    return;
}

foreach (['DataTypes', 'Errors', 'NodeID', 'Values', 'Numeric', 'Message', 'Types', 'Pack', 'WebSocket', 'Client', 'ServiceStub'] as $f) {
    require_once __DIR__ . "/$f.php";
}
