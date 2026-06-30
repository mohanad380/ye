/* ============================================================
   الدليل الطبي الشامل في اليمن - JavaScript Frontend Logic
   ============================================================ */

// ==================== الإعدادات ====================
const API = (typeof window.SITE_ROOT !== 'undefined' ? window.SITE_ROOT : '/11') + '/api';
const TOKEN_KEY = 'ymd_token';
const USER_KEY  = 'ymd_user';
// THEME_KEY معرف مسبقاً في الهيدر لضمان الثبات


const HOSPITAL_TYPES = {
  hospital_gov:     { label: 'مستشفى حكومي', cls: 'type-hospital_gov',     icon: 'fa-hospital' },
  hospital_private: { label: 'مستشفى خاص',   cls: 'type-hospital_private', icon: 'fa-hospital-user' },
  medical_center:   { label: 'مركز طبي',     cls: 'type-medical_center',   icon: 'fa-clinic-medical' },
  clinic:           { label: 'عيادة',         cls: 'type-clinic',           icon: 'fa-stethoscope' },
  lab:              { label: 'مختبر',         cls: 'type-lab',              icon: 'fa-microscope' },
  radiology:        { label: 'أشعة',          cls: 'type-radiology',        icon: 'fa-x-ray' },
  pharmacy:         { label: 'صيدلية',        cls: 'type-pharmacy',         icon: 'fa-pills' },
  physio:           { label: 'علاج طبيعي',   cls: 'type-physio',           icon: 'fa-walking' },
  dental:           { label: 'مركز أسنان',   cls: 'type-dental',           icon: 'fa-tooth' },
  emergency:        { label: 'طوارئ',         cls: 'type-emergency',        icon: 'fa-ambulance' },
};

// ==================== أدوات مساعدة ====================
const $  = (s, p = document) => p.querySelector(s);
const $$ = (s, p = document) => p.querySelectorAll(s);

const getToken = () => localStorage.getItem(TOKEN_KEY);
const getUser  = () => { try { return JSON.parse(localStorage.getItem(USER_KEY) || 'null'); } catch { return null; } };
const setAuth  = (token, user) => { localStorage.setItem(TOKEN_KEY, token); localStorage.setItem(USER_KEY, JSON.stringify(user)); };
const clearAuth = () => { localStorage.removeItem(TOKEN_KEY); localStorage.removeItem(USER_KEY); };

axios.interceptors.request.use(cfg => {
  const t = getToken();
  if (t) cfg.headers.Authorization = `Bearer ${t}`;
  return cfg;
});

