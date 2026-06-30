<?php
/**
 * ============================================================================
 * نقطة الدخول الرئيسية - Front Controller
 * Yemen Medical Guide
 * ============================================================================
 */

define('APP_RUNNING', true);
define('ROOT_PATH', dirname(__DIR__));

require_once ROOT_PATH . '/app/Core/App.php';

$app = new \App\Core\App();
$app->run();
