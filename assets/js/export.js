/**
 * نظام التصدير والمشاركة الشامل المطور - الدليل الطبي اليمني
 * يعتمد على ExcelJS لملفات إكسل جذابة، ونظام html2canvas/jsPDF لضمان التحميل الفوري بصيغة PDF وتوافق تام مع العربية.
 */

let currentExportTarget = null;
let currentExportFilename = 'export';
let currentExportType = 'general';
/* ─── تسجيل أحداث واجهة المستخدم ─── */
async function logJSAction(action, desc, meta = {}) {
    try {
        await fetch('/11/api/log_event.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action, description: desc, metadata: meta, _csrf: typeof window.RBAC_CSRF !== 'undefined' ? window.RBAC_CSRF : '' })
        });
    } catch(e) {}
}

/* ─── فتح/إغلاق المودال ─── */
window.openExportModal = function(targetId, filename, type) {
    currentExportTarget = document.getElementById(targetId);
    currentExportFilename = filename || 'تقرير_' + Date.now();
    currentExportType = type || 'general';

    document.getElementById('exportFilenameDisplay').innerText = currentExportFilename.replace(/_/g, ' ');
    const modal   = document.getElementById('exportModal');
    const content = document.getElementById('exportModalContent');

    modal.classList.remove('hidden');
    modal.classList.add('flex');
    setTimeout(() => {
        content.classList.remove('scale-95', 'opacity-0');
        content.classList.add('scale-100', 'opacity-100');
    }, 10);

    logJSAction('ui_modal_open', 'فتح نافذة خيارات التصدير والمشاركة لنوع: ' + currentExportType, { 
        target_id: targetId, 
        filename: currentExportFilename 
    });
};

window.closeExportModal = function(isCancel = false) {
    const modal   = document.getElementById('exportModal');
    const content = document.getElementById('exportModalContent');

    content.classList.remove('scale-100', 'opacity-100');
    content.classList.add('scale-95', 'opacity-0');
    setTimeout(() => {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }, 200);

    if (isCancel) {
        logJSAction('ui_modal_close', 'إغلاق نافذة التصدير دون تنفيذ العملية', { type: currentExportType });
    }
};

// إغلاق المودال عند النقر في الخارج
document.getElementById('exportModal')?.addEventListener('click', function(e) {
    if (e.target === this) closeExportModal(true);
});

/* ─── استخراج البيانات النظيفة من الجدول ─── */
function getCleanTableData() {
    if (!currentExportTarget) return null;
    const table = currentExportTarget.tagName === 'TABLE'
        ? currentExportTarget
        : currentExportTarget.querySelector('table');
    if (!table) return null;

    const skipHeaders = ['الإجراءات', 'Actions', 'العمليات', ''];
    const headers = [];
    const headerIndices = [];

    table.querySelectorAll('thead th').forEach((th, i) => {
        const txt = th.innerText.trim();
        if (!skipHeaders.includes(txt)) {
            headers.push(txt);
            headerIndices.push(i);
        }
    });

    const rows = [];
    table.querySelectorAll('tbody tr').forEach(tr => {
        const cells = tr.querySelectorAll('td');
        const row = headerIndices.map(i => {
            const cell = cells[i];
            if (!cell) return '';
            const clone = cell.cloneNode(true);
            clone.querySelectorAll('button, form, select, input, .no-print, i.fas, i.far, i.fab').forEach(el => el.remove());
            let text = clone.innerText.trim().replace(/\s+/g, ' ');
            return text;
        });
        if(row.some(c => c !== '')) {
            rows.push(row);
        }
    });

    return { headers, rows, count: rows.length };
}