function escapeHtml(s) {
  if (s == null) return '';
  return String(s).replace(/[&<>"']/g, m => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[m]));
}

function formatNumber(n) { return Number(n || 0).toLocaleString('ar-EG'); }

function uploadUrl(path) {
  if (!path) return '';
  if (path.startsWith('http://') || path.startsWith('https://') || path.startsWith('data:')) return path;
  const cleanPath = path.startsWith('/') ? path.slice(1) : path;
  const root = (typeof window.SITE_ROOT !== 'undefined' ? window.SITE_ROOT : '/11');
  return root + '/' + cleanPath;
}

function toast(msg, type = 'info', duration = 3000) {
  $$('.toast').forEach(t => t.remove());
  const el = document.createElement('div');
  el.className = `toast ${type}`;
  el.innerHTML = msg;
  document.body.appendChild(el);
  setTimeout(() => el.classList.add('show'), 30);
  setTimeout(() => { el.classList.remove('show'); setTimeout(() => el.remove(), 300); }, duration);
}

window.toggleMobileMenu = function(forceOpen) {
  const menu = document.getElementById('mobile-menu');
  const overlay = document.getElementById('mobile-menu-overlay');
  const btn = document.getElementById('mobile-menu-button');
  if (!menu) return;
  const shouldOpen = typeof forceOpen === 'boolean' ? forceOpen : menu.classList.contains('hidden');
  menu.classList.toggle('hidden', !shouldOpen);
  menu.setAttribute('aria-hidden', shouldOpen ? 'false' : 'true');
  if (overlay) overlay.classList.toggle('hidden', !shouldOpen);
  document.documentElement.classList.toggle('ymd-menu-open', shouldOpen);
  if (btn) {
    btn.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
    const icon = btn.querySelector('i');
    if (icon) {
      icon.classList.toggle('fa-bars', !shouldOpen);
      icon.classList.toggle('fa-xmark', shouldOpen);
    }
  }
};

document.addEventListener('keydown', event => {
  if (event.key === 'Escape') {
    window.toggleMobileMenu(false);
  }
});

function goToConsultation(event, params = '') {
  event.preventDefault();
  event.stopPropagation();
  const root = window.SITE_ROOT || '';
  window.location.href = `${root}/consultations.php${params}`;
}

function goToPharmacyOrder(event, pharmacyId = '') {
  event.preventDefault();
  event.stopPropagation();
  const root = window.SITE_ROOT || '';
  window.location.href = `${root}/pharmacy_orders.php${pharmacyId ? `?pharmacy_id=${pharmacyId}` : ''}`;
}

/* ===== Unified Notify (admin panel) ===== */
window.notify = function(msg, success = true, duration = 3000) {
  let el = document.getElementById('u-notify');
  if (!el) {
    el = document.createElement('div');
    el.id = 'u-notify';
    document.body.appendChild(el);
  }
  el.className = success ? 'success' : 'error';
  el.innerHTML = `<i class="fas fa-${success ? 'check-circle' : 'exclamation-triangle'}"></i> ${msg}`;
  el.classList.add('show');
  clearTimeout(el._t);
  el._t = setTimeout(() => el.classList.remove('show'), duration);
};

/* ===== Unified Modal (admin panel) ===== */
window.openModal = function(html) {
  let overlay = document.getElementById('u-modal-overlay');
  if (!overlay) {
    overlay = document.createElement('div');
    overlay.id = 'u-modal-overlay';
    overlay.className = 'u-modal-overlay';
    overlay.innerHTML = '<div class="u-modal" id="u-modal-inner"></div>';
    overlay.addEventListener('click', e => { if (e.target === overlay) closeModal(); });
    document.body.appendChild(overlay);
  }
  document.getElementById('u-modal-inner').innerHTML = html;
  overlay.classList.add('show');
  document.body.style.overflow = 'hidden';
};

window.closeModal = function() {
  const overlay = document.getElementById('u-modal-overlay');
  if (overlay) { overlay.classList.remove('show'); document.body.style.overflow = ''; }
};

function renderStars(rating) {
  const r = Number(rating) || 0;
  const full = Math.floor(r);
  const half = (r - full) >= 0.5;
  let html = '<span class="stars">';
  for (let i = 0; i < 5; i++) {
    if (i < full)        html += '<i class="fas fa-star"></i>';
    else if (i === full && half) html += '<i class="fas fa-star-half-alt"></i>';
    else                 html += '<i class="far fa-star empty"></i>';
  }
  return html + '</span>';
}

function renderVerificationBadge(is_verified, level = 'none', showLabel = false, isLarge = false) {
  if (!is_verified || level === 'none' || !level) return '';
  const v_lvl = String(level).toLowerCase() || 'silver';
  const v_colors = { platinum: '#0099ff', gold: '#ffcc00', silver: '#00ff88' };
  const c_hex = v_colors[v_lvl] || '#00ff88';
  const size = isLarge ? '32px' : '19px';
  const iconSize = isLarge ? '30px' : '18px';

  return `
    <span class="v-badge-premium" style="display:inline-flex; align-items:center; vertical-align:middle; margin-right:4px; position:relative; color:${c_hex} !important; font-size: ${size} !important;">
      <i class="fas fa-check-circle" style="font-size:${iconSize}; font-weight: 900 !important;"></i>
    </span>
  `;
}

function emptyState(text, icon = 'fa-folder-open') {
  return `<div class="col-span-full text-center py-12 text-gray-400 dark:text-gray-500">
    <i class="fas ${icon} text-5xl mb-3 opacity-50"></i>
    <p class="text-lg">${escapeHtml(text)}</p>
  </div>`;
}

function showSpinner(el) {
  if (!el) return;
  el.innerHTML = '<div class="col-span-full text-center py-12"><div class="spinner"></div></div>';
}

// الوضع الداكن (تم نقله للهيدر لضمان الثبات)

// ==================== الهيدر ====================
function initHeader() {
  $('#themeToggleTop')?.addEventListener('click', toggleTheme);
  $('#mobileMenuBtn')?.addEventListener('click', () => $('#mobileMenu')?.classList.toggle('hidden'));

  const userArea = $('#user-menu-area');
  if (!userArea) return;

  const user = getUser();
  if (!user) return; // الزوار يرون أزرار "دخول/تسجيل"

  const isAdmin    = ['admin', 'super_admin'].includes(user.role);
  const isProvider = ['doctor', 'hospital'].includes(user.role);

  const adminLink = isAdmin
    ? `<a href="/admin" class="hover:text-yellow-300 transition flex items-center gap-1" title="لوحة الإدارة"><i class="fas fa-shield-halved"></i> <span class="hidden md:inline">الإدارة</span></a>` : '';
  const dashLink = isProvider
    ? `<a href="/dashboard" class="hover:text-yellow-300 transition flex items-center gap-1" title="لوحتي"><i class="fas fa-gauge"></i> <span class="hidden md:inline">لوحتي</span></a>` : '';

  userArea.innerHTML = `
    ${adminLink}
    ${dashLink}
    <div class="relative">
      <button id="user-menu-btn" class="flex items-center gap-2 hover:text-yellow-300 transition" aria-label="حسابي">
        <img src="${user.avatar || '/assets/img/default-avatar.png'}" class="w-8 h-8 rounded-lg object-cover border border-white/30 shadow-sm bg-white/10">
        <span class="hidden md:inline">${escapeHtml(user.fullname)}</span>
        <i class="fas fa-chevron-down text-xs"></i>
      </button>
      <div id="user-dropdown" class="hidden absolute left-0 mt-2 w-60 bg-white dark:bg-dark-card rounded-xl shadow-2xl border dark:border-dark-border z-50 overflow-hidden text-gray-700 dark:text-gray-200">
        <div class="p-3 bg-medical-50 dark:bg-medical-900/30 border-b dark:border-dark-border">
          <div class="font-bold text-medical-700 dark:text-medical-300">${escapeHtml(user.fullname)}</div>
          <div class="text-xs text-gray-500 dark:text-gray-400" dir="ltr">${escapeHtml(user.email)}</div>
          <span class="inline-block mt-1 text-xs bg-medical-100 dark:bg-medical-900/50 text-medical-700 dark:text-medical-300 px-2 py-0.5 rounded-full">${user.role || 'user'}</span>
        </div>
        <a href="#" id="my-favorites" class="flex items-center gap-2 px-4 py-2 hover:bg-gray-50 dark:hover:bg-gray-800"><i class="fas fa-heart text-red-500 w-5"></i> المفضلة</a>
        <a href="#" id="my-reviews" class="flex items-center gap-2 px-4 py-2 hover:bg-gray-50 dark:hover:bg-gray-800"><i class="fas fa-star text-yellow-500 w-5"></i> تقييماتي</a>
        <a href="#" id="my-appointments" class="flex items-center gap-2 px-4 py-2 hover:bg-gray-50 dark:hover:bg-gray-800"><i class="fas fa-calendar text-blue-500 w-5"></i> مواعيدي</a>
        <button id="logout-btn" class="w-full text-right flex items-center gap-2 px-4 py-2 hover:bg-red-50 dark:hover:bg-red-900/30 text-red-600 border-t dark:border-dark-border"><i class="fas fa-sign-out-alt w-5"></i> تسجيل الخروج</button>
      </div>
    </div>
  `;

  $('#user-menu-btn')?.addEventListener('click', e => { e.stopPropagation(); $('#user-dropdown').classList.toggle('hidden'); });
  document.addEventListener('click', () => $('#user-dropdown')?.classList.add('hidden'));
  $('#logout-btn')?.addEventListener('click', () => { clearAuth(); toast('تم تسجيل الخروج', 'success'); setTimeout(() => {
    const root = window.SITE_ROOT || '';
    location.href = root + '/';
  }, 700); });
  $('#my-favorites')?.addEventListener('click', e => { e.preventDefault(); showFavoritesModal(); });
  $('#my-reviews')?.addEventListener('click', e => { e.preventDefault(); showMyReviewsModal(); });
  $('#my-appointments')?.addEventListener('click', e => { e.preventDefault(); showMyAppointmentsModal(); });
}

// ==================== تحميل عناصر القوائم المنسدلة ====================
async function loadGovsInto(selector, selected = '') {
  const el = $(selector); if (!el) return;
  try {
    const { data } = await axios.get(`${API}/governorates`);
    const opts = (data.data || []).map(g => `<option value="${g.id}" ${String(selected) === String(g.id) ? 'selected' : ''}>${escapeHtml(g.name_ar)}</option>`).join('');
    // الحفاظ على الخيار الأول (placeholder)
    const first = el.querySelector('option');
    el.innerHTML = (first ? first.outerHTML : '') + opts;
  } catch (e) { console.error(e); }
}

async function loadCitiesInto(selector, govId = '', selected = '') {
  const el = $(selector); if (!el) return;
  const first = el.querySelector('option');
  if (!govId) { el.innerHTML = first ? first.outerHTML : '<option value="">جميع المدن</option>'; return; }
  try {
    const { data } = await axios.get(`${API}/cities?governorate_id=${govId}`);
    const opts = (data.data || []).map(c => `<option value="${c.id}" ${String(selected) === String(c.id) ? 'selected' : ''}>${escapeHtml(c.name_ar)}</option>`).join('');
    el.innerHTML = (first ? first.outerHTML : '') + opts;
  } catch (e) { console.error(e); }
}

async function loadSpecialtiesInto(selector, selected = '') {
  const el = $(selector); if (!el) return;
  try {
    const { data } = await axios.get(`${API}/specialties`);
    const opts = (data.data || []).map(s => `<option value="${s.id}" ${String(selected) === String(s.id) ? 'selected' : ''}>${escapeHtml(s.name_ar)}</option>`).join('');
    const first = el.querySelector('option');
    el.innerHTML = (first ? first.outerHTML : '') + opts;
  } catch (e) { console.error(e); }
}

// ==================== بطاقة المستشفى ====================
function renderHospitalCard(h) {
  const t = HOSPITAL_TYPES[h.type] || HOSPITAL_TYPES.clinic;
  return `
    <a href="${API.replace('/api','')}/hospitals/${h.id}" class="hospital-card bg-white dark:bg-dark-card rounded-2xl shadow-md overflow-hidden block fade-in group h-full flex flex-col">
      <div class="h-32 bg-gray-100 relative overflow-hidden shrink-0">
        ${h.cover_image 
          ? `<img src="${uploadUrl(h.cover_image)}" class="w-full h-full object-cover group-hover:scale-110 transition duration-500">` 
          : `<div class="w-full h-full bg-gradient-to-br from-medical-500 to-medical-700 flex items-center justify-center text-white/20"><i class="fas fa-hospital text-6xl"></i></div>`}
        <div class="absolute inset-0 bg-gradient-to-t from-black/60 to-transparent"></div>
        ${h.is_featured ? `<span class="absolute top-3 right-3 featured-badge"><i class="fas fa-star"></i> مميز</span>` : ''}
        <div class="absolute bottom-3 right-3 flex items-center gap-3">
            <div class="w-12 h-12 rounded-xl border-2 border-white bg-white shadow-md overflow-hidden flex items-center justify-center">
                ${h.logo ? `<img src="${uploadUrl(h.logo)}" class="w-full h-full object-cover">` : `<i class="fas fa-clinic-medical text-medical-300"></i>`}
            </div>
            <span class="type-badge ${t.cls}"><i class="fas ${t.icon}"></i> ${t.label}</span>
        </div>
      </div>
      <div class="p-4 flex-1 flex flex-col">
        <h3 class="font-bold text-lg text-medical-800 dark:text-medical-200 mb-2 line-clamp-1">
            ${escapeHtml(h.name_ar)}
            ${renderVerificationBadge(h.is_verified, h.verification_level)}
        </h3>
        <div class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-400 mb-1">
          <i class="fas fa-map-marker-alt text-medical-600"></i>
          <span class="line-clamp-1">${escapeHtml(h.governorate_name || '')}${h.city_name ? ' - ' + escapeHtml(h.city_name) : ''}${h.area ? ' - ' + escapeHtml(h.area) : ''}</span>
        </div>
        ${h.phone ? `<div class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-400 mb-2"><i class="fas fa-phone text-medical-600"></i><span dir="ltr">${escapeHtml(h.phone)}</span></div>` : ''}
        <div class="flex items-center gap-1.5 mt-auto pt-4 flex-wrap min-h-[24px]">
          ${h.has_emergency ? `<span class="text-[9px] bg-red-100 dark:bg-red-900 text-red-800 dark:text-red-100 px-1.5 py-0.5 rounded font-bold"><i class="fas fa-ambulance"></i> طوارئ</span>` : ''}
          ${h.has_pharmacy ? `<span class="text-[9px] bg-emerald-100 dark:bg-emerald-900 text-emerald-800 dark:text-emerald-100 px-1.5 py-0.5 rounded font-bold"><i class="fas fa-prescription-bottle-medical"></i> صيدلية</span>` : ''}
          ${h.has_lab ? `<span class="text-[9px] bg-indigo-100 dark:bg-indigo-900 text-indigo-800 dark:text-indigo-100 px-1.5 py-0.5 rounded font-bold"><i class="fas fa-microscope"></i> مختبر</span>` : ''}
          ${h.type === 'radiology' ? `<span class="text-[9px] bg-blue-100 dark:bg-blue-900 text-blue-800 dark:text-blue-100 px-1.5 py-0.5 rounded font-bold"><i class="fas fa-x-ray"></i> مركز أشعة</span>` : ''}
          ${h.type === 'dental' ? `<span class="text-[9px] bg-cyan-100 dark:bg-cyan-900 text-cyan-800 dark:text-cyan-100 px-1.5 py-0.5 rounded font-bold"><i class="fas fa-tooth"></i> طب أسنان</span>` : ''}
          ${h.type === 'physio' ? `<span class="text-[9px] bg-orange-100 dark:bg-orange-900 text-orange-800 dark:text-orange-100 px-1.5 py-0.5 rounded font-bold"><i class="fas fa-walking"></i> علاج طبيعي</span>` : ''}
          ${h.beds_count > 0 ? `<span class="text-[9px] bg-blue-100 dark:bg-blue-900 text-blue-800 dark:text-blue-100 px-1.5 py-0.5 rounded font-bold"><i class="fas fa-bed"></i> ${h.beds_count} سرير</span>` : ''}
        </div>
        <div class="flex items-center justify-between mt-3 pt-3 border-t dark:border-dark-border">
          <div class="flex items-center gap-2">
            ${renderStars(h.rating)}
            <span class="text-sm font-bold">${Number(h.rating || 0).toFixed(1)}</span>
          </div>
          <span class="text-medical-600 text-sm font-semibold">عرض <i class="fas fa-arrow-left text-xs"></i></span>
        </div>
        <div class="ymd-action-row">
          ${h.type === 'pharmacy'
            ? `<span role="button" tabindex="0" onclick="goToPharmacyOrder(event, ${h.id})" class="ymd-action-btn primary"><i class="fas fa-prescription-bottle-medical"></i> طلب دواء</span>`
            : `<span role="button" tabindex="0" onclick="goToConsultation(event, '?hospital_id=${h.id}')" class="ymd-action-btn primary"><i class="fas fa-comment-medical"></i> استشارة</span>`}
          ${h.phone ? `<span role="button" tabindex="0" onclick="event.preventDefault();event.stopPropagation();window.location.href='tel:${escapeHtml(h.phone)}'" class="ymd-action-btn soft"><i class="fas fa-phone"></i> تواصل</span>` : `<span role="button" tabindex="0" onclick="goToConsultation(event, '?hospital_id=${h.id}&type=prescription')" class="ymd-action-btn soft"><i class="fas fa-file-prescription"></i> وصفة</span>`}
        </div>
      </div>
    </a>
  `;
}

// ==================== بطاقة الطبيب ====================
function renderDoctorCard(d) {
  return `
    <a href="${API.replace('/api','')}/doctors/${d.id}" class="doctor-card bg-white dark:bg-dark-card rounded-2xl shadow-md overflow-hidden block fade-in group">
      <div class="h-28 bg-gray-100 relative overflow-hidden flex items-center justify-center shrink-0">
        ${d.cover_image 
          ? `<img src="${uploadUrl(d.cover_image)}" class="w-full h-full object-cover group-hover:scale-110 transition duration-500">` 
          : `<div class="w-full h-full bg-gradient-to-br from-health-500 to-health-700 flex items-center justify-center text-white/20"><i class="fas fa-user-md text-6xl"></i></div>`}
         <div class="absolute inset-0 bg-gradient-to-t from-black/70 to-transparent"></div>
        ${d.is_featured ? `<span class="absolute top-3 right-3 featured-badge"><i class="fas fa-star"></i> مميز</span>` : ''}
        <div class="absolute -bottom-8 left-1/2 -translate-x-1/2">
            <div class="w-20 h-20 rounded-full border-4 border-white bg-white shadow-xl overflow-hidden flex items-center justify-center">
                ${d.image ? `<img src="${uploadUrl(d.image)}" class="w-full h-full object-cover">` : `<i class="fas fa-user-md text-4xl text-health-200"></i>`}
            </div>
        </div>
      </div>
      <div class="p-5 pt-10 text-center flex flex-col items-center">
        <h3 class="font-bold text-medical-800 dark:text-medical-200 mb-1 line-clamp-1">
            ${escapeHtml(d.fullname_ar)}
            ${renderVerificationBadge(d.is_verified, d.verification_level)}
        </h3>
        <p class="text-medical-600 dark:text-medical-300 text-sm font-semibold mb-2">
            <i class="fas ${d.specialty_icon || 'fa-stethoscope'} ml-1"></i>${escapeHtml(d.specialty_name || '')}
        </p>
        ${d.hospital_name ? `<p class="text-xs text-gray-500 dark:text-gray-400 mb-2 line-clamp-1"><i class="fas fa-hospital ml-1"></i>${escapeHtml(d.hospital_name)}</p>` : ''}
        <div class="flex items-center justify-center gap-2 text-sm mb-2">
            ${renderStars(d.rating)}
            <span class="font-bold">${Number(d.rating || 0).toFixed(1)}</span>
        </div>
        <div class="text-xs text-gray-500 dark:text-gray-400 mb-3">${d.experience_years || 0} سنة خبرة</div>
        ${d.consultation_fee ? `<div class="mt-auto px-4 py-1.5 bg-medical-100 dark:bg-medical-900 text-medical-800 dark:text-white rounded-full text-xs font-bold border border-medical-200 dark:border-medical-700">${formatNumber(d.consultation_fee)} ريال</div>` : ''}
        <div class="ymd-action-row w-full">
          <span role="button" tabindex="0" onclick="goToConsultation(event, '?doctor_id=${d.id}')" class="ymd-action-btn primary"><i class="fas fa-stethoscope"></i> استشارة</span>
          ${d.phone ? `<span role="button" tabindex="0" onclick="event.preventDefault();event.stopPropagation();window.location.href='tel:${escapeHtml(d.phone)}'" class="ymd-action-btn soft"><i class="fas fa-phone"></i> اتصال</span>` : `<span role="button" tabindex="0" onclick="goToConsultation(event, '?doctor_id=${d.id}')" class="ymd-action-btn neutral"><i class="fas fa-paper-plane"></i> رسالة</span>`}
        </div>
      </div>
    </a>
  `;
}

function renderArticleCard(a) {
  return `
    <a href="${API.replace('/api','')}/articles/${a.slug || a.id}" class="article-card bg-white dark:bg-dark-card rounded-2xl shadow-md overflow-hidden block fade-in">
      <div class="h-44 bg-gradient-to-br from-medical-500 to-health-500 flex items-center justify-center text-white">
        <i class="fas fa-newspaper text-5xl opacity-80"></i>
      </div>
      <div class="p-5">
        <span class="inline-block bg-medical-100 dark:bg-medical-900 text-medical-800 dark:text-white text-xs px-2 py-1 rounded font-bold mb-2 border border-medical-200 dark:border-medical-700">${escapeHtml(a.category || 'صحة')}</span>
        <h3 class="font-bold text-lg mb-2 line-clamp-2">${escapeHtml(a.title)}</h3>
        <p class="text-gray-500 dark:text-gray-400 text-sm line-clamp-2">${escapeHtml(a.excerpt || '')}</p>
        <div class="text-xs text-gray-400 mt-3 flex justify-between">
          <span><i class="fas fa-eye ml-1"></i>${formatNumber(a.views_count || 0)}</span>
          <span>${a.published_at ? new Date(a.published_at).toLocaleDateString('ar-EG') : ''}</span>
        </div>
      </div>
    </a>
  `;
}

// ==================== رقم متحرك ====================
function animateNumber(el, target) {
  if (!el) return;
  let cur = 0;
  const step = Math.max(1, Math.ceil(target / 40));
  const t = setInterval(() => {
    cur += step;
    if (cur >= target) { cur = target; clearInterval(t); }
    el.textContent = formatNumber(cur);
  }, 35);
}

// ==================== الترقيم (Pagination) ====================
function renderPagination(meta, onChange) {
  const wrap = document.activeElement; // unused
  const pages = meta.pages || 1;
  const cur = meta.page || 1;
  if (pages <= 1) return '';
  const btn = (label, p, disabled = false, active = false) =>
    `<button ${disabled ? 'disabled' : ''} data-p="${p}" class="${active ? 'active' : ''}">${label}</button>`;
  let html = '<div class="pagination flex flex-wrap justify-center gap-1">';
  html += btn('<i class="fas fa-angle-double-right"></i>', 1, cur === 1);
  html += btn('<i class="fas fa-angle-right"></i>', cur - 1, cur === 1);
  const start = Math.max(1, cur - 2), end = Math.min(pages, cur + 2);
  for (let i = start; i <= end; i++) html += btn(i, i, false, i === cur);
  html += btn('<i class="fas fa-angle-left"></i>', cur + 1, cur === pages);
  html += btn('<i class="fas fa-angle-double-left"></i>', pages, cur === pages);
  html += '</div>';
  setTimeout(() => {
    $$('.pagination button').forEach(b => b.addEventListener('click', () => onChange(parseInt(b.dataset.p))));
  }, 50);
  return html;
}

// ==================== الصفحة الرئيسية ====================
async function initHomePage() {
  // الإحصائيات
  try {
    const { data } = await axios.get(`${API}/stats`);
    animateNumber($('[data-stat="hospitals"]'), data.hospitals || 0);
    animateNumber($('[data-stat="doctors"]'), data.doctors || 0);
    animateNumber($('[data-stat="specialties"]'), data.specialties || 0);
    animateNumber($('[data-stat="governorates"]'), data.governorates || 0);
  } catch (e) { console.error(e); }

  await loadGovsInto('#hero-search-gov');
  initHeroAutocomplete();

  // التخصصات (12 الأولى)
  try {
    const { data } = await axios.get(`${API}/specialties`);
    const grid = $('#specialties-grid');
    if (grid && data.data) {
      const top = data.data.slice(0, 12);
      grid.innerHTML = top.map(s => `
        <a href="${window.SITE_ROOT}/doctors.php?specialty_id=${s.id}" class="bg-white dark:bg-dark-card hover:bg-medical-600 hover:text-white rounded-xl shadow-sm hover:shadow-lg p-4 text-center transition specialty-card group">
          <div class="w-12 h-12 bg-medical-100 dark:bg-medical-900/30 group-hover:bg-white/20 rounded-full flex items-center justify-center mx-auto mb-2 transition">
            <i class="fas ${s.icon || 'fa-stethoscope'} text-xl text-medical-600 group-hover:text-white"></i>
          </div>
          <h4 class="font-semibold text-sm">${escapeHtml(s.name_ar)}</h4>
          <p class="text-xs opacity-70 mt-1">${formatNumber(s.doctors_count || 0)} طبيب</p>
        </a>
      `).join('');
    }
  } catch (e) { console.error(e); }

  // المستشفيات المميزة (مع fallback إلى الأعلى تقييماً)
  try {
    let { data } = await axios.get(`${API}/hospitals?featured=1&limit=6`);
    if (!data.data || data.data.length === 0) {
      const r = await axios.get(`${API}/hospitals?limit=6&sort=rating`);
      data = r.data;
    }
    const grid = $('#featured-hospitals');
    if (grid) grid.innerHTML = data.data.length ? data.data.map(renderHospitalCard).join('') : emptyState('لا توجد بيانات حالياً');
  } catch (e) { console.error(e); }

  // الأطباء المميزون
  try {
    let { data } = await axios.get(`${API}/doctors?featured=1&limit=8`);
    if (!data.data || data.data.length === 0) {
      const r = await axios.get(`${API}/doctors?limit=8&sort=rating`);
      data = r.data;
    }
    const grid = $('#featured-doctors');
    if (grid) grid.innerHTML = data.data.length ? data.data.map(renderDoctorCard).join('') : emptyState('لا يوجد أطباء حاليًا', 'fa-user-md');
  } catch (e) { console.error(e); }

  // المقالات
  try {
    let { data } = await axios.get(`${API}/articles?featured=1&limit=3`);
    if (!data.data || data.data.length === 0) {
      const r = await axios.get(`${API}/articles?limit=3`);
      data = r.data;
    }
    const grid = $('#featured-articles');
    if (grid) grid.innerHTML = data.data.length ? data.data.map(renderArticleCard).join('') : emptyState('لا توجد مقالات منشورة', 'fa-newspaper');
  } catch (e) { console.error(e); }
}

function initHeroAutocomplete() {
  const input = $('#hero-search-input');
  const results = $('#hero-search-results');
  if (!input || !results) return;
  let dt;
  input.addEventListener('input', () => {
    clearTimeout(dt);
    const q = input.value.trim();
    if (q.length < 2) { results.classList.add('hidden'); return; }
    dt = setTimeout(async () => {
      try {
        const { data } = await axios.get(`${API}/search?q=${encodeURIComponent(q)}`);
        const items = [];
        (data.hospitals || []).forEach(h => items.push({
          type: 'مستشفى', icon: 'fa-hospital', color: 'medical', url: `${API.replace('/api','')}/hospitals/${h.id}`,
          title: h.name_ar + renderVerificationBadge(h.is_verified, h.verification_level), 
          sub: `${h.governorate_name || ''} · ${(h.rating || 0).toFixed(1)} ★`
        }));
        (data.doctors || []).forEach(d => items.push({
          type: 'طبيب', icon: 'fa-user-md', color: 'health', url: `${API.replace('/api','')}/doctors/${d.id}`,
          title: d.fullname_ar + renderVerificationBadge(d.is_verified, d.verification_level), 
          sub: `${d.specialty_name || ''} · ${(d.rating || 0).toFixed(1)} ★`
        }));
        (data.specialties || []).forEach(s => items.push({
          type: 'تخصص', icon: s.icon || 'fa-stethoscope', color: 'yellow', url: `${API.replace('/api','')}/doctors?specialty_id=${s.id}`,
          title: s.name_ar, sub: 'استكشف الأطباء'
        }));
        results.innerHTML = items.length === 0
          ? `<div class="p-4 text-center text-gray-500 dark:text-gray-400"><i class="fas fa-search-minus"></i> لا توجد نتائج</div>`
          : items.map(it => `
              <a href="${it.url}" class="flex items-center gap-3 p-3 hover:bg-medical-50 dark:hover:bg-medical-900/30 border-b dark:border-dark-border transition">
                <div class="w-10 h-10 bg-${it.color}-100 dark:bg-${it.color}-900/30 text-${it.color}-600 rounded-lg flex items-center justify-center"><i class="fas ${it.icon}"></i></div>
                <div class="flex-1 text-right">
                  <div class="font-semibold text-gray-800 dark:text-gray-200">${escapeHtml(it.title)}</div>
                  <div class="text-xs text-gray-500">${escapeHtml(it.sub)}</div>
                </div>
                <span class="text-xs bg-gray-100 dark:bg-gray-800 px-2 py-1 rounded">${it.type}</span>
              </a>`).join('');
        results.classList.remove('hidden');
      } catch (e) { console.error(e); }
    }, 300);
  });
  document.addEventListener('click', e => {
    if (!input.contains(e.target) && !results.contains(e.target)) results.classList.add('hidden');
  });
  input.addEventListener('keydown', e => { if (e.key === 'Enter') performHeroSearch(); });
}

window.performHeroSearch = function () {
  const q = $('#hero-search-input')?.value.trim() || '';
  const gov = $('#hero-search-gov')?.value || '';
  const params = new URLSearchParams();
  if (q) params.set('q', q);
  if (gov) params.set('governorate_id', gov);
  location.href = `${API.replace('/api','')}/hospitals?${params.toString()}`;
};

// ==================== صفحة المستشفيات ====================
async function initHospitalsPage() {
  await loadGovsInto('#filter-gov');
  const params = new URLSearchParams(location.search);
  if (params.get('q'))   $('#filter-q').value   = params.get('q');
  if (params.get('type')) $('#filter-type').value = params.get('type');
  if (params.get('governorate_id')) {
    $('#filter-gov').value = params.get('governorate_id');
    await loadCitiesInto('#filter-city', params.get('governorate_id'), params.get('city_id') || '');
  }

  let page = 1;

  async function load() {
    const grid = $('#hospitals-list');
    showSpinner(grid);
    try {
      const qp = new URLSearchParams({
        page, limit: 12,
        q: $('#filter-q').value || '',
        type: $('#filter-type').value || '',
        exclude_type: $('#filter-type').value ? '' : 'pharmacy',
        governorate_id: $('#filter-gov').value || '',
        city_id: $('#filter-city').value || '',
        sort: $('#filter-sort').value || 'rating',
      });
      const { data } = await axios.get(`${API}/hospitals?${qp}`);
      $('#hospitals-list-info').innerHTML = `
        <span class="text-medical-600 font-bold">${formatNumber(data.pagination.total)}</span> منشأة طبية
        ${$('#filter-q').value ? ` لـ "<strong>${escapeHtml($('#filter-q').value)}</strong>"` : ''}
      `;
      grid.innerHTML = data.data.length ? data.data.map(renderHospitalCard).join('') : emptyState('لا توجد نتائج تطابق بحثك');
      $('#hospitals-pagination').innerHTML = renderPagination(data.pagination, p => { page = p; load(); window.scrollTo({ top: 200, behavior: 'smooth' }); });
    } catch (e) { grid.innerHTML = emptyState('حدث خطأ في تحميل البيانات', 'fa-exclamation-triangle'); }
  }

  $('#filter-gov').addEventListener('change', async () => {
    await loadCitiesInto('#filter-city', $('#filter-gov').value);
  });

  let st;
  $('#filter-q').addEventListener('input', () => {
    clearTimeout(st);
    st = setTimeout(() => { page = 1; load(); }, 400);
  });

  window.applyHospitalFilters = () => { page = 1; load(); };
  window.resetHospitalFilters = () => {
    ['filter-q','filter-type','filter-gov','filter-city'].forEach(id => $('#' + id).value = '');
    $('#filter-sort').value = 'rating';
    page = 1; load();
  };

  load();
}

// ==================== صفحة الأطباء ====================
async function initDoctorsPage() {
  await loadGovsInto('#dfilter-gov');
  await loadSpecialtiesInto('#dfilter-specialty');
  
  $('#dfilter-gov')?.addEventListener('change', async () => {
    await loadCitiesInto('#dfilter-city', $('#dfilter-gov').value);
  });
  const params = new URLSearchParams(location.search);
  if (params.get('q')) $('#dfilter-q').value = params.get('q');
  if (params.get('specialty_id')) $('#dfilter-specialty').value = params.get('specialty_id');
  if (params.get('governorate_id')) $('#dfilter-gov').value = params.get('governorate_id');

  let page = 1;
  async function load() {
    const grid = $('#doctors-list');
    showSpinner(grid);
    try {
      const qp = new URLSearchParams({
        page, limit: 12,
        q: $('#dfilter-q').value || '',
        specialty_id: $('#dfilter-specialty').value || '',
        governorate_id: $('#dfilter-gov').value || '',
        city_id: $('#dfilter-city')?.value || '',
        sort: $('#dfilter-sort').value || 'rating',
      });
      const { data } = await axios.get(`${API}/doctors?${qp}`);
      $('#doctors-list-info').innerHTML = `<span class="text-health-600 font-bold">${formatNumber(data.pagination.total)}</span> طبيب`;
      grid.innerHTML = data.data.length ? data.data.map(renderDoctorCard).join('') : emptyState('لا يوجد أطباء يطابقون البحث', 'fa-user-md');
      $('#doctors-pagination').innerHTML = renderPagination(data.pagination, p => { page = p; load(); window.scrollTo({ top: 200, behavior: 'smooth' }); });
    } catch (e) { grid.innerHTML = emptyState('حدث خطأ في التحميل', 'fa-exclamation-triangle'); }
  }

  let st;
  $('#dfilter-q').addEventListener('input', () => { clearTimeout(st); st = setTimeout(() => { page = 1; load(); }, 400); });
  window.applyDoctorFilters = () => { page = 1; load(); };
  window.resetDoctorFilters = () => {
    ['dfilter-q','dfilter-specialty','dfilter-gov','dfilter-city'].forEach(id => {
      const el = $('#' + id);
      if (el) el.value = '';
    });
    $('#dfilter-sort').value = 'rating';
    page = 1; load();
  };
  load();
}

// ==================== صفحة التخصصات ====================
async function initSpecialtiesPage() {
  const grid = $('#all-specialties');
  if (!grid) return;

  async function load() {
    showSpinner(grid);
    try {
      const q = $('#sfilter-q')?.value || '';
      const { data } = await axios.get(`${API}/specialties`);
      const filtered = data.data.filter(s => s.name_ar.includes(q) || (s.name_en && s.name_en.toLowerCase().includes(q.toLowerCase())));
      grid.innerHTML = filtered.length ? filtered.map(s => `
        <a href="${window.SITE_ROOT}/doctors.php?specialty_id=${s.id}" class="bg-white hover:bg-medical-600 hover:text-white rounded-xl shadow-sm hover:shadow-lg p-5 text-center transition specialty-card group border border-gray-50">
          <div class="w-16 h-16 bg-medical-100 dark:bg-medical-900/30 group-hover:bg-white/20 rounded-full flex items-center justify-center mx-auto mb-3 transition">
            <i class="fas ${s.icon || 'fa-stethoscope'} text-2xl text-medical-600 group-hover:text-white"></i>
          </div>
          <h4 class="font-bold">${escapeHtml(s.name_ar)}</h4>
          <p class="text-sm font-semibold mt-2">${formatNumber(s.doctors_count || 0)} طبيب</p>
        </a>
      `).join('') : emptyState('لا توجد تخصصات تطابق البحث', 'fa-stethoscope');
    } catch (e) { grid.innerHTML = emptyState('فشل التحميل', 'fa-exclamation-triangle'); }
  }

  $('#sfilter-q')?.addEventListener('input', () => {
    clearTimeout(window.sf_timeout);
    window.sf_timeout = setTimeout(load, 300);
  });

  load();
}

// ==================== صفحة الصيدليات ====================
async function initPharmaciesPage() {
  await loadGovsInto('#pfilter-gov');
  
  $('#pfilter-gov')?.addEventListener('change', async () => {
    await loadCitiesInto('#pfilter-city', $('#pfilter-gov').value);
  });

  const grid = $('#pharmacies-list');
  if (!grid) return;

  async function load() {
    showSpinner(grid);
    try {
      const qp = new URLSearchParams({
        type: 'pharmacy',
        limit: 24,
        q: $('#pfilter-q')?.value || '',
        governorate_id: $('#pfilter-gov')?.value || '',
        city_id: $('#pfilter-city')?.value || ''
      });
      const { data } = await axios.get(`${API}/hospitals?${qp}`);
      grid.innerHTML = data.data.length ? data.data.map(renderHospitalCard).join('') : emptyState('لا توجد صيدليات تطابق البحث', 'fa-prescription-bottle-medical');
    } catch (e) { grid.innerHTML = emptyState('فشل التحميل'); }
  }

  $('#pfilter-q')?.addEventListener('input', () => {
    clearTimeout(window.pf_timeout);
    window.pf_timeout = setTimeout(load, 400);
  });

  window.applyPharmacyFilters = load;
  window.resetPharmacyFilters = () => {
    ['pfilter-q','pfilter-gov','pfilter-city'].forEach(id => { if($('#'+id)) $('#'+id).value = ''; });
    load();
  };

  load();
}

// ==================== صفحة الطوارئ ====================
async function initEmergencyPage() {
  await loadGovsInto('#efilter-gov');
  
  $('#efilter-gov')?.addEventListener('change', async () => {
    await loadCitiesInto('#efilter-city', $('#efilter-gov').value);
  });

  const grid = $('#emergency-list');
  if (!grid) return;

  async function load() {
    showSpinner(grid);
    try {
      const qp = new URLSearchParams({
        limit: 50,
        q: $('#efilter-q')?.value || '',
        governorate_id: $('#efilter-gov')?.value || '',
        city_id: $('#efilter-city')?.value || '',
        has_emergency: 1
      });
      const { data } = await axios.get(`${API}/hospitals?${qp}`);
      grid.innerHTML = data.data.length ? data.data.map(h => `
        <a href="tel:${escapeHtml(h.emergency_phone || h.phone || '199')}" class="bg-white rounded-xl shadow-md p-5 hover:shadow-xl transition border-r-4 border-red-500">
          <div class="flex items-center justify-between">
            <div class="flex-1 text-right">
              <h4 class="font-bold text-gray-800 mb-1">${escapeHtml(h.name_ar)}</h4>
              <p class="text-xs text-gray-500 mb-2"><i class="fas fa-map-marker-alt"></i> ${escapeHtml(h.governorate_name || '')}${h.city_name ? ' - ' + escapeHtml(h.city_name) : ''}</p>
              <p class="text-lg font-black text-red-600" dir="ltr">${escapeHtml(h.emergency_phone || h.phone || '199')}</p>
            </div>
            <div class="w-12 h-12 bg-red-50 text-red-600 rounded-full flex items-center justify-center">
              <i class="fas fa-phone text-xl"></i>
            </div>
          </div>
        </a>
      `).join('') : emptyState('لا توجد بيانات طوارئ تطابق البحث', 'fa-ambulance');
    } catch (e) { grid.innerHTML = emptyState('فشل تحميل البيانات'); }
  }

  $('#efilter-q')?.addEventListener('input', () => {
    clearTimeout(window.ef_timeout);
    window.ef_timeout = setTimeout(load, 400);
  });

  window.applyEmergencyFilters = load;
  window.resetEmergencyFilters = () => {
    ['efilter-q','efilter-gov','efilter-city'].forEach(id => { if($('#'+id)) $('#'+id).value = ''; });
    load();
  };

  load();
}

// ==================== صفحة المقالات ====================
async function initArticlesPage() {
  const grid = $('#articles-list');
  if (!grid) return;

  let category = '';

  async function load() {
    showSpinner(grid);
    try {
      const qp = new URLSearchParams({
        limit: 20,
        q: $('#afilter-q')?.value || '',
        category: category
      });
      const { data } = await axios.get(`${API}/articles?${qp}`);
      grid.innerHTML = data.data.length ? data.data.map(renderArticleCard).join('') : emptyState('لا توجد مقالات تطابق البحث', 'fa-newspaper');
    } catch (e) { grid.innerHTML = emptyState('فشل التحميل'); }
  }

  $('#afilter-q')?.addEventListener('input', () => {
    clearTimeout(window.af_timeout);
    window.af_timeout = setTimeout(load, 400);
  });

  $$('.cat-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      $$('.cat-btn').forEach(b => b.classList.remove('bg-indigo-50', 'text-indigo-600', 'dark:bg-indigo-600', 'dark:text-white', 'font-bold'));
      btn.classList.add('bg-indigo-50', 'text-indigo-600', 'dark:bg-indigo-600', 'dark:text-white', 'font-bold');
      category = btn.dataset.cat || '';
      load();
    });
  });

  load();
}

async function initArticleDetail() {
  const slug = window.ARTICLE_SLUG || location.pathname.replace(/\/$/, '').split('/').pop();
  const main = $('#article-detail');
  try {
    const { data } = await axios.get(`${API}/articles/${slug}`);
    const a = data.data;
    if (!a) { main.innerHTML = emptyState('المقال غير موجود'); return; }
    
    document.title = `${a.title} - الدليل الطبي اليمني`;
    
    main.innerHTML = `
      <div class="container mx-auto px-4 py-12">
        <div class="max-w-4xl mx-auto bg-white dark:bg-dark-card rounded-3xl shadow-xl overflow-hidden">
          ${a.image ? `<img src="${uploadUrl(a.image)}" class="w-full h-[400px] object-cover" alt="${escapeHtml(a.title)}">` : ''}
          <div class="p-8 md:p-12">
            <div class="flex items-center gap-4 text-sm text-gray-700 dark:text-gray-400 mb-6">
              <span class="bg-medical-100 dark:bg-medical-900 text-medical-600 dark:text-medical-300 px-3 py-1 rounded-full font-bold">${escapeHtml(a.category || 'صحة')}</span>
              <span><i class="far fa-calendar-alt ml-1"></i> ${new Date(a.published_at || a.created_at).toLocaleDateString('ar-EG')}</span>
              <span><i class="far fa-eye ml-1"></i> ${formatNumber(a.views_count)} مشاهدة</span>
            </div>
            <h1 class="text-3xl md:text-4xl font-extrabold mb-8 leading-tight text-gray-900 dark:text-white">${escapeHtml(a.title)}</h1>
            <div class="prose prose-neutral prose-lg dark:prose-invert max-w-none text-black dark:text-gray-200 leading-relaxed">
              ${a.content}
            </div>
          </div>
        </div>
        <div class="mt-8 text-center">
          <a href="${window.SITE_ROOT || '/11'}/articles" class="inline-flex items-center gap-2 text-medical-600 font-bold hover:underline">
            <i class="fas fa-arrow-right"></i> العودة للمقالات
          </a>
        </div>
      </div>
    `;
  } catch (e) {
    main.innerHTML = emptyState('تعذّر تحميل المقال', 'fa-newspaper');
  }
}


// ==================== صفحة تفاصيل المستشفى ====================
async function initHospitalDetail() {
  const id = window.HOSPITAL_ID || location.pathname.replace(/\/$/, '').split('/').pop();
  const main = $('#hospital-detail');
  try {
    const { data } = await axios.get(`${API}/hospitals/${id}`);
    if (!data.data) { main.innerHTML = emptyState('المستشفى غير موجود'); return; }
    const h = data.data;
    const t = HOSPITAL_TYPES[h.type] || HOSPITAL_TYPES.clinic;

    main.innerHTML = `
      <div class="relative overflow-hidden min-h-[350px] flex items-end">
        <div class="absolute inset-0 z-0">
            ${h.cover_image 
                ? `<img src="${uploadUrl(h.cover_image)}" class="w-full h-full object-cover">` 
                : `<div class="w-full h-full bg-gradient-to-br from-medical-700 to-medical-900 flex items-center justify-center"><i class="fas fa-hospital text-[150px] text-white/10"></i></div>`}
            <div class="absolute inset-0 bg-gradient-to-t from-medical-900 via-medical-900/40 to-transparent"></div>
        </div>
        <div class="container mx-auto px-4 pb-12 relative z-10">
          <div class="mx-auto max-w-6xl grid gap-6 lg:grid-cols-[auto_1fr] items-end">
            <div class="w-32 h-32 bg-white rounded-3xl p-1 shadow-2xl flex items-center justify-center shrink-0 overflow-hidden border border-white/20">
              ${h.logo ? `<img src="${uploadUrl(h.logo)}" class="w-full h-full object-cover rounded-[20px]">` : `<i class="fas fa-hospital text-5xl text-medical-200"></i>`}
            </div>
            <div class="space-y-4 text-white">
              <div class="inline-flex flex-wrap items-center gap-3 bg-black/60 dark:bg-slate-950/90 rounded-3xl p-4 shadow-xl border border-white/10">
                <span class="type-badge ${t.cls} shadow-lg">${t.label}</span>
                ${h.is_featured ? `<span class="bg-yellow-400 text-yellow-900 px-3 py-1 rounded-full text-xs font-bold shadow-lg"><i class="fas fa-star"></i> مميز</span>` : ''}
              </div>
              <div class="rounded-[28px] bg-black/55 dark:bg-slate-950/85 backdrop-blur-xl p-6 shadow-2xl border border-white/10">
                <h1 class="text-3xl md:text-5xl font-extrabold mb-3 flex flex-wrap items-center gap-3">
                  ${escapeHtml(h.name_ar)}
                  ${renderVerificationBadge(h.is_verified, h.verification_level, false, true)}
                </h1>
                ${h.name_en ? `<p class="text-white/80 text-lg font-medium" dir="ltr">${escapeHtml(h.name_en)}</p>` : ''}
                <div class="flex items-center gap-5 mt-5 flex-wrap">
                  <div class="flex items-center gap-2 bg-black/20 backdrop-blur-md px-4 py-2 rounded-2xl border border-white/10">
                      ${renderStars(h.rating)}
                      <span class="font-black text-xl">${Number(h.rating || 0).toFixed(1)}</span>
                      <span class="text-white/70 text-sm">(${formatNumber(h.reviews_count || 0)} تقييم)</span>
                  </div>
                  <div class="flex items-center gap-2 text-white/90">
                      <i class="fas fa-eye"></i> <span>${formatNumber(h.views_count || 0)} مشاهدة</span>
                  </div>
                </div>
              </div>
              <div class="flex flex-wrap gap-2">
                ${h.phone ? `<a href="tel:${escapeHtml(h.phone)}" class="bg-white text-medical-700 px-6 py-3 rounded-2xl font-bold shadow-xl hover:scale-105 transition transform active:scale-95"><i class="fas fa-phone ml-1"></i> اتصال</a>` : ''}
                <button id="addFavBtn" class="bg-white/20 hover:bg-white/30 text-white px-5 py-3 rounded-2xl font-semibold backdrop-blur-md transition border border-white/20"><i class="${h.is_favorite ? 'fas text-red-500' : 'far'} fa-heart"></i></button>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="container mx-auto px-4 py-8 grid lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">
          <div class="detail-section">
            <h2 class="text-xl font-bold mb-4 text-medical-700 dark:text-medical-300"><i class="fas fa-info-circle ml-1"></i> معلومات عامة</h2>
            ${h.description ? `<p class="text-gray-700 dark:text-gray-300 leading-relaxed mb-4">${escapeHtml(h.description)}</p>` : ''}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              ${h.governorate_name ? `<div class="flex items-start gap-3"><i class="fas fa-map-marker-alt text-medical-600 mt-1 w-5"></i><div><div class="text-xs text-gray-500">المحافظة</div><div class="font-semibold">${escapeHtml(h.governorate_name)}${h.city_name ? ' - ' + escapeHtml(h.city_name) : ''}</div></div></div>` : ''}
              ${h.area ? `<div class="flex items-start gap-3"><i class="fas fa-location-dot text-medical-600 mt-1 w-5"></i><div><div class="text-xs text-gray-500">المنطقة</div><div class="font-semibold">${escapeHtml(h.area)}</div></div></div>` : ''}
              ${h.address ? `<div class="flex items-start gap-3 md:col-span-2"><i class="fas fa-road text-medical-600 mt-1 w-5"></i><div><div class="text-xs text-gray-500">العنوان</div><div class="font-semibold">${escapeHtml(h.address)}</div></div></div>` : ''}
              ${h.phone ? `<div class="flex items-start gap-3"><i class="fas fa-phone text-medical-600 mt-1 w-5"></i><div><div class="text-xs text-gray-500">الهاتف</div><div class="font-semibold" dir="ltr">${escapeHtml(h.phone)}</div></div></div>` : ''}
              ${h.emergency_phone ? `<div class="flex items-start gap-3"><i class="fas fa-ambulance text-red-600 mt-1 w-5"></i><div><div class="text-xs text-gray-500">طوارئ</div><div class="font-semibold text-red-600" dir="ltr">${escapeHtml(h.emergency_phone)}</div></div></div>` : ''}
              ${h.email ? `<div class="flex items-start gap-3"><i class="fas fa-envelope text-medical-600 mt-1 w-5"></i><div><div class="text-xs text-gray-500">البريد</div><div class="font-semibold" dir="ltr">${escapeHtml(h.email)}</div></div></div>` : ''}
              ${h.website ? `<div class="flex items-start gap-3"><i class="fas fa-globe text-medical-600 mt-1 w-5"></i><div><div class="text-xs text-gray-500">الموقع</div><a href="${escapeHtml(h.website)}" target="_blank" class="font-semibold text-medical-600">${escapeHtml(h.website)}</a></div></div>` : ''}
            </div>
          </div>

          ${data.doctors && data.doctors.length ? `
            <div class="detail-section">
              <h2 class="text-xl font-bold mb-4 text-medical-700 dark:text-medical-300"><i class="fas fa-user-md ml-1"></i> أطباء المستشفى (${data.doctors.length})</h2>
              <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">${data.doctors.map(renderDoctorCard).join('')}</div>
            </div>
          ` : ''}

          <div class="detail-section">
            <div class="flex items-center justify-between mb-4">
              <h2 class="text-xl font-bold text-medical-700 dark:text-medical-300"><i class="fas fa-star ml-1"></i> التقييمات (${data.reviews?.length || 0})</h2>
              <button id="addReviewBtn" class="text-sm bg-medical-600 hover:bg-medical-700 text-white px-4 py-2 rounded-lg"><i class="fas fa-plus ml-1"></i> أضف تقييمك</button>
            </div>
            ${(data.reviews && data.reviews.length) ? data.reviews.map(r => `
              <div class="border-b dark:border-dark-border py-3 last:border-0">
                <div class="flex items-center justify-between mb-1">
                  <div class="font-semibold">${escapeHtml(r.fullname || 'مستخدم')}</div>
                  <div class="text-xs text-gray-500">${new Date(r.created_at).toLocaleDateString('ar-EG')}</div>
                </div>
                <div class="mb-2">${renderStars(r.rating)}</div>
                ${r.title ? `<div class="font-semibold text-sm mb-1">${escapeHtml(r.title)}</div>` : ''}
                ${r.comment ? `<p class="text-sm text-gray-600 dark:text-gray-400">${escapeHtml(r.comment)}</p>` : ''}
              </div>
            `).join('') : `<p class="text-center text-gray-500 py-6">لا توجد تقييمات بعد. كن أول من يقيّم!</p>`}
          </div>
        </div>

        <aside class="space-y-4">
          <div class="detail-section">
            <h3 class="font-bold mb-3 text-medical-700 dark:text-medical-300">الخدمات المتوفرة</h3>
            <div class="flex flex-wrap gap-2 mb-6">
              ${h.has_emergency ? `<span class="text-sm bg-red-100 dark:bg-red-900 text-red-800 dark:text-red-100 px-3 py-2 rounded font-bold inline-flex items-center gap-2"><i class="fas fa-ambulance"></i> طوارئ</span>` : ''}
              ${h.has_pharmacy ? `<span class="text-sm bg-emerald-100 dark:bg-emerald-900 text-emerald-800 dark:text-emerald-100 px-3 py-2 rounded font-bold inline-flex items-center gap-2"><i class="fas fa-prescription-bottle-medical"></i> صيدلية</span>` : ''}
              ${h.has_lab ? `<span class="text-sm bg-indigo-100 dark:bg-indigo-900 text-indigo-800 dark:text-indigo-100 px-3 py-2 rounded font-bold inline-flex items-center gap-2"><i class="fas fa-microscope"></i> مختبر</span>` : ''}
              ${h.beds_count > 0 ? `<span class="text-sm bg-blue-100 dark:bg-blue-900 text-blue-800 dark:text-blue-100 px-3 py-2 rounded font-bold inline-flex items-center gap-2"><i class="fas fa-bed"></i> ${h.beds_count} سرير</span>` : ''}
              ${h.type === 'radiology' ? `<span class="text-sm bg-blue-100 dark:bg-blue-900 text-blue-800 dark:text-blue-100 px-3 py-2 rounded font-bold inline-flex items-center gap-2"><i class="fas fa-x-ray"></i> مركز أشعة</span>` : ''}
              ${h.type === 'dental' ? `<span class="text-sm bg-cyan-100 dark:bg-cyan-900 text-cyan-800 dark:text-cyan-100 px-3 py-2 rounded font-bold inline-flex items-center gap-2"><i class="fas fa-tooth"></i> طب أسنان</span>` : ''}
              ${h.type === 'physio' ? `<span class="text-sm bg-orange-100 dark:bg-orange-900 text-orange-800 dark:text-orange-100 px-3 py-2 rounded font-bold inline-flex items-center gap-2"><i class="fas fa-walking"></i> علاج طبيعي</span>` : ''}
            </div>

            <h3 class="font-bold mb-3 text-medical-700 dark:text-medical-300">إجراءات سريعة</h3>
            <div class="space-y-2">
              ${h.phone ? `<a href="tel:${escapeHtml(h.phone)}" class="flex items-center gap-2 p-3 bg-medical-50 dark:bg-medical-900/30 hover:bg-medical-100 rounded-lg"><i class="fas fa-phone text-medical-600"></i> الاتصال</a>` : ''}
              ${h.emergency_phone ? `<a href="tel:${escapeHtml(h.emergency_phone)}" class="flex items-center gap-2 p-3 bg-red-50 dark:bg-red-900/30 hover:bg-red-100 rounded-lg"><i class="fas fa-ambulance text-red-600"></i> طوارئ</a>` : ''}
              ${h.email ? `<a href="mailto:${escapeHtml(h.email)}" class="flex items-center gap-2 p-3 bg-gray-50 dark:bg-gray-800 hover:bg-gray-100 rounded-lg"><i class="fas fa-envelope text-gray-600"></i> راسل بالبريد</a>` : ''}
              <button onclick="window.print()" class="w-full text-right flex items-center gap-2 p-3 bg-medical-50 hover:bg-medical-100 text-medical-700 rounded-lg transition"><i class="fas fa-print"></i> طباعة التقرير</button>
              <button onclick="navigator.share?.({title: document.title, url: location.href})" class="w-full text-right flex items-center gap-2 p-3 bg-health-50 hover:bg-health-100 text-health-700 rounded-lg transition"><i class="fas fa-share-alt"></i> مشاركة الرابط</button>
            </div>
          </div>
        </aside>
      </div>
    `;

    $('#addFavBtn')?.addEventListener('click', () => addToFavorites({ hospital_id: h.id }));
    $('#addReviewBtn')?.addEventListener('click', () => showReviewModal({ hospital_id: h.id }));
  } catch (e) {
    main.innerHTML = emptyState('لم يتم العثور على المستشفى', 'fa-hospital');
  }
}

// ==================== صفحة تفاصيل الطبيب ====================
async function initDoctorDetail() {
  const id = window.DOCTOR_ID || location.pathname.replace(/\/$/, '').split('/').pop();
  const main = $('#doctor-detail');
  try {
    const { data } = await axios.get(`${API}/doctors/${id}`);
    if (!data.data) { main.innerHTML = emptyState('الطبيب غير موجود'); return; }
    const d = data.data;
    main.innerHTML = `
      <div class="relative overflow-hidden min-h-[350px] flex items-end">
        <div class="absolute inset-0 z-0">
            ${d.cover_image 
                ? `<img src="${uploadUrl(d.cover_image)}" class="w-full h-full object-cover">` 
                : `<div class="w-full h-full bg-gradient-to-br from-health-700 to-health-900 flex items-center justify-center"><i class="fas fa-user-md text-[150px] text-white/10"></i></div>`}
            <div class="absolute inset-0 bg-gradient-to-t from-health-900 via-health-900/40 to-transparent"></div>
        </div>
        <div class="container mx-auto px-4 pb-12 relative z-10">
          <div class="mx-auto max-w-6xl grid gap-6 lg:grid-cols-[auto_1fr] items-end">
            <div class="w-32 h-32 bg-white rounded-full p-1 shadow-2xl flex items-center justify-center shrink-0 overflow-hidden border-4 border-white/20">
                ${d.image ? `<img src="${uploadUrl(d.image)}" class="w-full h-full object-cover">` : `<i class="fas fa-user-md text-5xl text-health-200"></i>`}
            </div>
            <div class="space-y-4 text-white">
              <div class="inline-flex flex-wrap items-center gap-3 bg-slate-900/70 dark:bg-slate-950/90 rounded-3xl p-4 shadow-lg">
                <span class="type-badge type-clinic shadow-lg"><i class="fas ${d.specialty_icon || 'fa-stethoscope'}"></i> ${escapeHtml(d.specialty_name || 'طبيب')}</span>
                ${d.is_featured ? `<span class="bg-yellow-400 text-yellow-900 px-3 py-1 rounded-full text-xs font-bold shadow-lg"><i class="fas fa-star"></i> طبيب مميز</span>` : ''}
              </div>
              <div class="rounded-[28px] bg-slate-900/60 dark:bg-slate-950/90 text-white backdrop-blur-xl p-6 shadow-2xl">
                <h1 class="text-3xl md:text-5xl font-extrabold mb-3 flex flex-wrap items-center gap-3">
                  ${escapeHtml(d.fullname_ar)}
                  ${renderVerificationBadge(d.is_verified, d.verification_level, false, true)}
                </h1>
                ${d.fullname_en ? `<p class="text-white/80 text-lg font-medium" dir="ltr">${escapeHtml(d.fullname_en)}</p>` : ''}
                <div class="flex flex-wrap gap-3 mt-5">
                  <div class="flex items-center gap-2 bg-black/20 backdrop-blur-md px-4 py-2 rounded-2xl border border-white/10">
                      ${renderStars(d.rating)}
                      <span class="font-black text-xl">${Number(d.rating || 0).toFixed(1)}</span>
                      <span class="text-white/70 text-sm">(${formatNumber(d.reviews_count || 0)} تقييم)</span>
                  </div>
                  <div class="flex items-center gap-2 bg-black/20 backdrop-blur-md px-4 py-2 rounded-2xl border border-white/10">
                      <i class="fas fa-briefcase"></i> <span>${d.experience_years || 0} سنة خبرة</span>
                  </div>
                </div>
              </div>
              <div class="flex flex-wrap gap-3">
                <button id="bookBtn" class="inline-flex items-center gap-2 bg-yellow-400 text-yellow-900 px-5 py-3 rounded-2xl font-bold shadow-xl hover:scale-105 transition transform active:scale-95"><i class="fas fa-calendar-plus ml-1"></i> احجز موعد</button>
                <button id="addFavBtn" class="inline-flex items-center gap-2 bg-white/15 hover:bg-white/25 text-white px-5 py-3 rounded-2xl font-semibold backdrop-blur-md transition border border-white/20"><i class="${d.is_favorite ? 'fas text-red-500' : 'far'} fa-heart"></i> المفضلة</button>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="container mx-auto px-4 py-8 grid lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">
          <div class="detail-section">
            <h2 class="text-xl font-bold mb-4 text-health-700 dark:text-health-300"><i class="fas fa-info-circle ml-1"></i> نبذة عن الطبيب</h2>
            ${d.bio ? `<p class="text-gray-700 dark:text-gray-300 leading-relaxed mb-4">${escapeHtml(d.bio)}</p>` : '<p class="text-gray-500">لا يوجد وصف.</p>'}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-4">
              ${d.degree ? `<div class="flex items-start gap-3"><i class="fas fa-graduation-cap text-health-600 mt-1 w-5"></i><div><div class="text-xs text-gray-500">المؤهل</div><div class="font-semibold">${escapeHtml(d.degree)}</div></div></div>` : ''}
              ${d.hospital_name ? `<div class="flex items-start gap-3"><i class="fas fa-hospital text-health-600 mt-1 w-5"></i><div><div class="text-xs text-gray-500">المستشفى</div><a href="/hospitals/${d.hospital_id_ref}" class="font-semibold text-medical-600">${escapeHtml(d.hospital_name)}</a></div></div>` : ''}
              ${d.governorate_name ? `<div class="flex items-start gap-3"><i class="fas fa-map-marker-alt text-health-600 mt-1 w-5"></i><div><div class="text-xs text-gray-500">المحافظة</div><div class="font-semibold">${escapeHtml(d.governorate_name)}${d.city_name ? ' - ' + escapeHtml(d.city_name) : ''}</div></div></div>` : ''}
              ${d.phone ? `<div class="flex items-start gap-3"><i class="fas fa-phone text-health-600 mt-1 w-5"></i><div><div class="text-xs text-gray-500">الهاتف</div><div class="font-semibold" dir="ltr">${escapeHtml(d.phone)}</div></div></div>` : ''}
              ${d.consultation_fee ? `<div class="flex items-start gap-3"><i class="fas fa-money-bill text-health-600 mt-1 w-5"></i><div><div class="text-xs text-gray-500">سعر الكشف</div><div class="font-semibold text-health-600">${formatNumber(d.consultation_fee)} ريال</div></div></div>` : ''}
            </div>
          </div>

          <div class="detail-section">
            <div class="flex items-center justify-between mb-4">
              <h2 class="text-xl font-bold text-health-700 dark:text-health-300"><i class="fas fa-star ml-1"></i> التقييمات (${data.reviews?.length || 0})</h2>
              <button id="addReviewBtn" class="text-sm bg-health-600 hover:bg-health-700 text-white px-4 py-2 rounded-lg"><i class="fas fa-plus ml-1"></i> قيّم الطبيب</button>
            </div>
            ${(data.reviews && data.reviews.length) ? data.reviews.map(r => `
              <div class="border-b dark:border-dark-border py-3 last:border-0">
                <div class="flex items-center justify-between mb-1">
                  <div class="font-semibold">${escapeHtml(r.fullname || 'مستخدم')}</div>
                  <div class="text-xs text-gray-500">${new Date(r.created_at).toLocaleDateString('ar-EG')}</div>
                </div>
                <div class="mb-2">${renderStars(r.rating)}</div>
                ${r.comment ? `<p class="text-sm text-gray-600 dark:text-gray-400">${escapeHtml(r.comment)}</p>` : ''}
              </div>
            `).join('') : `<p class="text-center text-gray-500 py-6">لا توجد تقييمات بعد.</p>`}
          </div>
        </div>

        <aside class="space-y-4">
          <div class="detail-section bg-gradient-to-br from-health-50 to-medical-50 dark:from-health-900/30 dark:to-medical-900/30">
            <h3 class="font-bold mb-3 text-health-700 dark:text-health-300">احجز موعدًا الآن</h3>
            <p class="text-sm text-gray-600 dark:text-gray-400 mb-3">احجز موعدك بسهولة وسوف يتم التواصل معك للتأكيد.</p>
            <button onclick="document.getElementById('bookBtn').click()" class="w-full bg-health-600 hover:bg-health-700 text-white py-3 rounded-xl font-bold"><i class="fas fa-calendar-plus ml-1"></i> احجز موعد</button>
          </div>
          ${d.phone ? `<a href="tel:${escapeHtml(d.phone)}" class="block bg-white dark:bg-dark-card detail-section text-center hover:shadow-lg"><i class="fas fa-phone text-3xl text-medical-600 mb-2"></i><div class="font-semibold">للتواصل المباشر</div><div class="text-sm text-gray-500" dir="ltr">${escapeHtml(d.phone)}</div></a>` : ''}
        </aside>
      </div>
    `;
    $('#bookBtn')?.addEventListener('click', () => showBookingModal(d));
    $('#addFavBtn')?.addEventListener('click', () => addToFavorites({ doctor_id: d.id }));
    $('#addReviewBtn')?.addEventListener('click', () => showReviewModal({ doctor_id: d.id }));
  } catch (e) {
    main.innerHTML = emptyState('لم يتم العثور على الطبيب', 'fa-user-md');
  }
}

// ==================== Modal عام للموقع ====================
function openPublicModal(html) {
  closePublicModal();
  const ov = document.createElement('div');
  ov.className = 'modal-overlay';
  ov.innerHTML = `<div class="modal-content">${html}</div>`;
  document.body.appendChild(ov);
  ov.addEventListener('click', e => { if (e.target === ov) closePublicModal(); });
}
function closePublicModal() { document.querySelector('.modal-overlay')?.remove(); }
window.closePublicModal = closePublicModal;

// ==================== Modal التقييم ====================
function showReviewModal({ hospital_id, doctor_id }) {
  if (!getToken()) {
    toast('يجب تسجيل الدخول أولاً', 'warning');
    setTimeout(() => {
      const root = window.SITE_ROOT || '';
      location.href = root + '/login.php';
    }, 1500);
    return;
  }
  openPublicModal(`
    <div class="flex justify-between items-center mb-4">
      <h3 class="text-xl font-bold">إضافة تقييم</h3>
      <button onclick="closePublicModal()" class="text-gray-500 hover:text-red-600 text-2xl"><i class="fas fa-times"></i></button>
    </div>
    <form id="reviewForm" class="space-y-4">
      <div>
        <label class="block text-sm font-semibold mb-2">التقييم العام</label>
        <div id="rating-stars" class="flex gap-1 text-3xl text-gray-300 cursor-pointer">
          ${[1,2,3,4,5].map(i => `<i data-r="${i}" class="far fa-star hover:text-yellow-400"></i>`).join('')}
        </div>
        <input type="hidden" name="rating" value="0" required />
      </div>
      <div>
        <label class="block text-sm font-semibold mb-1">عنوان التقييم</label>
        <input name="title" class="w-full px-3 py-2 border rounded-lg" placeholder="مثلاً: تجربة ممتازة" />
      </div>
      <div>
        <label class="block text-sm font-semibold mb-1">التعليق</label>
        <textarea name="comment" rows="4" class="w-full px-3 py-2 border rounded-lg" placeholder="شارك تجربتك..."></textarea>
      </div>
      <button type="submit" class="w-full bg-medical-600 hover:bg-medical-700 text-white py-3 rounded-lg font-semibold"><i class="fas fa-paper-plane ml-1"></i> إرسال التقييم</button>
    </form>
  `);
  let r = 0;
  document.querySelectorAll('#rating-stars i').forEach(s => {
    s.addEventListener('click', () => {
      r = parseInt(s.dataset.r);
      document.querySelectorAll('#rating-stars i').forEach((x, i) => {
        x.classList.toggle('fas', i < r);
        x.classList.toggle('far', i >= r);
        x.classList.toggle('text-yellow-400', i < r);
        x.classList.toggle('text-gray-300', i >= r);
      });
      const rInput = document.querySelector('input[name=rating]');
      if (rInput) rInput.value = r;
    });
  });
  document.getElementById('reviewForm')?.addEventListener('submit', async e => {
    e.preventDefault();
    if (r < 1) { toast('اختر تقييمًا من 1 إلى 5 نجوم', 'error'); return; }
    const f = new FormData(e.target);
    try {
      await axios.post(`${API}/reviews`, { hospital_id, doctor_id, rating: r, title: f.get('title'), comment: f.get('comment') });
      toast('شكراً لتقييمك!', 'success');
      closePublicModal();
      setTimeout(() => location.reload(), 800);
    } catch (err) { toast(err.response?.data?.error || 'فشل الإرسال', 'error'); }
  });
}

// ==================== Modal الحجز ====================
function showBookingModal(doctor) {
  if (!getToken()) {
    toast('يجب تسجيل الدخول أولاً', 'warning');
    setTimeout(() => {
      const root = window.SITE_ROOT || '';
      location.href = root + '/login.php';
    }, 1500);
    return;
  }
  const today = new Date().toISOString().split('T')[0];
  openPublicModal(`
    <div class="flex justify-between items-center mb-4">
      <h3 class="text-xl font-bold">حجز موعد - ${escapeHtml(doctor.fullname_ar)}</h3>
      <button onclick="closePublicModal()" class="text-gray-500 hover:text-red-600 text-2xl"><i class="fas fa-times"></i></button>
    </div>
    <form id="bookForm" class="space-y-3">
      <div>
        <label class="block text-sm font-semibold mb-1">اسم المريض</label>
        <input name="patient_name" required class="w-full px-3 py-2 border rounded-lg" />
      </div>
      <div>
        <label class="block text-sm font-semibold mb-1">رقم الجوال</label>
        <input name="patient_phone" required class="w-full px-3 py-2 border rounded-lg" placeholder="+967..." />
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-sm font-semibold mb-1">التاريخ</label>
          <input type="date" name="appointment_date" min="${today}" required class="w-full px-3 py-2 border rounded-lg" />
        </div>
        <div>
          <label class="block text-sm font-semibold mb-1">الوقت</label>
          <input type="time" name="appointment_time" required class="w-full px-3 py-2 border rounded-lg" />
        </div>
      </div>
      <div>
        <label class="block text-sm font-semibold mb-1">ملاحظات</label>
        <textarea name="notes" rows="2" class="w-full px-3 py-2 border rounded-lg"></textarea>
      </div>
      <button type="submit" class="w-full bg-health-600 hover:bg-health-700 text-white py-3 rounded-lg font-semibold"><i class="fas fa-calendar-check ml-1"></i> تأكيد الحجز</button>
    </form>
  `);
  document.getElementById('bookForm')?.addEventListener('submit', async e => {
    e.preventDefault();
    const f = new FormData(e.target);
    try {
      await axios.post(`${API}/appointments`, {
        doctor_id: doctor.id,
        hospital_id: doctor.hospital_id || null,
        patient_name: f.get('patient_name'),
        patient_phone: f.get('patient_phone'),
        appointment_date: f.get('appointment_date'),
        appointment_time: f.get('appointment_time'),
        notes: f.get('notes'),
      });
      toast('تم تقديم طلب الحجز بنجاح!', 'success');
      closePublicModal();
    } catch (err) { toast(err.response?.data?.error || 'فشل الحجز', 'error'); }
  });
}

// ==================== المفضلة ====================
async function addToFavorites({ hospital_id, doctor_id }) {
  if (!getToken()) { toast('يجب تسجيل الدخول أولاً', 'warning'); setTimeout(() => {
    const root = window.SITE_ROOT || '';
    location.href = root + '/login.php';
  }, 1200); return; }
  try {
    const res = await axios.post(`${API}/favorites`, { hospital_id, doctor_id });
    toast(res.data.message || 'تمت العملية', 'success');
    const favBtnIcon = document.querySelector('#addFavBtn i');
    if (favBtnIcon) {
      if (res.data.action === 'added') {
        favBtnIcon.classList.remove('far');
        favBtnIcon.classList.add('fas', 'text-red-500');
      } else {
        favBtnIcon.classList.remove('fas', 'text-red-500');
        favBtnIcon.classList.add('far');
      }
    }
  } catch (e) { toast(e.response?.data?.error || 'فشل', 'error'); }
}

async function showFavoritesModal() {
  try {
    const { data } = await axios.get(`${API}/favorites`);
    const items = data.data || [];
    openPublicModal(`
      <div class="flex justify-between items-center mb-4">
        <h3 class="text-xl font-bold"><i class="fas fa-heart text-red-500 ml-1"></i> المفضلة</h3>
        <button onclick="closePublicModal()" class="text-gray-500 hover:text-red-600 text-2xl"><i class="fas fa-times"></i></button>
      </div>
      ${items.length === 0 ? '<p class="text-center text-gray-500 py-6">لا توجد عناصر في المفضلة</p>' :
        '<div class="space-y-2">' + items.map(f => `
          <a href="${f.hospital_id ? '/hospitals/' + f.hospital_id : '/doctors/' + f.doctor_id}" class="block p-3 bg-gray-50 dark:bg-gray-800 hover:bg-medical-50 rounded-lg">
            <div class="flex items-center gap-3">
              <i class="fas ${f.hospital_id ? 'fa-hospital text-medical-600' : 'fa-user-md text-health-600'} text-2xl"></i>
              <div class="flex-1">
                <div class="font-semibold">${escapeHtml(f.hospital_name || f.doctor_name)}</div>
                <div class="text-xs text-gray-500">${escapeHtml(f.specialty_name || '')}</div>
              </div>
              <span class="text-sm">${renderStars(f.hospital_rating || f.doctor_rating)}</span>
            </div>
          </a>
        `).join('') + '</div>'}
    `);
  } catch (e) { toast('فشل التحميل', 'error'); }
}

async function showMyReviewsModal() {
  openPublicModal(`
    <div class="flex justify-between items-center mb-4">
      <h3 class="text-xl font-bold"><i class="fas fa-star text-yellow-500 ml-1"></i> تقييماتي</h3>
      <button onclick="closePublicModal()" class="text-gray-500 hover:text-red-600 text-2xl"><i class="fas fa-times"></i></button>
    </div>
    <p class="text-gray-500 text-center py-6">قم بزيارة صفحات المستشفيات/الأطباء لمشاهدة وإضافة تقييماتك.</p>
  `);
}

async function showMyAppointmentsModal() {
  openPublicModal(`
    <div class="flex justify-between items-center mb-4">
      <h3 class="text-xl font-bold"><i class="fas fa-calendar text-blue-500 ml-1"></i> مواعيدي</h3>
      <button onclick="closePublicModal()" class="text-gray-500 hover:text-red-600 text-2xl"><i class="fas fa-times"></i></button>
    </div>
    <p class="text-gray-500 text-center py-6">سيتم عرض مواعيدك هنا قريبًا.</p>
  `);
}

// ==================== صفحة تسجيل الدخول ====================
function initLoginPage() {
  const form = $('#loginForm'); if (!form) return;
  form.addEventListener('submit', async e => {
    e.preventDefault();
    const f = new FormData(form);
    const msg = $('#login-message');
    msg.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري التحقق...';
    msg.className = 'text-center text-sm text-gray-500';
    try {
      const { data } = await axios.post(`${API}/auth/login`, { email: f.get('email'), password: f.get('password') });
      setAuth(data.token, data.user);
      msg.innerHTML = '<i class="fas fa-check-circle"></i> نجح الدخول، جاري التحويل...';
      msg.className = 'text-center text-sm text-green-600';
      setTimeout(() => {
        const root = window.SITE_ROOT || '';
        if (['admin','super_admin'].includes(data.user.role)) location.href = root + '/admin';
        else if (['doctor','hospital'].includes(data.user.role)) location.href = root + '/dashboard';
        else location.href = root + '/';
      }, 800);
    } catch (e) {
      msg.innerHTML = '<i class="fas fa-exclamation-circle"></i> ' + (e.response?.data?.error || 'فشل الدخول');
      msg.className = 'text-center text-sm text-red-600';
    }
  });
}

// ==================== صفحة التسجيل ====================
function initRegisterPage() {
  const form = $('#registerForm'); if (!form) return;
  form.addEventListener('submit', async e => {
    e.preventDefault();
    const f = new FormData(form);
    const msg = $('#register-message');
    msg.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الإرسال...';
    msg.className = 'text-center text-sm text-gray-500';
    try {
      const { data } = await axios.post(`${API}/auth/register`, {
        fullname: f.get('fullname'), email: f.get('email'),
        phone: f.get('phone'), password: f.get('password'), role: f.get('role'),
      });
      setAuth(data.token, data.user);
      msg.innerHTML = '<i class="fas fa-check-circle"></i> ' + data.message;
      msg.className = 'text-center text-sm text-green-600';
      setTimeout(() => {
        const root = window.SITE_ROOT || '';
        location.href = root + '/';
      }, 1200);
    } catch (e) {
      msg.innerHTML = '<i class="fas fa-exclamation-circle"></i> ' + (e.response?.data?.error || 'فشل التسجيل');
      msg.className = 'text-center text-sm text-red-600';
    }
  });
}

// ==================== لوحة الإدارة ====================
async function initAdminPage() {
  const user = getUser();
  const reqBox = $('#admin-login-required');
  const content = $('#admin-content');
  if (!user || !['admin','super_admin'].includes(user.role)) {
    reqBox?.classList.remove('hidden');
    content?.classList.add('hidden');
    return;
  }
  reqBox?.classList.add('hidden');
  content?.classList.remove('hidden');

  // الإحصائيات
  try {
    const { data } = await axios.get(`${API}/admin/stats`);
    $('#admin-stats').innerHTML = [
      { label: 'المستخدمون', val: data.users, icon: 'fa-users', color: 'medical' },
      { label: 'المستشفيات', val: data.hospitals, icon: 'fa-hospital', color: 'health' },
      { label: 'الأطباء', val: data.doctors, icon: 'fa-user-md', color: 'yellow' },
      { label: 'بانتظار الموافقة', val: (data.pending_hospitals || 0) + (data.pending_doctors || 0), icon: 'fa-clock', color: 'red' },
      { label: 'التقييمات', val: data.reviews, icon: 'fa-star', color: 'purple' },
      { label: 'المواعيد', val: data.appointments, icon: 'fa-calendar', color: 'blue' },
    ].map(c => `
      <div class="bg-white dark:bg-dark-card rounded-2xl shadow-md p-5">
        <div class="flex items-center justify-between">
          <div>
            <div class="text-3xl font-bold">${formatNumber(c.val || 0)}</div>
            <div class="text-sm text-gray-500 mt-1">${c.label}</div>
          </div>
          <div class="w-12 h-12 bg-${c.color === 'medical' ? 'blue' : c.color}-100 dark:bg-${c.color === 'medical' ? 'blue' : c.color}-900/30 text-${c.color === 'medical' ? 'blue' : c.color}-600 rounded-full flex items-center justify-center">
            <i class="fas ${c.icon} text-xl"></i>
          </div>
        </div>
      </div>
    `).join('');
  } catch (e) { console.error(e); }

  switchAdminTab('overview');
}

window.switchAdminTab = function(tab) {
  $$('.admin-tab').forEach(b => {
    const active = b.dataset.tab === tab;
    b.classList.toggle('border-medical-600', active);
    b.classList.toggle('text-medical-600', active);
    b.classList.toggle('border-transparent', !active);
  });
  const c = $('#admin-tab-content');
  showSpinner(c);
  if (tab === 'overview') loadAdminOverview();
  else if (tab === 'users') loadAdminUsers();
  else if (tab === 'hospitals') loadAdminHospitals();
  else if (tab === 'doctors') loadAdminDoctors();
  else if (tab === 'add') loadAdminAdd();
};

async function loadAdminOverview() {
  $('#admin-tab-content').innerHTML = `
    <h3 class="text-lg font-bold mb-3">نظرة عامة</h3>
    <p class="text-gray-600 dark:text-gray-400">مرحبًا بك في لوحة التحكم. استخدم التبويبات أعلاه لإدارة المنصة.</p>
    <div class="grid md:grid-cols-2 gap-4 mt-6">
      <a href="/" target="_blank" class="block p-4 bg-medical-50 dark:bg-medical-900/30 rounded-xl hover:shadow-lg"><i class="fas fa-external-link-alt"></i> عرض الموقع</a>
      <a href="/api/stats" target="_blank" class="block p-4 bg-health-50 dark:bg-health-900/30 rounded-xl hover:shadow-lg"><i class="fas fa-chart-bar"></i> إحصائيات API</a>
    </div>
  `;
}

async function loadAdminUsers() {
  try {
    const { data } = await axios.get(`${API}/admin/users`);
    const c = $('#admin-tab-content');
    c.innerHTML = `
      <h3 class="text-lg font-bold mb-3">المستخدمون (${data.data.length})</h3>
      <div class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead class="bg-gray-50 dark:bg-gray-800">
            <tr>
              <th class="p-3 text-right">الاسم</th>
              <th class="p-3 text-right">البريد</th>
              <th class="p-3 text-right">الدور</th>
              <th class="p-3 text-right">الحالة</th>
              <th class="p-3"></th>
            </tr>
          </thead>
          <tbody>
            ${data.data.map(u => `
              <tr class="border-t dark:border-dark-border hover:bg-gray-50 transition">
                <td class="p-3">
                    <div class="flex items-center gap-3">
                        <img src="${u.avatar ? uploadUrl(u.avatar) : (window.SITE_ROOT || '/11') + '/assets/img/default-avatar.png'}" class="w-10 h-10 rounded-xl object-cover bg-gray-100">
                        <div class="font-semibold">${escapeHtml(u.fullname)}</div>
                    </div>
                </td>
                <td class="p-3" dir="ltr">${escapeHtml(u.email)}</td>
                <td class="p-3"><span class="badge badge-clinic">${escapeHtml(u.role)}</span></td>
                <td class="p-3"><span class="badge ${u.status === 'active' ? 'badge-private' : 'badge-pharmacy'}">${escapeHtml(u.status)}</span></td>
                <td class="p-3 text-left">
                  ${u.status === 'active'
                    ? `<button onclick="updateUserStatus(${u.id},'suspended')" class="text-red-500 hover:text-red-700"><i class="fas fa-ban"></i> تعطيل</button>`
                    : `<button onclick="updateUserStatus(${u.id},'active')" class="text-green-500 hover:text-green-700"><i class="fas fa-check"></i> تفعيل</button>`}
                </td>
              </tr>
            `).join('')}
          </tbody>
        </table>
      </div>
    `;
  } catch (e) { $('#admin-tab-content').innerHTML = emptyState('فشل التحميل'); }
}

window.updateUserStatus = async function(id, status) {
  try {
    await axios.put(`${API}/admin/users/${id}`, { status });
    toast('تم التحديث', 'success');
    loadAdminUsers();
  } catch (e) { toast('فشل', 'error'); }
};

async function loadAdminHospitals() {
  try {
    const { data } = await axios.get(`${API}/hospitals?limit=100`);
    const c = $('#admin-tab-content');
    c.innerHTML = `
      <h3 class="text-lg font-bold mb-3">المستشفيات (${data.pagination.total})</h3>
      <div class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead class="bg-gray-50 dark:bg-gray-800">
            <tr><th class="p-3 text-right">الاسم</th><th class="p-3 text-right">النوع</th><th class="p-3 text-right">المحافظة</th><th class="p-3 text-right">التقييم</th><th class="p-3"></th></tr>
          </thead>
          <tbody>
            ${data.data.map(h => `
              <tr class="border-t dark:border-dark-border hover:bg-gray-50 transition">
                <td class="p-3">
                    <div class="flex items-center gap-3">
                        <img src="${h.logo ? uploadUrl(h.logo) : (window.SITE_ROOT || '/11') + '/assets/img/default-hosp.png'}" class="w-10 h-10 rounded-lg object-cover bg-gray-50">
                        <a href="/hospitals/${h.id}" target="_blank" class="font-semibold text-medical-600 hover:underline">${escapeHtml(h.name_ar)}</a>
                    </div>
                </td>
                <td class="p-3">${HOSPITAL_TYPES[h.type]?.label || h.type}</td>
                <td class="p-3">${escapeHtml(h.governorate_name || '')}</td>
                <td class="p-3">${renderStars(h.rating)} <span class="text-xs">(${h.reviews_count || 0})</span></td>
                <td class="p-3 text-left"><button onclick="deleteHospital(${h.id})" class="text-red-500 hover:text-red-700"><i class="fas fa-trash"></i></button></td>
              </tr>
            `).join('')}
          </tbody>
        </table>
      </div>
    `;
  } catch (e) { $('#admin-tab-content').innerHTML = emptyState('فشل التحميل'); }
}

window.deleteHospital = async function(id) {
  if (!confirm('هل أنت متأكد من الحذف؟')) return;
  try { await axios.delete(`${API}/admin/hospitals/${id}`); toast('تم الحذف', 'success'); loadAdminHospitals(); }
  catch (e) { toast('فشل', 'error'); }
};

async function loadAdminDoctors() {
  try {
    const { data } = await axios.get(`${API}/doctors?limit=100`);
    const c = $('#admin-tab-content');
    c.innerHTML = `
      <h3 class="text-lg font-bold mb-3">الأطباء (${data.pagination.total})</h3>
      <div class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead class="bg-gray-50 dark:bg-gray-800">
            <tr><th class="p-3 text-right">الاسم</th><th class="p-3 text-right">التخصص</th><th class="p-3 text-right">الخبرة</th><th class="p-3 text-right">السعر</th><th class="p-3"></th></tr>
          </thead>
          <tbody>
            ${data.data.map(d => `
              <tr class="border-t dark:border-dark-border hover:bg-gray-50 transition">
                <td class="p-3">
                    <div class="flex items-center gap-3">
                        <img src="${d.image ? uploadUrl(d.image) : (window.SITE_ROOT || '/11') + '/assets/img/default-dr.jpg'}" class="w-10 h-10 rounded-full object-cover bg-gray-50">
                        <a href="/doctors/${d.id}" target="_blank" class="font-semibold text-health-600 hover:underline">${escapeHtml(d.fullname_ar)}</a>
                    </div>
                </td>
                <td class="p-3">${escapeHtml(d.specialty_name || '')}</td>
                <td class="p-3">${d.experience_years || 0} سنة</td>
                <td class="p-3">${formatNumber(d.consultation_fee || 0)}</td>
                <td class="p-3 text-left"><button onclick="deleteDoctor(${d.id})" class="text-red-500 hover:text-red-700"><i class="fas fa-trash"></i></button></td>
              </tr>
            `).join('')}
          </tbody>
        </table>
      </div>
    `;
  } catch (e) { $('#admin-tab-content').innerHTML = emptyState('فشل التحميل'); }
}

window.deleteDoctor = async function(id) {
  if (!confirm('حذف؟')) return;
  try { await axios.delete(`${API}/admin/doctors/${id}`); toast('تم', 'success'); loadAdminDoctors(); }
  catch (e) { toast('فشل', 'error'); }
};

async function loadAdminAdd() {
  await loadGovsInto('#new-h-gov');
  await loadSpecialtiesInto('#new-d-spec');
  $('#admin-tab-content').innerHTML = `
    <div class="grid md:grid-cols-2 gap-6">
      <div class="bg-medical-50 dark:bg-medical-900/30 rounded-xl p-5">
        <h3 class="font-bold mb-3 text-medical-700 dark:text-medical-300"><i class="fas fa-hospital ml-1"></i> إضافة منشأة طبية</h3>
        <form id="newHospForm" class="space-y-3 text-sm">
          <input name="name_ar" placeholder="اسم المنشأة" required class="w-full px-3 py-2 border rounded-lg" />
          <select name="type" required class="w-full px-3 py-2 border rounded-lg">
            <option value="">النوع</option>
            <option value="hospital_gov">مستشفى حكومي</option>
            <option value="hospital_private">مستشفى خاص</option>
            <option value="medical_center">مركز طبي</option>
            <option value="clinic">عيادة</option>
            <option value="lab">مختبر</option>
            <option value="pharmacy">صيدلية</option>
          </select>
          <select name="governorate_id" id="new-h-gov" required class="w-full px-3 py-2 border rounded-lg">
            <option value="">المحافظة</option>
          </select>
          <input name="area" placeholder="المنطقة/الحي" class="w-full px-3 py-2 border rounded-lg" />
          <input name="address" placeholder="العنوان التفصيلي" class="w-full px-3 py-2 border rounded-lg" />
          <input name="phone" placeholder="الهاتف" class="w-full px-3 py-2 border rounded-lg" />
          <textarea name="description" placeholder="وصف مختصر" rows="2" class="w-full px-3 py-2 border rounded-lg"></textarea>
          <button type="submit" class="w-full bg-medical-600 hover:bg-medical-700 text-white py-2 rounded-lg font-semibold"><i class="fas fa-plus"></i> إضافة</button>
        </form>
      </div>

      <div class="bg-health-50 dark:bg-health-900/30 rounded-xl p-5">
        <h3 class="font-bold mb-3 text-health-700 dark:text-health-300"><i class="fas fa-user-md ml-1"></i> إضافة طبيب</h3>
        <form id="newDocForm" class="space-y-3 text-sm">
          <input name="fullname_ar" placeholder="الاسم الكامل" required class="w-full px-3 py-2 border rounded-lg" />
          <select name="specialty_id" id="new-d-spec" required class="w-full px-3 py-2 border rounded-lg">
            <option value="">التخصص</option>
          </select>
          <input name="degree" placeholder="المؤهل/الدرجة العلمية" class="w-full px-3 py-2 border rounded-lg" />
          <input name="experience_years" type="number" placeholder="سنوات الخبرة" class="w-full px-3 py-2 border rounded-lg" />
          <input name="phone" placeholder="الهاتف" class="w-full px-3 py-2 border rounded-lg" />
          <input name="consultation_fee" type="number" placeholder="سعر الكشف" class="w-full px-3 py-2 border rounded-lg" />
          <textarea name="bio" placeholder="نبذة" rows="2" class="w-full px-3 py-2 border rounded-lg"></textarea>
          <button type="submit" class="w-full bg-health-600 hover:bg-health-700 text-white py-2 rounded-lg font-semibold"><i class="fas fa-plus"></i> إضافة</button>
        </form>
      </div>
    </div>
  `;

  $('#newHospForm').addEventListener('submit', async e => {
    e.preventDefault();
    const obj = Object.fromEntries(new FormData(e.target));
    try { await axios.post(`${API}/admin/hospitals`, obj); toast('تمت الإضافة', 'success'); e.target.reset(); }
    catch (er) { toast(er.response?.data?.error || 'فشل', 'error'); }
  });
  $('#newDocForm').addEventListener('submit', async e => {
    e.preventDefault();
    const obj = Object.fromEntries(new FormData(e.target));
    try { await axios.post(`${API}/admin/doctors`, obj); toast('تمت الإضافة', 'success'); e.target.reset(); }
    catch (er) { toast(er.response?.data?.error || 'فشل', 'error'); }
  });
}

// ==================== لوحة الطبيب/المستشفى ====================
async function initDashboardPage() {
  const user = getUser();
  const main = $('#dashboard-main');
  const root = window.SITE_ROOT || '';
  if (!user) { location.href = root + '/login.php'; return; }
  try {
    const { data } = await axios.get(`${API}/auth/me`);
    main.innerHTML = `
      <div class="container mx-auto px-4 py-8">
        <div class="bg-gradient-to-l from-medical-600 to-health-600 text-white rounded-2xl p-6 mb-6">
          <h1 class="text-3xl font-bold">مرحباً، ${escapeHtml(user.fullname)}</h1>
          <p class="text-white/80 mt-1">لوحة تحكم ${user.role === 'doctor' ? 'الطبيب' : 'المنشأة الطبية'}</p>
          <span class="inline-block mt-3 bg-white/20 px-3 py-1 rounded-full text-sm">الحالة: ${user.status || 'active'}</span>
        </div>
        <div class="grid md:grid-cols-3 gap-4">
          <div class="bg-white dark:bg-dark-card rounded-xl shadow p-5 text-center">
            <i class="fas fa-user-edit text-3xl text-medical-600 mb-2"></i>
            <h3 class="font-bold mb-1">الملف الشخصي</h3>
            <p class="text-sm text-gray-500">قم بتحديث معلوماتك</p>
          </div>
          <div class="bg-white dark:bg-dark-card rounded-xl shadow p-5 text-center">
            <i class="fas fa-calendar-check text-3xl text-health-600 mb-2"></i>
            <h3 class="font-bold mb-1">المواعيد</h3>
            <p class="text-sm text-gray-500">إدارة الحجوزات</p>
          </div>
          <div class="bg-white dark:bg-dark-card rounded-xl shadow p-5 text-center">
            <i class="fas fa-star text-3xl text-yellow-500 mb-2"></i>
            <h3 class="font-bold mb-1">التقييمات</h3>
            <p class="text-sm text-gray-500">رد على تعليقات المرضى</p>
          </div>
        </div>
        <div class="bg-yellow-50 dark:bg-yellow-900/20 border-r-4 border-yellow-400 p-4 rounded-lg mt-6">
          <i class="fas fa-info-circle text-yellow-600"></i>
          ${user.status === 'pending'
            ? '<strong>حسابك قيد المراجعة</strong> — سيتم تفعيله من قبل الإدارة قريبًا.'
            : 'يمكنك الآن إدارة معلوماتك ومتابعة المواعيد والتقييمات.'}
        </div>
      </div>
    `;
  } catch (e) {
    main.innerHTML = emptyState('تعذّر تحميل لوحة التحكم');
  }
}

// ==================== نظام الرقابة الشامل (Global Event Tracker) ====================
function initGlobalTracker() {
  const logEvent = (action, description, metadata = {}) => {
    const root = window.SITE_ROOT || '/11';
    const payload = JSON.stringify({ action, description, metadata, _csrf: typeof window.RBAC_CSRF !== 'undefined' ? window.RBAC_CSRF : '' });
    if (navigator.sendBeacon) {
        navigator.sendBeacon(`${root}/api/log_event.php`, payload);
    } else {
        fetch(`${root}/api/log_event.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: payload,
            keepalive: true
        }).catch(e => console.error('Tracker error:', e));
    }
  };

  // 1. تسجيل زيارة الصفحة
  logEvent('page_view', `زيارة صفحة: ${document.title || location.pathname}`, { url: location.href });

  // 2. تسجيل النقرات على الأزرار والروابط والنوافذ المنبثقة
  document.addEventListener('click', e => {
    const btn = e.target.closest('button, a, input[type="submit"], input[type="button"], .tab-btn, [onclick]');
    if (!btn) return;
    
    let action = 'click_button';
    let label = btn.innerText?.trim() || btn.value || btn.title || btn.getAttribute('aria-label') || 'زر بدون اسم';
    let meta = { tag: btn.tagName };

    if (btn.tagName === 'A') {
      action = 'click_link';
      meta.href = btn.href;
    } else if (btn.closest('form')) {
      action = 'form_submit_attempt';
      meta.form_action = btn.closest('form').action;
    }

    if (label && label.length > 0) {
      logEvent(action, `نقر على: ${label.substring(0, 50)}`, meta);
    }
  }, { capture: true, passive: true });
}

