<?php
/**
 * ============================================================
 * شاشة الدفع الموحدة الفاخرة (Stripe, PayPal, Yemen Wallets)
 * ============================================================
 */

define('APP_RUNNING', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/services_loader.php';

// حظر بوابة الدفع الوهمية بالكامل في بيئة الإنتاج لمنع الثغرات المالية
if (defined('APP_ENV') && APP_ENV === 'production') {
    http_response_code(403);
    die("<h1>403 Forbidden - لا يسمح باستخدام بوابة الدفع التجريبية في بيئة الإنتاج.</h1>");
}

// فرض تسجيل الدخول للأمان
$me = require_login();

$user_id = (int)param('user_id');
$amount = (float)param('amount');
$currency = strtoupper(param('currency', 'YER'));
$gateway = param('gateway', 'stripe');
$success_url = param('success');

// التحقق من الهوية (IDOR) لمنع شحن رصيد مستخدمين آخرين
if ($user_id !== (int)$me['id']) {
    http_response_code(403);
    die("<h1>403 Forbidden - غير مصرح لك بتنفيذ عمليات دفع لحساب آخر.</h1>");
}

if ($user_id <= 0 || $amount <= 0) {
    die("<h1>خطأ في الطلب: المعلمات المدخلة غير صالحة.</h1>");
}

// حساب المبالغ والتحويلات
$fee = round($amount * 0.02, 2); // 2% رسوم خدمة للمنصة
$total_amount = $amount + $fee;
$converted_yer = PaymentService::convertCurrency($amount, $currency, 'YER');
$converted_usd = PaymentService::convertCurrency($amount, $currency, 'USD');

// أسماء البوابات باللغة العربية مع الأيقونات والستايل المخصص
$gateways_meta = [
    'stripe' => ['name' => 'بطاقة الائتمان (Stripe)', 'icon' => 'fa-credit-card', 'color' => 'from-indigo-600 to-blue-700', 'btn' => 'bg-indigo-600 hover:bg-indigo-700'],
    'paypal' => ['name' => 'حساب PayPal', 'icon' => 'fa-paypal', 'color' => 'from-blue-500 to-indigo-600', 'btn' => 'bg-blue-500 hover:bg-blue-600'],
    'kuraimi' => ['name' => 'الكريمي (Kuraimi Bank)', 'icon' => 'fa-building-columns', 'color' => 'from-emerald-600 to-teal-700', 'btn' => 'bg-emerald-600 hover:bg-emerald-700'],
    'onecash' => ['name' => 'ون كاش (OneCash)', 'icon' => 'fa-wallet', 'color' => 'from-rose-500 to-red-600', 'btn' => 'bg-rose-600 hover:bg-rose-700'],
    'floosak' => ['name' => 'فلوسك (M-Yemen)', 'icon' => 'fa-coins', 'color' => 'from-amber-500 to-yellow-600', 'btn' => 'bg-amber-600 hover:bg-amber-700'],
    'jawaly' => ['name' => 'جوالي (Jawaly Pay)', 'icon' => 'fa-mobile-screen', 'color' => 'from-sky-500 to-blue-600', 'btn' => 'bg-sky-600 hover:bg-sky-700'],
    'mtncash' => ['name' => 'إم تي إن كاش (MTN Cash)', 'icon' => 'fa-money-bill-wave', 'color' => 'from-yellow-500 to-amber-600', 'btn' => 'bg-yellow-500 hover:bg-yellow-600 text-gray-900'],
];

$meta = $gateways_meta[$gateway] ?? $gateways_meta['stripe'];

// عند إرسال النموذج بنجاح (تأكيد الدفع)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_payment'])) {
    // التحقق من CSRF لحماية الحركة المالية
    if (!csrf_check()) {
        die("<h1>حظر أمني: كود التحقق CSRF غير صالح.</h1>");
    }

    $ref = 'TXN_' . bin2hex(random_bytes(6));
    
    // شحن المحفظة الكترونياً للعميل
    $done = PaymentService::depositToWallet($user_id, $amount, $currency, $gateway, $ref);

    if ($done) {
        // التحويل إلى النجاح
        $final_url = $success_url;
        if (strpos($final_url, '?') !== false) {
            $final_url .= '&txn_ref=' . $ref . '&status=success';
        } else {
            $final_url .= '?txn_ref=' . $ref . '&status=success';
        }
        header('Location: ' . $final_url);
        exit;
    } else {
        $error_msg = "حدث خطأ أثناء معالجة العملية المالية. يرجى المحاولة مجدداً.";
    }
}
?><!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>بوابة الدفع الآمنة الموحدة</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Cairo', sans-serif; background-color: #f8fafc; }
        .glass { background: rgba(255, 255, 255, 0.85); backdrop-filter: blur(12px); border: 1px solid rgba(241, 245, 249, 0.8); }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-4">

    <div class="w-full max-w-4xl grid grid-cols-1 md:grid-cols-12 gap-6 bg-white rounded-3xl overflow-hidden shadow-2xl border border-slate-100 p-6 md:p-8">
        
        <!-- Left: invoice summary (md:col-span-5) -->
        <div class="md:col-span-5 bg-slate-50 rounded-2xl p-6 flex flex-col justify-between border border-slate-100">
            <div>
                <div class="flex items-center gap-2 mb-6">
                    <div class="w-10 h-10 rounded-xl bg-indigo-600 flex items-center justify-center text-white text-lg shadow-lg">
                        <i class="fas fa-shield-halved"></i>
                    </div>
                    <div>
                        <h4 class="font-extrabold text-xs text-slate-400">بوابة الدفع الآمنة</h4>
                        <h3 class="font-black text-sm text-gray-800">الدليل الطبي اليمني</h3>
                    </div>
                </div>

                <div class="space-y-4">
                    <div class="border-b border-slate-200/60 pb-3">
                        <span class="text-[10px] text-slate-400 font-bold block">مُصدر الفاتورة</span>
                        <span class="text-xs font-bold text-gray-700">دائرة الخدمات الرقمية والمدفوعات</span>
                    </div>
                    <div class="border-b border-slate-200/60 pb-3">
                        <span class="text-[10px] text-slate-400 font-bold block">المستفيد</span>
                        <span class="text-xs font-bold text-gray-700"><?= e($me['fullname']) ?></span>
                    </div>
                    <div class="border-b border-slate-200/60 pb-3">
                        <span class="text-[10px] text-slate-400 font-bold block">العملة والتحويل المالي</span>
                        <div class="flex items-center gap-2 mt-1">
                            <span class="bg-indigo-50 text-indigo-700 text-[10px] font-extrabold px-2 py-0.5 rounded">YER: <?= number_format($converted_yer) ?></span>
                            <span class="bg-emerald-50 text-emerald-700 text-[10px] font-extrabold px-2 py-0.5 rounded">USD: $<?= number_format($converted_usd, 2) ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Ledger receipt -->
            <div class="bg-white rounded-xl p-4 border border-slate-200/60 mt-6 space-y-2">
                <div class="flex justify-between items-center text-xs">
                    <span class="text-slate-400 font-bold">المبلغ المطلوب:</span>
                    <span class="font-bold text-slate-700"><?= number_format($amount, 2) ?> <?= $currency ?></span>
                </div>
                <div class="flex justify-between items-center text-xs">
                    <span class="text-slate-400 font-bold">رسوم التحصيل والخدمة (2%):</span>
                    <span class="font-bold text-slate-700"><?= number_format($fee, 2) ?> <?= $currency ?></span>
                </div>
                <div class="border-t border-dashed border-slate-200 my-2 pt-2 flex justify-between items-center">
                    <span class="font-black text-xs text-gray-800">الإجمالي المستحق:</span>
                    <span class="font-black text-sm text-indigo-600"><?= number_format($total_amount, 2) ?> <?= $currency ?></span>
                </div>
            </div>
        </div>

        <!-- Right: payment credentials (md:col-span-7) -->
        <div class="md:col-span-7 flex flex-col justify-between">
            <form method="POST" action="" class="space-y-6">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

                <!-- Brand header -->
                <div class="bg-gradient-to-r <?= $meta['color'] ?> text-white rounded-2xl p-5 shadow-lg flex items-center justify-between">
                    <div>
                        <span class="text-[10px] bg-white/20 px-2 py-0.5 rounded-full font-bold select-none">طريقة الدفع المختارة</span>
                        <h2 class="text-base font-black mt-1"><?= $meta['name'] ?></h2>
                    </div>
                    <div class="text-3xl opacity-90"><i class="fas <?= $meta['icon'] ?>"></i></div>
                </div>

                <?php if (isset($error_msg)): ?>
                    <div class="bg-rose-50 text-rose-700 border border-rose-100 rounded-xl p-3 text-xs font-bold flex items-center gap-2">
                        <i class="fas fa-circle-exclamation text-base"></i> <?= $error_msg ?>
                    </div>
                <?php endif; ?>

                <!-- Dynamic Form Fields based on Gateway -->
                <div class="space-y-4">
                    <?php if ($gateway === 'stripe'): ?>
                        <!-- Stripe Mock Card -->
                        <div class="space-y-3">
                            <label class="block text-xs font-bold text-slate-500">تفاصيل بطاقة الائتمان الآمنة</label>
                            <div class="relative">
                                <i class="fas fa-credit-card absolute right-4 top-3.5 text-slate-300"></i>
                                <input type="text" placeholder="xxxx xxxx xxxx xxxx" class="w-full bg-slate-50 border border-slate-200 rounded-xl py-3 pr-10 pl-4 text-xs font-bold text-slate-700 outline-none focus:border-indigo-500" required>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 mb-1">تاريخ الانتهاء</label>
                                    <input type="text" placeholder="MM/YY" class="w-full bg-slate-50 border border-slate-200 rounded-xl py-3 px-4 text-xs font-bold text-slate-700 outline-none focus:border-indigo-500" required>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 mb-1">رمز الأمان CVC</label>
                                    <input type="text" placeholder="123" class="w-full bg-slate-50 border border-slate-200 rounded-xl py-3 px-4 text-xs font-bold text-slate-700 outline-none focus:border-indigo-500" required>
                                </div>
                            </div>
                        </div>
                    <?php elseif ($gateway === 'paypal'): ?>
                        <!-- PayPal Mock -->
                        <div class="space-y-3 p-4 bg-slate-50 rounded-xl border border-slate-100 text-center">
                            <div class="w-12 h-12 rounded-full bg-blue-50 flex items-center justify-center text-blue-500 text-xl mx-auto mb-2"><i class="fab fa-paypal"></i></div>
                            <h4 class="font-bold text-xs text-slate-700">تسجيل الدخول الآمن لحسابك في PayPal</h4>
                            <p class="text-[10px] text-slate-400 leading-normal max-w-xs mx-auto">سيتم مصادقة الدفع وتوجيهك لخصم المبلغ المطلوب مباشرة من بطاقتك أو رصيدك المتوفر.</p>
                            <input type="email" placeholder="email@example.com" class="w-full max-w-sm mt-3 bg-white border border-slate-200 rounded-xl py-2.5 px-4 text-xs font-bold text-slate-700 text-center outline-none focus:border-blue-500" required>
                        </div>
                    <?php else: ?>
                        <!-- Yemeni Local Wallets Mock (Kuraimi, OneCash, Floosak, etc) -->
                        <div class="space-y-3">
                            <label class="block text-xs font-bold text-slate-500">تفاصيل الحساب / محفظة الدفع الإلكترونية في اليمن</label>
                            
                            <!-- Phone number fields -->
                            <div class="relative">
                                <i class="fas fa-phone absolute right-4 top-3.5 text-slate-300"></i>
                                <input type="tel" placeholder="رقم الموبايل المشترك (مثال: 77xxxxxxx)" class="w-full bg-slate-50 border border-slate-200 rounded-xl py-3 pr-10 pl-4 text-xs font-bold text-slate-700 outline-none focus:border-slate-400" required>
                            </div>
                            
                            <!-- PIN or verification token simulated field -->
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 mb-1">الرقم السري للمحفظة PIN</label>
                                    <input type="password" placeholder="••••" class="w-full bg-slate-50 border border-slate-200 rounded-xl py-3 px-4 text-xs font-bold text-slate-700 outline-none focus:border-slate-400" required>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 mb-1">رمز التحقق الآمن OTP</label>
                                    <input type="text" placeholder="123456" class="w-full bg-slate-50 border border-slate-200 rounded-xl py-3 px-4 text-xs font-bold text-slate-700 outline-none focus:border-slate-400" required>
                                </div>
                            </div>
                            <span class="text-[10px] text-slate-400 block"><i class="fas fa-lock text-[8px]"></i> تضمن بوابات الربط تشفير بياناتك السرية بالكامل وفق معايير البنك المركزي اليمني.</span>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Submit and cancel actions -->
                <div class="flex items-center gap-3 pt-6 border-t border-slate-100">
                    <button type="submit" name="confirm_payment" class="flex-1 py-3.5 rounded-2xl text-xs font-black text-white shadow-lg transition-transform hover:-translate-y-0.5 <?= $meta['btn'] ?>">
                        <i class="fas fa-shield-halved"></i> اعتماد وتأكيد الدفع الآن
                    </button>
                    <a href="javascript:window.history.back();" class="px-5 py-3.5 bg-slate-50 hover:bg-slate-100 border border-slate-200 text-xs font-bold text-slate-500 rounded-2xl transition">
                        إلغاء الأمر
                    </a>
                </div>
            </form>
        </div>

    </div>

</body>
</html>
