<?php
/**
 * Unified Footer — تذييل موحّد لكل صفحات الإدارة
 */
?>


    <!-- Global Notify Toast -->
    <div id="u-notify"></div>

    <!-- نظام التصدير والمشاركة الموحد (Modal) -->
    <div id="exportModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[1000] hidden items-center justify-center p-4">
        <div class="bg-white dark:bg-dark-card rounded-[2.5rem] shadow-2xl w-full max-w-lg overflow-hidden transform transition-all scale-95 opacity-0 border dark:border-dark-border" id="exportModalContent">
            <div class="bg-gradient-to-l from-medical-600 to-medical-800 p-8 text-white relative">
                <h3 class="text-2xl font-black mb-1">تصدير ومشاركة البيانات</h3>
                <p class="text-white/70 text-sm">اختر الصيغة المطلوبة لتحميل الملف أو مشاركته مباشرة</p>
                <button onclick="closeExportModal(true)" class="absolute top-6 left-6 text-white/50 hover:text-white transition"><i class="fas fa-times text-xl"></i></button>
            </div>

            <div class="p-6 pb-2">
                <div class="text-xs font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest mb-4 flex items-center gap-2">
                    <i class="fas fa-download"></i> تحميل مباشر
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <button onclick="executeExport('excel')" class="flex flex-col items-center gap-2 p-5 rounded-2xl border border-gray-100 dark:border-dark-border hover:bg-emerald-50 dark:hover:bg-emerald-900/20 hover:border-emerald-200 transition group">
                        <div class="w-12 h-12 bg-emerald-100 dark:bg-emerald-900/30 text-emerald-600 rounded-xl flex items-center justify-center text-xl group-hover:scale-110 transition"><i class="fas fa-file-excel"></i></div>
                        <span class="font-bold text-xs text-gray-600 dark:text-gray-400">Excel</span>
                    </button>
                    <button onclick="executeExport('pdf')" class="flex flex-col items-center gap-2 p-5 rounded-2xl border border-gray-100 dark:border-dark-border hover:bg-red-50 dark:hover:bg-red-900/20 hover:border-red-200 transition group">
                        <div class="w-12 h-12 bg-red-100 dark:bg-red-900/30 text-red-600 rounded-xl flex items-center justify-center text-xl group-hover:scale-110 transition"><i class="fas fa-file-pdf"></i></div>
                        <span class="font-bold text-xs text-gray-600 dark:text-gray-400">PDF</span>
                    </button>
                    <button onclick="executeExport('image')" class="flex flex-col items-center gap-2 p-5 rounded-2xl border border-gray-100 dark:border-dark-border hover:bg-blue-50 dark:hover:bg-blue-900/20 hover:border-blue-200 transition group">
                        <div class="w-12 h-12 bg-blue-100 dark:bg-blue-900/30 text-blue-600 rounded-xl flex items-center justify-center text-xl group-hover:scale-110 transition"><i class="fas fa-image"></i></div>
                        <span class="font-bold text-xs text-gray-600 dark:text-gray-400">صورة PNG</span>
                    </button>
                </div>
            </div>

            <div class="p-6 pt-4">
                <div class="text-xs font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest mb-4 flex items-center gap-2">
                    <i class="fas fa-share-nodes"></i> مشاركة كملف
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <button onclick="executeShare('excel')" class="flex flex-col items-center gap-2 p-4 rounded-2xl border border-purple-100 dark:border-purple-900/30 bg-purple-50/30 hover:bg-purple-50 dark:hover:bg-purple-900/40 hover:border-purple-200 transition group">
                        <div class="w-10 h-10 bg-purple-100 dark:bg-purple-900/50 text-purple-600 rounded-lg flex items-center justify-center group-hover:scale-110 transition"><i class="fas fa-file-excel"></i></div>
                        <span class="font-bold text-[10px] text-purple-600">مشاركة Excel</span>
                    </button>
                    <button onclick="executeShare('pdf')" class="flex flex-col items-center gap-2 p-4 rounded-2xl border border-purple-100 dark:border-purple-900/30 bg-purple-50/30 hover:bg-purple-50 dark:hover:bg-purple-900/40 hover:border-purple-200 transition group">
                        <div class="w-10 h-10 bg-purple-100 dark:bg-purple-900/50 text-purple-600 rounded-lg flex items-center justify-center group-hover:scale-110 transition"><i class="fas fa-file-pdf"></i></div>
                        <span class="font-bold text-[10px] text-purple-600">مشاركة PDF</span>
                    </button>
                    <button onclick="executeShare('image')" class="flex flex-col items-center gap-2 p-4 rounded-2xl border border-purple-100 dark:border-purple-900/30 bg-purple-50/30 hover:bg-purple-50 dark:hover:bg-purple-900/40 hover:border-purple-200 transition group">
                        <div class="w-10 h-10 bg-purple-100 dark:bg-purple-900/50 text-purple-600 rounded-lg flex items-center justify-center group-hover:scale-110 transition"><i class="fas fa-image"></i></div>
                        <span class="font-bold text-[10px] text-purple-600">مشاركة صورة</span>
                    </button>
                </div>
            </div>

            <div class="px-6 pb-6 text-center">
                <p class="text-[10px] text-gray-400">اسم الملف: <span id="exportFilenameDisplay" class="font-bold text-gray-500"></span></p>
            </div>
        </div>
    </div>

    <!-- Libraries -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.3.0/exceljs.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/axios@1.6.0/dist/axios.min.js"></script>
    
    <!-- Unified Scripts -->
    <script src="<?= SITE_ROOT ?>/assets/js/app.js" defer></script>
    <script src="<?= SITE_ROOT ?>/assets/js/export.js" defer></script>

    <style>
        .u-footer { margin-top: 48px; padding: 24px 28px; background: var(--glass-bg); border-top: 1px solid var(--admin-border); backdrop-filter: blur(10px); }
        .u-footer-content { display: flex; justify-content: space-between; align-items: center; max-width: 1400px; margin: 0 auto; color: var(--admin-muted); font-size: 0.85rem; flex-wrap: wrap; gap: 12px; }
        .u-footer-brand { display: flex; align-items: center; gap: 8px; }
        .u-footer-links { display: flex; align-items: center; gap: 12px; }
        .u-dot { width: 4px; height: 4px; background: currentColor; border-radius: 50%; opacity: 0.3; display: inline-block; }
    </style>

    <script>
    // ESC to close modal
    document.addEventListener('keydown', e => { if (e.key === 'Escape') window.closeModal && closeModal(); });

    // Premium Instant AJAX Search & Filtering with Pjax Swapping (No Jitter, No Full Reloads)
    document.addEventListener("DOMContentLoaded", function() {
        // IMPORTANT: Only target GET filter forms. Never capture POST forms (edit/add/action forms).
        let filterForm = document.getElementById("filters-form") 
            || document.querySelector("main form[method='GET']");
        
        // Fallback: try card forms but ONLY if they are GET forms (not POST edit/add forms)
        if (!filterForm) {
            const candidate = document.querySelector("form.u-card-body") || document.querySelector(".u-card form");
            if (candidate) {
                const method = (candidate.getAttribute('method') || 'GET').toUpperCase();
                const enctype = candidate.getAttribute('enctype') || '';
                // Skip POST forms and multipart forms (edit/add pages use these)
                if (method === 'GET' && !enctype.includes('multipart')) {
                    filterForm = candidate;
                }
            }
        }
            
        if (filterForm) {
            const handleFilterUpdate = async () => {
                const formData = new FormData(filterForm);
                // Remove empty fields to keep URL clean
                for (var key of Array.from(formData.keys())) {
                    if (!formData.get(key)) formData.delete(key);
                }
                const params = new URLSearchParams(formData).toString();
                const targetUrl = window.location.pathname + '?' + params;

                // Push state to browser URL bar
                window.history.pushState({ path: targetUrl }, '', targetUrl);

                try {
                    const mainContainer = document.querySelector('main');
                    if (mainContainer) {
                        mainContainer.style.opacity = '0.65';
                        mainContainer.style.transition = 'opacity 0.25s ease';
                    }

                    const response = await fetch(targetUrl);
                    const htmlText = await response.text();
                    const parser = new DOMParser();
                    const doc = parser.parseFromString(htmlText, 'text/html');

                    // Swap tables
                    const tableIds = ['articlesTable', 'users-table', 'doctorsTable', 'hospitalsTable', 'specialtiesTable', 'logsTable', 'alertsTable'];
                    tableIds.forEach(id => {
                        const oldTable = document.getElementById(id);
                        const newTable = doc.getElementById(id);
                        if (oldTable && newTable) {
                            oldTable.innerHTML = newTable.innerHTML;
                        }
                    });

                    // Swap timeline (for notifications page)
                    const oldTimeline = document.getElementById('timelineContainer');
                    const newTimeline = doc.getElementById('timelineContainer');
                    if (oldTimeline && newTimeline) {
                        oldTimeline.innerHTML = newTimeline.innerHTML;
                    }

                    // Swap specialties grid
                    const oldGrid = document.querySelector('.grid.grid-cols-1.md\\:grid-cols-2.lg\\:grid-cols-3');
                    const newGrid = doc.querySelector('.grid.grid-cols-1.md\\:grid-cols-2.lg\\:grid-cols-3');
                    if (oldGrid && newGrid) {
                        oldGrid.innerHTML = newGrid.innerHTML;
                    }

                    // Swap specialties grid (alt 4 cols)
                    const oldGrid4 = document.querySelector('.grid.grid-cols-1.md\\:grid-cols-2.lg\\:grid-cols-3.xl\\:grid-cols-4');
                    const newGrid4 = doc.querySelector('.grid.grid-cols-1.md\\:grid-cols-2.lg\\:grid-cols-3.xl\\:grid-cols-4');
                    if (oldGrid4 && newGrid4) {
                        oldGrid4.innerHTML = newGrid4.innerHTML;
                    }

                    // Swap pagination
                    const oldPagination = document.querySelector('.u-pagination');
                    const newPagination = doc.querySelector('.u-pagination');
                    if (oldPagination) {
                        if (newPagination) {
                            oldPagination.innerHTML = newPagination.innerHTML;
                            oldPagination.style.display = '';
                        } else {
                            oldPagination.style.display = 'none';
                        }
                    }

                    // Swap stats cards
                    const oldStats = document.querySelector('.grid.grid-cols-1.md\\:grid-cols-4');
                    const newStats = doc.querySelector('.grid.grid-cols-1.md\\:grid-cols-4');
                    if (oldStats && newStats) {
                        oldStats.innerHTML = newStats.innerHTML;
                    }

                    // Swap topbar subtitle count
                    const oldSubtitle = document.querySelector('.u-topbar-subtitle');
                    const newSubtitle = doc.querySelector('.u-topbar-subtitle');
                    if (oldSubtitle && newSubtitle) {
                        oldSubtitle.innerHTML = newSubtitle.innerHTML;
                    }

                    if (mainContainer) mainContainer.style.opacity = '1';

                    // Re-bind pagination clicks
                    bindPaginationAjax();

                } catch (err) {
                    console.error("AJAX swap failed, falling back to reload", err);
                    filterForm.submit();
                }
            };

            const bindPaginationAjax = () => {
                document.querySelectorAll('.u-pagination a, .u-page-link').forEach(link => {
                    // Avoid double binding
                    if (link.dataset.ajaxBound) return;
                    link.dataset.ajaxBound = 'true';

                    link.addEventListener('click', async (e) => {
                        e.preventDefault();
                        const href = link.getAttribute('href');
                        window.history.pushState({ path: href }, '', href);
                        
                        try {
                            const mainContainer = document.querySelector('main');
                            if (mainContainer) {
                                mainContainer.style.opacity = '0.65';
                                mainContainer.style.transition = 'opacity 0.25s ease';
                            }

                            const response = await fetch(href);
                            const htmlText = await response.text();
                            const parser = new DOMParser();
                            const doc = parser.parseFromString(htmlText, 'text/html');

                            // Swap tables
                            const tableIds = ['articlesTable', 'users-table', 'doctorsTable', 'hospitalsTable', 'specialtiesTable', 'logsTable', 'alertsTable'];
                            tableIds.forEach(id => {
                                const oldTable = document.getElementById(id);
                                const newTable = doc.getElementById(id);
                                if (oldTable && newTable) {
                                    oldTable.innerHTML = newTable.innerHTML;
                                }
                            });

                            // Swap timeline (for notifications page)
                            const oldTimeline = document.getElementById('timelineContainer');
                            const newTimeline = doc.getElementById('timelineContainer');
                            if (oldTimeline && newTimeline) {
                                oldTimeline.innerHTML = newTimeline.innerHTML;
                            }

                            // Swap pagination
                            const oldPagination = document.querySelector('.u-pagination');
                            const newPagination = doc.querySelector('.u-pagination');
                            if (oldPagination) {
                                if (newPagination) {
                                    oldPagination.innerHTML = newPagination.innerHTML;
                                    oldPagination.style.display = '';
                                } else {
                                    oldPagination.style.display = 'none';
                                }
                            }

                            if (mainContainer) mainContainer.style.opacity = '1';
                            
                            bindPaginationAjax();
                        } catch (err) {
                            window.location.href = href;
                        }
                    });
                });
            };

            // Bind pagination initially
            bindPaginationAjax();

            // Auto-submit selects on change
            filterForm.querySelectorAll("select").forEach(select => {
                select.addEventListener("change", handleFilterUpdate);
            });
            
            // Auto-submit text/search inputs on input debounce
            let debounceTimer;
            filterForm.querySelectorAll("input[type='search'], input[type='text'], input[placeholder*='بحث']").forEach(input => {
                if (input.closest("#exportModal") || input.closest("#specModal")) return;

                input.addEventListener("input", () => {
                    clearTimeout(debounceTimer);
                    debounceTimer = setTimeout(handleFilterUpdate, 400); // Responsive 400ms typing pause
                });
                
                input.addEventListener("keydown", (e) => {
                    if (e.key === "Enter") {
                        e.preventDefault();
                        clearTimeout(debounceTimer);
                        handleFilterUpdate();
                    }
                });
            });

            // Prevent manual form submissions from reloading page
            filterForm.addEventListener("submit", (e) => {
                e.preventDefault();
                handleFilterUpdate();
            });
        }
    });

    // Premium Custom Confirmation Modal matching the platform design language
    function showPremiumConfirm(message, iconClass = 'fa-camera', level = 'normal', dontAskKey = null) {
        return new Promise((resolve) => {
            if (dontAskKey && localStorage.getItem(dontAskKey) === 'true') {
                return resolve(true);
            }
            
            const modalId = 'u-premium-confirm-modal';
            let modal = document.getElementById(modalId);
            if (!modal) {
                modal = document.createElement('div');
                modal.id = modalId;
                modal.className = 'fixed inset-0 bg-slate-950/80 backdrop-blur-md z-[2000] flex items-center justify-center p-4 transition-all duration-300 opacity-0 pointer-events-none';
                modal.innerHTML = `
                    <div class="bg-white dark:bg-dark-card rounded-[2.5rem] shadow-2xl w-full max-w-sm overflow-hidden border dark:border-dark-border transform transition-all duration-300 scale-95 p-8 text-center flex flex-col items-center gap-4">
                        <div class="w-16 h-16 rounded-full flex items-center justify-center text-3xl mb-1 animate-pulse" id="u-confirm-icon-box">
                            <i class="fas"></i>
                        </div>
                        <h4 class="text-base font-black text-slate-900 dark:text-white" id="u-confirm-title">تأكيد حفظ التغيير</h4>
                        <p class="text-xs text-slate-500 dark:text-slate-400 font-bold leading-relaxed px-2" id="u-confirm-message"></p>
                        
                        <div class="w-full flex items-center justify-center gap-2 mt-2 hidden" id="u-confirm-dont-ask-wrapper">
                            <input type="checkbox" id="u-confirm-dont-ask" class="w-4 h-4 rounded text-indigo-600 border-slate-300">
                            <label for="u-confirm-dont-ask" class="text-[10px] font-bold text-slate-500 cursor-pointer">لا تسألني مرة أخرى لهذا الإجراء</label>
                        </div>
                        
                        <div class="flex gap-3 w-full mt-2">
                            <button id="u-confirm-btn-yes" class="flex-1 py-3 px-5 rounded-2xl text-xs font-black text-white hover:scale-105 transition-all duration-300 shadow-md border-none cursor-pointer">تأكيد وحفظ</button>
                            <button id="u-confirm-btn-no" class="py-3 px-6 rounded-2xl text-xs font-black bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700 transition cursor-pointer border-none">إلغاء</button>
                        </div>
                    </div>
                `;
                document.body.appendChild(modal);
            }

            // Apply color coding based on level
            const iconBox = modal.querySelector('#u-confirm-icon-box');
            const yesBtn = modal.querySelector('#u-confirm-btn-yes');
            const titleEl = modal.querySelector('#u-confirm-title');

            if (level === 'danger') {
                // Rose/Red for dangerous destructive actions (e.g. delete)
                iconBox.className = 'w-16 h-16 bg-rose-500/10 dark:bg-rose-500/20 text-rose-500 rounded-full flex items-center justify-center text-3xl mb-1 animate-bounce';
                yesBtn.style.background = 'linear-gradient(135deg, #f43f5e, #be123c)';
                yesBtn.style.boxShadow = '0 4px 12px rgba(244, 63, 94, 0.4)';
                titleEl.textContent = 'تأكيد إجراء الحذف';
                titleEl.className = 'text-base font-black text-rose-600 dark:text-rose-400';
            } else if (level === 'critical') {
                // Amber/Yellow for critical actions (e.g. undo, cancel, unlink)
                iconBox.className = 'w-16 h-16 bg-amber-500/10 dark:bg-amber-500/20 text-amber-500 rounded-full flex items-center justify-center text-3xl mb-1 animate-pulse';
                yesBtn.style.background = 'linear-gradient(135deg, #eab308, #ca8a04)';
                yesBtn.style.boxShadow = '0 4px 12px rgba(234, 179, 8, 0.4)';
                titleEl.textContent = 'تأكيد إجراء حرج';
                titleEl.className = 'text-base font-black text-amber-600 dark:text-amber-400';
            } else {
                // Indigo/Blue for normal actions
                iconBox.className = 'w-16 h-16 bg-indigo-500/10 dark:bg-indigo-500/20 text-indigo-500 rounded-full flex items-center justify-center text-3xl mb-1 animate-pulse';
                yesBtn.style.background = 'linear-gradient(135deg, #4f46e5, #0ea5e9)';
                yesBtn.style.boxShadow = '0 4px 12px rgba(79, 70, 229, 0.3)';
                titleEl.textContent = 'تأكيد حفظ التغيير';
                titleEl.className = 'text-base font-black text-slate-900 dark:text-white';
            }

            modal.querySelector('#u-confirm-message').textContent = message;
            const iconEl = modal.querySelector('#u-confirm-icon-box i');
            iconEl.className = `fas ${iconClass}`;
            
            const dontAskWrapper = modal.querySelector('#u-confirm-dont-ask-wrapper');
            const dontAskCheckbox = modal.querySelector('#u-confirm-dont-ask');
            if (dontAskKey) {
                dontAskWrapper.classList.remove('hidden');
                dontAskCheckbox.checked = false;
            } else {
                dontAskWrapper.classList.add('hidden');
            }

            setTimeout(() => {
                modal.classList.remove('pointer-events-none');
                modal.classList.add('opacity-100');
                modal.querySelector('.transform').classList.remove('scale-95');
                modal.querySelector('.transform').classList.add('scale-100');
            }, 50);

            const yesBtnElement = modal.querySelector('#u-confirm-btn-yes');
            const noBtn = modal.querySelector('#u-confirm-btn-no');

            const handleDecision = (choice) => {
                if (choice && dontAskKey && dontAskCheckbox.checked) {
                    localStorage.setItem(dontAskKey, 'true');
                }
                
                modal.classList.add('pointer-events-none');
                modal.classList.remove('opacity-100');
                modal.querySelector('.transform').classList.remove('scale-100');
                modal.querySelector('.transform').classList.add('scale-95');
                
                yesBtnElement.removeEventListener('click', yesHandler);
                noBtn.removeEventListener('click', noHandler);
                resolve(choice);
            };

            const yesHandler = () => handleDecision(true);
            const noHandler = () => handleDecision(false);

            yesBtnElement.addEventListener('click', yesHandler);
            noBtn.addEventListener('click', noHandler);
        });
    }

    // Make showPremiumConfirm globally accessible
    window.showPremiumConfirm = showPremiumConfirm;

    // Capture globally all click events on elements that trigger a confirm prompt
    document.addEventListener('click', async function(e) {
        let target = e.target.closest('a, button, input[type="submit"], input[type="button"]');
        if (!target) return;

        let onclickAttr = target.getAttribute('onclick');
        // Only match native confirm() calls, NOT custom function names like confirmDelete()
        let hasConfirm = onclickAttr && /(?:^|[^a-zA-Z_])confirm\s*\(/.test(onclickAttr);
        
        let form = target.closest('form');
        let formOnsubmit = form ? form.getAttribute('onsubmit') : null;
        let hasFormConfirm = formOnsubmit && /(?:^|[^a-zA-Z_])confirm\s*\(/.test(formOnsubmit);

        if (hasConfirm || hasFormConfirm) {
            e.preventDefault();
            e.stopPropagation();

            let rawCode = hasConfirm ? onclickAttr : formOnsubmit;
            let message = "هل أنت متأكد من تنفيذ هذا الإجراء؟";
            let match = rawCode.match(/confirm\(['"](.*?)['"]\)/);
            if (match && match[1]) {
                message = match[1];
            }

            let level = 'normal';
            let icon = 'fa-check-double';
            const msgLower = message.toLowerCase();
            if (msgLower.includes('حذف') || msgLower.includes('مسح') || msgLower.includes('نهائي') || msgLower.includes('إزالة') || msgLower.includes('delete') || msgLower.includes('remove')) {
                level = 'danger';
                icon = 'fa-trash-alt';
            } else if (msgLower.includes('تراجع') || msgLower.includes('إلغاء') || msgLower.includes('فك') || msgLower.includes('تعطيل') || msgLower.includes('cancel') || msgLower.includes('undo') || msgLower.includes('إلغاء الارتباط')) {
                level = 'critical';
                icon = 'fa-exclamation-triangle';
            }

            // Temporarily replace or disable confirm to proceed on approval
            if (hasConfirm) {
                target.setAttribute('onclick', onclickAttr.replace(/return\s+confirm\(.*?\);?/, 'return true;'));
            } else if (hasFormConfirm) {
                form.setAttribute('onsubmit', formOnsubmit.replace(/return\s+confirm\(.*?\);?/, 'return true;'));
            }

            // Create a unique key for "dont ask again" based on the message content
            const safeKey = 'confirm_' + message.replace(/[^a-zA-Z0-9]/g, '').substring(0, 20);
            const confirmed = await showPremiumConfirm(message, icon, level, safeKey);
            
            if (confirmed) {
                if (hasConfirm) {
                    // Try AJAX extraction if it's a link or button with href
                    if (target.tagName === 'A' && target.href && !target.href.includes('javascript:')) {
                        executeAjaxAction(target.href);
                    } else {
                        target.click();
                    }
                } else if (hasFormConfirm) {
                    form.submit();
                }
                
                // Trigger immediate critical alert check if available
                setTimeout(() => {
                    if (typeof window.fetchCriticalAlerts === 'function') window.fetchCriticalAlerts();
                }, 1500);
            }

            // Restore original attributes
            if (hasConfirm) {
                target.setAttribute('onclick', onclickAttr);
            } else if (hasFormConfirm) {
                form.setAttribute('onsubmit', formOnsubmit);
            }
        }
    }, true);
    
    // Premium AJAX Processor for silent updates without full reload
    async function executeAjaxAction(url) {
        try {
            const main = document.querySelector('main');
            if (main) main.style.opacity = '0.5';
            
            const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }});
            if (response.redirected) {
                // If it redirected, fetch the new URL content
                const finalRes = await fetch(response.url);
                const html = await finalRes.text();
                swapMainContent(html);
            } else {
                const html = await response.text();
                swapMainContent(html);
            }
        } catch (e) {
            console.error(e);
            window.location.href = url; // Fallback
        }
    }

    async function executeAjaxForm(form) {
        try {
            const main = document.querySelector('main');
            if (main) main.style.opacity = '0.5';
            
            const formData = new FormData(form);
            const url = form.getAttribute('action') || window.location.href;
            const method = form.getAttribute('method') || 'POST';
            
            const response = await fetch(url, {
                method: method,
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            
            if (response.redirected) {
                const finalRes = await fetch(response.url);
                const html = await finalRes.text();
                swapMainContent(html);
            } else {
                const html = await response.text();
                swapMainContent(html);
            }
        } catch (e) {
            console.error(e);
            form.submit(); // Fallback
        }
    }
    
    function swapMainContent(htmlText) {
        const parser = new DOMParser();
        const doc = parser.parseFromString(htmlText, 'text/html');
        
        // Update elements
        ['main', '.u-main', '#u-notify'].forEach(selector => {
            const oldEl = document.querySelector(selector);
            const newEl = doc.querySelector(selector);
            if (oldEl && newEl) oldEl.innerHTML = newEl.innerHTML;
        });
        
        const main = document.querySelector('main');
        if (main) {
            main.style.opacity = '1';
            main.style.transition = 'opacity 0.3s ease';
        }
        
        // Re-execute scripts inside main if necessary or let existing handlers take over
    }

    // Premium Confirmation-based AJAX Image/Cover/Logo Upload (Smooth & Instant Visuals)
    document.addEventListener("DOMContentLoaded", function() {
        const uploadInputs = [
            { id: 'cover_image_input', action: 'ajax_upload_cover', previewId: 'coverPreview', containerId: 'coverContainer' },
            { id: 'avatar_image_input', action: 'ajax_upload_avatar', previewId: 'avatarPreview', containerId: 'logoContainer' },
            { id: 'logo_image_input', action: 'ajax_upload_logo', previewId: 'logoPreview', containerId: 'logoContainer' }
        ];

        const profileAvatarInput = { id: 'avatar_image_input', action: 'ajax_upload_avatar', previewId: 'avatarPreview', containerId: '' };
        uploadInputs.push(profileAvatarInput);

        uploadInputs.forEach(cfg => {
            const input = document.getElementById(cfg.id);
            if (!input) return;

            input.addEventListener('change', async function() {
                if (!input.files || input.files.length === 0) return;

                const file = input.files[0];
                const confirmMsg = cfg.action === 'ajax_upload_cover' 
                    ? "هل أنت متأكد من تغيير وحفظ صورة الغلاف؟" 
                    : "هل أنت متأكد من تغيير وحفظ الصورة الشخصية / الشعار؟";

                const confirmed = await showPremiumConfirm(confirmMsg, cfg.action === 'ajax_upload_cover' ? 'fa-mountain' : 'fa-camera');
                if (!confirmed) {
                    input.value = ''; // Clear selected file
                    return;
                }

                // Prepare AJAX FormData
                const formData = new FormData();
                const fileFieldName = cfg.action === 'ajax_upload_cover' ? 'cover_image' : (cfg.id === 'logo_image_input' ? 'logo' : 'avatar');
                formData.append(fileFieldName, file);
                formData.append('action', cfg.action);
                
                // Get CSRF Token
                const csrfInput = document.querySelector("input[name='_csrf']");
                if (csrfInput) {
                    formData.append('_csrf', csrfInput.value);
                }

                // Show visual loading overlay/opacity transition on preview element
                const previewEl = document.getElementById(cfg.previewId);
                if (previewEl) {
                    previewEl.style.opacity = '0.5';
                    previewEl.style.filter = 'blur(2px)';
                    previewEl.style.transition = 'all 0.3s ease';
                }

                try {
                    // Send to current page URL
                    const response = await fetch(window.location.href, {
                        method: 'POST',
                        body: formData
                    });
                    
                    const responseText = await response.text();
                    let data;
                    try {
                        data = JSON.parse(responseText);
                    } catch (jsonErr) {
                        console.error("Server output was not JSON:", responseText);
                        throw new Error("استجابة الخادم غير صالحة. يرجى التأكد من الجلسة وإعادة المحاولة.");
                    }

                    if (data.success && data.url) {
                        // Dynamically update image/placeholder in DOM
                        let img = document.getElementById(cfg.previewId);
                        
                        // If it's a placeholder div (not an img tag), swap it with an img tag
                        if (!img || img.tagName !== 'IMG') {
                            const container = document.getElementById(cfg.containerId) || (previewEl ? previewEl.parentElement : null);
                            if (container) {
                                container.innerHTML = `<img id="${cfg.previewId}" src="${data.url}" class="w-full h-full object-cover transition-transform duration-700 hover:scale-105">`;
                                img = document.getElementById(cfg.previewId);
                            }
                        } else {
                            img.src = data.url;
                        }

                        if (img) {
                            img.style.opacity = '1';
                            img.style.filter = '';
                            img.style.transition = 'all 0.3s ease';
                        }
                        
                        // Show premium toast alert or uNotify/notify if available
                        if (window.notify) {
                            window.notify('تم تغيير وحفظ الصورة بنجاح!', true);
                        } else if (window.uNotify) {
                            uNotify({ type: 'success', text: 'تم تغيير وحفظ الصورة بنجاح!' });
                        } else {
                            alert('تم تغيير وحفظ الصورة بنجاح!');
                        }
                    } else {
                        throw new Error(data.error || 'فشل الرفع');
                    }
                } catch (err) {
                    console.error("Image upload failed:", err);
                    if (window.notify) {
                        window.notify("خطأ: " + (err.message || "حدث خطأ غير متوقع أثناء الرفع."), false);
                    } else {
                        alert("خطأ: " + (err.message || "حدث خطأ غير متوقع أثناء الرفع."));
                    }
                    
                    if (previewEl) {
                        previewEl.style.opacity = '1';
                        previewEl.style.filter = '';
                    }
                } finally {
                    input.value = ''; // Always reset to allow choosing same file later
                }
            });
        });
    });

    // Premium Critical Alert Polling System
    document.addEventListener("DOMContentLoaded", function() {
        if (!window.CURRENT_USER || (window.CURRENT_USER.role !== 'admin' && window.CURRENT_USER.role !== 'super_admin')) return;
        
        function buildCriticalModal(alerts) {
            if (document.getElementById('criticalSystemAlertOverlay')) {
                document.getElementById('criticalSystemAlertOverlay').remove();
            }
            
            let alertsHtml = '';
            alerts.forEach(alert => {
                const isError = alert.is_error;
                const iconClass = isError 
                    ? 'fa-triangle-exclamation text-amber-600 dark:text-amber-400 bg-amber-100 dark:bg-amber-900/40 border border-amber-200 dark:border-amber-800/50'
                    : 'fa-fire text-rose-600 dark:text-rose-400 bg-rose-100 dark:bg-rose-900/40 border border-rose-200 dark:border-rose-800/50';
                
                alertsHtml += `
                    <div class="group flex gap-4 items-start p-4 bg-white dark:bg-slate-800 border border-slate-100 dark:border-slate-700 rounded-2xl hover:shadow-md transition-all duration-300">
                        <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 shadow-sm transition-transform group-hover:scale-110 ${iconClass}">
                            <i class="fas ${iconClass.split(' ')[0]} text-lg"></i>
                        </div>
                        <div class="flex-1">
                            <div class="flex justify-between items-center mb-1">
                                <div class="font-bold text-sm text-black dark:text-white uppercase tracking-wide">
                                    ${alert.title}
                                </div>
                                <div class="text-[10px] font-bold text-slate-800 dark:text-white bg-slate-200 dark:bg-slate-700 px-2 py-1 rounded-md">
                                    ${alert.formatted_date}
                                </div>
                            </div>
                            <div class="text-xs font-bold text-slate-900 dark:text-slate-200 leading-relaxed">
                                ${alert.description}
                            </div>
                        </div>
                    </div>
                `;
            });

            const modalHtml = `
                <div id="criticalSystemAlertOverlay" class="fixed inset-0 z-[9999] bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-md flex items-center justify-center p-4 opacity-0 transition-all duration-500">
                    <div class="bg-white dark:bg-slate-900 border border-rose-100 dark:border-rose-900/50 rounded-[2rem] shadow-[0_20px_50px_-12px_rgba(225,29,72,0.3)] dark:shadow-[0_20px_50px_-12px_rgba(0,0,0,0.5)] max-w-lg w-full overflow-hidden transform scale-95 transition-all duration-500" id="criticalSystemAlertBox">
                        <!-- Header -->
                        <div class="relative bg-gradient-to-r from-rose-600 to-rose-500 dark:from-rose-900 dark:to-rose-800 p-8 text-white overflow-hidden">
                            <!-- Decorative Elements -->
                            <div class="absolute -right-10 -top-10 w-40 h-40 bg-white/10 rounded-full blur-2xl"></div>
                            <div class="absolute -left-10 -bottom-10 w-32 h-32 bg-black/10 rounded-full blur-xl"></div>
                            
                            <div class="relative z-10 flex items-center gap-5">
                                <div class="w-16 h-16 rounded-2xl bg-white/20 dark:bg-black/20 flex items-center justify-center text-3xl shrink-0 backdrop-blur-md border border-white/30 dark:border-white/10 shadow-inner">
                                    <i class="fas fa-shield-virus animate-pulse text-white"></i>
                                </div>
                                <div>
                                    <h3 class="text-2xl font-black tracking-tight text-white">تنبيهات أمنية وحرجة!</h3>
                                    <p class="text-rose-100 dark:text-rose-200/80 text-sm mt-1.5 font-medium">تم رصد أحداث تتطلب انتباهك فوراً</p>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Body -->
                        <div class="p-6 max-h-[55vh] overflow-y-auto custom-scrollbar bg-slate-50/50 dark:bg-slate-900/50">
                            <div class="space-y-3">
                                ${alertsHtml}
                            </div>
                        </div>
                        
                        <!-- Footer -->
                        <div class="p-6 border-t border-slate-100 dark:border-slate-800 bg-white dark:bg-slate-900 flex justify-end gap-3">
                            <a href="${window.SITE_ROOT}/admin/notifications.php" class="px-5 py-2.5 rounded-xl text-sm font-bold text-slate-600 dark:text-slate-300 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 transition-colors">
                                سجل التنبيهات كامل
                            </a>
                            <button onclick="window.dismissCriticalModal()" class="px-6 py-2.5 rounded-xl text-sm font-bold text-white bg-gradient-to-r from-rose-500 to-rose-600 hover:from-rose-600 hover:to-rose-700 shadow-lg shadow-rose-500/30 transition-all hover:-translate-y-0.5">
                                علم، شكراً للتنبيه
                            </button>
                        </div>
                    </div>
                </div>
            `;
            
            document.body.insertAdjacentHTML('beforeend', modalHtml);
            
            // Trigger animation
            setTimeout(() => {
                const overlay = document.getElementById('criticalSystemAlertOverlay');
                const box = document.getElementById('criticalSystemAlertBox');
                if(overlay && box) {
                    overlay.style.opacity = '1';
                    box.style.transform = 'scale(1)';
                }
                
                // Play notification sound
                try {
                    const audio = new Audio(window.SITE_ROOT + '/assets/sounds/alert.mp3');
                    audio.play().catch(e => {});
                } catch(e) {}
            }, 50);
        }

        window.dismissCriticalModal = function() {
            // Hide and remove modal
            const overlay = document.getElementById('criticalSystemAlertOverlay');
            if (overlay) {
                overlay.style.opacity = '0';
                setTimeout(() => overlay.remove(), 500);
            }
            // Mark as seen on server so it doesn't pop up again
            fetch(window.SITE_ROOT + '/api/mark_critical_alerts_seen.php').catch(console.error);
        };

        window.fetchCriticalAlerts = function() {
            // Prevent caching by appending a timestamp
            const t = new Date().getTime();
            fetch(window.SITE_ROOT + '/api/check_critical_alerts.php?_t=' + t, {
                credentials: 'same-origin'
            })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success' && data.alerts && data.alerts.length > 0) {
                        buildCriticalModal(data.alerts);
                    }
                })
                .catch(console.error);
        };

        // Check initially immediately after load
        setTimeout(window.fetchCriticalAlerts, 200);
        // Then poll every 30 seconds
        setInterval(window.fetchCriticalAlerts, 30000);
    });
    </script>
</body>
</html>
