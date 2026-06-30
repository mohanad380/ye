<?php
/**
 * ============================================================
 * AIAssistant — منطق الأعمال للمساعد الطبي الذكي
 * ============================================================
 *
 * المسؤوليات:
 *   - تحميل/حفظ الإعدادات
 *   - إدارة المحادثات (إنشاء، قائمة، حذف، أرشفة)
 *   - الذاكرة (Context window)
 *   - Rate limiting
 *   - بناء سياق طبي من قاعدة البيانات (Doctors, Hospitals, Specialties)
 *   - الاستدعاء الفعلي للنموذج عبر AIProviderClient
 */

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/Crypto.php';
require_once __DIR__ . '/ProviderClient.php';

class AIAssistant
{
    // -------------------------------------------------
    // Settings
    // -------------------------------------------------
    public static function settings(): array
    {
        $row = DB::row("SELECT * FROM ai_settings WHERE id=1");
        if (!$row) {
            return [
                'is_enabled' => 1,
                'is_public_visible' => 1,
                'bot_name' => 'المساعد الطبي اليمني',
                'welcome_message' => 'مرحباً! كيف يمكنني مساعدتك؟',
                'system_prompt' => '',
                'default_provider' => 'gemini',
                'default_model' => 'gemini-2.5-flash-lite',
                'memory_enabled' => 1,
                'memory_max_messages' => 30,
                'daily_limit_per_user' => 100,
                'daily_limit_per_ip' => 50,
                'position' => 'left',
                'theme_color' => '#0ea5e9',
            ];
        }
        return $row;
    }

    public static function saveSettings(array $data, ?int $by = null): void
    {
        $fields = [
            'is_enabled','is_public_visible','bot_name','bot_avatar',
            'welcome_message','system_prompt',
            'default_provider','default_model',
            'memory_enabled','memory_max_messages',
            'daily_limit_per_user','daily_limit_per_ip',
            'position','theme_color'
        ];
        $set = [];
        $params = [];
        foreach ($fields as $f) {
            if (array_key_exists($f, $data)) {
                $set[] = "`{$f}`=?";
                $params[] = $data[$f];
            }
        }
        if (empty($set)) return;
        $params[] = $by;
        $sql = "UPDATE ai_settings SET " . implode(',', $set) . ", updated_by=? WHERE id=1";
        DB::exec($sql, $params);
    }

    // -------------------------------------------------
    // Session token (للزوار)
    // -------------------------------------------------
    public static function ensureSessionToken(): string
    {
        if (empty($_SESSION['ai_session_token'])) {
            $_SESSION['ai_session_token'] = bin2hex(random_bytes(16));
        }
        return $_SESSION['ai_session_token'];
    }

    // -------------------------------------------------
    // Rate limiting
    // -------------------------------------------------
    public static function rateLimitCheck(?int $userId, string $ip): array
    {
        $settings = self::settings();
        $today = date('Y-m-d');
        $identifier = $userId ? "user:{$userId}" : "ip:{$ip}";
        $limit = $userId
            ? (int)$settings['daily_limit_per_user']
            : (int)$settings['daily_limit_per_ip'];

        $row = DB::row(
            "SELECT requests_count FROM ai_rate_limits WHERE identifier=? AND day_bucket=?",
            [$identifier, $today]
        );
        $count = $row ? (int)$row['requests_count'] : 0;
        return [
            'allowed'   => $count < $limit,
            'used'      => $count,
            'limit'     => $limit,
            'remaining' => max(0, $limit - $count),
        ];
    }

    public static function rateLimitIncrement(?int $userId, string $ip, int $tokens = 0): void
    {
        $today = date('Y-m-d');
        $identifier = $userId ? "user:{$userId}" : "ip:{$ip}";
        DB::exec(
            "INSERT INTO ai_rate_limits (identifier, day_bucket, requests_count, tokens_count)
             VALUES (?, ?, 1, ?)
             ON DUPLICATE KEY UPDATE
                requests_count = requests_count + 1,
                tokens_count   = tokens_count + VALUES(tokens_count),
                last_request_at = CURRENT_TIMESTAMP",
            [$identifier, $today, $tokens]
        );
    }

    // -------------------------------------------------
    // Conversations
    // -------------------------------------------------
    public static function getOrCreateConversation(?int $userId, string $sessionToken, ?int $conversationId = null): array
    {
        if ($conversationId) {
            $where = "id=?";
            $params = [$conversationId];
            if ($userId) {
                $where .= " AND (user_id=? OR session_token=?)";
                $params[] = $userId;
                $params[] = $sessionToken;
            } else {
                $where .= " AND session_token=?";
                $params[] = $sessionToken;
            }
            $row = DB::row("SELECT * FROM ai_conversations WHERE $where AND is_deleted=0", $params);
            if ($row) return $row;
        }
        // إنشاء محادثة جديدة
        DB::exec(
            "INSERT INTO ai_conversations (user_id, session_token, ip_address, user_agent)
             VALUES (?, ?, ?, ?)",
            [
                $userId,
                $sessionToken,
                $_SERVER['REMOTE_ADDR'] ?? null,
                substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
            ]
        );
        $id = (int) DB::lastInsertId();
        return DB::row("SELECT * FROM ai_conversations WHERE id=?", [$id]);
    }

