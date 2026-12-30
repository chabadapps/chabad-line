<?php
/** Chabad Line: loads the app. The screens are app.php and messages.js, the phone menu is menu.php, everything about texts and calls starts in sms.php. */
if ( ! defined( 'ABSPATH' ) ) exit;
define( 'CBL_VER', '1.0.0' );
foreach ( array( 'core', 'login', 'civicrm', 'zman', 'week', 'menu', 'push', 'app', 'sms', 'setup' ) as $f ) require_once __DIR__ . "/$f.php";
