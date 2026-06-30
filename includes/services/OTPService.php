<?php
/**
 * ============================================================
 * OTPService — نظام التحقق الموحد (Email, WhatsApp, SMS)
 * ============================================================
 */

defined('APP_RUNNING') or define('APP_RUNNING', true);
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/ConfigService.php';

class OTPService {

    /**
     * التحقق من إمكانية الإرسال لمنع السبام (مرة كل 60 ثانية)
     */
    public static function canSend(string $identifier): bool {
        try {
            $last_sent = DB::scalar(
                "SELECT created_at FROM otp_codes 
                 WHERE identifier = ? 
                 ORDER BY created_at DESC LIMIT 1",
                [$identifier]
            );
            if ($last_sent) {
                $diff = time() - strtotime($last_sent);
                return $diff >= 60; // يجب الانتظار دقيقة على الأقل
            }
        } catch (Throwable $e) {}
        return true;
    }

    /**
     * توليد وإرسال كود OTP جديد
     */
    public static function sendOTP(string $identifier, string $channel, ?int $user_id = null): array {
        if (!self::canSend($identifier)) {
            return ['status' => false, 'message' => 'يرجى الانتظار 60 ثانية قبل إعادة إرسال الكود.'];
        }

        // توليد كود عشوائي من 6 أرقام
        $code = (string)random_int(100000, 999999);
        $expiry_minutes = 5;
        $expires_at = date('Y-m-d H:i:s', time() + ($expiry_minutes * 60));

        $driver = 'mock';
        if ($channel === 'email') {
            $driver = ConfigService::get('email_driver', 'smtp');
        } elseif ($channel === 'whatsapp') {
            $driver = ConfigService::get('whatsapp_driver', 'mock');
        } elseif ($channel === 'sms') {
            $driver = ConfigService::get('sms_driver', 'mock');
        }

        try {
            // حفظ الكود في قاعدة البيانات
            DB::exec(
                "INSERT INTO otp_codes (user_id, channel, identifier, code, expires_at, provider, ip_address, user_agent) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $user_id,
                    $channel,
                    $identifier,
                    $code,
                    $expires_at,
                    $driver,
                    $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                    substr($_SERVER['HTTP_USER_AGENT'] ?? 'unknown', 0, 255)
                ]
            );

            // استدعاء دالة الإرسال الفعلي حسب القناة والـ driver
            $sent = self::dispatch($identifier, $code, $channel, $driver);

            if ($sent) {
                // تدوين النشاط للأمان
                log_activity(
                    $user_id,
                    'otp_sent',
                    'auth',
                    null,
                    "تم إرسال كود OTP تحقق إلى ($identifier) عبر قناة ($channel) باستخدام ($driver)"
                );
                return ['status' => true, 'message' => 'تم إرسال كود التحقق بنجاح.', 'expires_in' => $expiry_minutes];
            } else {
                // محاولة Fallback إلى قناة أخرى إن فشل الإرسال الأساسي
                if ($channel === 'sms' && $driver !== 'mock') {
                    error_log("Primary SMS driver failed, fallback to Email...");
                    return self::sendOTP($identifier, 'email', $user_id);
                }
                return ['status' => false, 'message' => 'فشل إرسال كود التحقق. يرجى مراجعة الدعم.'];
            }

        } catch (Throwable $e) {
            error_log("OTP Send General Error: " . $e->getMessage());
            return ['status' => false, 'message' => 'حدث خطأ غير متوقع أثناء إرسال كود التحقق.'];
        }
    }

    /**
     * واجهة التوزيع والإرسال الفعلي للمزودين
     */
    private static function dispatch(string $identifier, string $code, string $channel, string $driver): bool {
        $message = "كود التحقق الخاص بك للدليل الطبي اليمني هو: $code. هذا الكود صالح لمدة 5 دقائق.";

        if ($driver === 'mock') {
            // محاكاة للتطوير والاختبار المحلي
            $log_path = STORAGE_PATH . '/logs/otp-simulation.log';
            $dir = dirname($log_path);
            if (!is_dir($dir)) mkdir($dir, 0777, true);
            $sim_entry = "[" . date('Y-m-d H:i:s') . "] OTP Verification sent to ($identifier) via channel ($channel) code: [$code]\n";
            file_put_contents($log_path, $sim_entry, FILE_APPEND);
            return true;
        }

        // 1) إرسال عبر البريد الإلكتروني
        if ($channel === 'email') {
            if ($driver === 'smtp') {
                return self::sendSmtpEmail($identifier, 'رمز التحقق - الدليل الطبي اليمني', $message);
            } elseif ($driver === 'brevo') {
                return self::sendBrevoEmail($identifier, $code);
            } elseif ($driver === 'resend') {
                return self::sendResendEmail($identifier, $code);
            }
        }

        // 2) إرسال عبر الواتساب
        if ($channel === 'whatsapp') {
            if ($driver === 'cloud_api') {
                return self::sendWhatsAppCloud($identifier, $code);
            } elseif ($driver === 'ultramsg') {
                return self::sendWhatsAppUltraMsg($identifier, $message);
            }
        }

        // 3) إرسال عبر رسائل SMS الجوال
        if ($channel === 'sms') {
            if ($driver === 'twilio') {
                return self::sendTwilioSms($identifier, $message);
            }
        }

        return false;
    }

    /**
     * التحقق من صحة كود OTP المدخل
     */
    public static function verifyOTP(string $identifier, string $code): array {
        try {
            $otp = DB::row(
                "SELECT * FROM otp_codes 
                 WHERE identifier = ? AND is_used = 0 
                 ORDER BY created_at DESC LIMIT 1",
                [$identifier]
            );

            if (!$otp) {
                return ['status' => false, 'message' => 'كود التحقق غير صحيح أو غير متوفر.'];
            }

            // فحص انتهاء الصلاحية
            if (time() > strtotime($otp['expires_at'])) {
                return ['status' => false, 'message' => 'رمز التحقق انتهت صلاحيته.'];
            }

            // مطابقة الكود
            if ($otp['code'] !== $code) {
                // زيادة عدد المحاولات الخاطئة
                $new_attempts = $otp['attempts'] + 1;
                if ($new_attempts >= 3) {
                    // إتلاف الكود تماماً لمنع هجمات التخمين
                    DB::exec("UPDATE otp_codes SET is_used = 1 WHERE id = ?", [$otp['id']]);
                    return ['status' => false, 'message' => 'تم تجاوز الحد الأقصى للمحاولات الخاطئة. تم إتلاف الرمز، يرجى طلب رمز جديد.'];
                } else {
                    DB::exec("UPDATE otp_codes SET attempts = ? WHERE id = ?", [$new_attempts, $otp['id']]);
                    return ['status' => false, 'message' => 'رمز تحقق غير صحيح. المحاولات المتبقية: ' . (3 - $new_attempts)];
                }
            }

            // تفعيل النجاح ووسم الكود كمستعمل
            DB::exec("UPDATE otp_codes SET is_used = 1 WHERE id = ?", [$otp['id']]);
            
            // تفعيل حساب المستخدم تلقائياً إن وجد
            if ($otp['user_id']) {
                DB::exec("UPDATE users SET status = 'active' WHERE id = ?", [$otp['user_id']]);
            }

            log_activity(
                $otp['user_id'],
                'otp_verified_success',
                'auth',
                null,
                "تم التحقق بنجاح من كود OTP الخاص بـ ($identifier)"
            );

            return ['status' => true, 'message' => 'تم التحقق بنجاح!'];

        } catch (Throwable $e) {
            error_log("OTP Verification Error: " . $e->getMessage());
            return ['status' => false, 'message' => 'حدث خطأ أثناء فحص كود التحقق.'];
        }
    }

    /* ====================================================================
     *  أكواد إرسال API للشركات الخارجية (Brevo, Resend, Twilio, WhatsApp)
     * ==================================================================== */

    private static function sendSmtpEmail(string $email, string $subject, string $body): bool {
        $to = $email;
        $from = ConfigService::get('from_email', 'noreply@yemen-medical.com');
        $from_name = ConfigService::get('from_name', 'الدليل الطبي اليمني');
        $headers = "MIME-Version: 1.0" . "\r\n";
        $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
        $headers .= "From: =?utf-8?B?" . base64_encode($from_name) . "?= <" . $from . ">" . "\r\n";
        
        $html = "
        <div dir='rtl' style='font-family: Cairo, Arial, sans-serif; padding: 20px; border-radius: 12px; border: 1px solid #e2e8f0; max-width: 600px; margin: auto;'>
            <h2 style='color: #0ea5e9;'>الدليل الطبي اليمني</h2>
            <p>$body</p>
            <hr style='border-color: #f1f5f9;' />
            <p style='font-size: 11px; color: #94a3b8;'>تم إرسال هذا البريد تلقائياً، يرجى عدم الرد.</p>
        </div>";

        try {
            return mail($to, $subject, $html, $headers);
        } catch (Throwable $e) {
            error_log("SMTP Native Mail Failure: " . $e->getMessage());
            return false;
        }
    }

    private static function sendBrevoEmail(string $email, string $code): bool {
        $api_key = ConfigService::get('brevo_api_key');
        if (!$api_key) return false;

        $url = 'https://api.brevo.com/v3/smtp/email';
        $payload = [
            'sender' => ['name' => ConfigService::get('from_name'), 'email' => ConfigService::get('from_email')],
            'to' => [['email' => $email]],
            'subject' => 'رمز التحقق الخاص بك',
            'htmlContent' => "<h3>رمز التحقق الخاص بك هو: <span style='color:#0ea5e9; font-size:24px; font-weight:bold;'>$code</span></h3>"
        ];

        return self::callCurlJson($url, $payload, ["api-key: $api_key"]);
    }

    private static function sendResendEmail(string $email, string $code): bool {
        $api_key = ConfigService::get('resend_api_key');
        if (!$api_key) return false;

        $url = 'https://api.resend.com/emails';
        $payload = [
            'from' => ConfigService::get('from_name') . ' <' . ConfigService::get('from_email') . '>',
            'to' => [$email],
            'subject' => 'رمز التحقق الخاص بك',
            'html' => "<h3>رمز التحقق الخاص بك هو: <span style='color:#0ea5e9; font-size:24px; font-weight:bold;'>$code</span></h3>"
        ];

        return self::callCurlJson($url, $payload, ["Authorization: Bearer $api_key"]);
    }

    private static function sendWhatsAppCloud(string $phone, string $code): bool {
        $token = ConfigService::get('whatsapp_cloud_token');
        $phone_id = ConfigService::get('whatsapp_cloud_phone_id');
        if (!$token || !$phone_id) return false;

        // تنظيف رقم الهاتف وإضافة رمز الدولة الافتراضي (اليمن 967 إن لم يكن موجوداً)
        $clean_phone = self::formatInternationalPhone($phone);
        
        $url = "https://graph.facebook.com/v17.0/$phone_id/messages";
        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $clean_phone,
            'type' => 'template',
            'template' => [
                'name' => 'verification_code', // يجب أن يكون مفعلاً في فيسبوك
                'language' => ['code' => 'ar'],
                'components' => [
                    [
                        'type' => 'body',
                        'parameters' => [
                            ['type' => 'text', 'text' => $code]
                        ]
                    ]
                ]
            ]
        ];

        return self::callCurlJson($url, $payload, ["Authorization: Bearer $token"]);
    }

    private static function sendWhatsAppUltraMsg(string $phone, string $message): bool {
        $instance = ConfigService::get('ultramsg_instance_id');
        $token = ConfigService::get('ultramsg_token');
        if (!$instance || !$token) return false;

        $clean_phone = self::formatInternationalPhone($phone);
        $url = "https://api.ultramsg.com/$instance/messages/chat";
        $payload = [
            'token' => $token,
            'to' => $clean_phone,
            'body' => $message
        ];

        // UltraMsg يرسل بصيغة application/x-www-form-urlencoded
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($payload));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $res = curl_exec($ch);
        curl_close($ch);

        return $res !== false;
    }

    private static function sendTwilioSms(string $phone, string $message): bool {
        $sid = ConfigService::get('sms_twilio_sid');
        $token = ConfigService::get('sms_twilio_auth_token');
        $from = ConfigService::get('sms_twilio_number');
        if (!$sid || !$token || !$from) return false;

        $clean_phone = self::formatInternationalPhone($phone);
        $url = "https://api.twilio.com/2010-04-01/Accounts/$sid/Messages.json";

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_USERPWD, "$sid:$token");
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
            'To' => '+' . $clean_phone,
            'From' => $from,
            'Body' => $message
        ]));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $res = curl_exec($ch);
        curl_close($ch);

        return $res !== false;
    }

    private static function formatInternationalPhone(string $phone): string {
        $phone = preg_replace('/\D/', '', $phone); // إزالة أي شيء غير الأرقام
        if (strpos($phone, '00') === 0) {
            $phone = substr($phone, 2);
        }
        // إذا بدأ بالصفر المحلي لليمن، نحذفه ونضيف رمز اليمن الدولي
        if (strpos($phone, '0') === 0) {
            $phone = '967' . substr($phone, 1);
        }
        // إذا لم يبدأ برمز الدولة، نفترض أنه يمني ونضيفه
        if (strlen($phone) === 9 && (strpos($phone, '77') === 0 || strpos($phone, '73') === 0 || strpos($phone, '71') === 0 || strpos($phone, '70') === 0)) {
            $phone = '967' . $phone;
        }
        return $phone;
    }

    private static function callCurlJson(string $url, array $data, array $headers = []): bool {
        $ch = curl_init($url);
        $postData = json_encode($data);
        
        $default_headers = [
            'Content-Type: application/json',
            'Content-Length: ' . strlen($postData)
        ];
        
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array_merge($default_headers, $headers));
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        
        $result = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        return $result !== false && $status >= 200 && $status < 300;
    }
}