    public static function listConversations(?int $userId, string $sessionToken, int $limit = 20): array
    {
        if ($userId) {
            return DB::all(
                "SELECT id, title, messages_count, created_at, updated_at, is_archived
                 FROM ai_conversations
                 WHERE (user_id=? OR session_token=?) AND is_deleted=0
                 ORDER BY updated_at DESC LIMIT $limit",
                [$userId, $sessionToken]
            );
        }
        return DB::all(
            "SELECT id, title, messages_count, created_at, updated_at, is_archived
             FROM ai_conversations
             WHERE session_token=? AND is_deleted=0
             ORDER BY updated_at DESC LIMIT $limit",
            [$sessionToken]
        );
    }

    public static function getMessages(int $conversationId, int $limit = 100): array
    {
        return DB::all(
            "SELECT id, role, content, provider, model, created_at
             FROM ai_messages
             WHERE conversation_id=?
             ORDER BY id ASC LIMIT $limit",
            [$conversationId]
        );
    }

    public static function deleteConversation(int $conversationId, ?int $userId, string $sessionToken): bool
    {
        $where = "id=?";
        $params = [$conversationId];
        if ($userId) {
            $where .= " AND (user_id=? OR session_token=?)";
            $params[] = $userId;
            $params[] = $sessionToken;
        } else {
            $where .= " AND session_token=?";
            $params[] = $sessionToken;
        }
        $r = DB::exec("UPDATE ai_conversations SET is_deleted=1 WHERE $where", $params);
        return $r['rowCount'] > 0;
    }

