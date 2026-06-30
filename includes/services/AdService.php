<?php
/**
 * ============================================================
 * AdService — نظام الإعلانات والربح الذكي
 * ============================================================
 */

defined('APP_RUNNING') or define('APP_RUNNING', true);
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers.php';

class AdService {

    /**
     * إنشاء إعلان داخلي جديد
     */
    public static function createAd(
        string $title,
        string $ad_type,
        string $image_path,
        string $link_url,
        ?int $doctor_id = null,
        ?int $hospital_id = null,
        string $start_date = '',
        string $end_date = ''
    ): bool {
        try {
            if (empty($start_date)) $start_date = date('Y-m-d');
            if (empty($end_date)) $end_date = date('Y-m-d', strtotime('+30 days'));

            $res = DB::exec(
                "INSERT INTO advertisements (title, ad_type, image_path, link_url, doctor_id, hospital_id, status, start_date, end_date) 
                 VALUES (?, ?, ?, ?, ?, ?, 'pending', ?, ?)",
                [$title, $ad_type, $image_path, $link_url, $doctor_id, $hospital_id, $start_date, $end_date]
            );
            return $res['rowCount'] > 0;
        } catch (Throwable $e) {
            error_log("Create Ad Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * جلب إعلان نشط بشكل عشوائي لمساحة إعلانية معينة
     */
    public static function getAdSpace(string $ad_type): ?array {
        try {
            $today = date('Y-m-d');
            $ad = DB::row(
                "SELECT * FROM advertisements 
                 WHERE ad_type = ? AND status = 'active' 
                 AND start_date <= ? AND end_date >= ? 
                 ORDER BY RAND() LIMIT 1",
                [$ad_type, $today, $today]
            );
            
            if ($ad) {
                // تسجيل المشاهدة
                self::logImpression((int)$ad['id']);
                return $ad;
            }
        } catch (Throwable $e) {
            error_log("Get Ad Space Error: " . $e->getMessage());
        }
        return null;
    }

    /**
     * تسجيل مشاهدة الإعلان (Impression)
     */
    public static function logImpression(int $ad_id): void {
        try {
            $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            $ua = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';

            // زيادة العداد
            DB::exec("UPDATE advertisements SET impressions_count = impressions_count + 1 WHERE id = ?", [$ad_id]);
            // حفظ تفاصيل التحليل
            DB::exec(
                "INSERT INTO ad_analytics (ad_id, event_type, ip_address, user_agent) VALUES (?, 'impression', ?, ?)",
                [$ad_id, $ip, substr($ua, 0, 255)]
            );
        } catch (Throwable $e) {
            error_log("Log Ad Impression Error: " . $e->getMessage());
        }
    }

    /**
     * تسجيل نقرة على الإعلان (Click)
     */
    public static function logClick(int $ad_id): void {
        try {
            $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            $ua = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';

            // زيادة العداد
            DB::exec("UPDATE advertisements SET clicks_count = clicks_count + 1 WHERE id = ?", [$ad_id]);
            // حفظ التحليل
            DB::exec(
                "INSERT INTO ad_analytics (ad_id, event_type, ip_address, user_agent) VALUES (?, 'click', ?, ?)",
                [$ad_id, $ip, substr($ua, 0, 255)]
            );
        } catch (Throwable $e) {
            error_log("Log Ad Click Error: " . $e->getMessage());
        }
    }

    /**
     * طباعة المساحة الإعلانية - تدعم الإعلانات الداخلية و Google AdSense
     */
    public static function renderAd(string $ad_type): void {
        $ad = self::getAdSpace($ad_type);

        if ($ad) {
            $click_url = SITE_ROOT . '/api/ad_redirect.php?id=' . $ad['id'];
            $img_url = SITE_ROOT . $ad['image_path'];

            if ($ad_type === 'popup') {
                // عرض إعلان منبثق احترافي (Modal Popup) مع تفادي الإزعاج باستخدام sessionStorage
                $ad_id = (int)$ad['id'];
                echo "
                <div id='ymd-popup-ad-{$ad_id}' class='fixed inset-0 z-[9999] hidden items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm transition-opacity duration-300 opacity-0'>
                    <div class='bg-white dark:bg-slate-900 rounded-3xl overflow-hidden shadow-2xl max-w-lg w-full border border-slate-100 dark:border-slate-800 transform scale-95 transition-transform duration-300 relative'>
                        <!-- زر الإغلاق -->
                        <button onclick='closeYmdPopup({$ad_id})' class='absolute top-4 left-4 bg-slate-900/40 hover:bg-slate-900/60 text-white rounded-full w-8 h-8 flex items-center justify-center transition-colors z-10' title='إغلاق'>
                            <i class='fas fa-times'></i>
                        </button>
                        
                        <!-- الرابط والصورة -->
                        <a href='" . e($click_url) . "' target='_blank' rel='noopener noreferrer' class='block w-full h-auto'>
                            <img src='" . e($img_url) . "' alt='" . e($ad['title']) . "' class='w-full h-auto object-cover' />
                        </a>
                        
                        <!-- معلومات إضافية أسفل البوب اب -->
                        <div class='p-5 flex items-center justify-between bg-slate-50 dark:bg-slate-800/40 border-t border-slate-100 dark:border-slate-800'>
                            <div>
                                <h4 class='font-bold text-slate-800 dark:text-slate-100 text-sm'>" . e($ad['title']) . "</h4>
                                <span class='text-[10px] text-muted font-bold tracking-wider uppercase'><i class='fas fa-rectangle-ad text-medical-500 ml-1'></i> إعلان ممول</span>
                            </div>
                            <a href='" . e($click_url) . "' target='_blank' class='bg-medical-600 hover:bg-medical-700 text-white text-xs font-bold px-4 py-2 rounded-xl transition shadow-sm hover:shadow-md whitespace-nowrap'>عرض التفاصيل</a>
                        </div>
                    </div>
                </div>
                <script>
                    document.addEventListener('DOMContentLoaded', function() {
                        const adId = {$ad_id};
                        const adKey = 'ymd_popup_shown_' + adId;
                        // التحقق من أن المستخدم لم يره في نفس الجلسة لتجنب الإزعاج
                        if (!sessionStorage.getItem(adKey)) {
                            const modal = document.getElementById('ymd-popup-ad-' + adId);
                            if (modal) {
                                modal.classList.remove('hidden');
                                modal.classList.add('flex');
                                setTimeout(() => {
                                    modal.classList.remove('opacity-0');
                                    modal.querySelector('.transform').classList.remove('scale-95');
                                    modal.querySelector('.transform').classList.add('scale-100');
                                }, 50);
                            }
                        }
                    });
                    
                    function closeYmdPopup(adId) {
                        const modal = document.getElementById('ymd-popup-ad-' + adId);
                        if (modal) {
                            modal.classList.add('opacity-0');
                            modal.querySelector('.transform').classList.remove('scale-100');
                            modal.querySelector('.transform').classList.add('scale-95');
                            setTimeout(() => {
                                modal.classList.remove('flex');
                                modal.classList.add('hidden');
                                // حفظ في الجلسة أن الإعلان عُرض بالفعل
                                sessionStorage.setItem('ymd_popup_shown_' + adId, 'true');
                            }, 300);
                        }
                    }
                </script>";
            } else {
                // إعلان داخلي عادي (بنر أو جانبي)
                echo "
                <div class='ad-container my-6 text-center u-fade-in relative group overflow-hidden rounded-2xl shadow-sm border border-slate-100 dark:border-slate-800' style='max-width:100%;'>
                    <a href='" . e($click_url) . "' target='_blank' rel='noopener noreferrer' class='block'>
                        <img src='" . e($img_url) . "' alt='" . e($ad['title']) . "' class='w-full h-auto object-cover hover:scale-105 transition-transform duration-350' />
                    </a>
                    <span class='absolute top-2 right-2 bg-slate-900/60 backdrop-blur-sm text-white text-[9px] font-bold px-2 py-0.5 rounded-md select-none pointer-events-none'>إعلان</span>
                </div>";
            }
        } else {
            // Google AdSense - متوافق مع السياسات وبمظهر فاخر (لا يُعرض للبوب اب إذا كان فارغاً)
            if ($ad_type !== 'popup') {
                $ad_client = ConfigService::get('google_adsense_client_id', 'ca-pub-1234567890123456'); 
                $ad_slot   = ConfigService::get('google_adsense_slot_id', '9876543210');
                
                $is_prod = (defined('APP_ENV') && APP_ENV === 'production');
                
                if ($is_prod && $ad_client !== 'ca-pub-1234567890123456') {
                    // إعلان جوجل أدسنس الحقيقي
                    echo "
                    <div class='ad-google-container my-6 text-center' style='max-width:100%;'>
                        <script async src='https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=" . e($ad_client) . "' crossorigin='anonymous'></script>
                        <ins class='adsbygoogle'
                             style='display:block'
                             data-ad-client='" . e($ad_client) . "'
                             data-ad-slot='" . e($ad_slot) . "'
                             data-ad-format='auto'
                             data-full-width-responsive='true'></ins>
                        <script>
                             (adsbygoogle = window.adsbygoogle || []).push({});
                        </script>
                    </div>";
                } else {
                    // المظهر التجريبي الاحتياطي للوحة التحكم وتطوير البرنامج
                    echo "
                    <div class='ad-google-container my-6 text-center u-fade-in' style='max-width:100%;'>
                        <div class='adsense-placeholder bg-slate-50 dark:bg-slate-800/40 rounded-2xl border-2 border-dashed border-slate-200 dark:border-slate-700 py-6 px-4 flex flex-col items-center justify-center min-h-[120px] transition-all hover:bg-slate-100/50 dark:hover:bg-slate-800/80' data-ad-client='" . e($ad_client) . "' data-ad-slot='" . e($ad_slot) . "'>
                            <div class='w-8 h-8 rounded-lg bg-slate-200 dark:bg-slate-700 flex items-center justify-center text-slate-400 dark:text-slate-500 mb-2'><i class='fas fa-rectangle-ad'></i></div>
                            <span class='text-[10px] text-muted font-bold tracking-wider select-none'>إعلان بواسطة GOOGLE ADSENSE (تجريبي)</span>
                            <p class='text-[11px] text-muted mt-1 select-none'>مساحة إعلانية مخصصة للمنشآت والمراكز الطبية</p>
                        </div>
                    </div>";
                }
            }
        }
    }

    /**
     * جلب إحصائيات الأرباح والمشاهدات للإعلانات
     */
    public static function getEarningsStats(?int $doctor_id = null, ?int $hospital_id = null): array {
        try {
            $query = "SELECT COUNT(*) as total_ads, 
                      SUM(impressions_count) as total_impressions, 
                      SUM(clicks_count) as total_clicks 
                      FROM advertisements WHERE 1=1";
            $params = [];

            if ($doctor_id) {
                $query .= " AND doctor_id = ?";
                $params[] = $doctor_id;
            } elseif ($hospital_id) {
                $query .= " AND hospital_id = ?";
                $params[] = $hospital_id;
            }

            $stats = DB::row($query, $params);
            
            $total_impressions = $stats['total_impressions'] ?? 0;
            $total_clicks = $stats['total_clicks'] ?? 0;
            
            // نسبة النقر للظهور CTR
            $ctr = $total_impressions > 0 ? round(($total_clicks / $total_impressions) * 100, 2) : 0;
            
            // الأرباح التقريبية (على افتراض 0.05 دولار لكل نقرة)
            $estimated_earnings_usd = $total_clicks * 0.05;
            $estimated_earnings_yer = $estimated_earnings_usd * 600; // سعر الصرف في اليمن

            return [
                'total_ads' => (int)($stats['total_ads'] ?? 0),
                'total_impressions' => (int)$total_impressions,
                'total_clicks' => (int)$total_clicks,
                'ctr' => $ctr . '%',
                'earnings_usd' => number_format($estimated_earnings_usd, 2),
                'earnings_yer' => number_format($estimated_earnings_yer, 2),
            ];

        } catch (Throwable $e) {
            error_log("Get Ad Earnings Stats Error: " . $e->getMessage());
            return [];
        }
    }
}
