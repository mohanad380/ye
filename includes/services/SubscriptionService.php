<?php
/**
 * ============================================================
 * SubscriptionService — نظام الاشتراكات وباقات العضوية
 * ============================================================
 */

defined('APP_RUNNING') or define('APP_RUNNING', true);
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/NotificationService.php';

class SubscriptionService {

    /**
     * جلب كافة خطط الاشتراك النشطة
     */
    public static function getPlans(?string $role = null): array {
        try {
            if ($role) {
                return DB::all("SELECT * FROM subscription_plans WHERE is_active = 1 AND role = ? ORDER BY price", [$role]);
            }
            return DB::all("SELECT * FROM subscription_plans WHERE is_active = 1 ORDER BY role, price");
        } catch (Throwable $e) {
            error_log("Get Plans Error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * جلب باقة اشتراك محددة بالمعرف
     */
    public static function getPlanById(int $plan_id): ?array {
        try {
            return DB::row("SELECT * FROM subscription_plans WHERE id = ?", [$plan_id]);
        } catch (Throwable $e) {
            error_log("Get Plan By ID Error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * الاشتراك الفعلي في باقة
     */
    public static function subscribe(int $user_id, int $plan_id, bool $auto_renew = false): array {
        $plan = self::getPlanById($plan_id);
        if (!$plan) {
            return ['status' => false, 'message' => 'خطة الاشتراك غير متوفرة.'];
        }

        $start_date = date('Y-m-d');
        $end_date = date('Y-m-d', strtotime('+' . $plan['duration_days'] . ' days'));

        try {
            // إلغاء أي اشتراك فعال حالي قبل تفعيل الجديد
            DB::exec("UPDATE user_subscriptions SET status = 'expired' WHERE user_id = ? AND status = 'active'", [$user_id]);

            // إدراج الاشتراك الجديد
            $res = DB::exec(
                "INSERT INTO user_subscriptions (user_id, plan_id, start_date, end_date, status, auto_renew) 
                 VALUES (?, ?, ?, ?, 'active', ?)",
                [$user_id, $plan_id, $start_date, $end_date, $auto_renew ? 1 : 0]
            );

            if ($res['rowCount'] > 0) {
                // تدوين الترقية في سجلات النشاط
                log_activity(
                    $user_id,
                    'subscription_created',
                    'subscription',
                    $plan_id,
                    "تم ترقية حساب المستخدم للباقت المميزة: {$plan['name']} حتى تاريخ $end_date"
                );

                // إرسال إشعار داخلي
                NotificationService::sendInApp(
                    $user_id,
                    "🎉 ترقية الحساب بنجاح!",
                    "تهانينا! تم تفعيل الاشتراك في '{$plan['name']}' بنجاح وهي صالحة حتى $end_date. استمتع بكافة المزايا المميزة الآن.",
                    SITE_ROOT . '/dashboard.php',
                    'fa-award',
                    'payment'
                );

                // تحديث وسام التوثيق تلقائياً في جداول الأطباء/المستشفيات كأثر مميز للاشتراك!
                $features = json_decode($plan['features'], true) ?: [];
                $level = 'none';
                if (in_array('verification_badge_platinum', $features)) $level = 'platinum';
                elseif (in_array('verification_badge_silver', $features)) $level = 'silver';
                elseif (in_array('verification_badge', $features)) $level = 'gold';

                if ($level !== 'none') {
                    if ($plan['role'] === 'doctor') {
                        DB::exec("UPDATE doctors SET is_verified = 1, verification_level = ? WHERE user_id = ?", [$level, $user_id]);
                    } elseif ($plan['role'] === 'hospital') {
                        DB::exec("UPDATE hospitals SET is_verified = 1, verification_level = ? WHERE user_id = ?", [$level, $user_id]);
                    }
                }

                return ['status' => true, 'message' => 'تم الاشتراك بنجاح وتفعيل المزايا.'];
            }
        } catch (Throwable $e) {
            error_log("Subscribe Action Error: " . $e->getMessage());
        }
        return ['status' => false, 'message' => 'فشل تفعيل الاشتراك. يرجى مراجعة الدعم.'];
    }

    /**
     * الحصول على الاشتراك الفعال للمستخدم
     */
    public static function getActiveSubscription(int $user_id): ?array {
        try {
            $today = date('Y-m-d');
            return DB::row(
                "SELECT us.*, sp.name as plan_name, sp.features, sp.price, sp.currency 
                 FROM user_subscriptions us 
                 JOIN subscription_plans sp ON us.plan_id = sp.id 
                 WHERE us.user_id = ? AND us.status = 'active' 
                 AND us.start_date <= ? AND us.end_date >= ? 
                 ORDER BY us.id DESC LIMIT 1",
                [$user_id, $today, $today]
            );
        } catch (Throwable $e) {
            error_log("Get Active Subscription Error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * التحقق من امتلاك ميزة معينة ضمن اشتراك المستخدم
     */
    public static function hasFeature(int $user_id, string $feature_key): bool {
        $sub = self::getActiveSubscription($user_id);
        if (!$sub) return false;

        $features = json_decode($sub['features'], true);
        return is_array($features) && in_array($feature_key, $features);
    }

    /**
     * تشغيل فحص انتهاء الصلاحية والتجديد التلقائي (Cron Engine)
     */
    public static function checkExpiredSubscriptions(): int {
        try {
            $today = date('Y-m-d');
            
            // جلب الاشتراكات المنتهية التي لا تزال نشطة
            $expired_subs = DB::all(
                "SELECT us.*, sp.price, sp.currency, sp.name as plan_name 
                 FROM user_subscriptions us 
                 JOIN subscription_plans sp ON us.plan_id = sp.id 
                 WHERE us.status = 'active' AND us.end_date < ?",
                [$today]
            );

            $processed = 0;
            require_once __DIR__ . '/PaymentService.php';

            foreach ($expired_subs as $sub) {
                $user_id = (int)$sub['user_id'];
                
                if ($sub['auto_renew'] == 1) {
                    // محاولة التجديد التلقائي من المحفظة الرقمية
                    $wallet_balance = PaymentService::getWalletBalance($user_id, $sub['currency']);
                    
                    if ($wallet_balance >= $sub['price']) {
                        // سحب قيمة الاشتراك وتجديده
                        $deducted = PaymentService::chargeWallet($user_id, (float)$sub['price'], $sub['currency'], 'subscription_payment', "تجديد تلقائي للباقة: {$sub['plan_name']}");
                        
                        if ($deducted) {
                            self::subscribe($user_id, (int)$sub['plan_id'], true);
                            log_activity(
                                $user_id,
                                'subscription_auto_renewed',
                                'subscription',
                                (int)$sub['plan_id'],
                                "تم تجديد الاشتراك تلقائياً بنجاح وسحب {$sub['price']} {$sub['currency']}"
                            );
                            $processed++;
                            continue;
                        }
                    }
                }

                // تجريد المزايا ووسم الاشتراك كمنتهي
                DB::exec("UPDATE user_subscriptions SET status = 'expired' WHERE id = ?", [$sub['id']]);
                
                // إزالة شارة التوثيق المميزة
                DB::exec("UPDATE doctors SET is_verified = 0, verification_level = 'none' WHERE user_id = ?", [$user_id]);
                DB::exec("UPDATE hospitals SET is_verified = 0, verification_level = 'none' WHERE user_id = ?", [$user_id]);

                // إشعار المستخدم
                NotificationService::sendInApp(
                    $user_id,
                    "⚠️ انتهت صلاحية اشتراكك",
                    "انتهى اشتراكك المميز في باقة '{$sub['plan_name']}'. يرجى تجديد الاشتراك للاستمرار بالتمتع بالمزايا وشارات التوثيق.",
                    SITE_ROOT . '/dashboard.php',
                    'fa-triangle-exclamation',
                    'system'
                );

                log_activity(
                    $user_id,
                    'subscription_expired',
                    'subscription',
                    (int)$sub['plan_id'],
                    "انتهى اشتراك المستخدم وتم إزالة المزايا المميزة"
                );

                $processed++;
            }

            return $processed;
        } catch (Throwable $e) {
            error_log("Cron Subscription Expiry Check Error: " . $e->getMessage());
            return 0;
        }
    }
}
