<?php
/**
 * ============================================================
 * Services Loader — موزع الخدمات المتكاملة للبرنامج
 * ============================================================
 */

defined('APP_RUNNING') or define('APP_RUNNING', true);

// 1) تحميل الخدمات الأساسية بالتسلسل الصحيح
require_once __DIR__ . '/services/ConfigService.php';
require_once __DIR__ . '/services/SecurityService.php';
require_once __DIR__ . '/services/OTPService.php';
require_once __DIR__ . '/services/NotificationService.php';
require_once __DIR__ . '/services/AdService.php';
require_once __DIR__ . '/services/SubscriptionService.php';
require_once __DIR__ . '/services/PaymentService.php';

// 2) ربط تتبع الأجهزة تلقائياً عند تسجيل الدخول نشط
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!empty($_SESSION['user_id'])) {
    SecurityService::trackDevice((int)$_SESSION['user_id']);
}
