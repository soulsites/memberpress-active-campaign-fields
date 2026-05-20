<?php
/**
 * Plugin Name: MP AC Custom Fields
 * Plugin URI:  https://soulsites.eu
 * Description: Adds configurable custom fields (e.g. "Errechneter Geburtstermin") to MemberPress checkout and syncs them to ActiveCampaign custom fields.
 * Version:     2.0.0
 * Author:      Soulsites OÜ
 * Text Domain: mp-ac-fields
 * Domain Path: /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'MP_AC_VERSION', '2.0.0' );
define( 'MP_AC_FILE',    __FILE__ );
define( 'MP_AC_DIR',     plugin_dir_path( __FILE__ ) );
define( 'MP_AC_URL',     plugin_dir_url( __FILE__ ) );

require_once MP_AC_DIR . 'includes/class-settings.php';
require_once MP_AC_DIR . 'includes/class-field.php';

add_action( 'plugins_loaded', function () {
    new MP_AC_Settings();
    new MP_AC_Field();
} );
