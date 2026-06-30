/* ==========================================================================
   Admin Panel JavaScript
   ========================================================================== */
'use strict';

document.addEventListener('DOMContentLoaded', () => {
    // Toggle Sidebar
    const toggle = document.querySelector('.sidebar-toggle');
    const sidebar = document.querySelector('.admin-sidebar');
    if (toggle && sidebar) {
        toggle.addEventListener('click', () => sidebar.classList.toggle('open'));
    }

    // Confirm before delete
    document.querySelectorAll('[data-confirm]').forEach(form => {
        form.addEventListener('submit', e => {
            if (!confirm(form.dataset.confirm || 'هل أنت متأكد من تنفيذ هذا الإجراء؟')) {
                e.preventDefault();
            }
        });
    });

    // Auto-submit filter forms
    document.querySelectorAll('[data-auto-submit]').forEach(form => {
        form.querySelectorAll('select, input[type="checkbox"]').forEach(el => {
            el.addEventListener('change', () => form.submit());
        });
    });

    // Cities loader for admin
    document.querySelectorAll('[data-load-cities]').forEach(govSelect => {
        govSelect.addEventListener('change', async () => {
            const targetId = govSelect.dataset.loadCities;
            const target = document.getElementById(targetId);
            if (!target) return;
            target.innerHTML = '<option value="">— تحميل —</option>';
            if (!govSelect.value) { target.innerHTML = '<option value="">— اختر —</option>'; return; }
            try {
                const baseUrl = window.YMG_BASE_URL || '';
                const res = await fetch(`${baseUrl}/api/cities?governorate_id=${govSelect.value}`);
                const cities = await res.json();
                let html = '<option value="">— اختر —</option>';
                cities.forEach(c => html += `<option value="${c.id}">${c.name_ar}</option>`);
                target.innerHTML = html;
            } catch (e) { console.error(e); }
        });
    });

    // Print
    document.querySelectorAll('[data-print]').forEach(b => {
        b.addEventListener('click', () => window.print());
    });
});