/* ─── بناء محتوى HTML للتصدير البصري (صورة / PDF) بتصميم وسطي ─── */
function buildExportHTML(data) {
    const sysName   = 'الدليل الطبي اليمني الشامل';
    const title     = currentExportFilename.replace(/_/g, ' ');
    const timestamp = new Date().toLocaleString('ar-EG', {
        year: 'numeric', month: 'long', day: 'numeric',
        hour: '2-digit', minute: '2-digit'
    });

    let tableRows = '';
    data.rows.forEach((row, idx) => {
        const bg = idx % 2 === 0 ? '#ffffff' : '#f8fafc';
        const cells = row.map(c =>
            `<td style="padding:14px 16px;border-bottom:1px solid #e2e8f0;font-size:14px;color:#1e293b;text-align:right;">${c}</td>`
        ).join('');
        tableRows += `<tr style="background:${bg};">${cells}</tr>`;
    });

    const headerCells = data.headers.map(h =>
        `<th style="padding:16px;background:#0ea5e9;color:#fff;font-weight:700;font-size:14px;text-align:right;white-space:nowrap;border:1px solid #0284c7;">${h}</th>`
    ).join('');

    return `
    <div style="font-family:'Cairo','Tajawal',system-ui,sans-serif;direction:rtl;padding:40px;background:#fff;color:#0f172a;width:100%;max-width:1200px;margin:0 auto;box-sizing:border-box;">
        <!-- الترويسة الوسطية -->
        <div style="text-align:center;border-bottom:4px solid #0ea5e9;padding-bottom:20px;margin-bottom:30px;">
            <h1 style="font-size:36px;font-weight:900;color:#0369a1;margin:0 0 10px 0;">${sysName}</h1>
            <h2 style="font-size:24px;font-weight:700;color:#334155;margin:0 0 15px 0;">تقرير: ${title}</h2>
            <div style="display:flex;justify-content:center;gap:30px;font-size:15px;color:#64748b;font-weight:600;">
                <div>تاريخ التصدير: <span style="color:#0f172a;">${timestamp}</span></div>
                <div>إجمالي السجلات: <span style="color:#0f172a;">${data.count}</span></div>
            </div>
        </div>
        
        <table style="width:100%;border-collapse:collapse;border:1px solid #cbd5e1;border-radius:8px;overflow:hidden;box-shadow:0 4px 6px -1px rgba(0,0,0,.05);">
            <thead><tr>${headerCells}</tr></thead>
            <tbody>${tableRows}</tbody>
        </table>
        
        <div style="margin-top:40px;padding-top:20px;border-top:1px solid #e2e8f0;text-align:center;font-size:13px;color:#94a3b8;font-weight:600;">
            تم توليد هذا التقرير آلياً بواسطة نظام الإدارة الموحد - Yemen Medical Directory &copy; ${new Date().getFullYear()}
        </div>
    </div>`;
}

/* ─── تصدير Excel بتصميم احترافي (ExcelJS) ─── */
async function exportExcel(data) {
    if (!window.ExcelJS) {
        toast('المكتبة قيد التحميل، يرجى المحاولة بعد قليل', 'warning');
        return null;
    }
    
    const wb = new ExcelJS.Workbook();
    wb.creator = 'Yemen Medical Directory';
    wb.created = new Date();
    
    const ws = wb.addWorksheet('البيانات', { views: [{ rightToLeft: true }] });

    // ترويسة التقرير (العنوان الرئيسي)
    ws.mergeCells('A1', String.fromCharCode(65 + data.headers.length - 1) + '1');
    const titleCell = ws.getCell('A1');
    titleCell.value = 'الدليل الطبي اليمني الشامل';
    titleCell.font = { name: 'Arial', size: 22, bold: true, color: { argb: 'FFFFFFFF' } };
    titleCell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF0369A1' } };
    titleCell.alignment = { vertical: 'middle', horizontal: 'center' };
    ws.getRow(1).height = 50;

    // اسم التقرير
    ws.mergeCells('A2', String.fromCharCode(65 + data.headers.length - 1) + '2');
    const subtitleCell = ws.getCell('A2');
    subtitleCell.value = 'تقرير: ' + currentExportFilename.replace(/_/g, ' ');
    subtitleCell.font = { name: 'Arial', size: 16, bold: true, color: { argb: 'FF1E293B' } };
    subtitleCell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF1F5F9' } };
    subtitleCell.alignment = { vertical: 'middle', horizontal: 'center' };
    ws.getRow(2).height = 35;

    // معلومات التقرير (تاريخ وعدد)
    ws.mergeCells('A3', String.fromCharCode(65 + data.headers.length - 1) + '3');
    const infoCell = ws.getCell('A3');
    infoCell.value = `تاريخ التصدير: ${new Date().toLocaleString('ar-EG')}   |   إجمالي السجلات: ${data.count}`;
    infoCell.font = { name: 'Arial', size: 12, color: { argb: 'FF475569' }, bold: true };
    infoCell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF8FAFC' } };
    infoCell.alignment = { vertical: 'middle', horizontal: 'center' };
    ws.getRow(3).height = 25;

    ws.addRow([]); // صف فارغ

    // إضافة ترويسة الأعمدة
    const headerRow = ws.addRow(data.headers);
    headerRow.height = 35;
    headerRow.eachCell((cell) => {
        cell.font = { name: 'Arial', size: 13, bold: true, color: { argb: 'FFFFFFFF' } };
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF0EA5E9' } };
        cell.alignment = { vertical: 'middle', horizontal: 'center' };
        cell.border = {
            top: {style:'thin', color: {argb:'FF0284C7'}},
            bottom: {style:'thin', color: {argb:'FF0284C7'}},
            left: {style:'thin', color: {argb:'FF0284C7'}},
            right: {style:'thin', color: {argb:'FF0284C7'}}
        };
    });

    // إضافة البيانات
    data.rows.forEach((row, index) => {
        const dataRow = ws.addRow(row);
        dataRow.height = 28;
        dataRow.eachCell((cell) => {
            cell.font = { name: 'Arial', size: 12, color: { argb: 'FF1E293B' } };
            cell.alignment = { vertical: 'middle', horizontal: 'right', wrapText: true };
            cell.border = {
                bottom: {style:'thin', color: {argb:'FFE2E8F0'}},
                left: {style:'thin', color: {argb:'FFF1F5F9'}},
                right: {style:'thin', color: {argb:'FFF1F5F9'}}
            };
            if (index % 2 === 1) {
                cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF8FAFC' } };
            }
        });
    });

    ws.addRow([]); // صف فارغ

    // تذييل التقرير
    const footerRowIdx = ws.rowCount + 1;
    ws.mergeCells(`A${footerRowIdx}`, String.fromCharCode(65 + data.headers.length - 1) + footerRowIdx);
    const footerCell = ws.getCell(`A${footerRowIdx}`);
    footerCell.value = `تم توليد هذا التقرير آلياً بواسطة نظام الإدارة الموحد - Yemen Medical Directory © ${new Date().getFullYear()}`;
    footerCell.font = { name: 'Arial', size: 10, color: { argb: 'FF94A3B8' }, italic: true };
    footerCell.alignment = { vertical: 'middle', horizontal: 'center' };
    ws.getRow(footerRowIdx).height = 30;

    // حساب عرض الأعمدة
    ws.columns.forEach((column, i) => {
        let maxLen = data.headers[i].length;
        data.rows.forEach(row => {
            if (row[i] && row[i].toString().length > maxLen) {
                maxLen = row[i].toString().length;
            }
        });
        column.width = Math.min(Math.max(maxLen + 5, 20), 60);
    });

    const buffer = await wb.xlsx.writeBuffer();
    return new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
}

