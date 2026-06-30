<?php
/**
 * ============================================================
 * AIProviderClient — عميل موحّد لاستدعاء مزوّدي الذكاء الاصطناعي
 * ============================================================
 *
 * يدعم:
 *   - Google Gemini (generativelanguage.googleapis.com)
 *   - OpenAI (chat/completions)
 *   - OpenRouter (متوافق OpenAI)
 *   - Anthropic Claude (messages API)
 *
 * الواجهة الموحّدة:
 *   $client = new AIProviderClient('gemini');
 *   $resp = $client->chat([
 *      ['role'=>'system','content'=>'تعليمات'],
 *      ['role'=>'user','content'=>'سؤال'],
 *   ], 'gemini-2.0-flash');
 *   // $resp = ['text'=>'...', 'tokens_in'=>N, 'tokens_out'=>N, 'latency_ms'=>N]
 */

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/Crypto.php';

class AIProviderClient
{
    private array $provider;
    private string $apiKey;

    public function __construct(string $providerKey)
    {
        $row = DB::row(
            "SELECT * FROM ai_providers WHERE provider_key=? AND is_active=1",
            [$providerKey]
        );
        if (!$row) {
            throw new RuntimeException("المزود غير متاح أو غير مفعّل: {$providerKey}");
        }
        $this->provider = $row;
        $this->apiKey   = (string) (AICrypto::decrypt($row['api_key_encrypted']) ?? '');
    }

    public function getProviderKey(): string
    {
        return $this->provider['provider_key'];
    }

    public function getDefaultModel(): string
    {
        return $this->provider['default_model'] ?? '';
    }

    /**
     * استدعاء موحّد للدردشة.
     *
     * @param array  $messages   [{role:user|assistant|system, content:string}]
     * @param string|null $model اختياري
     * @param array  $opts       max_tokens, temperature
     * @return array{text:string,tokens_in:int,tokens_out:int,latency_ms:int,model:string}
     */
    public function chat(array $messages, ?string $model = null, array $opts = []): array
    {
        $model = $model ?: $this->provider['default_model'];
        $start = microtime(true);

        switch ($this->provider['provider_key']) {
            case 'gemini':
                $result = $this->callGemini($messages, $model, $opts);
                break;
            case 'openai':
                $result = $this->callOpenAICompat('openai', $messages, $model, $opts);
                break;
            case 'openrouter':
                $result = $this->callOpenAICompat('openrouter', $messages, $model, $opts);
                break;
            case 'claude':
                $result = $this->callClaude($messages, $model, $opts);
                break;
            default:
                throw new RuntimeException("Provider غير مدعوم: " . $this->provider['provider_key']);
        }

        $result['latency_ms'] = (int) round((microtime(true) - $start) * 1000);
        $result['model']      = $model;
        return $result;
    }

    /* ====================================================
     *  Google Gemini
     * ==================================================== */
    private function callGemini(array $messages, string $model, array $opts): array
    {
        if (!$this->apiKey) {
            throw new RuntimeException('مفتاح API لـ Gemini غير مضبوط');
        }

        // تحويل صيغة الرسائل لـ Gemini
        $systemInstr = null;
        $contents = [];
        foreach ($messages as $m) {
            $role = $m['role'] ?? 'user';
            $content = trim((string)($m['content'] ?? ''));
            if ($content === '') continue;
            if ($role === 'system') {
                $systemInstr = ($systemInstr ? $systemInstr . "\n\n" : '') . $content;
                continue;
            }
            $geminiRole = $role === 'assistant' ? 'model' : 'user';
            $contents[] = [
                'role'  => $geminiRole,
                'parts' => [['text' => $content]],
            ];
        }

        $payload = [
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => (float)($opts['temperature'] ?? 0.7),
                'maxOutputTokens' => (int)($opts['max_tokens'] ?? 1024),
                'topP' => 0.95,
                'topK' => 40,
            ],
            'safetySettings' => [
                ['category' => 'HARM_CATEGORY_HARASSMENT',        'threshold' => 'BLOCK_ONLY_HIGH'],
                ['category' => 'HARM_CATEGORY_HATE_SPEECH',       'threshold' => 'BLOCK_ONLY_HIGH'],
                ['category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT', 'threshold' => 'BLOCK_ONLY_HIGH'],
                ['category' => 'HARM_CATEGORY_DANGEROUS_CONTENT', 'threshold' => 'BLOCK_ONLY_HIGH'],
            ],
        ];
        if ($systemInstr) {
            $payload['systemInstruction'] = [
                'parts' => [['text' => $systemInstr]],
            ];
        }

        $url = rtrim($this->provider['base_url'], '/')
             . "/models/{$model}:generateContent?key=" . urlencode($this->apiKey);

        $resp = $this->httpJson($url, $payload, [
            'Content-Type: application/json',
        ]);

