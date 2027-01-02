// Admin "الإشعارات" tab: unread orders, phone/desktop alerts (Web Push), email settings. Backend: api/notify.php
const Notify = (() => {
  const $ = id => document.getElementById(id);
  const E = t => String(t ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  // Order fields are stored HTML-escaped by the server; decode before escaping again.
  const dec = t => new DOMParser().parseFromString(String(t ?? ''), 'text/html').documentElement.textContent;
  const S = t => E(dec(t));
  const money = n => Number(n || 0).toLocaleString('en-US') + ' د.ع';
  const post = async (action, data = {}) => { const fd = new FormData(); fd.append('action', action); for (const k in data) fd.append(k, data[k]); return (await fetch('../api/notify.php', { method: 'POST', body: fd })).json(); };
  const IOS = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const standalone = matchMedia('(display-mode: standalone)').matches || navigator.standalone;
  const title = document.title;
  let st = null, known = null, timer = null, audio = null;

  const say = (id, text, ok = true) => { const e = $(id); e.textContent = text; e.style.color = ok ? '#15803d' : 'var(--primary)'; e.style.display = 'block'; };
  function chime() {
    try {
      audio = audio || new AudioContext();
      [[880, 0], [1175, .18]].forEach(([f, t]) => { const o = audio.createOscillator(), g = audio.createGain(), s = audio.currentTime + t; o.frequency.value = f; g.gain.setValueAtTime(.25, s); g.gain.exponentialRampToValueAtTime(.001, s + .5); o.connect(g).connect(audio.destination); o.start(s); o.stop(s + .5); });
    } catch {}
  }
  function toast(msg) {
    const t = Object.assign(document.createElement('div'), { className: 'toast', textContent: msg }); t.setAttribute('role', 'status');
    document.body.appendChild(t); requestAnimationFrame(() => t.classList.add('show')); setTimeout(() => t.remove(), 4000);
  }
  const digits = t => dec(t).replace(/[٠-٩]/g, c => '٠١٢٣٤٥٦٧٨٩'.indexOf(c));
  const wa = p => { let d = digits(p).replace(/\D/g, ''); if (d.startsWith('00')) d = d.slice(2); if (d.startsWith('0')) d = '964' + d.slice(1); else if (/^7\d{9}$/.test(d)) d = '964' + d; return d; };

  function card(o, unread) {
    const items = (o.cart || []).map(it => `<li><b>${E((it.name && it.name.ar) || it.name || it.productId)}</b><span>${E(it.specLabel)}</span><em>${money(it.totalPrice)}</em></li>`).join('');
    return `<article class="ntf${unread ? ' new' : ''}"><header><strong>${E(o.id)}</strong>${unread ? '<mark>جديد</mark>' : ''}<time>${E(o.date)}</time><b>${money(o.total)}</b></header>
      <p>${S(o.name)}${o.city ? ' · ' + S(o.city) : ''}${o.address ? ' · ' + S(o.address) : ''}</p><ul>${items}</ul>
      ${o.notes ? `<p class="ntf-note">ملاحظات: ${S(o.notes)}</p>` : ''}${o.note ? `<p class="ntf-note">ملاحظة السلة: ${S(o.note)}</p>` : ''}
      ${(o.price_flags || []).length ? '<p class="ntf-note" style="color:#b45309">راجع السعر: يوجد سطر لم يطابق قائمة الأسعار</p>' : ''}
      <footer><a class="btn btn-sm btn-primary" href="https://wa.me/${wa(o.phone)}" target="_blank" rel="noopener">واتساب</a><a class="btn btn-sm btn-outline" href="tel:${digits(o.phone).replace(/[^\d+]/g, '')}"><span dir="ltr">${S(o.phone)}</span></a>${o.design ? `<a class="btn btn-sm btn-outline" href="../api/order.php?file=${encodeURIComponent(o.id)}">ملف التصميم</a>` : ''}${unread ? `<button class="btn btn-sm btn-outline" data-seen="${E(o.id)}">تمت القراءة</button>` : ''}</footer></article>`;
  }
  async function renderList() {
    const d = await (await fetch('../api/order.php?list=1')).json();
    const u = new Set(st.unread);
    $('ntf-list').innerHTML = (d.orders || []).slice(0, 50).map(o => card(o, u.has(o.id))).join('') || '<p class="ntf-empty">ماكو طلبات لحد الآن. أول طلب يوصل يظهر هنا.</p>';
  }
  function renderDevices() {
    $('ntf-devices').innerHTML = st.devices.map(d => `<li><span>${E(d.label)} <small>${E(d.date)}</small></span><button class="btn btn-sm btn-outline" data-dev="${E(d.id)}">حذف</button></li>`).join('') || '<li><small>ماكو جهاز مفعّل بعد</small></li>';
  }
  function badge() {
    const n = st.unread.length, b = $('ntf-count'); b.textContent = n; b.hidden = !n;
    document.title = (n ? `(${n}) ` : '') + title;
    if (navigator.setAppBadge) (n ? navigator.setAppBadge(n) : navigator.clearAppBadge()).catch(() => {});
  }
  async function poll(force) {
    let r; try { r = await fetch('../api/notify.php', { cache: 'no-store' }); } catch { return; }
    if (r.status === 401) { location.reload(); return; } // the login expired
    if (!r.ok) return;
    st = await r.json(); badge();
    const fresh = known && st.unread.some(i => !known.has(i)); known = new Set(st.unread);
    if (fresh) { chime(); toast('وصل طلب جديد'); loadOrders(); }
    if (fresh || force) { await renderList(); renderDevices(); }
  }

  async function enable() {
    if (IOS && !standalone) return say('ntf-msg', 'على الآيفون: اضغط زر المشاركة ثم «إضافة إلى الشاشة الرئيسية»، وافتح «طلبات ITB3» من الأيقونة واضغط هذا الزر هناك.', false);
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) return say('ntf-msg', 'هذا المتصفح ما يدعم الإشعارات. جرّب Chrome.', false);
    if (await Notification.requestPermission() !== 'granted') return say('ntf-msg', 'الإشعارات محظورة. اسمح بيها لموقع itb3.com من إعدادات المتصفح وحاول مرة ثانية.', false);
    try {
      const reg = await navigator.serviceWorker.register('sw.js');
      const w = reg.installing || reg.waiting;
      if (!reg.active && w) await new Promise(ok => w.addEventListener('statechange', () => w.state === 'activated' && ok()));
      const key = Uint8Array.from(atob(st.key.replace(/-/g, '+').replace(/_/g, '/')), c => c.charCodeAt(0));
      const old = await reg.pushManager.getSubscription(); if (old) await old.unsubscribe();
      const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
      const ua = navigator.userAgent, label = IOS ? 'آيفون / آيباد' : /Android/.test(ua) ? 'أندرويد' : /Windows/.test(ua) ? 'كمبيوتر ويندوز' : /Mac/.test(ua) ? 'ماك' : 'جهاز';
      const d = await post('subscribe', { sub: JSON.stringify(sub), label });
      say('ntf-msg', d.success ? '✓ هذا الجهاز مفعّل. اضغط «إرسال تجربة» للتأكد.' : 'ما انحفظ الجهاز على الخادم. حاول مرة ثانية.', d.success);
      poll(true);
    } catch (e) { console.error(e); say('ntf-msg', 'ما كدرنا نفعّل الإشعارات على هذا الجهاز: ' + e.message, false); }
  }
  async function saveEmail() {
    const d = await post('save_email', { emails: $('ntf-emails').value, smtp_user: $('ntf-smtp-user').value, smtp_pass: $('ntf-smtp-pass').value }).catch(() => ({}));
    $('ntf-smtp-pass').value = '';
    const needPass = d.success && $('ntf-smtp-user').value.trim() && !d.smtp;
    say('ntf-email-msg', needPass ? 'انحفظ الإيميل، بس صندوق الإرسال يحتاج كلمة المرور.' : d.success ? '✓ انحفظ' : d.error === 'bad_email' ? 'الإيميل مو صحيح' : 'ما انحفظ. حاول مرة ثانية.', d.success && !needPass);
    if (d.success) poll();
  }
  const MAILERR = { login: 'إيميل أو كلمة مرور صندوق الإرسال غلط', connect: 'ما كدر يتصل بخادم الإيميل', no_recipient: 'ماكو إيميل محفوظ', mail_refused: 'الاستضافة رفضت الإرسال' };
  async function test(btn) {
    btn.disabled = true;
    try {
      const { push, email } = (await post('test')).result;
      const p = push.sent + push.failed ? `الأجهزة: وصل لخدمة الإشعارات ${push.sent} من ${push.sent + push.failed}` : 'الأجهزة: ماكو جهاز مفعّل';
      const m = email.ok ? `الإيميل: انرسل إلى ${st.emails || st.email_default}، شيّك الوارد والـ Spam` : 'الإيميل: فشل، ' + (MAILERR[email.error] || email.error);
      say('ntf-msg', p + '. ' + m + '.', email.ok && !push.failed); poll(true);
    } catch { say('ntf-msg', 'ما انرسلت التجربة. حاول مرة ثانية.', false); }
    btn.disabled = false;
  }
  const seen = async ids => { if (ids.length) { await post('seen', { ids: ids.join(',') }); poll(true); } };

  async function init() {
    if (timer) return;
    $('ntf-enable').onclick = enable; $('ntf-test').onclick = e => test(e.currentTarget);
    $('ntf-save').onclick = saveEmail; $('ntf-all').onclick = () => seen(st ? st.unread : []);
    $('ntf-list').addEventListener('click', e => e.target.dataset.seen && seen([e.target.dataset.seen]));
    $('ntf-devices').addEventListener('click', async e => { if (e.target.dataset.dev) { await post('remove_device', { id: e.target.dataset.dev }); poll(true); } });
    if (navigator.serviceWorker) navigator.serviceWorker.addEventListener('message', e => { if (e.data === 'open') showTab('notify'); poll(true); });
    timer = setInterval(() => poll(), 30000);
    document.addEventListener('visibilitychange', () => document.hidden || poll(true));
    await poll(true); if (!st) return;
    $('ntf-emails').value = st.emails; $('ntf-smtp-user').value = st.smtp_user;
    if (!st.emails) say('ntf-email-msg', `اكتب إيميلك واضغط حفظ. هسه الطلبات تروح إلى ${st.email_default} فقط.`, false);
    if (location.hash === '#notify') showTab('notify');
  }
  return { init };
})();
