<?php
/**
 * ============================================================
 * AI\Crypto — تشفير/فك تشفير مفاتيح API بشكل آمن
 * ============================================================
 * يستخدم AES-256-CBC مع SECRET_KEY من config.php
 * لا تُكشف المفاتيح أبداً في الواجهة الأمامية.
 */

require_once __DIR__ . '/../config.php';

class AICrypto
{
    /** الحصول على مفتاح مشتق ثابت 32 بايت */
    private static function key(): string
    {
        return hash('sha256', SECRET_KEY . '|ai-crypto-v1', true);
    }

    /**
     * تشفير سلسلة نصية وإرجاعها بصيغة base64 (iv|cipher).
     */
    public static function encrypt(?string $plaintext): ?string
    {
        if ($plaintext === null || $plaintext === '') return null;
        $iv = random_bytes(16);
        $cipher = openssl_encrypt(
            $plaintext,
            'aes-256-cbc',
            self::key(),
            OPENSSL_RAW_DATA,
            $iv
        );
        if ($cipher === false) return null;
        return base64_encode($iv . $cipher);
    }

    /**
     * فك تشفير سلسلة base64 وإرجاع النص الأصلي.
     */
    public static function decrypt(?string $b64): ?string
    {
        if ($b64 === null || $b64 === '') return null;
        $raw = base64_decode($b64, true);
        if ($raw === false || strlen($raw) < 17) return null;
        $iv = substr($raw, 0, 16);
        $cipher = substr($raw, 16);
        $plain = openssl_decrypt(
            $cipher,
            'aes-256-cbc',
            self::key(),
            OPENSSL_RAW_DATA,
            $iv
        );
        return $plain === false ? null : $plain;
    }

    /**
     * إخفاء مفتاح للعرض: أول 4 أحرف + ****
     */
    public static function mask(?string $plain): string
    {
        if (!$plain) return '—';
        $len = strlen($plain);
        if ($len <= 8) return str_repeat('•', $len);
        return substr($plain, 0, 4) . str_repeat('•', max(4, $len - 8)) . substr($plain, -4);
    }
}
