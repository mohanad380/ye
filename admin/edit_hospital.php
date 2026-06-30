<?php
/**
 * ============================================================
 * Admin Edit Hospital Page — تعديل بيانات منشأة (التصميم الموحد)
 * ============================================================
 */

$page_title = 'تعديل المنشأة';
$page_key   = 'admin.hospitals';

// Premium Visual Image Upload AJAX Handler (executed BEFORE HTML output to prevent invalid JSON errors)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && ($_POST['action'] === 'ajax_upload_logo' || $_POST['action'] === 'ajax_upload_cover')) {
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
    $h = DB::first('SELECT * FROM hospitals WHERE id=?', [$id]);
    if (!$h) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'المنشأة غير موجودة.']);
        exit;
    }
    $old_h = $h;

    header('Content-Type: application/json');

    if ($_POST['action'] === 'ajax_upload_logo' && isset($_FILES['logo']) && $_FILES['logo']['error'] === 0) {
        $logo = upload_file($_FILES['logo'], 'hospitals');
        DB::exec("UPDATE hospitals SET logo=? WHERE id=?", [$logo, $id]);
        
        $new_h = DB::first('SELECT * FROM hospitals WHERE id=?', [$id]);
        log_activity($me['id'], 'hospital_edit', 'hospitals', $id, "تحديث شعار المنشأة عبر الأجاكس الفوري", $old_h, $new_h);
        
        echo json_encode(['success' => true, 'url' => upload_url($logo)]);
        exit;
    }

    if ($_POST['action'] === 'ajax_upload_cover' && isset($_FILES['cover_image']) && $_FILES['cover_image']['error'] === 0) {
        $cover = upload_file($_FILES['cover_image'], 'hospitals');
        DB::exec("UPDATE hospitals SET cover_image=? WHERE id=?", [$cover, $id]);
        
        $new_h = DB::first('SELECT * FROM hospitals WHERE id=?', [$id]);
        log_activity($me['id'], 'hospital_edit', 'hospitals', $id, "تحديث صورة غلاف المنشأة عبر الأجاكس الفوري", $old_h, $new_h);
        
        echo json_encode(['success' => true, 'url' => upload_url($cover)]);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'فشل رفع شعار أو غلاف المنشأة.']);
    exit;
}

require_once __DIR__ . '/../includes/_unified_header.php';

// 🛡️ حماية الصفحة بنظام RBAC
$me = rbac_protect_page($page_key, 'edit');

