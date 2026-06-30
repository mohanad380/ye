<?php if (strpos($_SERVER['REQUEST_URI'], '/admin/') !== false): ?>
  </div>
</div>
<?php endif; ?>

<footer class="bg-gray-900 text-gray-300 mt-16">
  <div class="container mx-auto px-4 py-12">
    <div class="grid grid-cols-1 md:grid-cols-4 gap-8">
      <div>
        <div class="flex items-center gap-3 mb-4">
          <div class="w-10 h-10 bg-gradient-to-br from-medical-500 to-medical-700 rounded-xl flex items-center justify-center text-white shadow-lg">
            <i class="fas fa-heart-pulse"></i>
          </div>
          <div class="font-bold text-white">الدليل الطبي اليمني</div>
        </div>
        <p class="text-sm leading-relaxed">
          أكبر دليل طبي إلكتروني شامل لجميع المنشآت الطبية والأطباء والصيدليات في الجمهورية اليمنية.
        </p>
      </div>

      <div>
        <h4 class="text-white font-bold mb-4">روابط سريعة</h4>
        <ul class="space-y-2 text-sm">
          <li><a href="<?= SITE_ROOT ?>/hospitals.php" class="hover:text-medical-400">المستشفيات</a></li>
          <li><a href="<?= SITE_ROOT ?>/doctors.php" class="hover:text-medical-400">الأطباء</a></li>
          <li><a href="<?= SITE_ROOT ?>/specialties.php" class="hover:text-medical-400">التخصصات</a></li>
          <li><a href="<?= SITE_ROOT ?>/pharmacies.php" class="hover:text-medical-400">الصيدليات</a></li>
          <li><a href="<?= SITE_ROOT ?>/pharmacy_orders.php" class="hover:text-medical-400">طلبات الدواء</a></li>
          <li><a href="<?= SITE_ROOT ?>/articles.php" class="hover:text-medical-400">المقالات</a></li>
          <li><a href="<?= SITE_ROOT ?>/consultations.php" class="hover:text-medical-400">الاستشارات الطبية</a></li>
        </ul>
      </div>

      <div>
        <h4 class="text-white font-bold mb-4">أرقام الطوارئ</h4>
        <ul class="space-y-2 text-sm">
          <li class="flex items-center gap-2"><i class="fas fa-ambulance text-red-400"></i> الإسعاف: <a href="tel:199" class="hover:text-yellow-300">199</a></li>
          <li class="flex items-center gap-2"><i class="fas fa-shield text-red-400"></i> الطوارئ: <a href="tel:191" class="hover:text-yellow-300">191</a></li>
          <li class="flex items-center gap-2"><i class="fas fa-house-fire text-red-400"></i> الدفاع المدني: <a href="tel:118" class="hover:text-yellow-300">118</a></li>
          <li class="flex items-center gap-2"><i class="fas fa-user-shield text-red-400"></i> الشرطة: <a href="tel:194" class="hover:text-yellow-300">194</a></li>
        </ul>
      </div>

      <div>
        <h4 class="text-white font-bold mb-4">تواصل معنا</h4>
        <ul class="space-y-2 text-sm">
          <li class="flex items-start gap-2"><i class="fas fa-location-dot text-medical-400 mt-1"></i> صنعاء - الجمهورية اليمنية</li>
          <li class="flex items-center gap-2"><i class="fas fa-phone text-medical-400"></i> +967 1 000 000</li>
          <li class="flex items-center gap-2"><i class="fas fa-envelope text-medical-400"></i> info@yemen-medical.com</li>
        </ul>
        <div class="flex gap-3 mt-4">
          <a href="#" class="w-9 h-9 bg-gray-800 hover:bg-medical-600 rounded-full flex items-center justify-center transition"><i class="fab fa-facebook-f"></i></a>
          <a href="#" class="w-9 h-9 bg-gray-800 hover:bg-medical-600 rounded-full flex items-center justify-center transition"><i class="fab fa-twitter"></i></a>
          <a href="#" class="w-9 h-9 bg-gray-800 hover:bg-medical-600 rounded-full flex items-center justify-center transition"><i class="fab fa-instagram"></i></a>
          <a href="#" class="w-9 h-9 bg-gray-800 hover:bg-medical-600 rounded-full flex items-center justify-center transition"><i class="fab fa-whatsapp"></i></a>
        </div>
      </div>
    </div>

    <div class="border-t border-gray-800 mt-10 pt-6 text-center text-sm">
      <div class="flex flex-wrap justify-center gap-4 mb-3">
        <a href="<?= SITE_ROOT ?>/about.php" class="hover:text-medical-400">عن الموقع</a>
        <a href="<?= SITE_ROOT ?>/privacy.php" class="hover:text-medical-400">الخصوصية</a>
        <a href="<?= SITE_ROOT ?>/terms.php" class="hover:text-medical-400">الشروط</a>
        <a href="<?= SITE_ROOT ?>/contact.php" class="hover:text-medical-400">اتصل بنا</a>
      </div>
      <p>© 2026 الدليل الطبي الشامل في اليمن - جميع الحقوق محفوظة</p>
    </div>
  </div>
