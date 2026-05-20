<?php
/**
 * Plugin Name: MP AC Due Date Field
 * Plugin URI:  https://soulsites.eu
 * Description: Adds an optional "Errechneter Geburtstermin" field to MemberPress checkout and syncs it to ActiveCampaign as a custom field.
 * Version:     1.1.0
 * Author:      Soulsites OÜ
 * Text Domain: mp-ac-due-date
 * Domain Path: /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'MP_AC_DUE_DATE_VERSION', '1.1.0' );
define( 'MP_AC_DUE_DATE_FILE',    __FILE__ );
define( 'MP_AC_DUE_DATE_DIR',     plugin_dir_path( __FILE__ ) );

require_once MP_AC_DUE_DATE_DIR . 'includes/class-settings.php';
require_once MP_AC_DUE_DATE_DIR . 'includes/class-field.php';

add_action( 'plugins_loaded', function () {
    new MP_AC_Due_Date_Settings();
    new MP_AC_Due_Date_Field();
} );
