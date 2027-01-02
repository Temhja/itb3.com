// ── فحص الملف · Pre-flight check ────────────────────────────────
// Checks a customer's file in the browser, before it is uploaded, against the size being ordered.
// Rules (pass / warn / fail) follow the ITB3 pre-press standard: 3 mm bleed, 300 DPI at print size, CMYK.
// Nothing here is AI and nothing leaves the browser: images are measured directly; PDFs are opened with
// pdf.js (loaded only when a PDF is chosen). What a browser cannot see reliably (fonts, ink coverage,
// overprint) is listed as "checked by our designer", never reported as passed.
const Preflight = (() => {
  const MAX_MB = 50;
  const A = { A3: [297, 420], A4: [210, 297], A5: [148, 210], A6: [105, 148], A7: [74, 105], DL: [99, 210] };
  const T = {
    ar: { title:'فحص الملف', pick:'اختر ملف التصميم', hint:'PDF أو JPG أو PNG · الفحص يتم على جهازك وما يُرفع شي', checking:'جاري الفحص…', pass:'سليم', warn:'تنبيه', fail:'يحتاج تعديل',
      ok_all:'ملفك جاهز للطباعة', ok_warn:'ملفك مقبول مع ملاحظات', bad:'ملفك يحتاج تعديل قبل الطباعة', target:'القياس المطلوب', manual:'يراجعه المصمم قبل الطباعة: الخطوط، نسبة الحبر، والألوان داخل ملفات PDF.',
      type_ok:'نوع الملف مقبول', type_bad:'نوع الملف غير مدعوم. استخدم PDF أو AI أو PSD أو JPG أو PNG', type_manual:'ملف {x}: ما نكدر نفحصه بالمتصفح، يراجعه المصمم',
      size_ok:'حجم الملف {x} ميغابايت', size_bad:'حجم الملف {x} ميغابايت، الحد الأقصى 50',
      dpi_ok:'الدقة {x} DPI بقياس الطباعة', dpi_warn:'الدقة {x} DPI: مقبولة بس أقل من المطلوب، ممكن تطلع الصورة أقل وضوحاً', dpi_bad:'الدقة {x} DPI فقط: الطباعة راح تطلع مبكسلة',
      dpi_fix:'أقل أبعاد مطلوبة لهذا القياس: {x} بكسل', px:'أبعاد الصورة {x} بكسل · تكفي لطباعة لغاية {y} سم بدقة 300 DPI',
      ratio_ok:'نسبة الأبعاد مطابقة للقياس', ratio_warn:'نسبة الأبعاد غير مطابقة للقياس: راح نحتاج قص أو تمديد',
      rgb:'الملف RGB: الألوان الفاقعة راح تطلع أهدأ بالطباعة (CMYK)', cmyk:'الملف CMYK', gray:'الملف أبيض وأسود (Grayscale)',
      bleed_ok:'الملف يحتوي زوائد قص', bleed_bad:'الملف بقياس القص بدون زوائد: أضف 3 ملم من كل جهة (5 ملم للبنرات) ومدّد الخلفية إلها', page_bad:'قياس الصفحة {x} ملم غير مطابق للقياس المطلوب {y} ملم', page_info:'قياس الصفحة {x} ملم',
      pages:'عدد الصفحات: {x}', pdf_img_ok:'أقل دقة للصور داخل الملف {x} DPI', pdf_img_warn:'صورة داخل الملف بدقة {x} DPI (أقل من 300)', pdf_img_bad:'صورة داخل الملف بدقة {x} DPI فقط: راح تطلع مبكسلة',
      pdf_fail:'ما كدرنا نفتح الملف. تأكد إنه PDF سليم وغير محمي بكلمة سر', pdf_lib:'تعذر تحميل أداة فحص PDF. تأكد من الاتصال وحاول مرة ثانية', no_target:'هذا المنتج يُطبع على قالب: حمّل القالب وصمّم عليه' },
    en: { title:'File check', pick:'Choose your design file', hint:'PDF, JPG or PNG · checked on your device, nothing is uploaded', checking:'Checking…', pass:'OK', warn:'Note', fail:'Fix needed',
      ok_all:'Your file is ready to print', ok_warn:'Your file is acceptable, with notes', bad:'Your file needs changes before printing', target:'Ordered size', manual:'Checked by our designer before printing: fonts, ink coverage, and colours inside PDF files.',
      type_ok:'File type accepted', type_bad:'Unsupported file type. Use PDF, AI, PSD, JPG or PNG', type_manual:'{x} file: cannot be checked in the browser; our designer reviews it',
      size_ok:'File size {x} MB', size_bad:'File size {x} MB; the limit is 50',
      dpi_ok:'Resolution {x} DPI at print size', dpi_warn:'Resolution {x} DPI: usable but under the target, the print may look soft', dpi_bad:'Resolution is only {x} DPI: the print will look pixelated',
      dpi_fix:'Minimum pixel size for this format: {x} px', px:'Image is {x} px · enough for up to {y} cm at 300 DPI',
      ratio_ok:'Proportions match the ordered size', ratio_warn:'Proportions do not match the ordered size: cropping or stretching will be needed',
      rgb:'File is RGB: bright colours will print duller (CMYK)', cmyk:'File is CMYK', gray:'File is grayscale',
      bleed_ok:'File includes bleed', bleed_bad:'File is at trim size with no bleed: add 3 mm on every side (5 mm for banners) and extend the background into it', page_bad:'Page size {x} mm does not match the ordered size {y} mm', page_info:'Page size {x} mm',
      pages:'Pages: {x}', pdf_img_ok:'Lowest image resolution in the file: {x} DPI', pdf_img_warn:'An image in the file is {x} DPI (under 300)', pdf_img_bad:'An image in the file is only {x} DPI: it will look pixelated',
      pdf_fail:'The file could not be opened. Make sure it is a valid PDF without a password', pdf_lib:'The PDF checker could not load. Check your connection and try again', no_target:'This product prints on a die-line: download the template and design on it' },
  };
  T.ku = { ...T.en, title:'پشکنینی فایل', pick:'فایلی دیزاینەکەت هەڵبژێرە', hint:'PDF یان JPG یان PNG · لەسەر ئامێرەکەت دەپشکنرێت', checking:'پشکنین…', pass:'باشە', warn:'تێبینی', fail:'پێویستی بە چاککردنە',
    ok_all:'فایلەکەت ئامادەیە بۆ چاپ', ok_warn:'فایلەکەت قبوڵە لەگەڵ تێبینی', bad:'فایلەکەت پێویستی بە گۆڕانکارییە پێش چاپ', target:'قەبارەی داواکراو' };
  const t = (k, x, y) => { const L = T[(typeof i18n !== 'undefined' && i18n.getLang()) || 'ar'] || T.ar; return (L[k] || T.ar[k] || k).replace('{x}', x ?? '').replace('{y}', y ?? ''); };

  // "A4 (21×29.7 سم)" → [210, 297] mm. Three numbers mean a box: no flat trim size.
  function parseSize(label) {
    if (!label) return null;
    const nums = (String(label).replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).match(/\d+(?:\.\d+)?\s*[×xX*]\s*\d+(?:\.\d+)?(?:\s*[×xX*]\s*\d+(?:\.\d+)?)?/) || [''])[0].split(/[×xX*]/).map(parseFloat).filter(n => n > 0);
    if (nums.length === 2) { const f = /مم|mm/i.test(label) ? 1 : 10; return [nums[0] * f, nums[1] * f]; }
    if (nums.length === 3) return null;
    const a = String(label).toUpperCase().match(/\b(A[3-7]|DL)\b/); if (a) return A[a[1]].slice();
    const c = String(label).match(/(\d+(?:\.\d+)?)\s*(سم|cm)/i); if (c) return [c[1] * 10, c[1] * 10]; // "5 سم" round sticker
    return null;
  }
  const r1 = n => Math.round(n * 10) / 10;
  const near = (a, b, tol) => Math.abs(a - b) <= tol;
  const sameSize = (w, h, W, H, tol) => (near(w, W, tol) && near(h, H, tol)) || (near(w, H, tol) && near(h, W, tol));

  // JPEG colour mode from the frame header: 1 component = gray, 3 = RGB/YCbCr, 4 = CMYK
  async function jpegMode(file) {
    const b = new Uint8Array(await file.slice(0, 262144).arrayBuffer()); let i = 2;
    while (i + 9 < b.length) {
      if (b[i] !== 0xFF) { i++; continue; }
      const m = b[i + 1];
      if (m >= 0xC0 && m <= 0xCF && m !== 0xC4 && m !== 0xC8 && m !== 0xCC) return { 1: 'gray', 3: 'rgb', 4: 'cmyk' }[b[i + 9]] || 'rgb';
      i += 2 + ((b[i + 2] << 8) | b[i + 3]);
    }
    return 'rgb';
  }
  async function imageSize(file) {
    if (window.createImageBitmap) { try { const bm = await createImageBitmap(file); const d = [bm.width, bm.height]; bm.close && bm.close(); return d; } catch {} }
    return new Promise((res, rej) => { const im = new Image(); im.onload = () => { res([im.naturalWidth, im.naturalHeight]); URL.revokeObjectURL(im.src); }; im.onerror = rej; im.src = URL.createObjectURL(file); });
  }

  const PDFJS = '/assets/vendor/pdfjs/' /* our own copy, pdf.js 3.11.174: no outside server can change it */;
  let _pdfjs;
  const loadPdfjs = () => _pdfjs || (_pdfjs = new Promise((res, rej) => {
    if (window.pdfjsLib) return res(window.pdfjsLib);
    const s = document.createElement('script'); s.src = PDFJS + 'pdf.min.js';
    s.onload = () => { window.pdfjsLib.GlobalWorkerOptions.workerSrc = PDFJS + 'pdf.worker.min.js'; res(window.pdfjsLib); };
    s.onerror = () => { _pdfjs = null; rej(new Error('pdf_lib')); };
    document.head.appendChild(s);
  }));
  // Lowest effective resolution of the images placed on a page: pixel width ÷ placed width.
  async function pdfImageDpi(lib, page) {
    const ops = await page.getOperatorList(); const O = lib.OPS; let ctm = [1, 0, 0, 1, 0, 0]; const stack = []; let min = Infinity;
    const mul = (m, n) => [m[0]*n[0]+m[2]*n[1], m[1]*n[0]+m[3]*n[1], m[0]*n[2]+m[2]*n[3], m[1]*n[2]+m[3]*n[3], m[0]*n[4]+m[2]*n[5]+m[4], m[1]*n[4]+m[3]*n[5]+m[5]];
    for (let i = 0; i < ops.fnArray.length; i++) {
      const fn = ops.fnArray[i], a = ops.argsArray[i];
      if (fn === O.save) stack.push(ctm);
      else if (fn === O.restore) ctm = stack.pop() || ctm;
      else if (fn === O.transform) ctm = mul(ctm, a);
      else if (fn === O.paintImageXObject || fn === O.paintJpegXObject || fn === O.paintInlineImageXObject) {
        let w = a[1], h = a[2];
        if (fn === O.paintInlineImageXObject && a[0]) { w = a[0].width; h = a[0].height; }
        if (!w || !h) { try { const o = page.objs.has(a[0]) ? page.objs.get(a[0]) : (page.commonObjs.has(a[0]) ? page.commonObjs.get(a[0]) : null); if (o) { w = o.width; h = o.height; } } catch {} }
        const wIn = Math.hypot(ctm[0], ctm[1]) / 72, hIn = Math.hypot(ctm[2], ctm[3]) / 72;
        if (w && h && wIn > 0.4 && hIn > 0.4) min = Math.min(min, w / wIn, h / hIn); // ignore tiny marks and hairlines
      }
    }
    return min === Infinity ? null : Math.round(min);
  }

  // → { status:'pass'|'warn'|'fail', checks:[{s,msg,fix?}], preview: canvas|objectURL|null, target:[w,h]|null }
  async function check(file, sizeLabel) {
    const checks = [], add = (s, msg, fix) => checks.push({ s, msg, fix });
    const ext = (file.name.split('.').pop() || '').toLowerCase(), mb = Math.max(0.1, r1(file.size / 1048576));
    const target = parseSize(sizeLabel); let preview = null;
    // Large format (banners, roll-ups) is viewed from a distance: 5 mm bleed, 100 DPI is enough.
    const big = !!target && Math.max(...target) >= 600, BLEED = big ? 5 : 3, HI = big ? 100 : 300, LO = big ? 72 : 200;
    if (!['pdf', 'ai', 'psd', 'jpg', 'jpeg', 'png', 'zip'].includes(ext)) add('fail', t('type_bad'));
    else if (['ai', 'psd', 'zip'].includes(ext)) add('warn', t('type_manual', ext.toUpperCase()));
    else add('pass', t('type_ok') + ' (' + ext.toUpperCase() + ')');
    add(mb > MAX_MB ? 'fail' : 'pass', t(mb > MAX_MB ? 'size_bad' : 'size_ok', mb));

    if (['jpg', 'jpeg', 'png'].includes(ext)) {
      try {
        const [w, h] = await imageSize(file); preview = URL.createObjectURL(file);
        if (target) {
          const [W, H] = [target[0] + 2 * BLEED, target[1] + 2 * BLEED];
          const land = (w >= h) === (W >= H), tw = land ? W : H, th = land ? H : W;
          const dpi = Math.round(Math.min(w / (tw / 25.4), h / (th / 25.4)));
          const need = Math.ceil(tw / 25.4 * HI) + ' × ' + Math.ceil(th / 25.4 * HI);
          if (dpi >= HI) add('pass', t('dpi_ok', dpi)); else if (dpi >= LO) add('warn', t('dpi_warn', dpi), t('dpi_fix', need)); else add('fail', t('dpi_bad', dpi), t('dpi_fix', need));
          const ra = w / h, rb = tw / th, rc = (land ? target[0] : target[1]) / (land ? target[1] : target[0]);
          add(Math.abs(ra - rb) / rb < 0.03 || Math.abs(ra - rc) / rc < 0.03 ? 'pass' : 'warn', t(Math.abs(ra - rb) / rb < 0.03 || Math.abs(ra - rc) / rc < 0.03 ? 'ratio_ok' : 'ratio_warn'));
        } else add('pass', t('px', w + ' × ' + h, r1(w / 300 * 2.54) + ' × ' + r1(h / 300 * 2.54)));
        const mode = ext === 'png' ? 'rgb' : await jpegMode(file);
        add(mode === 'rgb' ? 'warn' : 'pass', t(mode));
      } catch { add('fail', t('type_bad')); }
    }
    if (ext === 'pdf' && mb <= MAX_MB) {
      let lib;
      try { lib = await loadPdfjs(); } catch { add('warn', t('pdf_lib')); }
      if (lib) try {
        const doc = await lib.getDocument({ data: await file.arrayBuffer(), isEvalSupported: false /* CVE-2024-4367: a crafted PDF must not run code */ }).promise;
        add('pass', t('pages', doc.numPages));
        const page = await doc.getPage(1), vp = page.getViewport({ scale: 1 });
        const w = r1(vp.width / 72 * 25.4), h = r1(vp.height / 72 * 25.4), dims = w + ' × ' + h;
        if (target) {
          const [W, H] = target;
          const ex = Math.min(Math.max(w, h) - Math.max(W, H), Math.min(w, h) - Math.min(W, H)); // extra beyond trim, both sides together
          if (ex >= 2 * BLEED - 1.5 && ex <= 60 && Math.abs((Math.max(w, h) - Math.max(W, H)) - (Math.min(w, h) - Math.min(W, H))) < 2) add('pass', t('bleed_ok') + ' · ' + t('page_info', dims));
          else if (sameSize(w, h, W, H, 1.5)) add('fail', t('bleed_bad'));
          else add('warn', t('page_bad', dims, W + ' × ' + H));
        } else add('pass', t('page_info', dims));
        try { const d = await pdfImageDpi(lib, page); if (d != null) add(d >= HI ? 'pass' : d >= LO ? 'warn' : 'fail', t(d >= HI ? 'pdf_img_ok' : d >= LO ? 'pdf_img_warn' : 'pdf_img_bad', d)); } catch {}
        try { const s = Math.min(900 / vp.width, 900 / vp.height), v = page.getViewport({ scale: s }), c = document.createElement('canvas'); c.width = v.width; c.height = v.height; await page.render({ canvasContext: c.getContext('2d'), viewport: v }).promise; preview = c.toDataURL('image/jpeg', 0.85); } catch {}
      } catch { add('fail', t('pdf_fail')); }
    }
    if (!target && sizeLabel) add('warn', t('no_target'));
    const status = checks.some(c => c.s === 'fail') ? 'fail' : checks.some(c => c.s === 'warn') ? 'warn' : 'pass';
    return { status, checks, preview, target };
  }

  function render(el, res, sizeLabel) {
    const head = { pass: 'ok_all', warn: 'ok_warn', fail: 'bad' }[res.status];
    el.innerHTML = `<div class="pf-result pf-${res.status}"><div class="pf-head"><i class="pf-dot"></i><strong>${t(head)}</strong>${sizeLabel ? `<small>${t('target')}: ${sizeLabel}</small>` : ''}</div><ul>` +
      res.checks.map(c => `<li class="pf-${c.s}"><b>${t(c.s)}</b><span>${c.msg}${c.fix ? `<em>${c.fix}</em>` : ''}</span></li>`).join('') +
      `</ul><p class="pf-manual">${t('manual')}</p></div>`;
  }
  return { check, render, parseSize, t };
})();
if (typeof module !== 'undefined') module.exports = Preflight;
