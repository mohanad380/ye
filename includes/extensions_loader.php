<?php
/**
 * ============================================================
 *  Extensions Loader
 *  ------------------------------------------------------------
 *  ملف "غير غازي" يُحقن في الصفحات لتزويدها بـ:
 *    1) ستايلات إضافية (AI widget + Developer footer + theme polish)
 *    2) سكربت ودجت المساعد الذكي
 *    3) تذييل المطور الفاخر (للصفحات العامة)
 *
 *  لا يُعدّل أي ملف من ملفات الواجهة الحالية.
 *  يُحقن تلقائياً من خلال `output buffering` المتركّب على includes/header.php
 *  عبر `output_handler_extensions()` المسجَّل في bootstrap.php (إن وُجد)،
 *  أو يدوياً عند الحاجة بتضمين هذا الملف في أي صفحة.
 *
 *  الاستخدام اليدوي (في حال تعطُّل الـ output handler):
 *      require_once __DIR__ . '/includes/extensions_loader.php';
 *      ymd_extensions_print_head();
 *      // ... محتوى الصفحة ...
 *      ymd_extensions_print_before_body_end();
 * ============================================================
 */

if (!defined('SITE_ROOT')) {
    // ضمان توفر SITE_ROOT
    require_once __DIR__ . '/config.php';
}

if (!function_exists('ymd_is_admin_path')) {
    function ymd_is_admin_path(): bool {
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        return strpos($uri, '/admin/') !== false;
    }
}

if (!function_exists('ymd_extensions_print_head')) {
    /**
     * يُطبع داخل <head> — يضيف CSS الإضافات.
     */
    function ymd_extensions_print_head(): void {
        $root = SITE_ROOT;
        echo <<<HTML

<!-- ==== YMD Extensions (additive only) ==== -->
<link rel="stylesheet" href="{$root}/assets/css/extensions/ai-chat.css">
<link rel="stylesheet" href="{$root}/assets/css/extensions/developer-footer.css">
<link rel="stylesheet" href="{$root}/assets/css/extensions/theme-polish.css">

HTML;
    }
}

if (!function_exists('ymd_extensions_render_dev_footer')) {
    /**
     * يُنتج HTML لتذييل المطور.
     * يظهر في الصفحات العامة (وليس صفحات الإدارة).
     */
    function ymd_extensions_render_dev_footer(): string {
        // إخفاء في صفحات الإدارة (لها هوية بصرية مختلفة)
        if (ymd_is_admin_path()) return '';

        return <<<HTML
<aside class="dev-footer" role="contentinfo" aria-label="معلومات المطور">
  <div class="dev-footer__container">
    <div class="dev-footer__brand">
      <div class="dev-footer__title">
        <span class="heart-pulse"><i class="fas fa-code" aria-hidden="true"></i></span>
        <span>برمجة <span class="gradient">مهند مهدي</span></span>
      </div>
      <div class="dev-footer__tag">Full-Stack Engineer · Yemen</div>

      <nav class="dev-footer__contacts" aria-label="قنوات التواصل مع المطور">
        <a class="dev-footer__btn dev-footer__btn--whatsapp"
           href="https://wa.me/967772505594"
           target="_blank" rel="noopener noreferrer"
           data-tip="مراسلة عبر واتساب">
          <i class="fab fa-whatsapp" aria-hidden="true"></i><span>واتساب</span>
        </a>
        <a class="dev-footer__btn dev-footer__btn--call"
           href="tel:+967772505594"
           data-tip="اتصال مباشر">
          <i class="fas fa-phone" aria-hidden="true"></i><span>اتصال</span>
        </a>
        <a class="dev-footer__btn dev-footer__btn--facebook"
           href="https://www.facebook.com/profile.php?id=100026471569171"
           target="_blank" rel="noopener noreferrer"
           data-tip="صفحة فيسبوك">
          <i class="fab fa-facebook-f" aria-hidden="true"></i><span>فيسبوك</span>
        </a>
        <a class="dev-footer__btn dev-footer__btn--email"
           href="mailto:mohannadm380w108@gmail.com"
           data-tip="مراسلة بريدية">
          <i class="fas fa-envelope" aria-hidden="true"></i><span>بريد</span>
        </a>
      </nav>

      <div class="dev-footer__copy">
        <span>© <span id="dev-year"></span> جميع الحقوق محفوظة</span>
        <span class="sep">•</span>
        <span>تطوير وبرمجة <strong>مهند مهدي</strong></span>
        <span class="sep">•</span>
        <span>الدليل الطبي اليمني الشامل</span>
      </div>
    </div>
  </div>
  <script>
    (function(){
      var y = document.getElementById('dev-year');
      if (y) y.textContent = new Date().getFullYear();
    })();
  </script>
</aside>
HTML;
    }
}

if (!function_exists('ymd_extensions_print_before_body_end')) {
    /**
     * يُطبع قبل </body> — يحمّل سكربت الـ AI ويُلحق التذييل.
     */
    function ymd_extensions_print_before_body_end(): void {
        $root = SITE_ROOT;
        // AI widget JS
        echo "\n<script src=\"{$root}/assets/js/extensions/ai-chat.js\" defer></script>\n";
    }
}

/* ============================================================
 *  Output Handler — الحقن التلقائي
 *  ------------------------------------------------------------
 *  نُسجِّل output_handler يضيف:
 *    - وسوم <link> الجديدة قبل </head>
 *    - تذييل المطور قبل </body> (للصفحات العامة فقط)
 *    - <script defer> للـ AI قبل </body>
 * ============================================================ */
if (!function_exists('ymd_extensions_output_handler')) {
    function ymd_extensions_output_handler(string $html): string {
        // تأكد أن المخرج HTML كامل (له <head> و</body>)
        if (stripos($html, '</body>') === false || stripos($html, '</head>') === false) {
            return $html;
        }

        $root = SITE_ROOT;
        $headInject = <<<HTML
<!-- YMD Extensions CSS -->
<link rel="stylesheet" href="{$root}/assets/css/extensions/ai-chat.css">
<link rel="stylesheet" href="{$root}/assets/css/extensions/developer-footer.css">
<link rel="stylesheet" href="{$root}/assets/css/extensions/theme-polish.css">
HTML;
        $html = preg_replace('/<\/head>/i', $headInject . "\n</head>", $html, 1);

        $devFooter = ymd_extensions_render_dev_footer();
        $jsInject = "\n<script src=\"{$root}/assets/js/extensions/ai-chat.js\" defer></script>\n";

        // أدخل تذييل المطور قبل </body> ثم سكربت AI بعده مباشرة
        $bodyInject = $devFooter . $jsInject;
        $html = preg_replace('/<\/body>/i', $bodyInject . "\n</body>", $html, 1);

        return $html;
    }
}

if (!function_exists('ymd_extensions_start_buffer')) {
    function ymd_extensions_start_buffer(): void {
        // فقط لمرة واحدة
        if (defined('YMD_EXT_BUFFER_STARTED')) return;
        define('YMD_EXT_BUFFER_STARTED', true);
        ob_start('ymd_extensions_output_handler');
    }
}

// تشغيل تلقائي عند تضمين الملف (يبدأ buffering من هنا)
ymd_extensions_start_buffer();
