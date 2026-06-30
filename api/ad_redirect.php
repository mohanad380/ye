<?php
/**
 * ============================================================
 * معالج نقرات الإعلانات وإحصائيات التحويل
 * ============================================================
 */

define('APP_RUNNING', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/services_loader.php';

$ad_id = (int)param('id');

if ($ad_id > 0) {
    try {
        // تسجيل النقرة
        AdService::logClick($ad_id);
        
        // جلب رابط التحويل
        $ad = DB::row("SELECT link_url FROM advertisements WHERE id = ?", [$ad_id]);
        if ($ad && !empty($ad['link_url'])) {
            header('Location: ' . $ad['link_url']);
            exit;
        }
    } catch (Throwable $e) {
        error_log("Ad Redirect Failure: " . $e->getMessage());
    }
}

// تحويل احتياطي للرئيسية في حال الفشل
header('Location: ' . SITE_ROOT . '/');
exit;