    // -------------------------------------------------
    // Medical context builder
    // -------------------------------------------------
    /**
     * يبني فقرة سياق طبية مختصرة من قاعدة البيانات بناءً على رسالة المستخدم.
     * نُرسلها كـ system message إضافية ليتمكن النموذج من الإجابة من بيانات الدليل.
     */
    public static function buildMedicalContext(string $userMessage): string
    {
        $context = '';
        $userMessage = mb_strtolower($userMessage);

        try {
            // محاولة استخراج كلمات مفتاحية
            $keywords = self::extractKeywords($userMessage);
            if (empty($keywords)) return '';

            // تخصصات
            $specs = DB::all(
                "SELECT id, name_ar, name_en, description
                 FROM specialties
                 WHERE " . self::buildLikeClauses($keywords, ['name_ar', 'name_en', 'description'])
                 . " LIMIT 5",
                self::buildLikeParams($keywords, 3)
            );
            if ($specs) {
                $context .= "\n[التخصصات المرتبطة من قاعدة البيانات]\n";
                foreach ($specs as $s) {
                    $context .= "- " . ($s['name_ar'] ?? '') . " (id: {$s['id']})\n";
                }
            }

            // أطباء
            $docs = DB::all(
                "SELECT d.id, d.fullname_ar, d.degree, d.bio, d.experience_years, d.phone, d.clinic_address
                 FROM doctors d
                 WHERE d.status='active' AND ("
                 . self::buildLikeClauses($keywords, ['d.fullname_ar', 'd.degree', 'd.sub_specialty', 'd.bio'])
                 . ") LIMIT 5",
                self::buildLikeParams($keywords, 4)
            );
            if ($docs) {
                $context .= "\n[أطباء قد يكونون مناسبين]\n";
                foreach ($docs as $d) {
                    $context .= "- د. " . ($d['fullname_ar'] ?? '') . " — " . ($d['degree'] ?? '') . " | خبرة: " . ($d['experience_years'] ?? 0) . " سنوات | هاتف: " . ($d['phone'] ?? 'غير متوفر') . " | عنوان العيادة: " . ($d['clinic_address'] ?? 'غير محدد') . "\n";
                }
            }

            // مستشفيات ومنشآت طبية
            $hosps = DB::all(
                "SELECT id, name_ar, type, address, phone, emergency_phone, work_hours
                 FROM hospitals
                 WHERE status='active' AND ("
                 . self::buildLikeClauses($keywords, ['name_ar', 'description', 'services'])
                 . ") LIMIT 5",
                self::buildLikeParams($keywords, 3)
            );
            if ($hosps) {
                $context .= "\n[منشآت طبية ذات صلة بالبحث]\n";
                foreach ($hosps as $h) {
                    $context .= "- " . ($h['name_ar'] ?? '') . " (" . ($GLOBALS['HOSPITAL_TYPES'][$h['type']] ?? $h['type']) . ") | العنوان: " . ($h['address'] ?? 'غير محدد') . " | هاتف: " . ($h['phone'] ?? 'غير متوفر') . " | طوارئ: " . ($h['emergency_phone'] ?? 'غير متوفر') . "\n";
                }
            }

        } catch (Throwable $e) {
            // إذا فشلت الاستعلامات نتجاهل بصمت
            return '';
        }

        if ($context) {
            $context = "بيانات مرجعية من الدليل الطبي اليمني (استخدمها فقط إذا كانت ذات صلة):" . $context;
        }
        return $context;
    }

    private static function extractKeywords(string $text): array
    {
        $stop = ['من','في','على','إلى','عن','أن','أنا','أنت','هو','هي','نحن','هل','ما','ماذا','أين','كيف','متى','لماذا','يا','ال','ل','و','أو','مع','عند','هذا','هذه','ذلك','تلك','اي','أي','افضل','أفضل','جيد','جيدة','جدا','جداً'];
        $text = preg_replace('/[^\p{Arabic}\p{L}\s]/u', ' ', $text);
        $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        $words = array_filter($words, fn($w) => mb_strlen($w) >= 3 && !in_array($w, $stop, true));
        $words = array_unique($words);
        return array_slice(array_values($words), 0, 5);
    }

    private static function buildLikeClauses(array $keywords, array $columns): string
    {
        $parts = [];
        foreach ($keywords as $kw) {
            $orParts = [];
            foreach ($columns as $c) {
                $orParts[] = "$c LIKE ?";
            }
            $parts[] = '(' . implode(' OR ', $orParts) . ')';
        }
        return implode(' OR ', $parts);
    }

    private static function buildLikeParams(array $keywords, int $columnCount): array
    {
        $p = [];
        foreach ($keywords as $kw) {
            for ($i = 0; $i < $columnCount; $i++) {
                $p[] = '%' . $kw . '%';
            }
        }
        return $p;
    }

    // -------------------------------------------------
    // Main entry: send a user message and get assistant reply
    // -------------------------------------------------
    /**
     * @return array{
     *   reply:string, conversation_id:int, provider:string, model:string,
     *   tokens_in:int, tokens_out:int, latency_ms:int, rate:array
     * }
     */
    public static function sendMessage(string $userMessage, ?int $conversationId = null): array
    {
        $userMessage = trim($userMessage);
        if ($userMessage === '') {
            throw new InvalidArgumentException('الرسالة فارغة');
        }
        if (mb_strlen($userMessage) > 4000) {
            throw new InvalidArgumentException('الرسالة طويلة جداً (>4000 حرف)');
        }

        $settings = self::settings();
        if (!$settings['is_enabled']) {
            throw new RuntimeException('المساعد الذكي معطّل حالياً');
        }

        $user = function_exists('current_user') ? current_user() : null;
        $userId = $user['id'] ?? null;
        $sessionToken = self::ensureSessionToken();
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

        // إن لم يكن مسموحاً للزوار وليس مسجّل دخول
        if (!$userId && !$settings['is_public_visible']) {
            throw new RuntimeException('يجب تسجيل الدخول لاستخدام المساعد');
        }

        // Rate limit
        $rate = self::rateLimitCheck($userId, $ip);
        if (!$rate['allowed']) {
            throw new RuntimeException("تجاوزت الحد اليومي ({$rate['limit']} طلب). حاول مجدداً غداً.");
        }

        // إنشاء/جلب محادثة
        $conv = self::getOrCreateConversation($userId, $sessionToken, $conversationId);
        $convId = (int)$conv['id'];

        // حفظ رسالة المستخدم
        DB::exec(
            "INSERT INTO ai_messages (conversation_id, role, content) VALUES (?, 'user', ?)",
            [$convId, $userMessage]
        );

        // بناء قائمة الرسائل (System + Context + History + Current)
        $messages = [];
        if (!empty($settings['system_prompt'])) {
            $messages[] = ['role' => 'system', 'content' => $settings['system_prompt']];
        }
        // سياق طبي ديناميكي
        $medCtx = self::buildMedicalContext($userMessage);
        if ($medCtx) {
            $messages[] = ['role' => 'system', 'content' => $medCtx];
        }
        // الذاكرة (الرسائل السابقة)
        if ($settings['memory_enabled']) {
            $history = DB::all(
                "SELECT role, content FROM ai_messages
                 WHERE conversation_id=? AND role IN ('user','assistant')
                 ORDER BY id DESC LIMIT " . (int)$settings['memory_max_messages'],
                [$convId]
            );
            // ترتيب تصاعدي + استبعاد الرسالة الحالية الأخيرة (لأننا سنضيفها)
            $history = array_reverse($history);
            // الرسالة الأخيرة هي ما أضفناها للتو، نخرجها لأنها ستضاف صراحةً
            if (!empty($history)) array_pop($history);
            foreach ($history as $h) {
                $messages[] = ['role' => $h['role'], 'content' => $h['content']];
            }
        }
        $messages[] = ['role' => 'user', 'content' => $userMessage];

        // اختيار المزود
        $providerKey = $settings['default_provider'] ?: 'gemini';
        $model = $settings['default_model'] ?: null;

        // Fallback chain: المزود الافتراضي → الفعّال التالي حسب الأولوية
        $tried = [];
        $lastErr = null;
        $candidates = [$providerKey];
        $others = DB::all(
            "SELECT provider_key FROM ai_providers
             WHERE is_active=1 AND provider_key <> ?
             ORDER BY priority ASC",
            [$providerKey]
        );
        foreach ($others as $o) $candidates[] = $o['provider_key'];

        $result = null;
        foreach ($candidates as $pk) {
            $tried[] = $pk;
            try {
                $client = new AIProviderClient($pk);
                $modelToUse = ($pk === $providerKey) ? $model : null;
                $result = $client->chat($messages, $modelToUse, [
                    'max_tokens' => 1024,
                    'temperature' => 0.7,
                ]);
                $providerKey = $pk;
                $model = $result['model'];
                break;
            } catch (Throwable $e) {
                $lastErr = $e->getMessage();
                continue;
            }
        }

        if (!$result) {
            // إرسال إشعار تحذيري لجميع المدراء في مركز التنبيهات
            try {
                $admins = DB::all("SELECT id FROM users WHERE role IN ('super_admin', 'admin')");
                foreach ($admins as $adm) {
                    DB::exec(
                        "INSERT INTO notifications (user_id, type, title, message, action_url, action_text, icon, color, is_read) 
                         VALUES (?, 'ai_service_down', ?, ?, '/admin/ai_providers.php', 'إدارة مفاتيح API', 'fa-exclamation-triangle', '#ef4444', 0)",
                        [
                            $adm['id'],
                            "⚠️ توقف طارئ للمساعد الطبي الذكي!",
                            "فشلت كافة محاولات الاتصال بمزودي الذكاء الاصطناعي النشطين. السبب الأخير: " . (mb_strlen($lastErr) > 250 ? mb_substr($lastErr, 0, 247) . "..." : $lastErr) . ". يرجى التحقق من مفاتيح API والـ Quota المتاحة فوراً."
                        ]
                    );
                }
            } catch (Throwable $eAlert) {}

            // حفظ رسالة الخطأ في السجل لكن إرجاع خطأ للواجهة
            DB::exec(
                "INSERT INTO ai_messages (conversation_id, role, content, error)
                 VALUES (?, 'assistant', ?, ?)",
                [$convId, '⚠️ تعذّر الاتصال بمزود الذكاء الاصطناعي حالياً.', $lastErr]
            );
            throw new RuntimeException('تعذّر الاتصال بمزود الذكاء الاصطناعي: ' . $lastErr);
        }

        // حفظ ردّ المساعد
        DB::exec(
            "INSERT INTO ai_messages
             (conversation_id, role, content, provider, model, tokens_in, tokens_out, latency_ms)
             VALUES (?, 'assistant', ?, ?, ?, ?, ?, ?)",
            [
                $convId, $result['text'], $providerKey, $result['model'],
                $result['tokens_in'], $result['tokens_out'], $result['latency_ms'],
            ]
        );

        // تحديث المحادثة
        $newCount = (int)$conv['messages_count'] + 2;
        $title = $conv['title'] ?: self::generateTitle($userMessage);
        DB::exec(
            "UPDATE ai_conversations
             SET messages_count=?, total_tokens=total_tokens+?,
                 last_provider=?, last_model=?, title=COALESCE(title, ?)
             WHERE id=?",
            [
                $newCount,
                $result['tokens_in'] + $result['tokens_out'],
                $providerKey, $result['model'], $title, $convId,
            ]
        );

        // Rate limit increment
        self::rateLimitIncrement($userId, $ip, $result['tokens_in'] + $result['tokens_out']);

        return [
            'reply'           => $result['text'],
            'conversation_id' => $convId,
            'provider'        => $providerKey,
            'model'           => $result['model'],
            'tokens_in'       => $result['tokens_in'],
            'tokens_out'      => $result['tokens_out'],
            'latency_ms'      => $result['latency_ms'],
            'rate'            => self::rateLimitCheck($userId, $ip),
        ];
    }

    private static function generateTitle(string $userMessage): string
    {
        $t = mb_substr($userMessage, 0, 50);
        return $t . (mb_strlen($userMessage) > 50 ? '…' : '');
    }
}
