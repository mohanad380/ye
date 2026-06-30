/* =====================================================================
 *  RBAC Enforcer — Frontend Permission Enforcer
 *  =====================================================================
 *
 *  يقرأ window.RBAC_PERMS (مصفوفة مفاتيح page::section::action مسموح بها)
 *  ثم يمسح الـ DOM ويُعطّل/يخفي العناصر المحجوبة.
 *
 *  طريقة الاستخدام في HTML:
 *    <button data-rbac="admin.users::main::delete">حذف</button>
 *    <a data-rbac="admin.hospitals::main::create" href="...">إضافة</a>
 *    <section data-rbac="admin.dashboard::stats_cards::view">...</section>
 *
 *  السلوك:
 *    - إذا كانت الصلاحية موجودة: لا تغيير.
 *    - إذا غير موجودة: يضيف class="rbac-locked"، disabled، title، ويُمسك على الـ click
 *      ليعرض تنبيهاً موحداً "ليس لديك صلاحية".
 *
 *  لا يستبدل التحقق على الـ Backend — فقط يحسّن تجربة المستخدم ويمنع المحاولات.
 *
 *  المؤلف: تطوير مخصّص — 2026
 * =================================================================== */

(function () {
    'use strict';

    // ================================================================
    // 1) قراءة الإعدادات
    // ================================================================
    const PERMS    = Array.isArray(window.RBAC_PERMS) ? window.RBAC_PERMS : [];
    const IS_SUPER = window.RBAC_IS_SUPER === true || PERMS.indexOf('*') !== -1;
    const PAGE     = window.RBAC_PAGE     || '';
    const ROLE     = window.RBAC_ROLE     || '';
    const USER_ID  = window.RBAC_USER_ID  || null;

    // تحويل المصفوفة إلى Set للأداء
    const PERM_SET = new Set(PERMS.map(p => String(p).toLowerCase()));

    // كشف الصلاحية
    function rbacCan(key) {
        if (IS_SUPER) return true;
        if (!key) return false;
        return PERM_SET.has(String(key).toLowerCase());
    }

    // كشف عبر page+section+action منفصلة
    function rbacCanParts(page, action, section) {
        section = section || 'main';
        action  = action  || 'view';
        return rbacCan(`${page}::${section}::${action}`);
    }

    // كشف ما إذا كان أي إجراء على الصفحة مسموحاً (للوصول الجزئي)
    function rbacCanAnyOnPage(page) {
        if (IS_SUPER) return true;
        const prefix = `${page}::`.toLowerCase();
        for (const k of PERM_SET) {
            if (k.indexOf(prefix) === 0) return true;
        }
        return false;
    }

    // ================================================================
    // 2) UI Alert موحّد
    // ================================================================
    let alertEl = null;
    function showAlert(message) {
        if (!alertEl) {
            alertEl = document.createElement('div');
            alertEl.className = 'rbac-alert';
            alertEl.setAttribute('role', 'alert');
            alertEl.setAttribute('aria-live', 'assertive');
            document.body.appendChild(alertEl);
        }
        alertEl.innerHTML = `<i class="fas fa-lock"></i><span>${message || 'ليس لديك الصلاحية للقيام بهذا الإجراء'}</span>`;
        alertEl.classList.add('show');
        clearTimeout(alertEl._t);
        alertEl._t = setTimeout(() => alertEl.classList.remove('show'), 3500);
    }
    window.rbacAlert = showAlert;

    // ================================================================
    // 3) قفل عنصر واحد
    // ================================================================
    function lockElement(el, reason) {
        if (!el || el.dataset.rbacLocked === '1') return;
        el.dataset.rbacLocked = '1';
        el.classList.add('rbac-locked');

        // أزرار / inputs
        if (el.tagName === 'BUTTON' || el.tagName === 'INPUT' || el.tagName === 'SELECT' || el.tagName === 'TEXTAREA') {
            el.setAttribute('disabled', 'disabled');
            el.setAttribute('aria-disabled', 'true');
        }
        // روابط
        if (el.tagName === 'A') {
            el.dataset.rbacHref = el.getAttribute('href') || '';
            el.removeAttribute('href');
            el.setAttribute('aria-disabled', 'true');
            el.style.pointerEvents = 'none';
        }
        if (!el.title) el.title = reason || 'ليس لديك الصلاحية';

        // اعتراض النقر للأمان (يلتقط حتى لو كان pointer-events:none فاشلاً)
        el.addEventListener('click', interceptClick, true);
    }

    function interceptClick(ev) {
        if (this.dataset.rbacLocked === '1') {
            ev.preventDefault();
            ev.stopPropagation();
            ev.stopImmediatePropagation();
            showAlert(this.title || 'ليس لديك الصلاحية');
            return false;
        }
    }

    // ================================================================
    // 4) فتح عنصر (إن كانت الصلاحية موجودة)
    // ================================================================
    function unlockElement(el) {
        if (!el) return;
        delete el.dataset.rbacLocked;
        el.classList.remove('rbac-locked');
        if (el.tagName === 'A' && el.dataset.rbacHref) {
            el.setAttribute('href', el.dataset.rbacHref);
            delete el.dataset.rbacHref;
            el.style.pointerEvents = '';
        }
        el.removeAttribute('aria-disabled');
        // لا نزيل disabled إن كان موجوداً أصلاً قبل القفل (لأن المطور قد يكون أضافه)
        el.removeEventListener('click', interceptClick, true);
    }

    // ================================================================
    // 5) المسح الرئيسي للصفحة
    // ================================================================
    function scanDom(root) {
        root = root || document;
        const nodes = root.querySelectorAll('[data-rbac]');
        nodes.forEach(el => {
            const key = el.getAttribute('data-rbac');
            if (!key) return;
            if (rbacCan(key)) {
                unlockElement(el);
            } else {
                lockElement(el, el.getAttribute('data-rbac-reason') || 'ليس لديك الصلاحية');
            }
        });

        // عناصر تختبر page+action
        const compoundNodes = root.querySelectorAll('[data-rbac-page][data-rbac-action]');
        compoundNodes.forEach(el => {
            const page    = el.getAttribute('data-rbac-page');
            const action  = el.getAttribute('data-rbac-action');
            const section = el.getAttribute('data-rbac-section') || 'main';
            if (rbacCanParts(page, action, section)) {
                unlockElement(el);
            } else {
                lockElement(el, 'ليس لديك صلاحية: ' + action);
            }
        });

        // إخفاء كامل (data-rbac-hide-if-no="...")
        const hideNodes = root.querySelectorAll('[data-rbac-hide-if-no]');
        hideNodes.forEach(el => {
            const key = el.getAttribute('data-rbac-hide-if-no');
            if (!rbacCan(key)) {
                el.style.display = 'none';
                el.setAttribute('aria-hidden', 'true');
            }
        });

        // عرض-فقط (data-rbac-show-if="...")
        const showNodes = root.querySelectorAll('[data-rbac-show-if]');
        showNodes.forEach(el => {
            const key = el.getAttribute('data-rbac-show-if');
            if (rbacCan(key)) {
                el.style.removeProperty('display');
                el.removeAttribute('aria-hidden');
            } else {
                el.style.display = 'none';
                el.setAttribute('aria-hidden', 'true');
            }
        });
    }

    // ================================================================
    // 6) حماية الصفحة الكاملة (إن لم يكن لدى المستخدم أي صلاحية)
    //    تستخدم تلقائياً عند تحديد window.RBAC_HARD_PROTECT = true
    // ================================================================
    function hardProtectIfRequired() {
        if (!window.RBAC_HARD_PROTECT || !PAGE) return;
        if (IS_SUPER) return;
        if (!rbacCanAnyOnPage(PAGE)) {
            // إعادة توجيه إلى صفحة 403
            const root = window.SITE_ROOT || '/11';
            const url = `${root}/403.php?page=${encodeURIComponent(PAGE)}&action=view&section=main`;
            window.location.replace(url);
        }
    }

    // ================================================================
    // 7) مساعدة استدعاءات Fetch — إضافة CSRF + معالجة 403
    // ================================================================
    const origFetch = window.fetch ? window.fetch.bind(window) : null;
    if (origFetch) {
        window.fetch = function (input, init) {
            init = init || {};
            // إضافة CSRF افتراضياً للطلبات الكاتبة على نفس النطاق
            const method = (init.method || 'GET').toUpperCase();
            if (['POST','PUT','PATCH','DELETE'].includes(method) && window.RBAC_CSRF) {
                init.headers = init.headers || {};
                if (init.headers instanceof Headers) {
                    if (!init.headers.has('X-CSRF-Token')) init.headers.set('X-CSRF-Token', window.RBAC_CSRF);
                } else {
                    if (!init.headers['X-CSRF-Token']) init.headers['X-CSRF-Token'] = window.RBAC_CSRF;
                }
            }
            return origFetch(input, init).then(res => {
                if (res && res.status === 403) {
                    // محاولة قراءة JSON
                    res.clone().json().then(j => {
                        if (j && j.code === 'RBAC_DENIED') {
                            showAlert(j.error || 'ليس لديك الصلاحية اللازمة');
                        }
                    }).catch(() => {});
                }
                return res;
            });
        };
    }

    // ================================================================
    // 8) MutationObserver — مسح ديناميكي عند إضافة عناصر جديدة
    // ================================================================
    function startObserver() {
        if (!window.MutationObserver) return;
        const obs = new MutationObserver(mutations => {
            for (const m of mutations) {
                if (m.addedNodes && m.addedNodes.length) {
                    m.addedNodes.forEach(node => {
                        if (node.nodeType === 1) {
                            // إن كان العنصر نفسه له data-rbac
                            if (node.hasAttribute && (node.hasAttribute('data-rbac') ||
                                node.hasAttribute('data-rbac-page') ||
                                node.hasAttribute('data-rbac-hide-if-no') ||
                                node.hasAttribute('data-rbac-show-if'))) {
                                scanDom(node.parentNode || document);
                            } else if (node.querySelector) {
                                if (node.querySelector('[data-rbac],[data-rbac-page],[data-rbac-hide-if-no],[data-rbac-show-if]')) {
                                    scanDom(node);
                                }
                            }
                        }
                    });
                }
            }
        });
        obs.observe(document.body, { childList: true, subtree: true });
    }

    // ================================================================
    // 9) تصدير API عام
    // ================================================================
    window.RBAC = {
        can: rbacCan,
        canParts: rbacCanParts,
        canAnyOnPage: rbacCanAnyOnPage,
        scan: scanDom,
        lock: lockElement,
        unlock: unlockElement,
        alert: showAlert,
        is_super: IS_SUPER,
        page: PAGE,
        role: ROLE,
        user_id: USER_ID,
    };

    // ================================================================
    // 10) Bootstrap
    // ================================================================
    function init() {
        hardProtectIfRequired();
        scanDom(document);
        startObserver();
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