</footer>

<div id="toast-container" class="fixed top-5 left-5 z-[100] space-y-2"></div>

<!-- مودال التصدير والمشاركة -->
<div id="exportModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[200] hidden items-center justify-center p-4">
    <div class="bg-white rounded-[2.5rem] shadow-2xl w-full max-w-lg overflow-hidden transform transition-all scale-95 opacity-0" id="exportModalContent">
        <div class="bg-gradient-to-l from-medical-600 to-medical-800 p-8 text-white relative">
            <h3 class="text-2xl font-black mb-1">تصدير ومشاركة البيانات</h3>
            <p class="text-white/70 text-sm">اختر الصيغة المطلوبة لتحميل الملف أو مشاركته مباشرة</p>
            <button onclick="closeExportModal(true)" class="absolute top-6 left-6 text-white/50 hover:text-white transition"><i class="fas fa-times text-xl"></i></button>
        </div>

        <!-- قسم التحميل -->
        <div class="p-6 pb-2">
            <div class="text-xs font-black text-gray-400 uppercase tracking-widest mb-4 flex items-center gap-2"><i class="fas fa-download"></i> تحميل مباشر</div>
            <div class="grid grid-cols-3 gap-3">
                <button onclick="executeExport('excel')" class="flex flex-col items-center gap-2 p-5 rounded-2xl border border-gray-100 hover:bg-emerald-50 hover:border-emerald-200 transition group">
                    <div class="w-12 h-12 bg-emerald-100 text-emerald-600 rounded-xl flex items-center justify-center text-xl group-hover:scale-110 transition"><i class="fas fa-file-excel"></i></div>
                    <span class="font-bold text-xs text-gray-600">Excel</span>
                </button>
                <button onclick="executeExport('pdf')" class="flex flex-col items-center gap-2 p-5 rounded-2xl border border-gray-100 hover:bg-red-50 hover:border-red-200 transition group">
                    <div class="w-12 h-12 bg-red-100 text-red-600 rounded-xl flex items-center justify-center text-xl group-hover:scale-110 transition"><i class="fas fa-file-pdf"></i></div>
                    <span class="font-bold text-xs text-gray-600">PDF</span>
                </button>
                <button onclick="executeExport('image')" class="flex flex-col items-center gap-2 p-5 rounded-2xl border border-gray-100 hover:bg-blue-50 hover:border-blue-200 transition group">
                    <div class="w-12 h-12 bg-blue-100 text-blue-600 rounded-xl flex items-center justify-center text-xl group-hover:scale-110 transition"><i class="fas fa-image"></i></div>
                    <span class="font-bold text-xs text-gray-600">صورة PNG</span>
                </button>
            </div>
        </div>

        <!-- قسم المشاركة -->
        <div class="p-6 pt-4">
            <div class="text-xs font-black text-gray-400 uppercase tracking-widest mb-4 flex items-center gap-2"><i class="fas fa-share-nodes"></i> مشاركة كملف</div>
            <div class="grid grid-cols-3 gap-3">
                <button onclick="executeShare('excel')" class="flex flex-col items-center gap-2 p-4 rounded-2xl border border-purple-100 bg-purple-50/30 hover:bg-purple-50 hover:border-purple-200 transition group">
                    <div class="w-10 h-10 bg-purple-100 text-purple-600 rounded-lg flex items-center justify-center group-hover:scale-110 transition"><i class="fas fa-file-excel"></i></div>
                    <span class="font-bold text-[10px] text-purple-600">مشاركة Excel</span>
                </button>
                <button onclick="executeShare('pdf')" class="flex flex-col items-center gap-2 p-4 rounded-2xl border border-purple-100 bg-purple-50/30 hover:bg-purple-50 hover:border-purple-200 transition group">
                    <div class="w-10 h-10 bg-purple-100 text-purple-600 rounded-lg flex items-center justify-center group-hover:scale-110 transition"><i class="fas fa-file-pdf"></i></div>
                    <span class="font-bold text-[10px] text-purple-600">مشاركة PDF</span>
                </button>
                <button onclick="executeShare('image')" class="flex flex-col items-center gap-2 p-4 rounded-2xl border border-purple-100 bg-purple-50/30 hover:bg-purple-50 hover:border-purple-200 transition group">
                    <div class="w-10 h-10 bg-purple-100 text-purple-600 rounded-lg flex items-center justify-center group-hover:scale-110 transition"><i class="fas fa-image"></i></div>
                    <span class="font-bold text-[10px] text-purple-600">مشاركة صورة</span>
                </button>
            </div>
        </div>

        <div class="px-6 pb-6 text-center">
            <p class="text-[10px] text-gray-400">اسم الملف: <span id="exportFilenameDisplay" class="font-bold text-gray-500"></span></p>
        </div>
    </div>