/* ─── التقاط صورة عالية الدقة ─── */
async function captureHTMLCanvas(data) {
    const html = buildExportHTML(data);
    const wrapper = document.createElement('div');
    wrapper.style.position = 'fixed';
    wrapper.style.left = '-9999px';
    wrapper.style.top = '0';
    wrapper.style.width = '1200px';
    wrapper.innerHTML = html;
    document.body.appendChild(wrapper);

    const canvas = await html2canvas(wrapper.firstElementChild, {
        scale: 2,
        useCORS: true,
        backgroundColor: '#ffffff',
        logging: false
    });

    document.body.removeChild(wrapper);
    return canvas;
}

/* ─── تصدير صورة ─── */
async function exportImage(data) {
    const canvas = await captureHTMLCanvas(data);
    return new Promise(resolve => canvas.toBlob(resolve, 'image/png', 1.0));
}

/* ─── تصدير PDF مباشر (بدون طابعة) عن طريق تحويل الصورة إلى PDF لضمان العربية ─── */
async function exportPDFDirect(data) {
    if (!window.jspdf) {
        toast('مكتبة PDF قيد التحميل، يرجى المحاولة بعد قليل', 'warning');
        return null;
    }
    
    const canvas = await captureHTMLCanvas(data);
    const imgData = canvas.toDataURL('image/png', 1.0);
    
    const { jsPDF } = window.jspdf;
    // إنشاء PDF بالعرض (Landscape) بناءً على أبعاد الصورة
    const pdf = new jsPDF({
        orientation: 'landscape',
        unit: 'px',
        format: [canvas.width, canvas.height]
    });
    
    pdf.addImage(imgData, 'PNG', 0, 0, canvas.width, canvas.height);
    const blob = pdf.output('blob');
    return blob;
}

/* ─── تسجيل النشاط في قاعدة البيانات ─── */
async function logExportAction(action, format, status, details, dataCount) {
    try {
        await fetch('/11/api/log_export.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: action,
                format: format,
                status: status,
                details: details,
                filename: currentExportFilename,
                record_count: dataCount,
                _csrf: typeof window.RBAC_CSRF !== 'undefined' ? window.RBAC_CSRF : ''
            })
        });
    } catch(e) { console.error('Failed to log export action', e); }
}

