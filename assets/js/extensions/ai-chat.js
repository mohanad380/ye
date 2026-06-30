/* ============================================================
 *  AI Medical Assistant — Floating Chat Widget Client
 * ============================================================
 *  - Fetches /api/ai/config.php at load
 *  - Opens/closes panel; persists state in localStorage
 *  - Sends messages to /api/ai/chat.php (server holds API keys)
 *  - Renders messages, typing indicator, conversation history
 *  - 100% theme-aware (Light/Dark) via CSS variables
 * ============================================================ */

(function () {
  'use strict';

  // Don't run on admin pages by default; admins still have access
  // but we keep the widget out of admin area to avoid UI clutter.
  // (Can be re-enabled via window.AI_FORCE_SHOW = true.)
  const onAdmin = /\/admin\//.test(location.pathname);
  if (onAdmin && !window.AI_FORCE_SHOW) return;

  const STATE_KEY = 'ymd_ai_state';
  const PANEL_OPEN_KEY = 'ymd_ai_open';
  const BASE = (window.SITE_ROOT || '') + '/api/ai';

  let config = null;
  let currentConvId = null;
  let isSending = false;
  let csrf = '';

  /* ---------- helpers ---------- */
  function $(html) {
    const wrap = document.createElement('div');
    wrap.innerHTML = html.trim();
    return wrap.firstElementChild;
  }
  function escapeHtml(s) {
    return String(s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }
  function nl2br(s) {
    return escapeHtml(s).replace(/\n/g, '<br>');
  }
  function fmtTime(d) {
    try {
      return new Date(d).toLocaleTimeString('ar-EG', { hour: '2-digit', minute: '2-digit' });
    } catch (e) { return ''; }
  }
  async function api(path, opts = {}) {
    const res = await fetch(BASE + path, {
      credentials: 'same-origin',
      headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...(csrf ? { 'X-CSRF-Token': csrf } : {}),
        ...(opts.headers || {})
      },
      ...opts,
    });
    let data = null;
    try { data = await res.json(); } catch (e) { data = null; }
    if (!res.ok) {
      const err = (data && data.error) ? data.error : ('خطأ ' + res.status);
      throw new Error(err);
    }
    return data;
  }

  /* ---------- DOM creation ---------- */
  let fab, panel, msgArea, input, sendBtn, historyEl, headerName, footerRate;

  function build() {
    // Floating Action Button
    fab = $(`
      <button class="ai-fab" type="button" aria-label="المساعد الطبي الذكي" title="المساعد الطبي الذكي">
        <i class="fas fa-robot" aria-hidden="true"></i>
        <span class="ai-badge">1</span>
      </button>
    `);
    document.body.appendChild(fab);

    // Panel
    panel = $(`
      <section class="ai-panel" role="dialog" aria-labelledby="ai-bot-name" aria-modal="false">
        <header class="ai-header">
          <div class="ai-avatar"><i class="fas fa-user-doctor"></i></div>
          <div class="ai-title">
            <div class="name" id="ai-bot-name">المساعد الطبي اليمني</div>
            <div class="status"><span class="dot"></span> متصل وجاهز</div>
          </div>
          <div class="ai-actions">
            <button type="button" class="ai-btn-history" title="المحادثات السابقة" aria-label="المحادثات السابقة">
              <i class="fas fa-clock-rotate-left"></i>
            </button>
            <button type="button" class="ai-btn-new" title="محادثة جديدة" aria-label="محادثة جديدة">
              <i class="fas fa-plus"></i>
            </button>
            <button type="button" class="ai-btn-close" title="إغلاق" aria-label="إغلاق">
              <i class="fas fa-times"></i>
            </button>
          </div>
        </header>
        <div class="ai-history" aria-label="المحادثات السابقة"></div>
        <div class="ai-messages" id="ai-messages" aria-live="polite"></div>
        <div class="ai-composer">
          <textarea
            id="ai-input"
            rows="1"
            placeholder="اكتب رسالتك هنا..."
            aria-label="رسالتك"
            maxlength="4000"></textarea>
          <button class="ai-send" type="button" aria-label="إرسال" title="إرسال (Enter)">
            <i class="fas fa-paper-plane"></i>
          </button>
        </div>
        <div class="ai-footer-note">
          <span class="rate"><i class="fas fa-shield-halved"></i> ردود إرشادية ولا تُغني عن استشارة الطبيب</span>
          <span class="rate ai-rate-info"></span>
        </div>
      </section>
    `);
    document.body.appendChild(panel);

    // Refs
    msgArea    = panel.querySelector('#ai-messages');
    input      = panel.querySelector('#ai-input');
    sendBtn    = panel.querySelector('.ai-send');
    historyEl  = panel.querySelector('.ai-history');
    headerName = panel.querySelector('#ai-bot-name');
    footerRate = panel.querySelector('.ai-rate-info');

    // Events
    fab.addEventListener('click', togglePanel);
    panel.querySelector('.ai-btn-close').addEventListener('click', () => setOpen(false));
    panel.querySelector('.ai-btn-new').addEventListener('click', startNewConversation);
    panel.querySelector('.ai-btn-history').addEventListener('click', toggleHistory);
    sendBtn.addEventListener('click', send);
    input.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault();
        send();
      }
    });
    input.addEventListener('input', autoResize);
  }

  function autoResize() {
    input.style.height = 'auto';
    input.style.height = Math.min(input.scrollHeight, 120) + 'px';
  }

  /* ---------- panel state ---------- */
  function setOpen(open) {
    if (open) {
      panel.classList.add('open');
      localStorage.setItem(PANEL_OPEN_KEY, '1');
      setTimeout(() => input && input.focus(), 200);
      fab.classList.remove('has-unread');
    } else {
      panel.classList.remove('open');
      localStorage.setItem(PANEL_OPEN_KEY, '0');
      historyEl.classList.remove('open');
    }
  }
  function togglePanel() { setOpen(!panel.classList.contains('open')); }

  function toggleHistory() {
    const willOpen = !historyEl.classList.contains('open');
    historyEl.classList.toggle('open', willOpen);
    if (willOpen) loadHistory();
  }

  /* ---------- welcome screen ---------- */
  function renderWelcome() {
    msgArea.innerHTML = '';
    const w = $(`
      <div class="ai-welcome">
        <div class="ico"><i class="fas fa-user-doctor"></i></div>
        <h4>${escapeHtml(config.bot_name || 'المساعد الطبي اليمني')}</h4>
        <p>${escapeHtml(config.welcome_message || '')}</p>
        <div class="ai-suggestions">
          <button type="button" class="ai-chip" data-q="ما هو أفضل تخصص لعلاج آلام الظهر المزمنة؟">آلام الظهر</button>
          <button type="button" class="ai-chip" data-q="أبحث عن طبيب أطفال جيد في صنعاء">طبيب أطفال</button>
          <button type="button" class="ai-chip" data-q="ما الفرق بين الطبيب العام وطبيب الباطنية؟">الباطنية vs عام</button>
          <button type="button" class="ai-chip" data-q="ما هي الأعراض التي تستدعي زيارة الطوارئ فوراً؟">حالات الطوارئ</button>
        </div>
      </div>
    `);
    msgArea.appendChild(w);
    w.querySelectorAll('.ai-chip').forEach(btn => {
      btn.addEventListener('click', () => {
        input.value = btn.dataset.q;
        autoResize();
        send();
      });
    });
  }

  /* ---------- messages render ---------- */
  function appendMessage(role, content, meta) {
    // Remove welcome if present
    const w = msgArea.querySelector('.ai-welcome');
    if (w) w.remove();

    const cls = role === 'user' ? 'user' : (role === 'error' ? 'error' : 'bot');
    const node = $(`
      <div class="ai-msg ${cls}">
        <div class="content">${nl2br(content)}</div>
        ${meta ? `<div class="meta">${escapeHtml(meta)}</div>` : ''}
      </div>
    `);
    msgArea.appendChild(node);
    msgArea.scrollTop = msgArea.scrollHeight;
    return node;
  }

  function showTyping() {
    const node = $(`<div class="ai-typing"><span></span><span></span><span></span></div>`);
    msgArea.appendChild(node);
    msgArea.scrollTop = msgArea.scrollHeight;
    return node;
  }

  /* ---------- send ---------- */
  async function send() {
    if (isSending) return;
    const text = (input.value || '').trim();
    if (!text) return;
    if (!config || !config.enabled) {
      appendMessage('error', 'المساعد معطّل حالياً.');
      return;
    }
    isSending = true;
    sendBtn.disabled = true;
    sendBtn.innerHTML = '<i class="fas fa-spinner"></i>';

    appendMessage('user', text);
    input.value = '';
    autoResize();

    const typing = showTyping();

    try {
      const data = await api('/chat.php', {
        method: 'POST',
        body: JSON.stringify({
          message: text,
          conversation_id: currentConvId || undefined,
        }),
      });
      typing.remove();
      currentConvId = data.conversation_id;
      const metaParts = [];
      if (data.provider) metaParts.push(data.provider);
      if (data.latency_ms) metaParts.push(data.latency_ms + ' ms');
      appendMessage('assistant', data.reply, metaParts.join(' • '));
      updateRate(data.rate);
    } catch (e) {
      typing.remove();
      appendMessage('error', e.message || 'تعذّر إرسال الرسالة');
    } finally {
      isSending = false;
      sendBtn.disabled = false;
      sendBtn.innerHTML = '<i class="fas fa-paper-plane"></i>';
      input.focus();
    }
  }

  function updateRate(rate) {
    if (!rate) return;
    footerRate.innerHTML = `<i class="fas fa-gauge"></i> ${rate.used}/${rate.limit}`;
  }

  /* ---------- new / history ---------- */
  async function startNewConversation() {
    currentConvId = null;
    renderWelcome();
    historyEl.classList.remove('open');
  }

  async function loadHistory() {
    historyEl.innerHTML = '<div class="empty"><i class="fas fa-spinner fa-spin"></i> جارٍ التحميل…</div>';
    try {
      const data = await api('/conversations.php');
      const list = (data.conversations || []);
      if (!list.length) {
        historyEl.innerHTML = '<div class="empty">لا توجد محادثات سابقة</div>';
        return;
      }
      historyEl.innerHTML = '';
      list.forEach(c => {
        const item = $(`
          <div class="item" data-id="${c.id}">
            <span class="title"><i class="fas fa-comment-dots"></i> ${escapeHtml(c.title || 'محادثة')}</span>
            <button class="del" title="حذف"><i class="fas fa-trash"></i></button>
          </div>
        `);
        item.querySelector('.title').addEventListener('click', () => openConversation(c.id));
        item.querySelector('.del').addEventListener('click', (e) => {
          e.stopPropagation();
          deleteConversation(c.id, item);
        });
        historyEl.appendChild(item);
      });
    } catch (e) {
      historyEl.innerHTML = `<div class="empty">خطأ: ${escapeHtml(e.message)}</div>`;
    }
  }

  async function openConversation(id) {
    historyEl.classList.remove('open');
    msgArea.innerHTML = '<div class="ai-welcome"><i class="fas fa-spinner fa-spin" style="font-size:24px;color:var(--ai-primary)"></i></div>';
    try {
      const data = await api('/conversations.php?id=' + encodeURIComponent(id));
      currentConvId = id;
      msgArea.innerHTML = '';
      (data.messages || []).forEach(m => {
        if (m.role === 'system') return;
        const meta = m.provider ? (m.provider + (m.model ? ' • ' + m.model : '')) : '';
        appendMessage(m.role, m.content, meta);
      });
    } catch (e) {
      appendMessage('error', 'تعذّر تحميل المحادثة: ' + e.message);
    }
  }

  async function deleteConversation(id, itemEl) {
    if (!confirm('حذف هذه المحادثة؟')) return;
    try {
      await api('/conversations.php', {
        method: 'POST',
        body: JSON.stringify({ action: 'delete', id }),
      });
      itemEl.remove();
      if (currentConvId === id) startNewConversation();
    } catch (e) {
      alert('تعذّر الحذف: ' + e.message);
    }
  }

  /* ---------- init ---------- */
  async function init() {
    try {
      const res = await fetch(BASE + '/config.php', { credentials: 'same-origin' });
      config = await res.json();
    } catch (e) {
      return; // fail silently
    }
    if (!config || !config.ok || !config.enabled) return;
    // If anonymous and bot not public-visible → don't show
    if (!config.is_logged_in && !config.public_visible) return;

    csrf = config.csrf || '';
    build();

    if (config.bot_name) headerName.textContent = config.bot_name;
    if (config.theme_color) {
      document.documentElement.style.setProperty('--ai-primary', config.theme_color);
    }
    if (config.position === 'right') {
      fab.style.left = 'auto'; fab.style.right = '24px';
      panel.style.left = 'auto'; panel.style.right = '24px';
    }

    renderWelcome();

    // Restore open state
    if (localStorage.getItem(PANEL_OPEN_KEY) === '1') {
      setTimeout(() => setOpen(true), 350);
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