// ==================== Bootstrap ====================
document.addEventListener('DOMContentLoaded', () => {
  initHeader();
  initGlobalTracker();
  const path = location.pathname.replace(/^\/11/, '').replace(/\/index\.php$/, '') || '/';
  
  if (path === '/' || path === '' || $('#featured-hospitals')) initHomePage();
  else if (/^\/hospitals\/\d+/.test(path) || $('#hospital-detail')) initHospitalDetail();
  else if (path.startsWith('/hospitals') || $('#hospitals-list')) initHospitalsPage();
  else if (/^\/doctors\/\d+/.test(path) || $('#doctor-detail')) initDoctorDetail();
  else if (path.startsWith('/doctors') || $('#doctors-list')) initDoctorsPage();
  else if (path.startsWith('/specialties') || $('#all-specialties')) initSpecialtiesPage();
  else if (path.startsWith('/pharmacies') || $('#pharmacies-list')) initPharmaciesPage();
  else if (path.startsWith('/emergency') || $('#emergency-list')) initEmergencyPage();
  else if (/^\/articles\/[^\/]+/.test(path) || $('#article-detail')) initArticleDetail();
  else if (path.startsWith('/articles') || $('#articles-list')) initArticlesPage();
  else if (path === '/login' || $('#loginForm')) initLoginPage();
  else if (path === '/register' || $('#registerForm')) initRegisterPage();
  else if (path === '/admin' || $('#admin-content')) initAdminPage();
  else if (path === '/dashboard' || $('#dashboard-main')) initDashboardPage();
});
