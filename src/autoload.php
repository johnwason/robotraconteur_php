<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// Loads the Robot Raconteur PHP client runtime. Then require the autoload.php that rrphpgen generated.

declare(strict_types=1);

foreach (['DataTypes', 'Errors', 'NodeID', 'Values', 'Numeric', 'Message', 'Types', 'Pack', 'Client', 'ServiceStub'] as $f) {
    require_once __DIR__ . "/$f.php";
}