$id = (int)($_GET['id'] ?? 0);
$h = DB::first('SELECT * FROM hospitals WHERE id=?', [$id]);
if (!$h) {
    flash_set('error', 'المنشأة غير موجودة');
    header('Location: ' . SITE_ROOT . '/admin/hospitals.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check()) {

    $logo = $h['logo'];
    if (isset($_FILES['logo']) && $_FILES['logo']['error'] === 0) {
        $logo = upload_file($_FILES['logo'], 'hospitals');
    }
    $cover = $h['cover_image'];
    if (isset($_FILES['cover_image']) && $_FILES['cover_image']['error'] === 0) {
        $cover = upload_file($_FILES['cover_image'], 'hospitals');
    }

    DB::exec("UPDATE hospitals SET name_ar=?,name_en=?,type=?,governorate_id=?,area=?,address=?,phone=?,emergency_phone=?,email=?,description=?,has_emergency=?,has_pharmacy=?,has_lab=?,beds_count=?,is_featured=?, logo=?, cover_image=?, latitude=?, longitude=? WHERE id=?",
        [$_POST['name_ar'], $_POST['name_en']?:null, $_POST['type'], (int)$_POST['governorate_id'],
         $_POST['area']?:null, $_POST['address']?:null,
         $_POST['phone']?:null, $_POST['emergency_phone']?:null, $_POST['email']?:null, $_POST['description']?:null,
         !empty($_POST['has_emergency'])?1:0, !empty($_POST['has_pharmacy'])?1:0, !empty($_POST['has_lab'])?1:0,
         (int)($_POST['beds_count']??0), !empty($_POST['is_featured'])?1:0, $logo, $cover, $_POST['latitude']?:null, $_POST['longitude']?:null, $id]);
         
    $new_h = DB::first('SELECT * FROM hospitals WHERE id=?', [$id]);
    log_activity($me['id'], 'hospital_edit', 'hospitals', $id, "تعديل بيانات المنشأة: " . $_POST['name_ar'], $h, $new_h);
    
    flash_set('success', 'تم تحديث بيانات المنشأة بنجاح');
    header('Location: ' . SITE_ROOT . '/admin/hospitals.php');
    exit;
}

$govs = DB::all('SELECT id,name_ar FROM governorates ORDER BY name_ar');
?>

<?php $current_user = $me; include __DIR__ . '/_unified_sidebar.php'; ?>

<main class="u-main">
    <?php flash_render(); ?>

    <div class="u-topbar u-fade-in">
        <div class="u-topbar-left">
            <div class="u-topbar-title">
                <span class="u-page-icon" style="background:linear-gradient(135deg,#0ea5e9,#0284c7)">
                    <i class="fas fa-hospital"></i>
                </span>
                تعديل: <?= e($h['name_ar']) ?>
            </div>
            <div class="u-topbar-subtitle">تحديث المعلومات العامة والخدمات المتاحة في المنشأة</div>
        </div>
        <div class="u-topbar-actions">
            <button class="u-theme-toggle" onclick="toggleTheme()"><i class="fas fa-moon" id="theme-icon"></i></button>
            <?php if ($h['owner_id']): ?>
                <a href="<?= SITE_ROOT ?>/admin/user_permissions.php?id=<?= (int)$h['owner_id'] ?>" class="u-btn u-btn-secondary u-btn-sm">
                    <i class="fas fa-shield-halved"></i> الصلاحيات والربط
                </a>
            <?php endif; ?>
            <a href="<?= SITE_ROOT ?>/admin/hospitals.php" class="u-btn u-btn-secondary u-btn-sm">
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
                    <?php if ($h['cover_image']): ?>
                        <img id="coverPreview" src="<?= upload_url($h['cover_image']) ?>" class="w-full h-full object-cover">
                    <?php else: ?>
                        <div class="w-full h-full bg-gradient-to-r from-blue-600/30 to-indigo-600/30 flex flex-col items-center justify-center text-slate-400" id="coverPreview">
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

                <!-- Logo / Avatar Area -->
                <div class="absolute bottom-4 right-8 flex items-end gap-5 z-20">
                    <div class="relative group/avatar">
                        <div class="w-24 h-24 rounded-2xl overflow-hidden border-4 border-white dark:border-slate-950 shadow-2xl bg-white flex items-center justify-center text-3xl text-slate-400" id="logoContainer">
                            <?php if ($h['logo']): ?>
                                <img id="logoPreview" src="<?= upload_url($h['logo']) ?>" class="w-full h-full object-cover">
                            <?php else: ?>
                                <div id="logoPreview" class="w-full h-full flex items-center justify-center"><i class="fas fa-building text-slate-400"></i></div>
                            <?php endif; ?>
                        </div>
                        <button type="button" onclick="document.getElementById('logo_image_input').click();" class="absolute inset-0 bg-black/50 text-white rounded-2xl flex items-center justify-center opacity-0 group-hover/avatar:opacity-100 cursor-pointer transition-all border-none">
                            <i class="fas fa-camera text-lg"></i>
                        </button>
                        <input type="file" id="logo_image_input" name="logo" class="hidden" accept="image/*">
                    </div>
                    <div class="pb-1 text-white">
                        <h3 class="font-black text-lg drop-shadow-md text-white">شعار المنشأة</h3>
                        <p class="text-[10px] opacity-80 drop-shadow-sm font-bold text-slate-200">تحديث الشعار الرسمي وصورة الواجهة الرئيسية</p>
                    </div>
                </div>
            </div>

            <!-- Basic Info -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 pt-4">
                <div>
                    <label class="u-label">اسم المنشأة (بالعربية) *</label>
                    <input name="name_ar" value="<?= e($h['name_ar']) ?>" required class="u-input">
                </div>
                <div>
                    <label class="u-label">الاسم بالإنجليزية</label>
                    <input name="name_en" value="<?= e($h['name_en']??'') ?>" class="u-input">
                </div>
                <div>
                    <label class="u-label">النوع *</label>
                    <select name="type" required class="u-input">
                        <?php foreach($GLOBALS['HOSPITAL_TYPES'] as $val => $lbl): ?>
                            <option value="<?= $val ?>" <?= $h['type']===$val?'selected':'' ?>><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="u-label">المحافظة *</label>
                    <select name="governorate_id" required class="u-input">
                        <?php foreach ($govs as $g): ?>
                            <option value="<?= (int)$g['id'] ?>" <?= $h['governorate_id']==$g['id']?'selected':'' ?>><?= e($g['name_ar']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="u-label">المنطقة / الحي</label>
                    <input name="area" value="<?= e($h['area']??'') ?>" class="u-input">
                </div>
                <div>
                    <label class="u-label">عدد الأسرّة</label>
                    <input type="number" name="beds_count" value="<?= (int)$h['beds_count'] ?>" class="u-input">
                </div>
                <div class="md:col-span-2">
                    <label class="u-label">العنوان التفصيلي</label>
                    <input name="address" value="<?= e($h['address']??'') ?>" class="u-input">
                </div>
                <div>
                    <label class="u-label">الهاتف الرئيسي</label>
                    <input name="phone" value="<?= e($h['phone']??'') ?>" class="u-input">
                </div>
                <div>
                    <label class="u-label">هاتف الطوارئ</label>
                    <input name="emergency_phone" value="<?= e($h['emergency_phone']??'') ?>" class="u-input">
                </div>
                <div>
                    <label class="u-label">البريد الإلكتروني</label>
                    <input type="email" name="email" value="<?= e($h['email']??'') ?>" class="u-input">
                </div>
                <div class="md:col-span-2">
                    <label class="u-label">وصف تعريفي</label>
                    <textarea name="description" rows="4" class="u-input"><?= e($h['description']??'') ?></textarea>
                </div>
            </div>

            <!-- Location Picker -->
            <div class="pt-4 border-t dark:border-slate-800">
                <h3 class="text-lg font-bold mb-4 flex items-center gap-2"><i class="fas fa-map-marker-alt text-red-500"></i> تحديد الموقع على الخريطة</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="u-label">خط العرض (Latitude)</label>
                        <input type="text" id="latInput" name="latitude" value="<?= e($h['latitude']??'') ?>" class="u-input" readonly>
                    </div>
                    <div>
                        <label class="u-label">خط الطول (Longitude)</label>
                        <input type="text" id="lngInput" name="longitude" value="<?= e($h['longitude']??'') ?>" class="u-input" readonly>
                    </div>
                </div>
                <div id="mapPicker" style="height: 350px;" class="w-full rounded-2xl border-2 border-slate-200 dark:border-slate-700 z-10 overflow-hidden"></div>
                <p class="text-xs text-slate-500 mt-2"><i class="fas fa-info-circle"></i> انقر على الخريطة أو اسحب الدبوس لتحديد الموقع الدقيق للمنشأة.</p>
            </div>

            <!-- Features -->
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4 p-6 bg-slate-50 dark:bg-slate-900/40 rounded-3xl border border-slate-100 dark:border-slate-800">
                <label class="flex items-center gap-3 cursor-pointer group">
                    <input type="checkbox" name="has_emergency" <?= $h['has_emergency']?'checked':'' ?> class="w-5 h-5 rounded text-red-600">
                    <span class="text-sm font-bold group-hover:text-red-600 transition">طوارئ 24 ساعة</span>
                </label>
                <label class="flex items-center gap-3 cursor-pointer group">
                    <input type="checkbox" name="has_pharmacy" <?= $h['has_pharmacy']?'checked':'' ?> class="w-5 h-5 rounded text-green-600">
                    <span class="text-sm font-bold group-hover:text-green-600 transition">صيدلية داخلية</span>
                </label>
                <label class="flex items-center gap-3 cursor-pointer group">
                    <input type="checkbox" name="has_lab" <?= $h['has_lab']?'checked':'' ?> class="w-5 h-5 rounded text-blue-600">
                    <span class="text-sm font-bold group-hover:text-blue-600 transition">مختبر تحاليل</span>
                </label>
                <label class="flex items-center gap-3 cursor-pointer group">
                    <input type="checkbox" name="is_featured" <?= $h['is_featured']?'checked':'' ?> class="w-5 h-5 rounded text-amber-600">
                    <span class="text-sm font-bold group-hover:text-amber-600 transition">منشأة مميزة (VIP)</span>
                </label>
            </div>

            <div class="flex gap-4 pt-6 border-t dark:border-slate-800">
                <button type="submit" class="u-btn u-btn-primary px-12 py-3 shadow-xl shadow-medical-500/20">
                    <i class="fas fa-save mr-2"></i> حفظ جميع التغييرات
                </button>
                <a href="<?= SITE_ROOT ?>/admin/hospitals.php" class="u-btn u-btn-secondary px-8">إلغاء</a>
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
    var defaultLat = <?= $h['latitude'] ? $h['latitude'] : '15.3694' ?>;
    var defaultLng = <?= $h['longitude'] ? $h['longitude'] : '44.1910' ?>;
    var zoomLevel = <?= $h['latitude'] ? '15' : '12' ?>;
    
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