/* ─── تنفيذ التصدير المباشر ─── */
window.executeExport = async function(format) {
    if (!currentExportTarget) return;
    const data = getCleanTableData();
    if (!data || data.count === 0) {
        toast('لا توجد بيانات للتصدير', 'warning');
        return;
    }

    toast('جاري تحضير الملف، يرجى الانتظار...', 'info');

    try {
        let blob, ext;

        if (format === 'excel') {
            blob = await exportExcel(data);
            if(!blob) return;
            ext = '.xlsx';
        }
        else if (format === 'image') {
            blob = await exportImage(data);
            ext = '.png';
        }
        else if (format === 'pdf') {
            blob = await exportPDFDirect(data);
            if(!blob) return;
            ext = '.pdf';
        }

        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = currentExportFilename + ext;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);

        toast('تم تحميل الملف بنجاح ✓', 'success');
        logExportAction('export', format, 'success', 'Downloaded successfully', data.count);
        closeExportModal();
    } catch(err) {
        console.error('Export error:', err);
        logExportAction('export', format, 'failed', err.message || 'Unknown error', data ? data.count : 0);
        toast('حدث خطأ أثناء التصدير', 'error');
    }
};

/* ─── المشاركة الحقيقية كملف ─── */
window.executeShare = async function(format) {
    if (!navigator.share) {
        toast('المشاركة غير مدعومة في هذا المتصفح – سيتم بدء التحميل المباشر', 'warning');
        return executeExport(format);
    }

    const data = getCleanTableData();
    if (!data || data.count === 0) {
        toast('لا توجد بيانات للمشاركة', 'warning');
        return;
    }

    toast('جاري تحضير ملف المشاركة...', 'info');

    try {
        let blob, filename, mimeType;
        const title = currentExportFilename.replace(/_/g, ' ');

        if (format === 'excel') {
            blob = await exportExcel(data);
            if(!blob) return;
            filename = currentExportFilename + '.xlsx';
            // Use generic mime type to bypass strict browser Web Share API checks on some OS
            mimeType = 'application/octet-stream';
        }
        else if (format === 'image') {
            blob = await exportImage(data);
            filename = currentExportFilename + '.png';
            mimeType = 'image/png';
        }
        else if (format === 'pdf') {
            blob = await exportPDFDirect(data);
            if(!blob) return;
            filename = currentExportFilename + '.pdf';
            mimeType = 'application/pdf';
        }

        const file = new File([blob], filename, { type: mimeType });
        const shareData = {
            title: 'الدليل الطبي اليمني - ' + title,
            text: `تقرير ${title} (${data.count} سجل)`,
            files: [file]
        };

        // Directly attempt share without canShare check, as canShare is overly strict on .xlsx
        await navigator.share(shareData);
        toast('تم فتح المشاركة بنجاح', 'success');
        logExportAction('share', format, 'success', 'Native Web Share API', data.count);
        closeExportModal();

    } catch(err) {
        if (err.name !== 'AbortError') {
            console.error('Share Error:', err);
            
            // If the browser strictly rejects the .xlsx file extension, we use the fallback link method
            if (format === 'excel') {
                toast('جاري إنشاء رابط مشاركة آمن للإكسل...', 'info');
                try {
                    const formData = new FormData();
                    const filename = currentExportFilename + '.xlsx';
                    const fileToUpload = new File([await exportExcel(getCleanTableData())], filename);
                    formData.append('file', fileToUpload);
                    
                    const res = await fetch('/11/admin/share_temp.php', { method: 'POST', body: formData });
                    const result = await res.json();
                    
                    if (result.success) {
                        await navigator.share({
                            title: 'الدليل الطبي اليمني - ' + currentExportFilename.replace(/_/g, ' '),
                            text: 'مرفق لكم رابط تحميل تقرير الإكسل المطلوب:',
                            url: result.url
                        });
                        toast('تم فتح المشاركة بنجاح', 'success');
                        logExportAction('share', format, 'success', 'Shared via Link Fallback', data.count);
                        closeExportModal();
                        return;
                    }
                } catch(fallbackErr) {
                    console.error('Fallback Share Error:', fallbackErr);
                    logExportAction('share', format, 'failed', fallbackErr.message || 'Link sharing failed', data.count);
                }
            }
            
            logExportAction('share', format, 'failed', err.message || 'Share rejected by browser', data.count);
            toast('سياسات الأمان في المتصفح تمنع مشاركة هذا النوع. يرجى التحميل.', 'info');
        } else {
            logExportAction('share', format, 'cancelled', 'User aborted share', data.count);
        }
    }
};
