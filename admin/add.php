<?php
/**
 * ============================================================
 * Admin Add Page — إضافة منشأة أو طبيب جديد (التصميم الموحد)
 * ============================================================
 */

$page_title = 'إضافة جديد';
$page_key   = 'admin.add';

require_once __DIR__ . '/../includes/_unified_header.php';

// 🛡️ حماية الصفحة
$me = rbac_protect_page($page_key, 'create');

$type = $_GET['type'] ?? 'hospital';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check()) {
    try {
        if ($type === 'hospital') {
            $email = $_POST['email'] ?: ('h_'.time().'@yemen-medical.com');
            $pass = $_POST['phone'] ?: '123456';
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            
            DB::exec("INSERT INTO users (fullname, email, password_hash, role, status) VALUES (?, ?, ?, 'hospital', 'active')", [
                $_POST['name_ar'], $email, $hash
            ]);
            $user_id = DB::lastInsertId();

            DB::exec("
                INSERT INTO hospitals (owner_id, name_ar,name_en,type,governorate_id,city_id,area,address,phone,emergency_phone,email,description,has_emergency,has_pharmacy,has_lab,beds_count,is_featured,status)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, 'active')",
                [
                    $user_id, $_POST['name_ar'], $_POST['name_en'] ?: null, $_POST['type'],
                    (int)$_POST['governorate_id'], !empty($_POST['city_id']) ? (int)$_POST['city_id'] : null,
                    $_POST['area'] ?? null, $_POST['address'] ?? null, $_POST['phone'] ?? null,
                    $_POST['emergency_phone'] ?? null, $_POST['email'] ?? null, $_POST['description'] ?? null,
                    !empty($_POST['has_emergency'])?1:0, !empty($_POST['has_pharmacy'])?1:0, !empty($_POST['has_lab'])?1:0,
                    (int)($_POST['beds_count'] ?? 0), !empty($_POST['is_featured'])?1:0,
                ]
            );
            $hospital_id = DB::lastInsertId();
            $new_hospital = DB::row("SELECT * FROM hospitals WHERE id=?", [$hospital_id]);
            log_activity($me['id'], 'hospital_create', 'hospitals', $hospital_id, "إضافة منشأة طبية جديدة: " . $_POST['name_ar'], null, $new_hospital, $user_id);
            
            flash_set('success', 'تمت إضافة المنشأة بنجاح. كلمة المرور الافتراضية هي رقم الهاتف.');
            header('Location: ' . SITE_ROOT . '/admin/hospitals.php');
            exit;
        } elseif ($type === 'doctor') {
            $email = $_POST['email'] ?? ('d_'.time().'@yemen-medical.com');
            $pass = $_POST['phone'] ?? '123456';
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            
            DB::exec("INSERT INTO users (fullname, email, password_hash, role, status) VALUES (?, ?, ?, 'doctor', 'active')", [
                $_POST['fullname_ar'], $email, $hash
            ]);
            $user_id = DB::lastInsertId();

            DB::exec("
                INSERT INTO doctors (user_id, fullname_ar,fullname_en,specialty_id,hospital_id,governorate_id,city_id,degree,university,experience_years,phone,bio,consultation_fee,is_featured,status)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?, 'active')",
                [
                    $user_id, $_POST['fullname_ar'], $_POST['fullname_en'] ?? null, (int)$_POST['specialty_id'],
                    !empty($_POST['hospital_id']) ? (int)$_POST['hospital_id'] : null,
                    !empty($_POST['governorate_id']) ? (int)$_POST['governorate_id'] : null,
                    !empty($_POST['city_id']) ? (int)$_POST['city_id'] : null,
                    $_POST['degree'] ?? null, $_POST['university'] ?? null,
                    (int)($_POST['experience_years'] ?? 0), $_POST['phone'] ?? null,
                    $_POST['bio'] ?? null, (float)($_POST['consultation_fee'] ?? 0),
                    !empty($_POST['is_featured'])?1:0,
                ]
            );
            $doctor_id = DB::lastInsertId();
            $new_doctor = DB::row("SELECT * FROM doctors WHERE id=?", [$doctor_id]);
            log_activity($me['id'], 'doctor_create', 'doctors', $doctor_id, "إضافة طبيب جديد: " . $_POST['fullname_ar'], null, $new_doctor, $user_id);
            
            flash_set('success', 'تمت إضافة الطبيب بنجاح. كلمة المرور الافتراضية هي رقم الهاتف.');
            header('Location: ' . SITE_ROOT . '/admin/doctors.php');
            exit;
        } elseif ($type === 'user') {
            $fullname = trim($_POST['fullname'] ?? '');
            $email    = trim($_POST['email'] ?? '');
            $phone    = trim($_POST['phone'] ?? '');
            $role     = $_POST['role'] ?? 'user';
            $password = $_POST['password'] ?? '123456';
            
            if (!$fullname || !$email) {
                throw new Exception('الاسم والبريد الإلكتروني مطلوبان');
            }
            
            // Check if email already exists
            $existing = DB::scalar("SELECT COUNT(*) FROM users WHERE email = ?", [$email]);
            if ($existing) {
                throw new Exception('البريد الإلكتروني مُسجل مسبقاً');
            }
            
            $hash = password_hash($password, PASSWORD_DEFAULT);
            DB::exec("INSERT INTO users (fullname, email, phone, password_hash, role, status) VALUES (?, ?, ?, ?, ?, 'active')", [
                $fullname, $email, $phone ?: null, $hash, $role
            ]);
            $user_id = DB::lastInsertId();
            $new_user = DB::row("SELECT * FROM users WHERE id=?", [$user_id]);
            log_activity($me['id'], 'user_create', 'users', $user_id, "إضافة مستخدم جديد: $fullname", null, $new_user);
            
            flash_set('success', 'تمت إضافة المستخدم بنجاح. كلمة المرور: ' . $password);
            header('Location: ' . SITE_ROOT . '/admin/users.php');
            exit;
        }
    } catch (Throwable $e) { $err = 'خطأ: ' . $e->getMessage(); }
}

