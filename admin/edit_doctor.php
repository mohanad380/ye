<?php
/**
 * ============================================================
 * Admin Edit Doctor Page — تعديل بيانات طبيب (التصميم الموحد)
 * ============================================================
 */

$page_title = 'تعديل الطبيب';
$page_key   = 'admin.doctors'; // نستخدم نفس مفتاح الأطباء للصلاحيات

// Premium Visual Image Upload AJAX Handler (executed BEFORE HTML output to prevent invalid JSON errors)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && ($_POST['action'] === 'ajax_upload_logo' || $_POST['action'] === 'ajax_upload_avatar' || $_POST['action'] === 'ajax_upload_cover')) {
    require_once __DIR__ . '/../includes/config.php';
    require_once __DIR__ . '/../includes/db.php';
    require_once __DIR__ . '/../includes/auth.php';
    require_once __DIR__ . '/../includes/helpers.php';
    require_once __DIR__ . '/../includes/permissions_middleware.php';

    if (!csrf_check()) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'انتهت صلاحية الجلسة.']);
        exit;
    }

    $me = rbac_protect_page($page_key, 'edit');
    $id = (int)($_GET['id'] ?? 0);
    $d = DB::first('SELECT * FROM doctors WHERE id=?', [$id]);
    if (!$d) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'الطبيب غير موجود.']);
        exit;
    }
    $old_d = $d;

    header('Content-Type: application/json');

    if ($_POST['action'] === 'ajax_upload_logo' || $_POST['action'] === 'ajax_upload_avatar') {
        $file_key = isset($_FILES['image']) ? 'image' : (isset($_FILES['avatar']) ? 'avatar' : '');
        if ($file_key && $_FILES[$file_key]['error'] === 0) {
            $image = upload_file($_FILES[$file_key], 'doctors');
            DB::exec("UPDATE doctors SET image=? WHERE id=?", [$image, $id]);
            
            $new_d = DB::first('SELECT * FROM doctors WHERE id=?', [$id]);
            log_activity($me['id'], 'doctor_edit', 'doctors', $id, "تحديث صورة الطبيب عبر الأجاكس الفوري", $old_d, $new_d);
            
            echo json_encode(['success' => true, 'url' => upload_url($image)]);
            exit;
        }
    }

    if ($_POST['action'] === 'ajax_upload_cover' && isset($_FILES['cover_image']) && $_FILES['cover_image']['error'] === 0) {
        $cover = upload_file($_FILES['cover_image'], 'doctors');
        DB::exec("UPDATE doctors SET cover_image=? WHERE id=?", [$cover, $id]);
        
        $new_d = DB::first('SELECT * FROM doctors WHERE id=?', [$id]);
        log_activity($me['id'], 'doctor_edit', 'doctors', $id, "تحديث صورة غلاف الطبيب عبر الأجاكس الفوري", $old_d, $new_d);
        
        echo json_encode(['success' => true, 'url' => upload_url($cover)]);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'فشل رفع صورة أو غلاف الطبيب.']);
    exit;
}

require_once __DIR__ . '/../includes/_unified_header.php';

// 🛡️ حماية الصفحة بنظام RBAC
$me = rbac_protect_page($page_key, 'edit');