</div>

<!-- Global page modals moved here to ensure they are direct children of <body> -->
<?php
// Ensure pharmacy modal data is available when footer is included on other pages
if (!isset($pharmacies) && class_exists('DB')) {
  try {
    $pharmacies = DB::all("SELECT id, name_ar FROM hospitals WHERE type='pharmacy' AND status='active' ORDER BY name_ar LIMIT 200");
    $inventory = DB::all("SELECT i.*, h.name_ar pharmacy_name FROM pharmacy_inventory i JOIN hospitals h ON h.id=i.pharmacy_id WHERE i.is_active=1 AND i.quantity>0 ORDER BY i.medicine_name LIMIT 250");
    $selected_pharmacy = (int)($_GET['pharmacy_id'] ?? 0);
  } catch (Exception $e) {
    $pharmacies = [];
      $inventory = [];
      $selected_pharmacy = 0;
    }
  }
  ?>

  <?php if (basename($_SERVER['PHP_SELF']) === 'consultations.php' || isset($doctors)): ?>
<!-- New Consultation Modal -->
<div id="new-consultation-modal" onclick="if(event.target===this) closePageModal('new-consultation-modal')" style="z-index:99999" class="fixed inset-0 hidden items-center justify-center bg-black/50 backdrop-blur-sm p-4">
  <div class="bg-white w-full max-w-4xl rounded-3xl shadow-2xl overflow-hidden transform transition-all scale-95 opacity-0 duration-300" id="newConsultationModalContent" role="dialog" aria-modal="true">
    <div class="p-6 text-white flex justify-between items-center bg-gradient-to-l from-blue-600 to-indigo-600">
      <div>
        <h3 class="text-2xl font-black">طلب استشارة جديدة</h3>
        <p class="text-xs text-white/80 mt-1">املأ المعلومات وارفع الملفات داخل نافذة واحدة سهلة التمرير.</p>
      </div>
      <button onclick="closePageModal('new-consultation-modal')" class="w-10 h-10 rounded-full bg-white/20 hover:bg-white/30 flex items-center justify-center transition"><i class="fas fa-times"></i></button>
    </div>

    <div class="p-6 space-y-4 overflow-y-auto max-h-[75vh]">
      <div class="grid grid-cols-1 xl:grid-cols-3 gap-0">
        <div class="space-y-4 p-6 bg-gradient-to-l from-blue-600 to-indigo-600 text-white flex flex-col justify-center rounded-r-none rounded-l-3xl shadow-none">
          <div class="flex items-center gap-3 text-white">
            <span class="w-12 h-12 rounded-2xl bg-white/20 flex items-center justify-center text-2xl shadow-inner backdrop-blur-sm"><i class="fas fa-stethoscope"></i></span>
            <div>
              <h4 class="font-black text-white text-lg">تفاصيل الطلب</h4>
              <p class="text-xs text-blue-100 mt-0.5">حدد نوع الاستشارة وأضف المرفقات اللازمة، ثم أرسل الطلب.</p>
            </div>
          </div>
          <div class="space-y-3 text-xs text-white font-bold mt-4">
            <div class="flex items-start gap-2.5 bg-white/10 p-2.5 rounded-xl border border-white/10 backdrop-blur-sm"><span class="mt-0.5 text-blue-200"><i class="fas fa-check-circle"></i></span> <span><strong>المرفقات:</strong> رفع ملف أو وصفة لتحسين التشخيص.</span></div>
            <div class="flex items-start gap-2.5 bg-white/10 p-2.5 rounded-xl border border-white/10 backdrop-blur-sm"><span class="mt-0.5 text-blue-200"><i class="fas fa-user-md"></i></span> <span><strong>الطبيب:</strong> اختر الطبيب أو التخصص إن رغبت.</span></div>
            <div class="flex items-start gap-2.5 bg-white/10 p-2.5 rounded-xl border border-white/10 backdrop-blur-sm"><span class="mt-0.5 text-blue-200"><i class="fas fa-bolt"></i></span> <span><strong>الوصف:</strong> اكتب وصفًا كاملاً للحالة لتسريع الرد.</span></div>
          </div>
        </div>

        <div class="xl:col-span-2 bg-white rounded-l-none rounded-r-3xl p-6">
          <form method="POST" enctype="multipart/form-data" class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="op" value="create">

            <div class="space-y-2">
              <label class="u-label">اسم المريض</label>
              <input name="patient_name" value="<?= e($user['fullname']) ?>" required class="w-full rounded-2xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-4 py-3 outline-none focus:border-blue-500 focus:bg-white transition text-sm" />
            </div>

            <div class="space-y-2">
              <label class="u-label">رقم التواصل</label>
              <input name="patient_phone" value="<?= e($user['phone'] ?? '') ?>" class="w-full rounded-2xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-4 py-3 outline-none focus:border-blue-500 focus:bg-white transition text-sm" dir="ltr" />
            </div>

            <div class="space-y-2">
              <label class="u-label">نوع الاستشارة</label>
              <select name="consultation_type" class="w-full rounded-2xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-4 py-3 outline-none focus:border-blue-500 focus:bg-white transition text-sm">
                <option value="general" <?= $preset_type==='general'?'selected':'' ?>>استشارة عامة</option>
                <option value="prescription" <?= $preset_type==='prescription'?'selected':'' ?>>رفع وصفة طبية</option>
                <option value="medicine_order" <?= $preset_type==='medicine_order'?'selected':'' ?>>طلب دواء من صيدلية</option>
                <option value="follow_up" <?= $preset_type==='follow_up'?'selected':'' ?>>متابعة حالة</option>
              </select>
            </div>

            <div class="space-y-2">
              <label class="u-label">الأولوية</label>
              <select name="priority" class="w-full rounded-2xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-4 py-3 outline-none focus:border-blue-500 focus:bg-white transition text-sm">
                <option value="normal">عادية</option>
                <option value="high">مهمة</option>
                <option value="urgent">عاجلة</option>
              </select>
            </div>

            <div class="space-y-2">
              <label class="u-label">التخصص</label>
              <select name="specialty_id" class="w-full rounded-2xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-4 py-3 outline-none focus:border-blue-500 focus:bg-white transition text-sm">
                <option value="">اختياري</option>
                <?php foreach ($specialties as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name_ar']) ?></option><?php endforeach; ?>
              </select>
            </div>

            <div class="space-y-2">
              <label class="u-label">الطبيب (مطلوب)</label>
              <select name="doctor_id" required class="w-full rounded-2xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-4 py-3 outline-none focus:border-blue-500 focus:bg-white transition text-sm">
                <option value="">اختر الطبيب</option>
                <?php foreach ($doctors as $d): ?><option value="<?= (int)$d['id'] ?>" <?= $doctor_id===(int)$d['id']?'selected':'' ?>><?= e($d['fullname_ar']) ?></option><?php endforeach; ?>
              </select>
            </div>

            <div class="lg:col-span-2 space-y-2">
              <label class="u-label">المنشأة / الصيدلية</label>
              <select name="hospital_id" class="w-full rounded-2xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-4 py-3 outline-none focus:border-blue-500 focus:bg-white transition text-sm">
                <option value="">اختياري</option>
                <?php foreach ($hospitals as $h): ?><option value="<?= (int)$h['id'] ?>" <?= $hospital_id===(int)$h['id']?'selected':'' ?>><?= e($h['name_ar']) ?></option><?php endforeach; ?>
              </select>
            </div>

            <div class="lg:col-span-2 space-y-2">
              <label class="u-label">مرفق</label>
              <input type="file" name="attachment" class="w-full rounded-2xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-4 py-3 text-xs" accept="image/*,.pdf,audio/mpeg,audio/wav,video/mp4" />
              <p class="text-[10px] text-slate-500">ادعم الاستشارة بصورة أو وصفة أو ملف مهم لتحسين التشخيص.</p>
            </div>

            <div class="lg:col-span-2 space-y-2">
              <label class="u-label">موضوع الاستشارة</label>
              <input name="subject" required class="w-full rounded-2xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-4 py-3 outline-none focus:border-blue-500 focus:bg-white transition text-sm" placeholder="مثال: ألم مستمر أو مراجعة وصفة" />
            </div>

            <div class="lg:col-span-2 space-y-2">
              <label class="u-label">وصف الحالة</label>
              <textarea name="message" rows="4" required class="w-full rounded-2xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-4 py-3 outline-none focus:border-blue-500 focus:bg-white transition text-sm" placeholder="اكتب الأعراض، المدة، الأدوية الحالية، وأي ملاحظات مهمة."></textarea>
            </div>

            <div class="lg:col-span-2 flex gap-3 pt-4 border-t border-slate-200 dark:border-slate-700">
              <button type="submit" class="flex-1 bg-gradient-to-l from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white py-3 rounded-2xl font-bold transition shadow-md"><i class="fas fa-paper-plane ml-2"></i> إرسال الطلب</button>
              <button type="button" onclick="closePageModal('new-consultation-modal')" class="px-6 bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 hover:bg-slate-200 dark:hover:bg-slate-700 rounded-2xl font-bold transition">إلغاء</button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if (basename($_SERVER['PHP_SELF']) === 'pharmacy_orders.php' || isset($pharmacies)): ?>
<!-- New Pharmacy Order Modal -->
<div id="new-pharmacy-order-modal" onclick="if(event.target===this) closePageModal('new-pharmacy-order-modal')" style="z-index:99999" class="fixed inset-0 hidden items-center justify-center bg-black/50 backdrop-blur-sm p-4">
  <div class="w-full max-w-4xl rounded-3xl shadow-2xl overflow-hidden transform transition-all scale-95 opacity-0 duration-300" id="newPharmacyOrderModalContent" role="dialog" aria-modal="true">
    <div class="p-6 text-white flex justify-between items-center bg-gradient-to-l from-emerald-600 to-teal-600">
      <div>
        <h3 class="text-2xl font-black">طلب دواء جديد</h3>
        <p class="text-xs text-white/80 mt-1">املأ الطلب والوصفة داخل نافذة سهلة التمرير دون فقدان أي حقل.</p>
      </div>
      <button onclick="closePageModal('new-pharmacy-order-modal')" class="w-10 h-10 rounded-full bg-white/20 hover:bg-white/30 flex items-center justify-center transition"><i class="fas fa-times"></i></button>
    </div>

    <div class="p-6 space-y-4 overflow-y-auto max-h-[75vh]">
      <div class="grid grid-cols-1 xl:grid-cols-3 gap-0">
        <div class="space-y-4 p-6 bg-gradient-to-l from-emerald-600 to-teal-600 text-white flex flex-col justify-center rounded-r-none rounded-l-3xl shadow-none">
          <div class="flex items-center gap-3 text-white">
            <span class="w-12 h-12 rounded-2xl bg-white/20 flex items-center justify-center text-2xl shadow-inner backdrop-blur-sm"><i class="fas fa-prescription-bottle-medical"></i></span>
            <div>
              <h4 class="font-black text-white text-lg">خطوات الطلب</h4>
              <p class="text-xs text-emerald-100 mt-0.5">اختر صيدلية، أضف الوصفة، وأدخل بياناتك.</p>
            </div>
          </div>
          <div class="space-y-3 text-xs text-white font-bold mt-4">
            <div class="flex items-start gap-2.5 bg-white/10 p-2.5 rounded-xl border border-white/10 backdrop-blur-sm"><span class="mt-0.5 text-emerald-200"><i class="fas fa-store"></i></span> <span><strong>صيدلية:</strong> اختر الصيدلية لضمان توصيل سريع.</span></div>
            <div class="flex items-start gap-2.5 bg-white/10 p-2.5 rounded-xl border border-white/10 backdrop-blur-sm"><span class="mt-0.5 text-emerald-200"><i class="fas fa-file-pdf"></i></span> <span><strong>رفع الوصفة:</strong> يدعم PDF وصور.</span></div>
            <div class="flex items-start gap-2.5 bg-white/10 p-2.5 rounded-xl border border-white/10 backdrop-blur-sm"><span class="mt-0.5 text-emerald-200"><i class="fas fa-map-marker-alt"></i></span> <span><strong>تفاصيل التوصيل:</strong> حدد العنوان بدقة.</span></div>
          </div>
        </div>

        <div class="xl:col-span-2 bg-white rounded-l-none rounded-r-3xl p-6">
          <form method="POST" enctype="multipart/form-data" class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

          <div class="space-y-2">
            <label class="u-label">الصيدلية</label>
            <select name="pharmacy_id" required class="w-full rounded-2xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-4 py-3 outline-none focus:border-blue-500 focus:bg-white transition text-sm">
              <option value="">اختر الصيدلية</option>
              <?php foreach ($pharmacies as $p): ?><option value="<?= (int)$p['id'] ?>" <?= $selected_pharmacy===(int)$p['id']?'selected':'' ?>><?= e($p['name_ar']) ?></option><?php endforeach; ?>
            </select>
          </div>

          <div class="space-y-2">
            <label class="u-label">دواء من المخزون</label>
            <select name="inventory_id" class="w-full rounded-2xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-4 py-3 outline-none focus:border-blue-500 focus:bg-white transition text-sm">
              <option value="">اختياري</option>
              <?php foreach ($inventory as $i): ?><option value="<?= (int)$i['id'] ?>"><?= e($i['medicine_name']) ?> - <?= e($i['pharmacy_name']) ?> (<?= number_format((float)$i['unit_price']) ?> ريال)</option><?php endforeach; ?>
            </select>
          </div>

          <div class="space-y-2">
            <label class="u-label">اسم المريض</label>
            <input name="patient_name" value="<?= e($user['fullname']) ?>" required class="w-full rounded-2xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-4 py-3 outline-none focus:border-blue-500 focus:bg-white transition text-sm" />
          </div>

          <div class="space-y-2">
            <label class="u-label">رقم التواصل</label>
            <input name="patient_phone" value="<?= e($user['phone'] ?? '') ?>" required class="w-full rounded-2xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-4 py-3 outline-none focus:border-blue-500 focus:bg-white transition text-sm" dir="ltr" />
          </div>

          <div class="lg:col-span-2 space-y-2">
            <label class="u-label">عنوان التوصيل <span class="text-red-500">*</span></label>
            <input name="delivery_address" required class="w-full rounded-2xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-4 py-3 outline-none focus:border-blue-500 focus:bg-white transition text-sm" placeholder="مثال: صنعاء - شارع الزبيري - بجوار مسجد الكبير" />
          </div>

          <div class="space-y-2">
            <label class="u-label">الكمية</label>
            <input type="number" name="quantity" value="1" min="1" max="50" class="w-full rounded-2xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-4 py-3 outline-none focus:border-blue-500 focus:bg-white transition text-sm" />
          </div>

          <div class="lg:col-span-2 space-y-2">
            <label class="u-label">مرفق الوصفة</label>
            <input type="file" name="prescription" class="w-full rounded-2xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-4 py-3 text-xs" accept="image/*,.pdf,.doc,.docx" />
            <p class="text-[10px] text-slate-500">يمكن رفع صورة أو PDF للوصفة الطبية.</p>
          </div>

          <div class="lg:col-span-2 space-y-2">
            <label class="u-label">أسماء الأدوية (يدوياً)</label>
            <textarea name="medicine_text" rows="3" class="w-full rounded-2xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-4 py-3 outline-none focus:border-blue-500 focus:bg-white transition text-sm" placeholder="اكتب اسم كل دواء في سطر منفصل (اختياري إذا رفعت الوصفة)"></textarea>
          </div>

          <div class="lg:col-span-2 space-y-2">
            <label class="u-label">ملاحظات إضافية</label>
            <textarea name="notes" rows="2" class="w-full rounded-2xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-4 py-3 outline-none focus:border-blue-500 focus:bg-white transition text-sm" placeholder="أي تعليمات للصيدلي (اختياري)"></textarea>
          </div>

          <div class="lg:col-span-2 flex gap-3 pt-4 border-t border-slate-200 dark:border-slate-700">
            <button type="submit" class="flex-1 bg-gradient-to-l from-emerald-600 to-emerald-700 hover:from-emerald-700 hover:to-emerald-800 text-white py-3 rounded-2xl font-bold transition shadow-md"><i class="fas fa-paper-plane ml-2"></i> إرسال الطلب</button>
            <button type="button" onclick="closePageModal('new-pharmacy-order-modal')" class="px-6 bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 hover:bg-slate-200 dark:hover:bg-slate-700 rounded-2xl font-bold transition">إلغاء</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
</div>
<?php endif; ?>

<!-- Central modal open/close helpers -->
<script>
// canonical path for pharmacy orders (used when opening modal via links)
window.__pharmacyOrdersPath = '<?= SITE_ROOT ?>/pharmacy_orders.php';
window.__pharmacyListPath = '<?= SITE_ROOT ?>/pharmacies.php';
function openPageModal(id) {
  const modal = document.getElementById(id);
  if (!modal) return;
  modal.classList.remove('hidden');
  modal.classList.add('flex');
  document.body.classList.add('overflow-hidden');
  const content = modal.querySelector('.transform') || modal.querySelector('[id$="ModalContent"]') || modal.firstElementChild;
  if (content) {
    setTimeout(() => {
      content.classList.remove('scale-95', 'opacity-0');
      content.classList.add('scale-100', 'opacity-100');
    }, 10);
  }
}
function closePageModal(id) {
  const modal = document.getElementById(id);
  if (!modal) return;
  const content = modal.querySelector('.transform') || modal.querySelector('[id$="ModalContent"]') || modal.firstElementChild;
  if (content) {
    content.classList.remove('scale-100', 'opacity-100');
    content.classList.add('scale-95', 'opacity-0');
    setTimeout(() => {
      modal.classList.add('hidden');
      modal.classList.remove('flex');
      document.body.classList.remove('overflow-hidden');
      try {
        const params = new URLSearchParams(location.search);
        const base = window.__pharmacyOrdersPath || location.pathname;
        if (params.has('pharmacy_id') || location.pathname === (window.__pharmacyOrdersPath || '')) {
          params.delete('pharmacy_id');
          const newQ = params.toString();
          history.replaceState(null, '', base + (newQ ? ('?' + newQ) : ''));
        }
      } catch (e) {}
    }, 300);
  } else {
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    document.body.classList.remove('overflow-hidden');
  }
}
</script>

<script>
// Intercept links to pharmacy_orders.php?pharmacy_id= to open modal instead of navigating
document.addEventListener('click', function(e) {
  const a = e.target.closest && e.target.closest('a');
  if (!a || !a.href) return;
  try {
    const url = new URL(a.href, location.href);
    if (url.pathname.endsWith('/pharmacy_orders.php') && url.searchParams.has('pharmacy_id')) {
      e.preventDefault();
      const id = url.searchParams.get('pharmacy_id');
      // set selected pharmacy if modal select exists
      const onModalReady = () => {
        const sel = document.querySelector('#newPharmacyOrderModalContent select[name="pharmacy_id"]');
        if (sel) sel.value = id;
        openPageModal('new-pharmacy-order-modal');
        // Prefer staying on the pharmacies listing if the user came from there
        const fromPharmList = location.pathname.endsWith('/pharmacies.php') || (document.referrer && document.referrer.indexOf('/pharmacies.php') !== -1);
        const base = fromPharmList ? (window.__pharmacyListPath || url.pathname) : (window.__pharmacyOrdersPath || url.pathname);
        history.pushState(null, '', base + '?pharmacy_id=' + encodeURIComponent(id));
      };
      if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', onModalReady);
      else onModalReady();
    }
  } catch (_err) {}
});

// If page loaded with ?pharmacy_id= and modal exists, open it automatically
document.addEventListener('DOMContentLoaded', function() {
  try {
    const params = new URLSearchParams(location.search);
    if (params.has('pharmacy_id')) {
      const id = params.get('pharmacy_id');
      const sel = document.querySelector('#newPharmacyOrderModalContent select[name="pharmacy_id"]');
      if (sel) sel.value = id;
      const modal = document.getElementById('new-pharmacy-order-modal');
      if (modal) openPageModal('new-pharmacy-order-modal');
      // ensure visible URL shows pharmacy_orders page
      try {
        const fromPharmList = location.pathname.endsWith('/pharmacies.php') || (document.referrer && document.referrer.indexOf('/pharmacies.php') !== -1);
        const base = fromPharmList ? (window.__pharmacyListPath || location.pathname) : (window.__pharmacyOrdersPath || location.pathname);
        history.replaceState(null,'', base + '?pharmacy_id=' + encodeURIComponent(id));
      } catch(e){}
    }
  } catch (e) {}
});
</script>

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.3.0/exceljs.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script src="<?= SITE_ROOT ?>/assets/js/export.js"></script>

<!-- AI Chat Widget (محقون من extensions_loader.php تلقائياً) -->

<!-- زر الطوارئ العائم للجوال -->
<a href="<?= SITE_ROOT ?>/emergency.php" class="lg:hidden fixed bottom-6 left-6 w-14 h-14 bg-red-600 text-white rounded-full shadow-2xl flex items-center justify-center text-2xl z-50 hover:scale-110 transition" title="طوارئ">
  <i class="fas fa-ambulance"></i>
</a>

<script src="https://cdn.jsdelivr.net/npm/axios@1.6.0/dist/axios.min.js"></script>
<script src="<?= SITE_ROOT ?>/assets/js/app.js"></script>

<script>
// تأثيرات الظهور عند التمرير
const observerOptions = { threshold: 0.1 };
const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
        if (entry.isIntersecting) {
            entry.target.classList.add('animate-in');
            observer.unobserve(entry.target);
        }
    });
}, observerOptions);
document.querySelectorAll('.scroll-reveal').forEach(el => observer.observe(el));
</script>

