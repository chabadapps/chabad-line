<?php
/** Chabad Line: loads the app. The screens are app.php and messages.js, the phone menu is menu.php (the simple one from Setup) and menu-tab.php (the one made in the app), everything about texts and calls starts in sms.php. */
if ( ! defined( 'ABSPATH' ) ) exit;
define( 'CBL_VER', '4.0.0' );
foreach ( array( 'core', 'login', 'salesforce', 'civicrm', 'zman', 'week', 'menu', 'push', 'app', 'sms', 'devices', 'setup' ) as $f ) require_once __DIR__ . "/$f.php";