$governorates = DB::all('SELECT id,name_ar FROM governorates ORDER BY name_ar');
$specialties  = DB::all('SELECT id,name_ar FROM specialties ORDER BY name_ar');
$hospitals    = DB::all("SELECT id,name_ar FROM hospitals WHERE status='active' ORDER BY name_ar LIMIT 200");
?>

<?php $current_user = $me; include __DIR__ . '/_unified_sidebar.php'; ?>

<main class="u-main">
    <?php flash_render(); ?>

    <div class="u-topbar u-fade-in">
        <div class="u-topbar-left">
            <div class="u-topbar-title">
                <span class="u-page-icon" style="background:linear-gradient(135deg,#10b981,#059669)">
                    <i class="fas fa-plus-circle"></i>
                </span>
                إضافة <?= $type === 'hospital' ? 'منشأة طبية' : ($type === 'doctor' ? 'طبيب' : 'مستخدم') ?> جديد
            </div>
            <div class="u-topbar-subtitle">أدخل البيانات المطلوبة بدقة لإضافة السجل إلى الدليل</div>
        </div>
        <div class="u-topbar-actions">
            <button class="u-theme-toggle" onclick="toggleTheme()"><i class="fas fa-moon" id="theme-icon"></i></button>
            <a href="<?= SITE_ROOT ?>/admin/<?= $type === 'hospital' ? 'hospitals.php' : ($type === 'doctor' ? 'doctors.php' : 'users.php') ?>" class="u-btn u-btn-secondary u-btn-sm">
                <i class="fas fa-arrow-right"></i> رجوع
            </a>
        </div>
    </div>

    <div class="flex gap-4 mb-8 u-fade-in">
        <a href="?type=hospital" class="u-btn <?= $type==='hospital' ? 'u-btn-primary' : 'u-btn-secondary' ?> flex-1">
            <i class="fas fa-hospital mr-2"></i> منشأة طبية
        </a>
        <a href="?type=doctor" class="u-btn <?= $type==='doctor' ? 'u-btn-primary' : 'u-btn-secondary' ?> flex-1">
            <i class="fas fa-user-md mr-2"></i> طبيب مختص
        </a>
        <a href="?type=user" class="u-btn <?= $type==='user' ? 'u-btn-primary' : 'u-btn-secondary' ?> flex-1">
            <i class="fas fa-user-plus mr-2"></i> مستخدم جديد
        </a>
    </div>

    <?php if ($err): ?>
        <div class="u-alert u-alert-danger u-fade-in mb-6"><?= e($err) ?></div>
    <?php endif; ?>

    <div class="u-card u-fade-in">
        <form method="POST" class="u-card-body space-y-6" onsubmit="return confirm('هل أنت متأكد من حفظ السجل الجديد؟');">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            
            <?php if ($type === 'hospital'): ?>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="md:col-span-1">
                        <label class="u-label">اسم المنشأة (بالعربية) *</label>
                        <input name="name_ar" required class="u-input" placeholder="اسم المستشفى أو المركز">
                    </div>
                    <div class="md:col-span-1">
                        <label class="u-label">الاسم بالإنجليزية</label>
                        <input name="name_en" class="u-input" placeholder="Hospital Name">
                    </div>
                    <div>
                        <label class="u-label">نوع المنشأة *</label>
                        <select name="type" required class="u-input">
                            <option value="hospital_gov">مستشفى حكومي</option>
                            <option value="hospital_private">مستشفى خاص</option>
                            <option value="medical_center">مركز طبي</option>
                            <option value="clinic">عيادة</option>
                            <option value="lab">مختبر</option>
                            <option value="radiology">مركز أشعة</option>
                            <option value="pharmacy">صيدلية</option>
                            <option value="dental">مركز أسنان</option>
                            <option value="physio">علاج طبيعي</option>
                        </select>
                    </div>
                    <div>
                        <label class="u-label">المحافظة *</label>
                        <select name="governorate_id" required class="u-input">
                            <?php foreach ($governorates as $g): ?>
                                <option value="<?= (int)$g['id'] ?>"><?= e($g['name_ar']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="u-label">المنطقة</label>
                        <input name="area" class="u-input" placeholder="الحي أو الشارع">
                    </div>
                    <div>
                        <label class="u-label">عدد الأسرّة</label>
                        <input type="number" name="beds_count" value="0" class="u-input">
                    </div>
                    <div class="md:col-span-2">
                        <label class="u-label">العنوان التفصيلي</label>
                        <input name="address" class="u-input" placeholder="وصف دقيق للموقع">
                    </div>
                    <div>
                        <label class="u-label">هاتف التواصل</label>
                        <input name="phone" class="u-input" placeholder="رقم التلفون أو الجوال">
                    </div>
                    <div>
                        <label class="u-label">هاتف الطوارئ</label>
                        <input name="emergency_phone" class="u-input" placeholder="رقم الطوارئ المباشر">
                    </div>
                    <div>
                        <label class="u-label">البريد الإلكتروني</label>
                        <input type="email" name="email" class="u-input" placeholder="email@example.com">
                    </div>
                    <div class="md:col-span-2">
                        <label class="u-label">وصف تعريفي</label>
                        <textarea name="description" rows="3" class="u-input" placeholder="نبذة عن المنشأة والخدمات المقدمة..."></textarea>
                    </div>
                </div>

                <div class="flex flex-wrap gap-6 p-4 bg-slate-50 dark:bg-slate-900/50 rounded-2xl border border-slate-100 dark:border-slate-800">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="has_emergency" class="w-4 h-4 rounded text-medical-600">
                        <span class="text-sm font-bold">قسم طوارئ 24/7</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="has_pharmacy" class="w-4 h-4 rounded text-medical-600">
                        <span class="text-sm font-bold">صيدلية داخلية</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="has_lab" class="w-4 h-4 rounded text-medical-600">
                        <span class="text-sm font-bold">مختبر تحاليل</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="is_featured" class="w-4 h-4 rounded text-medical-600">
                        <span class="text-sm font-bold">تمييز المنشأة (VIP)</span>
                    </label>
                </div>

            <?php else: ?>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="u-label">اسم الطبيب (بالعربية) *</label>
                        <input name="fullname_ar" required class="u-input" placeholder="الاسم الكامل">
                    </div>
                    <div>
                        <label class="u-label">الاسم بالإنجليزية</label>
                        <input name="fullname_en" class="u-input" placeholder="Full Name">
                    </div>
                    <div>
                        <label class="u-label">التخصص الرئيسي *</label>
                        <select name="specialty_id" required class="u-input">
                            <?php foreach ($specialties as $s): ?>
                                <option value="<?= (int)$s['id'] ?>"><?= e($s['name_ar']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="u-label">المنشأة الطبية التابع لها</label>
                        <select name="hospital_id" class="u-input">
                            <option value="">-- عيادة خاصة / غير محدد --</option>
                            <?php foreach ($hospitals as $h): ?>
                                <option value="<?= (int)$h['id'] ?>"><?= e($h['name_ar']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="u-label">المحافظة</label>
                        <select name="governorate_id" class="u-input">
                            <option value="">-- اختر --</option>
                            <?php foreach ($governorates as $g): ?>
                                <option value="<?= (int)$g['id'] ?>"><?= e($g['name_ar']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="u-label">سنوات الخبرة</label>
                        <input type="number" name="experience_years" value="0" class="u-input">
                    </div>
                    <div>
                        <label class="u-label">المؤهل العلمي</label>
                        <input name="degree" class="u-input" placeholder="مثال: دكتوراه، ماجستير...">
                    </div>
                    <div>
                        <label class="u-label">الجامعة / جهة التخرج</label>
                        <input name="university" class="u-input">
                    </div>
                    <div>
                        <label class="u-label">رقم هاتف الطبيب</label>
                        <input name="phone" class="u-input">
                    </div>
                    <div>
                        <label class="u-label">سعر الكشفية (تقديري)</label>
                        <input type="number" step="0.01" name="consultation_fee" value="0" class="u-input">
                    </div>
                    <div class="md:col-span-2">
                        <label class="u-label">نبذة مهنية</label>
                        <textarea name="bio" rows="3" class="u-input" placeholder="تحدث عن مسيرة الطبيب المهنية..."></textarea>
                    </div>
                </div>
                
                <div class="p-4 bg-slate-50 dark:bg-slate-900/50 rounded-2xl border border-slate-100 dark:border-slate-800">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="is_featured" class="w-4 h-4 rounded text-medical-600">
                        <span class="text-sm font-bold text-gray-700 dark:text-gray-200">تمييز الطبيب في الصفحة الرئيسية</span>
                    </label>
                </div>
            <?php endif; ?>

            <?php if ($type === 'user'): ?>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="md:col-span-1">
                        <label class="u-label">الاسم الكامل *</label>
                        <input name="fullname" required class="u-input" placeholder="اسم المستخدم الكامل">
                    </div>
                    <div class="md:col-span-1">
                        <label class="u-label">البريد الإلكتروني *</label>
                        <input type="email" name="email" required class="u-input" placeholder="example@email.com" dir="ltr">
                    </div>
                    <div>
                        <label class="u-label">رقم الهاتف</label>
                        <input name="phone" class="u-input" placeholder="+967..." dir="ltr">
                    </div>
                    <div>
                        <label class="u-label">كلمة المرور *</label>
                        <input type="text" name="password" value="123456" class="u-input" dir="ltr">
                    </div>
                    <div>
                        <label class="u-label">الدور (Role) *</label>
                        <select name="role" class="u-input">
                            <option value="user">مستخدم عادي</option>
                            <option value="doctor">طبيب</option>
                            <option value="hospital">منشأة طبية</option>
                            <option value="admin">مشرف (Admin)</option>
                            <?php if ($me['role'] === 'super_admin'): ?>
                            <option value="super_admin">مدير النظام (Super Admin)</option>
                            <?php endif; ?>
                        </select>
                    </div>
                </div>
            <?php endif; ?>

            <div class="flex gap-4 pt-6">
                <button type="submit" class="u-btn u-btn-primary px-10 py-3 shadow-lg shadow-medical-500/20">
                    <i class="fas fa-save mr-2"></i> حفظ السجل والبيانات
                </button>
            </div>
        </form>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/_unified_footer.php'; ?>

