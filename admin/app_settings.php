<?php
/**
 * ============================================================
 * إدارة إعدادات تطبيق الجوال (Capacitor)
 * ============================================================
 */

$page_title = 'إعدادات تطبيق الجوال';
$page_key   = 'admin.app_settings';

require_once __DIR__ . '/../includes/_unified_header.php';

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/permissions_middleware.php';

// فرض الأمان والصلاحيات
$me = rbac_protect_page('admin.app_settings', 'view');
$can_edit = rbac_can($me, 'admin.app_settings', 'edit') || rbac_can($me, 'admin.app_settings', 'manage');

$config_file = ROOT_PATH . '/capacitor.config.json';
$message = null;
$message_type = 'success';

// قراءة الإعدادات الحالية
$current_config = [];
if (file_exists($config_file)) {
    $content = file_get_contents($config_file);
    if ($content) {
        $current_config = json_decode($content, true) ?: [];
    }
}

// معالجة الحفظ
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $can_edit) {
    if (!csrf_check()) {
        $message = 'CSRF token غير صالح.'; $message_type = 'error';
    } else {
        $appName = trim($_POST['app_name'] ?? '');
        $appId = trim($_POST['app_id'] ?? '');
        $serverUrl = trim($_POST['server_url'] ?? '');
        $cleartext = isset($_POST['cleartext']) ? true : false;
        $bundledWebRuntime = isset($_POST['bundledWebRuntime']) ? true : false;

        if (empty($appName) || empty($appId) || empty($serverUrl)) {
            $message = 'يرجى تعبئة جميع الحقول الأساسية.'; $message_type = 'error';
        } else {
            // تحديث المصفوفة
            $current_config['appName'] = $appName;
            $current_config['appId'] = $appId;
            $current_config['webDir'] = 'www';
            $current_config['bundledWebRuntime'] = $bundledWebRuntime;
            
            if (!isset($current_config['server'])) {
                $current_config['server'] = [];
            }
            $current_config['server']['url'] = rtrim($serverUrl, '/') . '/';
            $current_config['server']['cleartext'] = $cleartext;

            // حفظ الملف
            $json_data = json_encode($current_config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (file_put_contents($config_file, $json_data) !== false) {
                $message = '✅ تم حفظ الإعدادات بنجاح.';
                log_activity($me['id'], 'update_app_config', 'system', null, "تحديث رابط سيرفر تطبيق الجوال إلى: " . $serverUrl);
            } else {
                $message = 'فشل في الكتابة على ملف capacitor.config.json. تأكد من صلاحيات المجلد.'; $message_type = 'error';
            }
        }
    }
}

// إحصائيات سريعة للوحة العلوية (شكلية لتطابق تصميم صفحة المساعد الذكي)
$stats = [
    'app_name'    => $current_config['appName'] ?? 'غير محدد',
    'app_version' => '1.0.0', // يمكن ربطه بقاعدة البيانات لاحقاً
    'server_ip'   => parse_url($current_config['server']['url'] ?? '', PHP_URL_HOST) ?? 'localhost',
    'platform'    => is_dir(ROOT_PATH . '/android') ? 'Android (مضاف)' : 'غير متوفر',
];
?>

<?php $current_user = $me; include __DIR__ . '/_unified_sidebar.php'; ?>

<main class="u-main">

  <div class="u-topbar u-fade-in">
    <div class="u-topbar-left">
      <div class="u-topbar-title">
        <span class="u-page-icon" style="background:linear-gradient(135deg,#0ea5e9,#8b5cf6)">
          <i class="fas fa-mobile-screen"></i>
        </span>
        تطبيق الجوال (App Sync)
      </div>
      <div class="u-topbar-subtitle">إعدادات الخادم، المزامنة الحية، وبناء التطبيق الهجين</div>
    </div>
    <div class="u-topbar-actions">
      <button class="u-theme-toggle" onclick="toggleTheme()" title="تبديل الوضع">
          <i class="fas fa-moon" id="theme-icon"></i>
      </button>
    </div>
  </div>

  <?php if ($message): ?>
    <div class="u-alert <?= $message_type === 'error' ? 'u-alert-danger bg-rose-50 text-rose-700 border-rose-200' : 'u-alert-success bg-emerald-50 text-emerald-700 border-emerald-200' ?> u-mb-6 u-scale-in flex items-center gap-2">
      <i class="fas <?= $message_type === 'error' ? 'fa-exclamation-triangle' : 'fa-check-circle' ?>"></i> <?= e($message) ?>
    </div>
  <?php endif; ?>

  <!-- Stats -->
  <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8 u-fade-in">
    <div class="u-card overflow-hidden">
      <div class="u-card-body p-5 flex items-center gap-4">
        <div class="w-12 h-12 rounded-xl bg-sky-500/10 text-sky-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-mobile-button"></i></div>
        <div>
          <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">اسم التطبيق</div>
          <div class="text-xl font-black text-slate-800 dark:text-white truncate" style="max-width: 120px;" title="<?= e($stats['app_name']) ?>"><?= e($stats['app_name']) ?></div>
        </div>
      </div>
    </div>
    <div class="u-card overflow-hidden">
      <div class="u-card-body p-5 flex items-center gap-4">
        <div class="w-12 h-12 rounded-xl bg-purple-500/10 text-purple-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-server"></i></div>
        <div>
          <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">الخادم الحالي</div>
          <div class="text-lg font-black text-slate-800 dark:text-white truncate" style="max-width: 120px;" dir="ltr"><?= e($stats['server_ip']) ?></div>
        </div>
      </div>
    </div>
    <div class="u-card overflow-hidden">
      <div class="u-card-body p-5 flex items-center gap-4">
        <div class="w-12 h-12 rounded-xl bg-emerald-500/10 text-emerald-500 flex items-center justify-center text-xl shrink-0"><i class="fab fa-android"></i></div>
        <div>
          <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">حالة المنصة</div>
          <div class="text-xl font-black text-slate-800 dark:text-white"><?= e($stats['platform']) ?></div>
        </div>
      </div>
    </div>
    <div class="u-card overflow-hidden">
      <div class="u-card-body p-5 flex items-center gap-4">
        <div class="w-12 h-12 rounded-xl bg-amber-500/10 text-amber-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-code-branch"></i></div>
        <div>
          <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">إصدار التطبيق</div>
          <div class="text-2xl font-black text-slate-800 dark:text-white"><?= e($stats['app_version']) ?></div>
        </div>
      </div>
    </div>
  </div>

  <!-- Settings form with Tabs -->
  <form method="POST" class="u-card u-mb-8 u-fade-in shadow-lg border-0 overflow-hidden" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

    <div class="u-card-header bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-800 p-0">
        <div class="flex overflow-x-auto hide-scrollbar" id="settings-tabs">
            <button type="button" class="tab-btn active px-6 py-4 text-sm font-bold border-b-2 border-sky-500 text-sky-600 dark:text-sky-400 whitespace-nowrap transition-colors" data-target="tab-general">
                <i class="fas fa-sliders mr-2"></i> إعدادات الخادم والاتصال
            </button>
            <button type="button" class="tab-btn px-6 py-4 text-sm font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-700 dark:hover:text-slate-300 whitespace-nowrap transition-colors" data-target="tab-build">
                <i class="fas fa-hammer mr-2"></i> تعليمات التحديث والبناء
            </button>
        </div>
    </div>

    <!-- TAB 1: General Settings -->
    <div id="tab-general" class="tab-pane block p-6">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        
        <label class="u-toggle col-span-1 md:col-span-2">
          <input type="checkbox" name="cleartext" <?= (isset($current_config['server']['cleartext']) && $current_config['server']['cleartext']) ? 'checked' : '' ?> <?= !$can_edit ? 'disabled' : '' ?>>
          <span class="u-toggle-slider"></span>
          <span class="u-toggle-text">
            <strong>تفعيل الاتصال غير المشفر (Cleartext HTTP)</strong>
            <small>ضروري أثناء التطوير المحلي إذا لم تمتلك شهادة SSL. (تأكد من إيقافه في الاستضافة الحقيقية)</small>
          </span>
        </label>

        <label class="u-toggle col-span-1 md:col-span-2">
          <input type="checkbox" name="bundledWebRuntime" <?= (isset($current_config['bundledWebRuntime']) && $current_config['bundledWebRuntime']) ? 'checked' : '' ?> <?= !$can_edit ? 'disabled' : '' ?>>
          <span class="u-toggle-slider"></span>
          <span class="u-toggle-text">
            <strong>دمج بيئة التشغيل (Bundled Web Runtime)</strong>
            <small>استخدم هذه الميزة فقط إذا كنت ترغب بتضمين ملفات Capacitor محلياً.</small>
          </span>
        </label>

        <div class="col-span-1 md:col-span-2 mt-4">
          <label class="block text-sm font-bold text-slate-700 dark:text-slate-300 mb-2">عنوان الخادم والمزامنة الحية (Server URL)</label>
          <div class="relative">
            <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none text-sky-500">
                <i class="fas fa-globe"></i>
            </div>
            <input type="url" name="server_url" dir="ltr" class="u-input w-full bg-slate-50 dark:bg-slate-800/50 border-sky-200 focus:border-sky-500 focus:ring-sky-500/20 px-4 py-3 pr-10 text-lg font-bold outline-none"
                   value="<?= e($current_config['server']['url'] ?? '') ?>"
                   <?= !$can_edit ? 'readonly' : '' ?> placeholder="http://192.168.1.100/11/">
          </div>
          <p class="text-[11px] text-slate-500 mt-1"><i class="fas fa-info-circle"></i> ضع الـ IP المحلي أو الدومين الخارجي متبوعاً بمسار الموقع. هذا سيجعل التطبيق يعمل كانعكاس مباشر لنسخة الويب.</p>
        </div>

        <div>
          <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-1.5">اسم التطبيق</label>
          <input type="text" name="app_name" class="u-input w-full bg-slate-50 dark:bg-slate-800/50"
                 value="<?= e($current_config['appName'] ?? '') ?>"
                 <?= !$can_edit ? 'readonly' : '' ?>>
        </div>

        <div>
          <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-1.5">مُعرّف الحزمة (App ID)</label>
          <input type="text" name="app_id" dir="ltr" class="u-input w-full bg-slate-50 dark:bg-slate-800/50"
                 value="<?= e($current_config['appId'] ?? '') ?>"
                 <?= !$can_edit ? 'readonly' : '' ?>>
        </div>

      </div>
    </div>
    
    <!-- TAB 2: Build Instructions -->
    <div id="tab-build" class="tab-pane hidden p-6">
      <div class="grid grid-cols-1 gap-6">
        <div>
          <h3 class="text-sky-600 dark:text-sky-400 font-bold text-lg mb-3 flex items-center gap-2">
            <i class="fas fa-sync"></i> خطوات تحديث التطبيق بعد حفظ الإعدادات
          </h3>
          <p class="text-sm text-slate-600 dark:text-slate-400 leading-relaxed mb-4">
            لأن الإعدادات يتم حفظها في ملف <code>capacitor.config.json</code> الخاص ببيئة التطوير، يتوجب عليك بناء وتحديث ملف الـ APK الخاص بجوالك لكي تعكس هذه التغييرات فعلياً (خاصة عند تغيير الـ IP أو الخادم).
          </p>
          
          <div class="bg-slate-50 dark:bg-slate-900/50 p-5 rounded-xl border border-slate-200 dark:border-slate-700">
            <ol class="list-decimal list-inside space-y-3 text-sm text-slate-700 dark:text-slate-300 font-bold">
                <li>قم بحفظ التغييرات من هذه الصفحة أولاً بالضغط على زر الحفظ بالأسفل.</li>
                <li>افتح برنامج محرر الأكواد (مثل VS Code) أو نافذة الأوامر (CMD) داخل مجلد المشروع الأساسي.</li>
                <li>قم بكتابة وتنفيذ الأمر التالي لنقل الإعدادات لمنصة أندرويد:
                    <div class="mt-2 bg-slate-800 text-sky-400 font-mono text-sm p-3 rounded-lg flex items-center justify-between" dir="ltr">
                        <span>npx cap copy</span>
                        <i class="fas fa-terminal opacity-50"></i>
                    </div>
                </li>
                <li>افتح مجلد <code>android</code> عبر برنامج Android Studio وقم بتوصيل هاتفك، ثم اضغط زر التشغيل (Run) أو قم باستخراج APK.</li>
            </ol>
          </div>
        </div>
      </div>
    </div>
    
    <?php if ($can_edit): ?>
    <div class="p-6 bg-slate-50 dark:bg-slate-800/80 border-t border-slate-200 dark:border-slate-800 flex items-center justify-between">
      <button type="submit" name="save_config" class="u-btn u-btn-primary shadow-sm hover:shadow px-8">
        <i class="fas fa-save mr-2"></i> حفظ الإعدادات
      </button>
      <span class="text-xs text-slate-400 font-bold"><i class="fas fa-info-circle"></i> سيتم تحديث ملف Config فوراً. يجب تشغيل أوامر البناء للتطبيق الحقيقي.</span>
    </div>
    <?php endif; ?>
  </form>

</main>

<style>
.u-toggle {
  display: flex; align-items: center; gap: 12px;
  padding: 14px 16px; border-radius: 12px;
  border: 1px solid var(--admin-border);
  background: var(--admin-card);
  cursor: pointer;
  transition: all 0.2s ease;
}
.u-toggle:hover {
    border-color: #0ea5e9;
    box-shadow: 0 4px 12px rgba(14, 165, 233, 0.05);
}
.u-toggle input { display: none; }
.u-toggle-slider {
  width: 44px; height: 24px; border-radius: 24px;
  background: #cbd5e1; position: relative;
  flex-shrink: 0; transition: background .3s;
}
.dark .u-toggle-slider { background: #475569; }
.u-toggle-slider::before {
  content: ''; position: absolute;
  top: 2px; right: 2px;
  width: 20px; height: 20px; border-radius: 50%;
  background: #fff; transition: transform .3s cubic-bezier(0.4, 0, 0.2, 1);
  box-shadow: 0 2px 4px rgba(0,0,0,.18);
}
.u-toggle input:checked + .u-toggle-slider { background: #10b981; }
.u-toggle input:checked + .u-toggle-slider::before { transform: translateX(-20px); }
.u-toggle-text strong { display: block; font-size: 13px; color: var(--admin-text); }
.u-toggle-text small  { color: var(--admin-muted); font-size: 11px; margin-top:2px; display:block; }
</style>

<script>
document.addEventListener('DOMContentLoaded', () => {
    // Tabs logic
    const tabs = document.querySelectorAll('.tab-btn');
    const panes = document.querySelectorAll('.tab-pane');

    tabs.forEach(tab => {
        tab.addEventListener('click', () => {
            // Remove active classes
            tabs.forEach(t => {
                t.classList.remove('active', 'border-sky-500', 'text-sky-600', 'dark:text-sky-400');
                t.classList.add('border-transparent', 'text-slate-500');
            });
            panes.forEach(p => {
                p.classList.add('hidden');
                p.classList.remove('block');
            });

            // Add active classes to clicked tab
            tab.classList.add('active', 'border-sky-500', 'text-sky-600', 'dark:text-sky-400');
            tab.classList.remove('border-transparent', 'text-slate-500');
            
            // Show target pane
            const target = document.getElementById(tab.dataset.target);
            if (target) {
                target.classList.remove('hidden');
                target.classList.add('block');
            }
        });
    });
});
</script>

<?php require_once __DIR__ . '/../includes/_unified_footer.php'; ?>
