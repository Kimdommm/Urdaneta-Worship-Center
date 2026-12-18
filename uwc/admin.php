<?php
// Private admin entry point on the SAME UWC domain and MySQL database.
// Only accounts with role='admin' can authenticate and access admin features.
define('UWC_ADMIN_ENTRY', true);
$_GET['p'] = 'adminlogin';
require __DIR__ . '/index.php';