$id = (int)($_GET['id'] ?? 0);
$d = DB::first('SELECT * FROM doctors WHERE id=?', [$id]);
if (!$d) { 
    flash_set('error', 'السجل المطلوب غير موجود');
    header('Location: ' . SITE_ROOT . '/admin/doctors.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check()) {

    $image = $d['image'];
    if (isset($_FILES['image']) && $_FILES['image']['error'] === 0) {
        $image = upload_file($_FILES['image'], 'doctors');
    }
    $cover = $d['cover_image'];
    if (isset($_FILES['cover_image']) && $_FILES['cover_image']['error'] === 0) {
        $cover = upload_file($_FILES['cover_image'], 'doctors');
    }

    DB::exec("UPDATE doctors SET fullname_ar=?,fullname_en=?,specialty_id=?,hospital_id=?,governorate_id=?,degree=?,university=?,experience_years=?,phone=?,bio=?,consultation_fee=?,is_featured=?, image=?, cover_image=?, latitude=?, longitude=? WHERE id=?",
        [$_POST['fullname_ar'], $_POST['fullname_en']?:null, (int)$_POST['specialty_id'],
         $_POST['hospital_id']?(int)$_POST['hospital_id']:null, $_POST['governorate_id']?(int)$_POST['governorate_id']:null,
         $_POST['degree']?:null, $_POST['university']?:null, (int)($_POST['experience_years']??0),
         $_POST['phone']?:null, $_POST['bio']?:null, (float)($_POST['consultation_fee']??0),
         !empty($_POST['is_featured'])?1:0, $image, $cover, $_POST['latitude']?:null, $_POST['longitude']?:null, $id]);
         
    $new_d = DB::first('SELECT * FROM doctors WHERE id=?', [$id]);
    log_activity($me['id'], 'doctor_edit', 'doctors', $id, "تعديل بيانات الطبيب: " . $_POST['fullname_ar'], $d, $new_d);
    
    flash_set('success', 'تم تحديث بيانات الطبيب بنجاح');
    header('Location: ' . SITE_ROOT . '/admin/doctors.php'); 
    exit;
}

$govs = DB::all('SELECT id,name_ar FROM governorates ORDER BY name_ar');
$specs = DB::all('SELECT id,name_ar FROM specialties ORDER BY name_ar');
$hosps = DB::all("SELECT id,name_ar FROM hospitals WHERE status='active' ORDER BY name_ar LIMIT 200");
?>

<?php $current_user = $me; include __DIR__ . '/_unified_sidebar.php'; ?>

<main class="u-main">
    <?php flash_render(); ?>

    <div class="u-topbar u-fade-in">
        <div class="u-topbar-left">
            <div class="u-topbar-title">
                <span class="u-page-icon" style="background:linear-gradient(135deg,#3b82f6,#2563eb)">
                    <i class="fas fa-user-md"></i>
                </span>
                تعديل بيانات: <?= e($d['fullname_ar']) ?>
            </div>
            <div class="u-topbar-subtitle">تحديث الملف المهني والمعلومات الشخصية للطبيب</div>
        </div>
        <div class="u-topbar-actions">
            <button class="u-theme-toggle" onclick="toggleTheme()"><i class="fas fa-moon" id="theme-icon"></i></button>
            <?php if ($d['user_id']): ?>
                <a href="<?= SITE_ROOT ?>/admin/user_permissions.php?id=<?= (int)$d['user_id'] ?>" class="u-btn u-btn-secondary u-btn-sm">
                    <i class="fas fa-shield-halved"></i> الصلاحيات والربط
                </a>
            <?php endif; ?>
            <a href="<?= SITE_ROOT ?>/admin/doctors.php" class="u-btn u-btn-secondary u-btn-sm">
                <i class="fas fa-arrow-right"></i> رجوع
            </a>
        </div>
    </div>

    <div class="u-card u-fade-in">
        <form method="POST" enctype="multipart/form-data" class="u-card-body space-y-8">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            
            <!-- Premium Visual Identity Section matching Profile page -->
            <div class="relative group mb-8 rounded-3xl overflow-hidden shadow-lg border border-slate-200 dark:border-slate-800" style="height: 280px; background: var(--admin-bg-alt);">
                <!-- Cover Image Area -->
                <div class="absolute inset-0 bg-slate-200 dark:bg-slate-800" id="coverContainer">
                    <?php if ($d['cover_image']): ?>
                        <img id="coverPreview" src="<?= upload_url($d['cover_image']) ?>" class="w-full h-full object-cover">
                    <?php else: ?>
                        <div class="w-full h-full bg-gradient-to-r from-teal-600/30 to-emerald-600/30 flex flex-col items-center justify-center text-slate-400" id="coverPreview">
                            <i class="fas fa-image text-5xl mb-2 opacity-50"></i>
                            <span class="text-[10px] font-black uppercase tracking-widest text-slate-500">لا توجد صورة غلاف</span>
                        </div>
                    <?php endif; ?>
                    <div class="absolute inset-0 bg-gradient-to-t from-slate-900 via-slate-900/30 to-transparent"></div>
                    
                    <!-- Bulletproof Change Cover Button exactly like Profile Page -->
                    <button type="button" onclick="document.getElementById('cover_image_input').click();" class="absolute bottom-4 left-4 cursor-pointer backdrop-blur-md text-white hover:scale-105 transition-all duration-300 px-4 py-2.5 rounded-xl text-[10px] font-black shadow-lg border-none flex items-center gap-1.5 z-30" style="background: linear-gradient(135deg, rgba(79, 70, 229, 0.95), rgba(14, 165, 233, 0.95)); box-shadow: 0 4px 12px rgba(79, 70, 229, 0.5); z-index: 30 !important;">
                        <i class="fas fa-camera text-[10px]"></i> تغيير صورة الغلاف
                    </button>
                    <input type="file" id="cover_image_input" name="cover_image" class="hidden" accept="image/*">
                </div>

                <!-- Avatar / Photo Area -->
                <div class="absolute bottom-4 right-8 flex items-end gap-5 z-20">
                    <div class="relative group/avatar">
                        <div class="w-24 h-24 rounded-2xl overflow-hidden border-4 border-white dark:border-slate-950 shadow-2xl bg-white flex items-center justify-center text-3xl text-slate-400" id="logoContainer">
                            <?php if ($d['image']): ?>
                                <img id="avatarPreview" src="<?= upload_url($d['image']) ?>" class="w-full h-full object-cover">
                            <?php else: ?>
                                <div id="avatarPreview" class="w-full h-full flex items-center justify-center"><i class="fas fa-user-md text-slate-400"></i></div>
                            <?php endif; ?>
                        </div>
                        <button type="button" onclick="document.getElementById('avatar_image_input').click();" class="absolute inset-0 bg-black/50 text-white rounded-2xl flex items-center justify-center opacity-0 group-hover/avatar:opacity-100 cursor-pointer border-none">
                            <i class="fas fa-camera text-lg"></i>
                        </button>
                        <input type="file" id="avatar_image_input" name="image" class="hidden" accept="image/*">
                    </div>
                    <div class="pb-1 text-white">
                        <h3 class="font-black text-lg drop-shadow-md text-white">الهوية البصرية للطبيب</h3>
                        <p class="text-[10px] opacity-80 drop-shadow-sm font-bold text-slate-200">تحديث الصورة الشخصية وصورة غلاف الملف التعريفي</p>
                    </div>
                </div>
            </div>

            <!-- Form Grid -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 pt-4">
                <div>
                    <label class="u-label">الاسم الكامل (بالعربية) *</label>
                    <input name="fullname_ar" value="<?= e($d['fullname_ar']) ?>" required class="u-input">
                </div>
                <div>
                    <label class="u-label">الاسم بالإنجليزية</label>
                    <input name="fullname_en" value="<?= e($d['fullname_en']??'') ?>" class="u-input">
                </div>
                <div>
                    <label class="u-label">التخصص الطبي *</label>
                    <select name="specialty_id" class="u-input">
                        <?php foreach ($specs as $s): ?>
                            <option value="<?= (int)$s['id'] ?>" <?= $d['specialty_id']==$s['id']?'selected':'' ?>><?= e($s['name_ar']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="u-label">المنشأة الطبية (المستشفى)</label>
                    <select name="hospital_id" class="u-input">
                        <option value="">-- عيادة خاصة --</option>
                        <?php foreach ($hosps as $h): ?>
                            <option value="<?= (int)$h['id'] ?>" <?= $d['hospital_id']==$h['id']?'selected':'' ?>><?= e($h['name_ar']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="u-label">المحافظة</label>
                    <select name="governorate_id" class="u-input">
                        <option value="">-- اختر المحافظة --</option>
                        <?php foreach ($govs as $g): ?>
                            <option value="<?= (int)$g['id'] ?>" <?= $d['governorate_id']==$g['id']?'selected':'' ?>><?= e($g['name_ar']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="u-label">سنوات الخبرة</label>
                    <input type="number" name="experience_years" value="<?= (int)$d['experience_years'] ?>" class="u-input">
                </div>
                <div>
                    <label class="u-label">الدرجة العلمية / اللقب</label>
                    <input name="degree" value="<?= e($d['degree']??'') ?>" class="u-input" placeholder="مثال: استشاري، أخصائي أول...">
                </div>
                <div>
                    <label class="u-label">الجامعة / جهة التخرج</label>
                    <input name="university" value="<?= e($d['university']??'') ?>" class="u-input">
                </div>
                <div>
                    <label class="u-label">رقم الهاتف</label>
                    <input name="phone" value="<?= e($d['phone']??'') ?>" class="u-input">
                </div>
                <div>
                    <label class="u-label">سعر الكشفية</label>
                    <input type="number" step="0.01" name="consultation_fee" value="<?= e($d['consultation_fee']) ?>" class="u-input">
                </div>
                <div class="md:col-span-2">
                    <label class="u-label">نبذة مهنية (Bio)</label>
                    <textarea name="bio" rows="4" class="u-input"><?= e($d['bio']??'') ?></textarea>
                </div>
            </div>

            <!-- Location Picker -->
            <div class="pt-4 border-t dark:border-slate-800">
                <h3 class="text-lg font-bold mb-4 flex items-center gap-2"><i class="fas fa-map-marker-alt text-red-500"></i> تحديد موقع العيادة على الخريطة</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="u-label">خط العرض (Latitude)</label>
                        <input type="text" id="latInput" name="latitude" value="<?= e($d['latitude']??'') ?>" class="u-input" readonly>
                    </div>
                    <div>
                        <label class="u-label">خط الطول (Longitude)</label>
                        <input type="text" id="lngInput" name="longitude" value="<?= e($d['longitude']??'') ?>" class="u-input" readonly>
                    </div>
                </div>
                <div id="mapPicker" style="height: 350px;" class="w-full rounded-2xl border-2 border-slate-200 dark:border-slate-700 z-10 overflow-hidden"></div>
                <p class="text-xs text-slate-500 mt-2"><i class="fas fa-info-circle"></i> انقر على الخريطة أو اسحب الدبوس لتحديد الموقع الدقيق للعيادة.</p>
            </div>

            <div class="p-4 bg-amber-50 dark:bg-amber-900/10 rounded-2xl border border-amber-100 dark:border-amber-900/30">
                <label class="flex items-center gap-3 cursor-pointer">
                    <input type="checkbox" name="is_featured" <?= $d['is_featured']?'checked':'' ?> class="w-5 h-5 rounded text-amber-600">
                    <div>
                        <div class="font-bold text-amber-900 dark:text-amber-400">تمييز الطبيب (Featured)</div>
                        <p class="text-[10px] text-amber-700 dark:text-amber-500/70">سيظهر هذا الطبيب في قائمة الأطباء المميزين والصفحة الرئيسية لزيادة الوصول.</p>
                    </div>
                </label>
            </div>

            <div class="flex gap-4 pt-6 border-t dark:border-slate-800">
                <button type="submit" class="u-btn u-btn-primary px-12 py-3 shadow-xl shadow-blue-500/20">
                    <i class="fas fa-save mr-2"></i> حفظ التغييرات
                </button>
                <a href="<?= SITE_ROOT ?>/admin/doctors.php" class="u-btn u-btn-secondary px-8">إلغاء</a>
            </div>
        </form>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/_unified_footer.php'; ?>

<!-- Leaflet CSS & JS -->
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var latInput = document.getElementById('latInput');
    var lngInput = document.getElementById('lngInput');
    
    // Default location (e.g., Sana'a, Yemen) if not set
    var defaultLat = <?= $d['latitude'] ? $d['latitude'] : '15.3694' ?>;
    var defaultLng = <?= $d['longitude'] ? $d['longitude'] : '44.1910' ?>;
    var zoomLevel = <?= $d['latitude'] ? '15' : '12' ?>;
    
    var map = L.map('mapPicker').setView([defaultLat, defaultLng], zoomLevel);
    
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);
    
    var marker = L.marker([defaultLat, defaultLng], {draggable: true}).addTo(map);
    
    // Update inputs on drag end
    marker.on('dragend', function(e) {
        var pos = marker.getLatLng();
        latInput.value = pos.lat.toFixed(8);
        lngInput.value = pos.lng.toFixed(8);
    });
    
    // Update marker on click
    map.on('click', function(e) {
        marker.setLatLng(e.latlng);
        latInput.value = e.latlng.lat.toFixed(8);
        lngInput.value = e.latlng.lng.toFixed(8);
    });
});
</script>

