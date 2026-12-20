<?php
/**
 * Plugin Name:       Robot Raconteur Telemetry (example)
 * Description:       Example: reads telemetry from a Robot Raconteur service with the pure-PHP client and shows it with a shortcode. Experimental.
 * Version:           0.1.0
 * Requires PHP:      8.1
 * License:           Apache-2.0
 * Text Domain:       rr-telemetry
 *
 * Each REST request opens a short connection to the robot, reads the configured members, and disconnects. The
 * result is cached in a transient so that many visitors cause one connection per cache period.
 *
 * Bundle before use (see README.md):
 *   lib/robotraconteur/   a copy of robotraconteur_php/src (the runtime)
 *   generated/            rrphpgen output for the robot's service definitions (and their imports)
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

const RR_TELEMETRY_VERSION = '0.1.0';
const RR_TELEMETRY_OPTION = 'rr_telemetry_settings';

require_once __DIR__ . '/includes/class-rr-telemetry.php';
require_once __DIR__ . '/includes/class-rr-telemetry-admin.php';

RR_Telemetry::instance(__FILE__)->register();
if (is_admin()) {
    (new RR_Telemetry_Admin())->register();
}