<style>
.scroll-reveal { opacity: 0; transform: translateY(20px); transition: all 0.6s cubic-bezier(0.4, 0, 0.2, 1); }
.animate-in { opacity: 1; transform: translateY(0); }
</style>
<?php AdService::renderAd('popup'); ?>

<!-- Cookie Consent Banner -->
<div id="cookie-consent-banner" class="fixed bottom-6 left-6 right-6 md:right-auto md:left-6 md:max-w-md bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-2xl p-5 rounded-[2rem] z-[9998] flex flex-col gap-3 transform translate-y-36 opacity-0 transition-all duration-500 pointer-events-none">
  <div class="flex items-start gap-4">
    <div class="w-12 h-12 bg-gradient-to-br from-indigo-500 to-indigo-700 text-white rounded-2xl flex items-center justify-center text-2xl shadow-lg shrink-0">
      <i class="fas fa-cookie-bite"></i>
    </div>
    <div class="flex-1">
      <h4 class="font-black text-sm text-gray-800 dark:text-white">ملفات تعريف الارتباط والخصوصية</h4>
      <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 leading-relaxed">نستخدم ملفات تعريف الارتباط لتحسين تجربة تصفحك ولعرض إعلانات مخصصة لك عبر شبكة Google AdSense. من خلال الاستمرار، فإنك توافق على <a href="<?= SITE_ROOT ?>/privacy.php" class="text-indigo-600 hover:underline">سياسة الخصوصية</a> الخاصة بنا.</p>
    </div>
  </div>
  <div class="flex gap-2 justify-end">
    <button onclick="dismissCookieBanner(false)" class="px-4 py-2 text-xs font-bold text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-white transition">رفض</button>
    <button onclick="dismissCookieBanner(true)" class="bg-gradient-to-l from-indigo-600 to-indigo-700 hover:from-indigo-700 hover:to-indigo-800 text-white px-5 py-2 rounded-xl text-xs font-bold shadow-md transition">موافق، قبول الكل</button>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
  const consent = localStorage.getItem('cookie-consent');
  if (consent === null) {
    const banner = document.getElementById('cookie-consent-banner');
    if (banner) {
      setTimeout(() => {
        banner.classList.remove('pointer-events-none', 'translate-y-36', 'opacity-0');
        banner.classList.add('translate-y-0', 'opacity-100');
      }, 1000);
    }
  }
});

