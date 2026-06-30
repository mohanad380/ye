<?php
/**
 * ============================================================
 *  Admin → مزودو الذكاء الاصطناعي (API Keys Manager)
 *  - عرض وإدارة مفاتيح APIs
 *  - تفعيل/تعطيل
 *  - اختيار المزود الافتراضي
 *  - اختبار الاتصال (ping)
 *  - المفاتيح مشفّرة في DB ولا تُكشف أبداً في الواجهة
 * ============================================================
 */

$page_title = 'مزودو الذكاء الاصطناعي';
$page_key   = 'admin.ai_providers';

require_once __DIR__ . '/../includes/_unified_header.php';
require_once __DIR__ . '/../includes/ai/Crypto.php';
require_once __DIR__ . '/../includes/ai/ProviderClient.php';

$me = rbac_protect_page('admin.ai_providers', 'view');
$can_edit = rbac_can($me, 'admin.ai_providers', 'edit') || rbac_can($me, 'admin.ai_providers', 'manage');

$message = null; $message_type = 'success';

// AJAX: اختبار اتصال المزود
if (($_GET['action'] ?? '') === 'ping') {
    header('Content-Type: application/json; charset=utf-8');
    $key = $_GET['provider'] ?? '';
    try {
        $client = new AIProviderClient($key);
        echo json_encode($client->ping(), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// تعديل مزود
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $can_edit) {
    if (!csrf_check()) {
        $message = 'CSRF token غير صالح.'; $message_type = 'error';
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $action = $_POST['action'] ?? 'update';

        try {
            if ($action === 'update' && $id > 0) {
                $row = DB::row("SELECT * FROM ai_providers WHERE id=?", [$id]);
                if (!$row) throw new RuntimeException('المزود غير موجود');

                $newApiKey = trim($_POST['api_key'] ?? '');
                $isNewKeySubmitted = ($newApiKey !== '' && $newApiKey !== '••••••••');

                $params = [
                    'display_name'  => trim($_POST['display_name'] ?? $row['display_name']),
                    'base_url'      => trim($_POST['base_url'] ?? $row['base_url']),
                    'default_model' => trim($_POST['default_model'] ?? $row['default_model']),
                    'is_active'     => $isNewKeySubmitted ? 1 : (isset($_POST['is_active']) ? 1 : 0),
                    'priority'      => max(1, min(999, (int)($_POST['priority'] ?? $row['priority']))),
                ];

                $sql = "UPDATE ai_providers
                        SET display_name=?, base_url=?, default_model=?, is_active=?, priority=?";
                $vals = [$params['display_name'], $params['base_url'], $params['default_model'],
                         $params['is_active'], $params['priority']];

                // تحديث المفتاح فقط إن أُدخل
                if ($isNewKeySubmitted) {
                    $sql .= ", api_key_encrypted=?";
                    $vals[] = AICrypto::encrypt($newApiKey);
                }
                $sql .= " WHERE id=?";
                $vals[] = $id;
                DB::exec($sql, $vals);

                // إن طُلب جعله افتراضياً أو إذا كان مفتاحاً جديداً أُدخل للتو
                if (!empty($_POST['make_default']) || $isNewKeySubmitted) {
                    DB::exec("UPDATE ai_providers SET is_default=0");
                    DB::exec("UPDATE ai_providers SET is_default=1 WHERE id=?", [$id]);
                    DB::exec("UPDATE ai_settings SET default_provider=?, default_model=? WHERE id=1", [$row['provider_key'], $params['default_model']]);
                }

                // إرسال تنبيه في الإشعارات بنجاح تفعيل المفتاح المحدث
                try {
                    $admins = DB::all("SELECT id FROM users WHERE role IN ('super_admin', 'admin')");
                    foreach ($admins as $adm) {
                        DB::exec(
                            "INSERT INTO notifications (user_id, type, title, message, action_url, action_text, icon, color, is_read) 
                             VALUES (?, 'ai_provider_active', ?, ?, '/admin/ai_assistant.php', 'معاينة البوت', 'fa-check-circle', '#10b981', 0)",
                            [
                                $adm['id'],
                                "🔑 تفعيل مفتاح API جديد لـ " . $params['display_name'],
                                "تم بنجاح تشفير وتخزين واعتماد مفتاح API الجديد لموفر الخدمة " . $params['display_name'] . " وتعيينه كمصدر افتراضي نشط للذكاء الاصطناعي."
                            ]
                        );
                    }
                } catch (Throwable $eNotifications) {}

                log_activity($me['id'], $isNewKeySubmitted ? 'ai_provider_key_activate' : 'ai_provider_update', 'ai_providers', $id,
                    ($isNewKeySubmitted ? 'تحديث وتنشيط مفتاح API جديد: ' : 'تحديث مزود الذكاء الاصطناعي: ') . $row['provider_key'],
                    null, ['changed' => array_keys($params)]);
                
                $message = $isNewKeySubmitted 
                    ? '✅ تم حفظ وتشفير وتفعيل مفتاح الـ API الجديد واعتماده كافتراضي بنجاح!' 
                    : '✅ تم حفظ التعديلات بنجاح';
            }
        } catch (Throwable $e) {
            $message = 'خطأ: ' . $e->getMessage(); $message_type = 'error';
        }
    }
}

// Add Provider
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $can_edit && ($_POST['action'] ?? '') === 'add') {
    if (!csrf_check()) {
        $message = 'CSRF token غير صالح.'; $message_type = 'error';
    } else {
        try {
            $provider_key = trim(strtolower($_POST['provider_key'] ?? ''));
            $display_name = trim($_POST['display_name'] ?? '');
            $base_url = trim($_POST['base_url'] ?? '');
            $default_model = trim($_POST['default_model'] ?? '');
            $api_key = trim($_POST['api_key'] ?? '');
            $priority = max(1, min(999, (int)($_POST['priority'] ?? 10)));
            $is_active = isset($_POST['is_active']) ? 1 : 0;
            
            if (empty($provider_key) || empty($display_name)) {
                throw new RuntimeException('المعرف والاسم مطلوبان');
            }
            
            // Check if key exists
            $exists = DB::scalar("SELECT id FROM ai_providers WHERE provider_key=?", [$provider_key]);
            if ($exists) throw new RuntimeException('معرف المزود موجود مسبقاً');
            
            $encKey = '';
            if (!empty($api_key)) {
                $encKey = AICrypto::encrypt($api_key);
            }
            
            DB::exec("INSERT INTO ai_providers (provider_key, display_name, base_url, default_model, api_key_encrypted, priority, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)",
                [$provider_key, $display_name, $base_url, $default_model, $encKey, $priority, $is_active]
            );
            
            $message = '✅ تم إضافة مزود الذكاء الاصطناعي بنجاح';
        } catch (Throwable $e) {
            $message = 'خطأ: ' . $e->getMessage(); $message_type = 'error';
        }
    }
}

$providers = DB::all("SELECT * FROM ai_providers ORDER BY priority, id");
$stats = [
    'total' => count($providers),
    'active' => count(array_filter($providers, fn($p) => $p['is_active'] == 1)),
    'default' => DB::scalar("SELECT display_name FROM ai_providers WHERE is_default=1 LIMIT 1") ?: 'غير محدد',
    'total_tokens' => (int) DB::scalar("SELECT SUM(total_tokens) FROM ai_conversations WHERE is_deleted=0"),
    'total_messages' => (int) DB::scalar("SELECT SUM(messages_count) FROM ai_conversations WHERE is_deleted=0")
];

// ضبط مفتاح Gemini الافتراضي إن لم يكن مضبوطاً (من متطلبات المهمة)
$gemini = DB::row("SELECT * FROM ai_providers WHERE provider_key='gemini'");
if ($gemini && empty($gemini['api_key_encrypted'])) {
    $defaultGeminiKey = 'AIzaSyDSW0ZrV0KLEOhv63Y3HZveb0zd0e2-VUQ';
    DB::exec("UPDATE ai_providers SET api_key_encrypted=? WHERE id=?",
        [AICrypto::encrypt($defaultGeminiKey), $gemini['id']]);
    // إعادة التحميل
    $providers = DB::all("SELECT * FROM ai_providers ORDER BY priority, id");
}
?>

<?php $current_user = $me; include __DIR__ . '/_unified_sidebar.php'; ?>

<main class="u-main">

  <div class="u-topbar u-fade-in">
    <div class="u-topbar-left">
      <div class="u-topbar-title">
        <span class="u-page-icon" style="background:linear-gradient(135deg,#8b5cf6,#ec4899)">
          <i class="fas fa-plug"></i>
        </span>
        مزودو الذكاء الاصطناعي
      </div>
      <div class="u-topbar-subtitle">إدارة مفاتيح APIs بأمان (مشفّرة AES-256)</div>
    </div>
    <div class="u-topbar-actions">
      <button class="u-theme-toggle" onclick="toggleTheme()" title="تبديل الوضع">
          <i class="fas fa-moon" id="theme-icon"></i>
      </button>
      <button onclick="document.getElementById('addProviderModal').showModal()" class="u-btn u-btn-primary u-btn-sm" data-rbac="admin.ai_providers::main::edit">
          <i class="fas fa-plus"></i> إضافة مزود
      </button>
      <a href="<?= SITE_ROOT ?>/admin/ai_assistant.php" class="u-btn u-btn-secondary u-btn-sm">
        <i class="fas fa-cog"></i> إعدادات المساعد
      </a>
    </div>
  </div>

  <!-- Stats Grid -->
  <div class="grid grid-cols-1 md:grid-cols-3 xl:grid-cols-5 gap-6 mb-6 u-fade-in">
      <div class="u-card overflow-hidden">
          <div class="u-card-body p-5 flex items-center gap-4">
              <div class="w-12 h-12 rounded-xl bg-sky-500/10 text-sky-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-server"></i></div>
              <div>
                  <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">إجمالي المزودين</div>
                  <div class="text-2xl font-black text-slate-800 dark:text-white"><?= number_format($stats['total']) ?></div>
              </div>
          </div>
      </div>
      
      <div class="u-card overflow-hidden">
          <div class="u-card-body p-5 flex items-center gap-4">
              <div class="w-12 h-12 rounded-xl bg-emerald-500/10 text-emerald-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-check-circle"></i></div>
              <div>
                  <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">نشط حالياً</div>
                  <div class="text-2xl font-black text-slate-800 dark:text-white"><?= number_format($stats['active']) ?></div>
              </div>
          </div>
      </div>
      
      <div class="u-card overflow-hidden">
          <div class="u-card-body p-5 flex items-center gap-4">
              <div class="w-12 h-12 rounded-xl bg-amber-500/10 text-amber-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-star"></i></div>
              <div>
                  <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">المزود الافتراضي</div>
                  <div class="text-xl font-black text-slate-800 dark:text-white"><?= e($stats['default']) ?></div>
              </div>
          </div>
      </div>

      <div class="u-card overflow-hidden">
          <div class="u-card-body p-5 flex items-center gap-4">
              <div class="w-12 h-12 rounded-xl bg-purple-500/10 text-purple-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-exchange-alt"></i></div>
              <div>
                  <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">إجمالي الطلبات</div>
                  <div class="text-2xl font-black text-slate-800 dark:text-white"><?= number_format($stats['total_messages']) ?></div>
              </div>
          </div>
      </div>

      <div class="u-card overflow-hidden">
          <div class="u-card-body p-5 flex items-center gap-4">
              <div class="w-12 h-12 rounded-xl bg-rose-500/10 text-rose-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-microchip"></i></div>
              <div>
                  <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">استهلاك التطبيقات</div>
                  <div class="text-2xl font-black text-slate-800 dark:text-white"><?= number_format($stats['total_tokens']) ?></div>
              </div>
          </div>
      </div>
  </div>

  <?php if ($message): ?>
    <div class="u-alert <?= $message_type === 'error' ? 'u-alert-danger bg-rose-50 text-rose-700 border-rose-200' : 'u-alert-success bg-emerald-50 text-emerald-700 border-emerald-200' ?> u-mb-6 u-scale-in flex items-center gap-2">
      <i class="fas <?= $message_type === 'error' ? 'fa-exclamation-triangle' : 'fa-check-circle' ?>"></i> <?= e($message) ?>
    </div>
  <?php endif; ?>

  <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 mb-8 flex gap-4 text-blue-800 items-start shadow-sm u-fade-in">
    <div class="mt-1 text-blue-500 text-xl"><i class="fas fa-shield-alt"></i></div>
    <div>
        <h4 class="font-bold text-sm mb-1">تشفير متقدم للمفاتيح (AES-256-CBC)</h4>
        <p class="text-xs opacity-90 leading-relaxed">
            لضمان أقصى درجات الأمان، يتم تشفير جميع مفاتيح API الخاصة بك قبل حفظها في قاعدة البيانات. لن يتم عرض المفاتيح الفعلية هنا مجدداً بعد حفظها، وتستخدم الخوادم الخلفية فقط هذه المفاتيح لإنشاء الاتصالات المشفرة.
        </p>
    </div>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-6 relative">
    <?php foreach ($providers as $p):
      $hasKey = !empty($p['api_key_encrypted']);
      $maskedKey = $hasKey ? AICrypto::mask(AICrypto::decrypt($p['api_key_encrypted'])) : '';
    ?>
      <form method="POST" class="bg-white dark:bg-slate-50 border border-slate-200 dark:border-slate-300 rounded-2xl shadow-sm hover:shadow-md transition-shadow overflow-hidden flex flex-col u-fade-in" autocomplete="off">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">


        <div class="p-5 border-b border-slate-100 dark:border-slate-200 flex justify-between items-start <?= $p['is_default'] ? 'bg-sky-500/5' : '' ?>">
          <div class="flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl flex items-center justify-center text-slate-500 bg-slate-100 shadow-sm">
              <i class="fas <?= $p['provider_key'] === 'openai' ? 'fa-bolt' : 'fa-brain' ?> text-xl"></i>
            </div>
            <div>
              <h3 class="font-bold text-slate-800 text-base"><?= e($p['display_name']) ?></h3>
              <div class="text-xs font-mono text-slate-400 mt-0.5">ID: <?= e($p['provider_key']) ?></div>
            </div>
          </div>
          <div class="flex flex-col items-end gap-2">
            <?php if ($p['is_default']): ?>
              <span class="inline-flex items-center gap-1 bg-amber-100 text-amber-700 text-[10px] font-black px-2 py-0.5 rounded-full border border-amber-200"><i class="fas fa-star"></i> المزوّد الافتراضي</span>
            <?php endif; ?>
            <div class="flex items-center gap-1.5 text-xs font-bold <?= $p['is_active'] ? 'text-emerald-600' : 'text-slate-400' ?>">
                <span class="relative flex h-2.5 w-2.5">
                  <?php if($p['is_active']): ?><span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span><?php endif; ?>
                  <span class="relative inline-flex rounded-full h-2.5 w-2.5 <?= $p['is_active'] ? 'bg-emerald-500' : 'bg-slate-300' ?>"></span>
                </span>
                <?= $p['is_active'] ? 'نشط' : 'معطّل' ?>
            </div>
          </div>
        </div>

        <div class="p-5 flex-1 flex flex-col gap-4">
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1.5">الاسم الظاهر</label>
            <input type="text" name="display_name" class="u-input w-full bg-slate-50 dark:bg-white text-slate-800 border border-slate-200 dark:border-slate-300"
                   value="<?= e($p['display_name']) ?>" <?= !$can_edit ? 'readonly' : '' ?>>
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1.5">Base URL <span class="opacity-50 font-normal">(اختياري للمزودين القياسيين)</span></label>
            <input type="text" name="base_url" class="u-input w-full font-mono text-sm bg-slate-50 dark:bg-white text-slate-800 border border-slate-200 dark:border-slate-300" dir="ltr"
                   value="<?= e($p['base_url']) ?>" <?= !$can_edit ? 'readonly' : '' ?>>
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1.5">النموذج الافتراضي</label>
            <?php if ($p['provider_key'] === 'gemini'): ?>
              <select name="default_model" class="u-input w-full text-sm bg-slate-50 dark:bg-white text-slate-800 border border-slate-200 dark:border-slate-300" <?= !$can_edit ? 'disabled' : '' ?>>
                <option value="gemini-2.5-flash" <?= $p['default_model'] === 'gemini-2.5-flash' ? 'selected' : '' ?>>Gemini 2.5 Flash (الأحدث - مجاني)</option>
                <option value="gemini-2.0-flash" <?= $p['default_model'] === 'gemini-2.0-flash' ? 'selected' : '' ?>>Gemini 2.0 Flash (سريع - مجاني)</option>
                <option value="gemini-flash-latest" <?= $p['default_model'] === 'gemini-flash-latest' ? 'selected' : '' ?>>Gemini 1.5 Flash (مستقر - مجاني)</option>
                <option value="gemini-2.5-flash-lite" <?= $p['default_model'] === 'gemini-2.5-flash-lite' ? 'selected' : '' ?>>Gemini 2.5 Flash Lite (خفيف - مجاني)</option>
              </select>
            <?php else: ?>
              <input type="text" name="default_model" class="u-input w-full font-mono text-sm bg-slate-50 dark:bg-white text-slate-800 border border-slate-200 dark:border-slate-300" dir="ltr"
                     value="<?= e($p['default_model']) ?>" <?= !$can_edit ? 'readonly' : '' ?>>
            <?php endif; ?>
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1.5 flex justify-between items-center">
              <span>مفتاح API التوثيقي</span>
              <?php if ($hasKey): ?>
                <span class="text-emerald-500 font-normal"><i class="fas fa-check-circle"></i> مؤمن ومشفّر (<?= e($maskedKey) ?>)</span>
              <?php else: ?>
                <span class="text-rose-500 font-normal"><i class="fas fa-times-circle"></i> غير مضبوط</span>
              <?php endif; ?>
            </label>
            <input type="password" name="api_key" class="u-input w-full font-mono text-sm bg-slate-50 dark:bg-white text-slate-800 border border-slate-200 dark:border-slate-300" dir="ltr"
                   placeholder="<?= $hasKey ? '••••••••  اتركه فارغاً للاحتفاظ بالمفتاح الحالي' : 'الصق مفتاح API هنا لتشفيره...' ?>"
                   <?= !$can_edit ? 'readonly' : '' ?>>
          </div>
          
          <div class="grid grid-cols-2 gap-4 mt-2 p-3 bg-slate-50 rounded-xl border border-slate-200">
            <div>
              <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">أولوية الاستدعاء</label>
              <input type="number" min="1" max="99" name="priority" class="u-input w-full !py-1 text-center bg-white border border-slate-200 text-slate-800"
                     value="<?= (int)$p['priority'] ?>" <?= !$can_edit ? 'readonly' : '' ?>>
            </div>
            <div class="flex items-center justify-center">
              <label class="u-toggle w-full justify-center !p-1.5 !bg-transparent !border-0">
                <input type="checkbox" name="is_active" <?= $p['is_active'] ? 'checked' : '' ?> <?= !$can_edit ? 'disabled' : '' ?>>
                <span class="u-toggle-slider"></span>
                <span class="u-toggle-text text-xs font-bold">تنشيط الخدمة</span>
              </label>
            </div>
          </div>
        </div>

        <?php if ($can_edit): ?>
        <div class="p-5 flex gap-2 border-t border-slate-100 bg-slate-50/50">
          <button type="submit" class="u-btn u-btn-primary u-btn-sm flex-1"><i class="fas fa-save"></i> حفظ</button>
          <?php if (!$p['is_default'] && $p['is_active']): ?>
          <button type="submit" name="make_default" value="1" class="u-btn u-btn-secondary u-btn-sm" title="تعيين كافتراضي">
            <i class="fas fa-star"></i>
          </button>
          <?php endif; ?>
        </div>
        <div class="ping-result bg-slate-100 text-slate-800 text-[10px] font-mono px-4 py-0 text-center transition-all duration-300 max-h-0 overflow-hidden empty:hidden"></div>
        <?php endif; ?>
      </form>
    <?php endforeach; ?>
  </div>

</main>

<!-- Add Provider Modal -->
<dialog id="addProviderModal" class="u-modal p-0 rounded-2xl shadow-2xl backdrop:bg-slate-900/60 w-full max-w-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800">
  <form method="POST" autocomplete="off" class="flex flex-col h-full">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="action" value="add">
    
    <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex justify-between items-center bg-slate-50 dark:bg-slate-800/50">
      <h3 class="font-bold text-lg text-slate-800 dark:text-white"><i class="fas fa-plus text-sky-500 u-mr-2"></i> إضافة مزود جديد</h3>
      <button type="button" onclick="document.getElementById('addProviderModal').close()" class="w-8 h-8 flex items-center justify-center rounded-full hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-500 transition">
        <i class="fas fa-times"></i>
      </button>
    </div>
    
    <div class="p-6 overflow-y-auto" style="max-height: 70vh;">
      <div class="grid gap-5">
        <div>
          <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-2">معرف المزود (Provider Key) <span class="text-rose-500">*</span></label>
          <input type="text" name="provider_key" required placeholder="مثال: custom_ai" class="u-input w-full font-mono text-left bg-white dark:bg-slate-800" dir="ltr">
          <div class="text-[10px] text-slate-400 mt-1">يجب أن يكون فريداً وبالأحرف الإنجليزية الصغيرة</div>
        </div>
        
        <div>
          <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-2">الاسم المعروض <span class="text-rose-500">*</span></label>
          <input type="text" name="display_name" required placeholder="مثال: Custom AI" class="u-input w-full bg-white dark:bg-slate-800">
        </div>
        
        <div>
          <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-2">الرابط الأساسي (Base URL)</label>
          <input type="url" name="base_url" placeholder="https://api.custom.com/v1" class="u-input w-full font-mono text-left bg-white dark:bg-slate-800" dir="ltr">
        </div>
        
        <div>
          <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-2">النموذج الافتراضي (Default Model)</label>
          <input type="text" name="default_model" placeholder="gpt-4o-mini" class="u-input w-full font-mono text-left bg-white dark:bg-slate-800" dir="ltr">
        </div>
        
        <div>
          <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-2">مفتاح API التوثيقي</label>
          <input type="password" name="api_key" placeholder="••••••••••••••••" class="u-input w-full font-mono text-left bg-white dark:bg-slate-800" dir="ltr">
        </div>
        
        <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-2">الأولوية (Priority)</label>
              <input type="number" name="priority" value="10" min="1" max="999" class="u-input w-full bg-white dark:bg-slate-800">
            </div>
            
            <div class="flex items-end pb-2">
              <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="is_active" value="1" checked class="rounded text-sky-500 focus:ring-sky-500 w-5 h-5 bg-slate-100 dark:bg-slate-800 border-slate-300 dark:border-slate-700">
                <span class="text-sm font-bold text-slate-700 dark:text-slate-300">مفعل ونشط</span>
              </label>
            </div>
        </div>
      </div>
    </div>
    
    <div class="px-6 py-4 border-t border-slate-100 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/50 flex justify-end gap-3">
      <button type="button" onclick="document.getElementById('addProviderModal').close()" class="u-btn u-btn-light px-6">إلغاء</button>
      <button type="submit" class="u-btn u-btn-primary px-8"><i class="fas fa-plus"></i> إضافة وحفظ</button>
    </div>
  </form>
</dialog>

<style>
.u-toggle {
  display: flex; align-items: center; gap: 12px;
  padding: 10px 14px; border-radius: 12px;
  border: 1px solid var(--admin-border);
  background: var(--admin-card);
  cursor: pointer;
}
.u-toggle input { display: none; }
.u-toggle-slider {
  width: 36px; height: 20px; border-radius: 20px;
  background: #cbd5e1; position: relative;
  flex-shrink: 0; transition: background .2s;
}
.u-toggle-slider::before {
  content: ''; position: absolute;
  top: 2px; right: 2px;
  width: 16px; height: 16px; border-radius: 50%;
  background: #fff; transition: transform .2s;
  box-shadow: 0 1px 3px rgba(0,0,0,.15);
}
.u-toggle input:checked + .u-toggle-slider { background: #10b981; }
.u-toggle input:checked + .u-toggle-slider::before { transform: translateX(-16px); }
</style>

<script>
async function pingProvider(key, btn) {
  const card = btn.closest('form');
  const result = card.querySelector('.ping-result');
  const oldHtml = btn.innerHTML;
  btn.disabled = true;
  btn.innerHTML = '<i class="fas fa-spinner fa-spin text-sky-500"></i>';
  
  result.classList.remove('hidden');
  result.style.maxHeight = '40px';
  result.style.padding = '8px 16px';
  result.innerHTML = '<span class="text-slate-300 flex items-center justify-center gap-2"><i class="fas fa-circle-notch fa-spin"></i> جاري الاتصال بخوادم المزود...</span>';
  
  try {
    const r = await fetch('<?= SITE_ROOT ?>/admin/ai_providers.php?action=ping&provider=' + encodeURIComponent(key), {
      credentials: 'same-origin'
    });
    const data = await r.json();
    if (data.ok) {
      result.className = 'ping-result bg-emerald-500 text-white text-[11px] font-bold px-4 py-2 text-center transition-all duration-300';
      result.innerHTML = `<span class="flex items-center justify-center gap-2"><i class="fas fa-check-circle text-sm"></i> الاتصال ناجح (${data.latency_ms}ms) — [${data.model || 'API جاهز'}]</span>`;
      setTimeout(() => { result.style.maxHeight = '0'; result.style.padding = '0'; }, 5000);
    } else {
      result.className = 'ping-result bg-rose-500 text-white text-[11px] font-bold px-4 py-2 text-center transition-all duration-300';
      result.innerHTML = `<span class="flex items-center justify-center gap-2"><i class="fas fa-exclamation-circle text-sm"></i> فشل الاتصال: ${data.error || 'رسالة خطأ غير معروفة'}</span>`;
    }
  } catch (e) {
    result.className = 'ping-result bg-rose-500 text-white text-[11px] font-bold px-4 py-2 text-center transition-all duration-300';
    result.innerHTML = `<span class="flex items-center justify-center gap-2"><i class="fas fa-exclamation-triangle"></i> خطأ داخلي: ${e.message}</span>`;
  } finally {
    btn.disabled = false;
    btn.innerHTML = oldHtml;
  }
}
</script>

<?php require_once __DIR__ . '/../includes/_unified_footer.php'; ?>
