<?php
/**
 * Optional Must-Use loader for Palec.net B-Complex.
 *
 * Prefer classic install: zip the `palec-b-complex/` folder and upload via
 * Plugins → Add New → Upload Plugin, then Activate.
 *
 * Use this loader only if you want the plugin always-on under mu-plugins:
 * 1. Copy `palec-b-complex/` into wp-content/mu-plugins/palec-b-complex/
 * 2. Copy this file into wp-content/mu-plugins/palec-b-complex-loader.php
 * 3. Do NOT also keep an active copy under wp-content/plugins/
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/palec-b-complex/palec-b-complex.php';