function dismissCookieBanner(accepted) {
  const banner = document.getElementById('cookie-consent-banner');
  if (banner) {
    banner.classList.remove('translate-y-0', 'opacity-100');
    banner.classList.add('translate-y-36', 'opacity-0', 'pointer-events-none');
  }
  localStorage.setItem('cookie-consent', accepted ? 'accepted' : 'declined');
}
</script>

<!-- PWA Install Banner -->
<div id="pwa-install-banner" class="fixed bottom-6 right-6 left-6 md:left-auto md:right-6 md:max-w-md bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-2xl p-5 rounded-[2rem] z-[9999] flex flex-col gap-3 transform translate-y-36 opacity-0 transition-all duration-500 pointer-events-none">
  <div class="flex items-start gap-4">
    <div class="w-12 h-12 bg-gradient-to-br from-medical-500 to-medical-700 text-white rounded-2xl flex items-center justify-center text-2xl shadow-lg shrink-0">
      <i class="fas fa-heart-pulse"></i>
    </div>
    <div class="flex-1">
      <h4 class="font-black text-sm text-gray-800 dark:text-white">تطبيق الدليل الطبي اليمني</h4>
      <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 leading-relaxed">ثبّت التطبيق الآن على جهازك للوصول السريع إلى حجوزاتك، الأطباء والاستشارات حتى بدون إنترنت!</p>
    </div>
    <button onclick="dismissPwaBanner()" class="text-gray-400 hover:text-gray-600 dark:hover:text-white transition shrink-0"><i class="fas fa-times"></i></button>
  </div>
  <div class="flex gap-2 justify-end">
    <button onclick="dismissPwaBanner()" class="px-4 py-2 text-xs font-bold text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-white transition">ليس الآن</button>
    <button onclick="installPwaApp()" class="bg-gradient-to-l from-medical-600 to-medical-700 hover:from-medical-700 hover:to-medical-800 text-white px-5 py-2 rounded-xl text-xs font-bold shadow-md transition">تثبيت التطبيق</button>
  </div>
