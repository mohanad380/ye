/* ==========================================================================
   Main JavaScript - Yemen Medical Guide
   ========================================================================== */
'use strict';

const YMG = {
    config: {
        baseUrl: window.YMG_BASE_URL || '',
        csrfToken: document.querySelector('meta[name="csrf-token"]')?.content || '',
    },

    init() {
        this.initMobileMenu();
        this.initThemeToggle();
        this.initAutoComplete();
        this.initFlash();
        this.initFavoriteButtons();
        this.initStarRating();
        this.initCitiesLoader();
        this.initCompareCheckboxes();
        this.initConfirmDelete();
        this.initFiltersForm();
    },

    /** قائمة الجوال */
    initMobileMenu() {
        const toggle = document.querySelector('.menu-toggle');
        const nav = document.querySelector('.main-nav');
        if (!toggle || !nav) return;
        toggle.addEventListener('click', () => nav.classList.toggle('open'));
        document.addEventListener('click', e => {
            if (!nav.contains(e.target) && !toggle.contains(e.target)) {
                nav.classList.remove('open');
            }
        });
    },

    /** الثيم الداكن */
    initThemeToggle() {
        const btn = document.querySelector('[data-theme-toggle]');
        const apply = (theme) => {
            document.documentElement.setAttribute('data-theme', theme);
            localStorage.setItem('ymg_theme', theme);
            const icon = btn?.querySelector('i');
            if (icon) icon.className = theme === 'dark' ? 'fas fa-sun' : 'fas fa-moon';
        };
        const saved = localStorage.getItem('ymg_theme') || 'light';
        apply(saved);
        if (!btn) return;
        btn.addEventListener('click', () => {
            const cur = document.documentElement.getAttribute('data-theme') || 'light';
            apply(cur === 'dark' ? 'light' : 'dark');
        });
    },

    /** البحث الذكي مع الاقتراحات */
    initAutoComplete() {
        const input = document.querySelector('[data-search-input]');
        const box = document.querySelector('[data-search-suggestions]');
        if (!input || !box) return;

        let timer;
        input.addEventListener('input', () => {
            clearTimeout(timer);
            const q = input.value.trim();
            if (q.length < 2) { box.classList.remove('show'); return; }
            timer = setTimeout(() => this.fetchSuggestions(q, box), 250);
        });
        input.addEventListener('focus', () => {
            if (input.value.trim().length >= 2) box.classList.add('show');
        });
        document.addEventListener('click', e => {
            if (!box.contains(e.target) && e.target !== input) {
                box.classList.remove('show');
            }
        });
    },

    async fetchSuggestions(q, box) {
        try {
            const res = await fetch(`${this.config.baseUrl}/api/search/suggest?q=${encodeURIComponent(q)}`);
            const data = await res.json();
            this.renderSuggestions(data, box);
        } catch (e) {
            console.error('Suggest error:', e);
        }
    },

    renderSuggestions(data, box) {
        let html = '';
        if (data.hospitals?.length) {
            html += '<div class="suggestion-group"><div class="suggestion-title">المنشآت الطبية</div>';
            data.hospitals.forEach(h => {
                html += `<a href="${this.config.baseUrl}/hospitals/${h.id}" class="suggestion-item">
                    <i class="fas fa-hospital"></i><span>${this.esc(h.name)}</span></a>`;
            });
            html += '</div>';
        }
        if (data.doctors?.length) {
            html += '<div class="suggestion-group"><div class="suggestion-title">الأطباء</div>';
            data.doctors.forEach(d => {
                html += `<a href="${this.config.baseUrl}/doctors/${d.id}" class="suggestion-item">
                    <i class="fas fa-user-md"></i><span>${this.esc(d.name)} - ${this.esc(d.specialty || '')}</span></a>`;
            });
            html += '</div>';
        }
        if (data.specialties?.length) {
            html += '<div class="suggestion-group"><div class="suggestion-title">التخصصات</div>';
            data.specialties.forEach(s => {
                html += `<a href="${this.config.baseUrl}/specialties/${s.slug}" class="suggestion-item">
                    <i class="fas fa-stethoscope"></i><span>${this.esc(s.name)}</span></a>`;
            });
            html += '</div>';
        }
        if (!html) {
            html = '<div class="suggestion-item" style="justify-content:center;color:#9ca3af">لا توجد نتائج</div>';
        }
        box.innerHTML = html;
        box.classList.add('show');
    },

    /** Flash message التلاشي */
    initFlash() {
        document.querySelectorAll('.alert[data-auto-dismiss]').forEach(el => {
            setTimeout(() => {
                el.style.transition = 'opacity 0.5s';
                el.style.opacity = '0';
                setTimeout(() => el.remove(), 500);
            }, 5000);
        });
    },

    /** أزرار المفضلة */
    initFavoriteButtons() {
        document.querySelectorAll('[data-favorite]').forEach(btn => {
            btn.addEventListener('click', async (e) => {
                e.preventDefault();
                const type = btn.dataset.favorite;
                const id = btn.dataset.id;
                const url = `${this.config.baseUrl}/${type}s/favorite`;
                const fd = new FormData();
                fd.append(type === 'hospital' ? 'hospital_id' : 'doctor_id', id);
                fd.append('_csrf', this.config.csrfToken);
                try {
                    const res = await fetch(url, {
                        method: 'POST',
                        body: fd,
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    const data = await res.json();
                    if (data.success) {
                        btn.classList.toggle('active', data.added);
                        const icon = btn.querySelector('i');
                        if (icon) icon.className = data.added ? 'fas fa-heart' : 'far fa-heart';
                        this.toast(data.message, 'success');
                    } else {
                        this.toast(data.message || 'حدث خطأ', 'error');
                        if (res.status === 401) {
                            setTimeout(() => location.href = `${this.config.baseUrl}/login`, 1500);
                        }
                    }
                } catch (e) { this.toast('حدث خطأ', 'error'); }
            });
        });
    },

    /** تقييم بالنجوم */
    initStarRating() {
        document.querySelectorAll('.star-rating-input').forEach(group => {
            // CSS handles the visuals based on hover via reverse flex
        });
    },

    /** تحميل المدن حسب المحافظة */
    initCitiesLoader() {
        document.querySelectorAll('[data-load-cities]').forEach(govSelect => {
            govSelect.addEventListener('change', async () => {
                const targetId = govSelect.dataset.loadCities;
                const target = document.getElementById(targetId);
                if (!target) return;
                target.innerHTML = '<option value="">— تحميل المدن —</option>';
                if (!govSelect.value) { target.innerHTML = '<option value="">— الكل —</option>'; return; }
                try {
                    const res = await fetch(`${this.config.baseUrl}/api/cities?governorate_id=${govSelect.value}`);
                    const cities = await res.json();
                    let html = '<option value="">— الكل —</option>';
                    cities.forEach(c => html += `<option value="${c.id}">${this.esc(c.name_ar)}</option>`);
                    target.innerHTML = html;
                } catch (e) { console.error(e); }
            });
        });
    },

    /** مقارنة المنشآت */
    initCompareCheckboxes() {
        const bar = document.querySelector('[data-compare-bar]');
        const btn = document.querySelector('[data-compare-btn]');
        const counter = document.querySelector('[data-compare-count]');
        const checkboxes = document.querySelectorAll('[data-compare-check]');
        if (!checkboxes.length) return;

        const update = () => {
            const checked = Array.from(checkboxes).filter(c => c.checked);
            if (checked.length > 4) {
                checked[checked.length - 1].checked = false;
                this.toast('يمكنك مقارنة 4 منشآت كحد أقصى', 'warning');
                return;
            }
            const count = checked.length;
            if (counter) counter.textContent = count;
            if (bar) bar.style.display = count >= 2 ? 'flex' : 'none';
            if (btn) {
                const ids = checked.map(c => c.value).join(',');
                btn.href = `${this.config.baseUrl}/hospitals/compare?ids=${ids}`;
            }
        };
        checkboxes.forEach(c => c.addEventListener('change', update));
        update();
    },

    /** تأكيد الحذف */
    initConfirmDelete() {
        document.querySelectorAll('[data-confirm]').forEach(form => {
            form.addEventListener('submit', e => {
                if (!confirm(form.dataset.confirm || 'هل أنت متأكد؟')) e.preventDefault();
            });
        });
    },

    /** إعادة إرسال الفلتر تلقائياً عند التغيير */
    initFiltersForm() {
        document.querySelectorAll('[data-auto-submit]').forEach(form => {
            form.querySelectorAll('select, input[type="checkbox"], input[type="radio"]').forEach(el => {
                el.addEventListener('change', () => form.submit());
            });
        });
    },

    /** Toast notifications */
    toast(message, type = 'info') {
        let container = document.getElementById('toast-container');
        if (!container) {
            container = document.createElement('div');
            container.id = 'toast-container';
            container.style.cssText = 'position:fixed;top:1rem;right:1rem;z-index:9999;display:flex;flex-direction:column;gap:0.5rem';
            document.body.appendChild(container);
        }
        const colors = {
            success: '#16a34a', error: '#dc2626',
            warning: '#f59e0b', info: '#0891b2'
        };
        const icons = { success: 'check-circle', error: 'times-circle', warning: 'exclamation-triangle', info: 'info-circle' };
        const t = document.createElement('div');
        t.style.cssText = `background:${colors[type] || colors.info};color:white;padding:0.85rem 1.2rem;border-radius:10px;box-shadow:0 6px 16px rgba(0,0,0,0.15);min-width:240px;display:flex;align-items:center;gap:0.5rem;animation:slideIn 0.3s`;
        t.innerHTML = `<i class="fas fa-${icons[type] || icons.info}"></i> ${this.esc(message)}`;
        container.appendChild(t);
        setTimeout(() => {
            t.style.transition = 'opacity 0.3s';
            t.style.opacity = '0';
            setTimeout(() => t.remove(), 300);
        }, 3500);
    },

    esc(s) {
        const div = document.createElement('div');
        div.textContent = String(s ?? '');
        return div.innerHTML;
    }
};

document.addEventListener('DOMContentLoaded', () => YMG.init());
window.YMG = YMG;

/* بسيط - رسوم متحركة للأرقام */
function animateCounter(el, target, duration = 1500) {
    const start = 0;
    const startTime = performance.now();
    const tick = (now) => {
        const progress = Math.min((now - startTime) / duration, 1);
        el.textContent = Math.floor(start + (target - start) * progress).toLocaleString('ar-EG');
        if (progress < 1) requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
}
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-counter]').forEach(el => {
        const target = parseInt(el.dataset.counter, 10);
        if (target > 0) animateCounter(el, target);
    });
});

/* Add slide-in animation */
const styleSheet = document.createElement('style');
styleSheet.textContent = `@keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }`;
document.head.appendChild(styleSheet);