        $text = $resp['candidates'][0]['content']['parts'][0]['text'] ?? '';
        $usage = $resp['usageMetadata'] ?? [];
        return [
            'text'       => trim($text),
            'tokens_in'  => (int)($usage['promptTokenCount']     ?? 0),
            'tokens_out' => (int)($usage['candidatesTokenCount'] ?? 0),
        ];
    }

    /* ====================================================
     *  OpenAI / OpenRouter (chat/completions موحّد)
     * ==================================================== */
    private function callOpenAICompat(string $kind, array $messages, string $model, array $opts): array
    {
        if (!$this->apiKey) {
            throw new RuntimeException('مفتاح API غير مضبوط لـ ' . $kind);
        }
        $cleanMsgs = [];
        foreach ($messages as $m) {
            $role = $m['role'] ?? 'user';
            $content = trim((string)($m['content'] ?? ''));
            if ($content === '') continue;
            $cleanMsgs[] = ['role' => $role, 'content' => $content];
        }

        $payload = [
            'model'       => $model,
            'messages'    => $cleanMsgs,
            'temperature' => (float)($opts['temperature'] ?? 0.7),
            'max_tokens'  => (int)($opts['max_tokens'] ?? 1024),
            'stream'      => false,
        ];

        $url = rtrim($this->provider['base_url'], '/') . '/chat/completions';
        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->apiKey,
        ];
        if ($kind === 'openrouter') {
            $headers[] = 'HTTP-Referer: ' . (defined('BASE_URL') ? BASE_URL : 'https://yemen-medical.local');
            $headers[] = 'X-Title: Yemen Medical Guide AI';
        }

        $resp = $this->httpJson($url, $payload, $headers);

        $text  = $resp['choices'][0]['message']['content'] ?? '';
        $usage = $resp['usage'] ?? [];
        return [
            'text'       => trim($text),
            'tokens_in'  => (int)($usage['prompt_tokens']     ?? 0),
            'tokens_out' => (int)($usage['completion_tokens'] ?? 0),
        ];
    }

    /* ====================================================
     *  Anthropic Claude
     * ==================================================== */
    private function callClaude(array $messages, string $model, array $opts): array
    {
        if (!$this->apiKey) {
            throw new RuntimeException('مفتاح API لـ Claude غير مضبوط');
        }
        // Claude يفصل system عن messages
        $system = '';
        $msgs   = [];
        foreach ($messages as $m) {
            $role = $m['role'] ?? 'user';
            $content = trim((string)($m['content'] ?? ''));
            if ($content === '') continue;
            if ($role === 'system') {
                $system .= ($system ? "\n\n" : '') . $content;
            } else {
                $msgs[] = ['role' => $role === 'assistant' ? 'assistant' : 'user', 'content' => $content];
            }
        }

        $payload = [
            'model'      => $model,
            'system'     => $system,
            'messages'   => $msgs,
            'max_tokens' => (int)($opts['max_tokens'] ?? 1024),
            'temperature' => (float)($opts['temperature'] ?? 0.7),
        ];

        $url = rtrim($this->provider['base_url'], '/') . '/messages';
        $headers = [
            'Content-Type: application/json',
            'x-api-key: ' . $this->apiKey,
            'anthropic-version: 2023-06-01',
        ];

        $resp = $this->httpJson($url, $payload, $headers);

        $text = '';
        if (!empty($resp['content']) && is_array($resp['content'])) {
            foreach ($resp['content'] as $blk) {
                if (($blk['type'] ?? '') === 'text') $text .= $blk['text'];
            }
        }
        $usage = $resp['usage'] ?? [];
        return [
            'text'       => trim($text),
            'tokens_in'  => (int)($usage['input_tokens']  ?? 0),
            'tokens_out' => (int)($usage['output_tokens'] ?? 0),
        ];
    }

    /* ====================================================
     *  HTTP Helper
     * ==================================================== */
    private function httpJson(string $url, array $payload, array $headers): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        ]);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('فشل الاتصال بمزود الذكاء الاصطناعي: ' . $err);
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new RuntimeException('استجابة غير صالحة من المزود (HTTP ' . $code . ')');
        }
        if ($code >= 400) {
            $msg = $data['error']['message'] ?? $data['message'] ?? ('HTTP ' . $code);
            
            // تحويل خطأ معدل الطلبات المجاني (429 / Quota) إلى رسالة ودية راقية للمستخدم
            if ($code === 429 || strpos($msg, 'Quota exceeded') !== false || strpos($msg, 'rateLimit') !== false) {
                throw new RuntimeException('⏱️ عذراً، يتلقى المساعد الطبي الكثير من الطلبات السريعة حالياً (الحد المجاني للطلبات المتتالية). يرجى الانتظار لـ 20 ثانية فقط ثم إرسال رسالتك مجدداً وسأكون سعيداً جداً بمساعدتك! ✨');
            }
            
            throw new RuntimeException('خطأ من المزود: ' . $msg);
        }
        return $data;
    }

    /* ====================================================
     *  اختبار المفتاح (ping)
     * ==================================================== */
    public function ping(): array
    {
        try {
            $out = $this->chat(
                [['role' => 'user', 'content' => 'قل: "نعم".']],
                null,
                ['max_tokens' => 16, 'temperature' => 0.0]
            );
            return [
                'ok'    => true,
                'text'  => $out['text'],
                'model' => $out['model'],
                'latency_ms' => $out['latency_ms'],
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }
}