</div>

<script>
let deferredPrompt = null;

window.addEventListener('beforeinstallprompt', (e) => {
  e.preventDefault();
  deferredPrompt = e;
  
  const dismissedTime = localStorage.getItem('pwa-dismissed-time');
  const now = new Date().getTime();
  if (dismissedTime && now - dismissedTime < 7 * 24 * 60 * 60 * 1000) {
    return;
  }
  
  const banner = document.getElementById('pwa-install-banner');
  if (banner) {
    banner.classList.remove('pointer-events-none', 'translate-y-36', 'opacity-0');
    banner.classList.add('translate-y-0', 'opacity-100');
  }
});

function dismissPwaBanner() {
  const banner = document.getElementById('pwa-install-banner');
  if (banner) {
    banner.classList.remove('translate-y-0', 'opacity-100');
    banner.classList.add('translate-y-36', 'opacity-0', 'pointer-events-none');
  }
  localStorage.setItem('pwa-dismissed-time', new Date().getTime());
}

function installPwaApp() {
  if (!deferredPrompt) return;
  
  dismissPwaBanner();
  deferredPrompt.prompt();
  
  deferredPrompt.userChoice.then((choiceResult) => {
    if (choiceResult.outcome === 'accepted') {
      console.log('User accepted the PWA install prompt');
    } else {
      console.log('User dismissed the PWA install prompt');
    }
    deferredPrompt = null;
  });
}

if ('serviceWorker' in navigator) {
  window.addEventListener('load', function() {
    navigator.serviceWorker.register('<?= SITE_ROOT ?>/sw.js').then(function(registration) {
      console.log('ServiceWorker registration successful with scope: ', registration.scope);
    }, function(err) {
      console.log('ServiceWorker registration failed: ', err);
    });
  });
}
</script>

</body>
</html>
