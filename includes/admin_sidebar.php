<?php
$current_page = basename($_SERVER['PHP_SELF']);
?>
<aside class="w-64 bg-white text-gray-700 min-h-screen hidden lg:block border-l border-gray-100 shadow-sm flex-shrink-0">
  <div class="p-6 border-b border-gray-50 bg-gray-50/50">
    <div class="flex items-center gap-3">
      <div class="w-12 h-12 rounded-2xl overflow-hidden border-2 border-white shadow-md bg-white flex items-center justify-center shrink-0">
        <?php if ($current_user['avatar']): ?>
          <img src="<?= e($current_user['avatar']) ?>" class="w-full h-full object-cover">
        <?php else: ?>
          <div class="bg-medical-600 text-white w-full h-full flex items-center justify-center font-bold">
            <?= mb_substr($current_user['fullname'], 0, 1, 'UTF-8') ?>
          </div>
        <?php endif; ?>
      </div>
      <div class="min-w-0">
        <div class="font-bold text-sm leading-tight text-gray-800 truncate"><?= e($current_user['fullname']) ?></div>
        <div class="text-[10px] text-medical-600 font-bold uppercase tracking-widest"><?= e(role_label($current_user['role'])) ?></div>
      </div>
    </div>
  </div>
  
  <nav class="p-4 space-y-1">
    <a href="<?= SITE_ROOT ?>/admin/index.php" class="flex items-center gap-3 px-4 py-3 rounded-xl transition <?= $current_page==='index.php' ? 'bg-medical-50 text-medical-600 font-bold' : 'hover:bg-gray-50' ?>">
      <i class="fas fa-chart-pie w-5"></i> الرئيسية
    </a>
    <div class="pt-4 pb-2 px-4 text-[10px] text-gray-400 uppercase font-bold">إدارة البيانات</div>
    <a href="<?= SITE_ROOT ?>/admin/hospitals.php" class="flex items-center gap-3 px-4 py-3 rounded-xl transition <?= $current_page==='hospitals.php' ? 'bg-medical-50 text-medical-600 font-bold' : 'hover:bg-gray-50' ?>">
      <i class="fas fa-hospital w-5"></i> المستشفيات
    </a>
    <a href="<?= SITE_ROOT ?>/admin/doctors.php" class="flex items-center gap-3 px-4 py-3 rounded-xl transition <?= $current_page==='doctors.php' ? 'bg-medical-50 text-medical-600 font-bold' : 'hover:bg-gray-50' ?>">
      <i class="fas fa-user-md w-5"></i> الأطباء
    </a>
    <a href="<?= SITE_ROOT ?>/admin/users.php" class="flex items-center gap-3 px-4 py-3 rounded-xl transition <?= $current_page==='users.php' ? 'bg-medical-50 text-medical-600 font-bold' : 'hover:bg-gray-50' ?>">
      <i class="fas fa-users w-5"></i> المستخدمون
    </a>
    <a href="<?= SITE_ROOT ?>/admin/articles.php" class="flex items-center gap-3 px-4 py-3 rounded-xl transition <?= $current_page==='articles.php' ? 'bg-medical-50 text-medical-600 font-bold' : 'hover:bg-gray-50' ?>">
      <i class="fas fa-newspaper w-5"></i> المقالات
    </a>
    
    <div class="pt-4 pb-2 px-4 text-[10px] text-gray-400 uppercase font-bold">العمليات</div>
    <a href="<?= SITE_ROOT ?>/admin/appointments.php" class="flex items-center gap-3 px-4 py-3 rounded-xl transition <?= $current_page==='appointments.php' ? 'bg-medical-50 text-medical-600 font-bold' : 'hover:bg-gray-50' ?>">
      <i class="fas fa-calendar-check w-5"></i> المواعيد
    </a>
    <a href="<?= SITE_ROOT ?>/admin/reviews.php" class="flex items-center gap-3 px-4 py-3 rounded-xl transition <?= $current_page==='reviews.php' ? 'bg-medical-50 text-medical-600 font-bold' : 'hover:bg-gray-50' ?>">
      <i class="fas fa-star w-5"></i> التقييمات
    </a>
    <a href="<?= SITE_ROOT ?>/admin/reports.php" class="flex items-center gap-3 px-4 py-3 rounded-xl transition <?= $current_page==='reports.php' ? 'bg-medical-50 text-medical-600 font-bold' : 'hover:bg-gray-50' ?>">
      <i class="fas fa-chart-line w-5"></i> التقارير
    </a>
    <a href="<?= SITE_ROOT ?>/admin/activity_log.php" class="flex items-center gap-3 px-4 py-3 rounded-xl transition <?= $current_page==='activity_log.php' ? 'bg-medical-50 text-medical-600 font-bold' : 'hover:bg-gray-50' ?>">
      <i class="fas fa-history w-5"></i> سجل النشاطات
    </a>
    <a href="<?= SITE_ROOT ?>/admin/profile.php" class="flex items-center gap-3 px-4 py-3 rounded-xl transition <?= $current_page==='profile.php' ? 'bg-medical-50 text-medical-600 font-bold' : 'hover:bg-gray-50' ?>">
      <i class="fas fa-user-circle w-5"></i> الملف الشخصي
    </a>
    
    <div class="pt-6">
      <a href="<?= SITE_ROOT ?>/" class="flex items-center gap-3 px-4 py-3 rounded-xl hover:bg-gray-50 text-gray-500">
        <i class="fas fa-external-link-alt w-5"></i> عرض الموقع
      </a>
      <a href="<?= SITE_ROOT ?>/logout.php" class="flex items-center gap-3 px-4 py-3 rounded-xl hover:bg-red-50 text-red-500">
        <i class="fas fa-power-off w-5"></i> خروج
      </a>
    </div>
  </nav>
</aside>
