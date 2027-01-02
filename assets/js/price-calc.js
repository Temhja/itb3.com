// ── ITB3 Price Calculator ───────────────────────────────────────
// Mirrors bidolubaski.com price logic: size × qty × paper × coating × sides
// All prices in IQD

const PriceCalc = {

  // ── Supplier-based pricing ─────────────────────────────────────
  // Products with a `matrixTL` table are priced from the supplier list:
  //   • Genç Ofset (Istanbul) — OCAK 2026 FİYAT LİSTESİ: letterhead, envelope, spiral notebook, carton bag
  //   • bidolubaski.com (read 25 Nov 2026): all other matrix products
  //   Both in Turkish lira, KDV and design NOT included.
  // Selling price (IQD) = supplier TL × rate × markup, rounded to `roundTo`.
  // New list or new exchange rate? Change the numbers here only.
  supplier: {
    rate: 40,      // IQD per 1 TL
    markup: 1.5,   // +50% on top of supplier cost (shipping, customs, profit)
    roundTo: 250,  // smallest IQD step shown to customers
  },
  units: { pcs: { ar:'قطعة', one:'قطعة واحدة', few:'قطع', en:'pcs', ku:'دانە' }, kg: { ar:'كغ', en:'kg', ku:'کگم' }, sheets: { ar:'ورقة', en:'sheets', ku:'پەڕە' } },
  toIQD(tl) { const s = this.supplier; return Math.round(tl * s.rate * s.markup / s.roundTo) * s.roundTo; },
  // Quantities offered for one size of a matrix product
  qtysFor(productId, size) {
    const tbl = this.tables[productId];
    if (!tbl) return [];
    const M = tbl.matrixTL || tbl.matrixIQD;
    return Object.keys(M ? (M[size] || {}) : tbl.base).map(Number).sort((a,b)=>a-b);
  },
  // Surcharge of one option: plain IQD number (legacy products) or a supplier rule
  _extra(v, size, qty, baseTL) {
    if (!v) return 0;
    if (typeof v === 'number') return v;
    if (v.pct) return this.toIQD(baseTL * v.pct);
    if (v.tl) { const row = v.tl[size] || v.tl; return row[qty] != null ? this.toIQD(row[qty]) : 0; }
    return 0;
  },

  // Base price tables per product type (price per 1 unit at qty=1)
  tables: {
    // STANDART KARTVİZİT — 350 gr. mat kuşe, tek yön, selefonsuz (dijital/ofset en uygun) — bidolubaski.com, TL +KDV hariç
    'standard-business-card': {
      sizes: { '8.2×5 سم':1, '9×5 سم':1 },
      matrixTL: {
        '8.2×5 سم': { 100:169, 250:326, 500:582, 1000:1167, 2000:2260, 5000:3913, 10000:6394 },
        '9×5 سم': { 100:169, 250:326, 500:582, 1000:1167, 2000:2260, 5000:5627, 10000:10890 },
      },
      paper: { 'كوشيه مات 350 جرام':0, 'كوشيه مات 400 جرام':{ tl:{ '8.2×5 سم': { 100:38, 250:30, 500:28, 1000:0, 2000:0, 5000:272, 10000:556 }, '9×5 سم': { 100:38, 250:30, 500:28, 1000:0, 2000:0, 5000:0, 10000:0 } } } },
      coating: { 'بدون':0, 'سلوفان مات':{ tl:{ '8.2×5 سم': { 100:93, 250:80, 500:72, 1000:0, 2000:0, 5000:1783, 10000:4566 }, '9×5 سم': { 100:93, 250:80, 500:72, 1000:76, 2000:73, 5000:69, 10000:70 } } }, 'سلوفان لامع':{ tl:{ '8.2×5 سم': { 100:69, 250:134, 500:239, 1000:0, 2000:0, 5000:0, 10000:0 } } } },
      sides: { 'وجه واحد':0, 'وجهان':{ tl:{ '8.2×5 سم': { 100:89, 250:164, 500:298, 1000:0, 2000:0, 5000:876, 10000:1451 }, '9×5 سم': { 100:89, 250:164, 500:298, 1000:592, 2000:1140, 5000:2833, 10000:5486 } } } },
      orientations: ['عمودي', 'أفقي'],
    },
    // KABARTMA LAKLI KARTVİZİT — 350 gr. mat kuşe, mat selefon — bidolubaski.com, TL +KDV hariç
    // HUS, 2 Jan 2027: 84,000 IQD (1400 TL) is the price of 1,000 cards, not 500, and 1,000 is the minimum.
    // The list read in Nov 2026 had 500:1400, 1000:1666.
    'embossed-business-card': {
      sizes: { '8.3×5.1 سم':1 },
      matrixTL: {
        '8.3×5.1 سم': { 1000:1400, 2000:2499 },
      },
      paper: { 'كوشيه مات 350 جرام + سلوفان مات':0 },
      coating: { 'لاك بارز وجه واحد':0, 'لاك بارز وجهان':{ tl:{ '8.3×5.1 سم': { 1000:280, 2000:196 } } } },
      sides: { 'وجه واحد':0, 'وجهان':{ tl:{ '8.3×5.1 سم': { 1000:84, 2000:0 } } } },
      orientations: ['عمودي', 'أفقي'],
    },
    // SOFT TOUCH KARTVİZİT — 350 gr. mat kuşe, çift yön — bidolubaski.com, TL +KDV hariç
    'soft-touch-business-card': {
      sizes: { '8.2×5 سم':1, '9×5 سم':1 },
      matrixTL: {
        '8.2×5 سم': { 100:242, 250:582, 500:1151, 1000:2281 },
        '9×5 سم': { 100:242, 250:582, 500:1151, 1000:2281 },
      },
      paper: { 'كوشيه مات 350 جرام':0 },
      coating: { 'سوفت تاتش':0 },
      sides: { 'وجهان':0 },
      orientations: ['عمودي', 'أفقي'],
    },
    // ŞEFFAF KARTVİZİT — 500 mikron buzlu PVC, tek yön, oval kesim — bidolubaski.com, TL +KDV hariç
    'transparent-business-card': {
      sizes: { '8.5×5 سم':1 },
      matrixTL: {
        '8.5×5 سم': { 500:5348, 1000:10141, 2000:18169 },
      },
      paper: { 'PVC شفاف 500 ميكرون':0 },
      coating: { 'بدون':0, 'لاك بارز':{ tl:{ '8.5×5 سم': { 500:166, 1000:324, 2000:557 } } } },
      sides: { 'وجه واحد':0 },
      orientations: ['عمودي', 'أفقي'],
    },
    // EL İLANI — 115 gr. parlak kuşe, tek yön (dijital/ofset en uygun) — bidolubaski.com, TL +KDV hariç
    'flyer': {
      sizes: { 'A6 (10.5×14.8 سم)':1, 'DL (9.8×21 سم)':1, 'A5 (14.8×21 سم)':1, 'A4 (21×29.7 سم)':1 },
      matrixTL: {
        'A6 (10.5×14.8 سم)': { 100:71, 250:158, 500:298, 1000:572, 2000:1079, 5000:2540, 10000:4935 },
        'DL (9.8×21 سم)': { 100:100, 250:239, 500:446, 1000:852, 2000:1616, 5000:3812, 10000:7398 },
        'A5 (14.8×21 سم)': { 100:147, 250:356, 500:664, 1000:1275, 2000:2419, 5000:5712, 10000:11094 },
        'A4 (21×29.7 سم)': { 100:295, 250:707, 500:1328, 1000:2552, 2000:4836, 5000:11426, 10000:22188 },
      },
      paper: { 'كوشيه لامع 115 جرام':0, 'كوشيه لامع 135 جرام':{ tl:{ 'A6 (10.5×14.8 سم)': { 100:7, 250:15, 500:26, 1000:48, 2000:93, 5000:222, 10000:427 }, 'DL (9.8×21 سم)': { 100:9, 250:19, 500:40, 1000:73, 2000:140, 5000:331, 10000:641 }, 'A5 (14.8×21 سم)': { 100:13, 250:32, 500:58, 1000:111, 2000:0, 5000:0, 10000:0 }, 'A4 (21×29.7 سم)': { 100:25, 250:62, 500:116, 1000:220, 2000:420, 5000:992, 10000:1927 } } } },
      coating: { 'بدون':0 },
      sides: { 'وجه واحد':0, 'وجهان':{ tl:{ 'A6 (10.5×14.8 سم)': { 100:40, 250:89, 500:168, 1000:323, 2000:608, 5000:1435, 10000:2785 }, 'DL (9.8×21 سم)': { 100:58, 250:134, 500:252, 1000:480, 2000:912, 5000:2151, 10000:4175 }, 'A5 (14.8×21 سم)': { 100:84, 250:202, 500:376, 1000:720, 2000:1365, 5000:3225, 10000:6262 }, 'A4 (21×29.7 سم)': { 100:167, 250:401, 500:750, 1000:1440, 2000:2730, 5000:6450, 10000:12525 } } } },
      orientations: ['عمودي', 'أفقي'],
    },
    // BROŞÜR — 115 gr. parlak kuşe, çift yön, kırımlı (açık ebat) — bidolubaski.com, TL +KDV hariç
    'brochure': {
      sizes: { 'A5 مفتوح (14.8×21 سم)':1, 'A4 مفتوح (21×29.7 سم)':1, 'A3 مفتوح (29.7×42 سم)':1 },
      matrixTL: {
        'A5 مفتوح (14.8×21 سم)': { 100:255, 250:612, 500:1160, 1000:2193, 2000:3360, 5000:5751, 10000:9984 },
        'A4 مفتوح (21×29.7 سم)': { 100:480, 250:1152, 500:2184, 1000:3927, 2000:5108, 5000:8897, 10000:16016 },
        'A3 مفتوح (29.7×42 سم)': { 100:930, 250:2232, 500:4232, 1000:6664, 2000:8626, 5000:15190, 10000:28288 },
      },
      paper: { 'كوشيه لامع 115 جرام':0, 'كوشيه لامع 130 جرام':{ tl:{ 'A5 مفتوح (14.8×21 سم)': { 100:77, 250:185, 500:351, 1000:663, 2000:386, 5000:651, 10000:1352 }, 'A4 مفتوح (21×29.7 سم)': { 100:58, 250:140, 500:265, 1000:476, 2000:794, 5000:1519, 10000:3120 }, 'A3 مفتوح (29.7×42 سم)': { 100:133, 250:319, 500:605, 1000:952, 2000:1135, 5000:3472, 10000:7072 } } }, 'كوشيه لامع 170 جرام':{ tl:{ 'A5 مفتوح (14.8×21 سم)': { 100:105, 250:251, 500:477, 1000:901, 2000:953, 5000:1631, 10000:2832 }, 'A4 مفتوح (21×29.7 سم)': { 100:145, 250:349, 500:662, 1000:1190, 2000:1475, 5000:2569, 10000:4625 }, 'A3 مفتوح (29.7×42 سم)': { 100:299, 250:717, 500:1360, 1000:2142, 2000:3178, 5000:5596, 10000:10422 } } } },
      coating: { 'بدون':0 },
      sides: { 'وجهان':0 },
      orientations: ['عمودي'],
    },
    // TRODAT KAŞE — kasa + baskı + kartuş — bidolubaski.com, TL +KDV hariç
    'trodat-stamp': {
      sizes: { 'Trodat 4910 (26×9 ملم)':1, 'Trodat 4911 (38×14 ملم)':1, 'Trodat 4912 (47×18 ملم)':1, 'Trodat 4913 (58×22 ملم)':1 },
      matrixTL: {
        'Trodat 4910 (26×9 ملم)': { 1:666, 2:1332, 3:1998, 4:2664, 5:3330 },
        'Trodat 4911 (38×14 ملم)': { 1:726, 2:1453, 3:2179, 4:2906, 5:3632 },
        'Trodat 4912 (47×18 ملم)': { 1:844, 2:1687, 3:2531, 4:3374, 5:4218 },
        'Trodat 4913 (58×22 ملم)': { 1:953, 2:1907, 3:2860, 4:3814, 5:4767 },
      },
      paper: { 'حبر أسود':0, 'حبر أزرق':0, 'حبر أحمر':0 },
      coating: { 'ختم + طباعة + حبر':0 },
      sides: { '—':0 },
      orientations: ['—'],
    },
    // ROLL UP BANNER — 440 gr. Avrupa vinil — bidolubaski.com, TL +KDV hariç
    'rollup-banner': {
      sizes: { '85×200 سم مع الستاند':1, '100×200 سم مع الستاند':1, '85×200 سم طباعة فقط':1, '100×200 سم طباعة فقط':1 },
      matrixTL: {
        '85×200 سم مع الستاند': { 1:2927, 2:5853, 3:8574, 4:10992, 5:13740, 6:16488, 7:18851, 8:21105, 9:23372, 10:25969 },
        '100×200 سم مع الستاند': { 1:3700, 2:7400, 3:10839, 4:13896, 5:17370, 6:20844, 7:23832, 8:26680, 9:29546, 10:32829 },
        '85×200 سم طباعة فقط': { 1:677, 2:1329, 3:1994, 4:2546, 5:3120, 6:3744, 7:4368, 8:4892, 9:5504, 10:5990 },
        '100×200 سم طباعة فقط': { 1:799, 2:1598, 3:2396, 4:3120, 5:3750, 6:4500, 7:5250, 8:5880, 9:6615, 10:7200 },
      },
      paper: { 'فينيل 440 جرام':0 },
      coating: { 'بدون':0 },
      sides: { 'وجه واحد':0 },
      orientations: ['عمودي'],
    },
    // KATALOG / DERGİ — A4, iç 115 gr. kuşe, kapak 350 gr. mat kuşe + selefon, tel dikiş — bidolubaski.com, TL +KDV hariç
    'catalogue': {
      sizes: { 'A4 — 16+4 صفحة':1, 'A4 — 24+4 صفحة':1, 'A4 — 32+4 صفحة':1, 'A4 — 48+4 صفحة':1 },
      matrixTL: {
        'A4 — 16+4 صفحة': { 100:39035, 250:40536, 500:43539, 1000:51045, 2000:66959, 5000:123109 },
        'A4 — 24+4 صفحة': { 100:48043, 250:49544, 500:54048, 1000:63056, 2000:81072, 5000:159141 },
        'A4 — 32+4 صفحة': { 100:54048, 250:57051, 500:63056, 1000:72064, 2000:99088, 5000:186165 },
        'A4 — 48+4 صفحة': { 100:72064, 250:75067, 500:81072, 1000:96085, 2000:138122, 5000:250722 },
      },
      paper: { 'داخل كوشيه 115 جرام':0, 'داخل كوشيه 170 جرام':{ tl:{ 'A4 — 16+4 صفحة': { 100:6756, 250:6757, 500:7807, 1000:9008, 2000:16514, 5000:39035 }, 'A4 — 24+4 صفحة': { 100:7657, 250:7957, 500:9308, 1000:12911, 2000:24622, 5000:60053 }, 'A4 — 32+4 صفحة': { 100:9008, 250:9008, 500:9308, 1000:18016, 2000:33029, 5000:78069 }, 'A4 — 48+4 صفحة': { 100:11261, 250:11260, 500:17415, 1000:28525, 2000:49544, 5000:117104 } } } },
      coating: { 'غلاف سلوفان بدون لاك':0, 'غلاف مع لاك بارز':{ tl:{ 'A4 — 16+4 صفحة': { 100:5255, 250:5255, 500:5255, 1000:5256, 2000:9759, 5000:23272 }, 'A4 — 24+4 صفحة': { 100:5255, 250:5255, 500:5255, 1000:5255, 2000:9759, 5000:23271 }, 'A4 — 32+4 صفحة': { 100:5255, 250:5255, 500:5255, 1000:5255, 2000:9759, 5000:23271 }, 'A4 — 48+4 صفحة': { 100:5255, 250:5255, 500:5255, 1000:5256, 2000:9760, 5000:23272 } } } },
      sides: { 'تجليد':0 },
      orientations: ['عمودي'],
    },
    // MENÜ — PVC kaplı 350 gr. mat kuşe (A5/A4/A3) ve karton menü 27×39.2 cm — bidolubaski.com, TL +KDV hariç
    'menu': {
      sizes: { 'A5 مغلف PVC':1, 'A4 مغلف PVC':1, 'A3 مغلف PVC':1, 'A3 كرتون 350 جرام (27×39.2 سم)':1 },
      matrixTL: {
        'A5 مغلف PVC': { 5:103, 10:192, 25:364, 50:644, 100:1161 },
        'A4 مغلف PVC': { 5:120, 10:237, 25:448, 50:786, 100:1411 },
        'A3 مغلف PVC': { 5:210, 10:358, 25:617, 50:1110, 100:2020 },
        'A3 كرتون 350 جرام (27×39.2 سم)': { 10:318, 20:525, 30:672, 40:786, 50:874, 100:1570, 250:3634, 500:6648, 1000:12263 },
      },
      paper: { 'كوشيه مات 350 جرام':0 },
      coating: { 'بدون طي':0 },
      sides: { 'طباعة ملونة':0 },
      orientations: ['عمودي'],
    },
    // ÜÇGEN PİRAMİT MASA TAKVİMİ — 250 gr. Amerikan Bristol — bidolubaski.com, TL +KDV hariç
    'calendar': {
      sizes: { 'A6 (10.5×14.8 سم)':1, 'A5 (14.8×21 سم)':1 },
      matrixTL: {
        'A6 (10.5×14.8 سم)': { 10:238, 25:397, 50:714, 100:1191, 250:2436, 500:3962, 1000:6917 },
        'A5 (14.8×21 سم)': { 10:383, 25:702, 50:1171, 100:1916, 250:3895, 500:7011, 1000:13180 },
      },
      paper: { 'بريستول 250 جرام':0 },
      coating: { 'بدون':0 },
      sides: { 'وجه واحد':0 },
      orientations: ['أفقي'],
    },
    // BRANDA BASKI — 260 gr. vinil, tek yön — bidolubaski.com, TL +KDV hariç
    'vinyl-banner': {
      sizes: { '50×70 سم':1, '70×100 سم':1, '80×120 سم':1, '100×150 سم':1, '100×400 سم':1 },
      matrixTL: {
        '50×70 سم': { 1:149, 2:245, 3:347, 4:388, 5:444, 10:866, 15:1299, 20:2033 },
        '70×100 سم': { 1:297, 2:490, 3:695, 4:776, 5:887, 10:1733, 15:2599, 20:4065 },
        '80×120 سم': { 1:408, 2:672, 3:953, 4:1065, 5:1217, 10:2376, 15:3564, 20:5575 },
        '100×150 سم': { 1:637, 2:1050, 3:1489, 4:1664, 5:1901, 10:3713, 15:5569, 20:8711 },
        '100×400 سم': { 1:1699, 2:2799, 3:3970, 4:4436, 5:5069, 10:9901, 15:14851, 20:23229 },
      },
      paper: { 'فينيل 260 جرام':0, 'فينيل 400 جرام':{ tl:{ '50×70 سم': { 1:61, 2:101, 3:143, 4:160, 5:182, 10:357, 15:536, 20:836 }, '70×100 سم': { 1:123, 2:201, 3:286, 4:320, 5:365, 10:713, 15:1070, 20:1674 }, '80×120 سم': { 1:168, 2:276, 3:392, 4:438, 5:501, 10:979, 15:1468, 20:2295 }, '100×150 سم': { 1:263, 2:432, 3:613, 4:685, 5:783, 10:1529, 15:2293, 20:3587 }, '100×400 سم': { 1:700, 2:1152, 3:1634, 4:1827, 5:2088, 10:4077, 15:6115, 20:9565 } } }, 'فينيل أوروبي 400 جرام':{ tl:{ '50×70 سم': { 1:65, 2:107, 3:152, 4:170, 5:193, 10:379, 15:568, 20:888 }, '70×100 سم': { 1:130, 2:214, 3:303, 4:340, 5:388, 10:757, 15:1136, 20:1776 }, '80×120 سم': { 1:178, 2:293, 3:416, 4:465, 5:531, 10:1039, 15:1558, 20:2436 }, '100×150 سم': { 1:279, 2:458, 3:650, 4:727, 5:831, 10:1622, 15:2434, 20:3806 }, '100×400 سم': { 1:743, 2:1223, 3:1735, 4:1939, 5:2216, 10:4326, 15:6490, 20:10150 } } } },
      coating: { 'بدون':0 },
      sides: { 'وجه واحد':0 },
      orientations: ['أفقي', 'عمودي'],
    },
    // KARE KARTVİZİT — 50×50 mm mat kuşe — bidolubaski.com (sayfadaki varsayılan fiyatlar), TL +KDV hariç
    'square-business-card': {
      sizes: { '5×5 سم':1 },
      matrixTL: { '5×5 سم': { 100:45, 250:97, 500:163, 1000:289, 2000:565 } },
      paper: { 'كوشيه مات':0 },
      coating: { 'بدون':0 },
      sides: { 'طباعة ملونة':0 },
      orientations: ['مربع'],
    },
    // ── Price on request ───────────────────────────────────────────
    // Restaurant packaging added 4 Dec 2026 without prices (HUS will send them).
    // To price one: replace `onRequest`/`base` with a matrixIQD table like 'rice-paper' above.
    // Minimum quantities are the ones advertised by local suppliers; confirm with our supplier.
    'chicken-bucket': { onRequest:true, unit:'pcs', sizes: { 'قياس 130':1, 'قياس 170':1 }, base: { 3000:0 }, paper: { '—':0 }, coating: { '—':0 }, sides: { '—':0 }, orientations: ['—'] },
    'fries-box':      { onRequest:true, unit:'pcs', sizes: { 'قياس واحد':1 }, base: { 3000:0 }, paper: { '—':0 }, coating: { '—':0 }, sides: { '—':0 }, orientations: ['—'] },
    'burger-flag':    { onRequest:true, unit:'pcs', sizes: { 'عود طويل':1, 'عود قصير':1 }, base: { 1000:0 }, paper: { '—':0 }, coating: { '—':0 }, sides: { '—':0 }, orientations: ['—'] },
    'nylon-bag':      { onRequest:true, unit:'kg', sizes: { 'حسب الطلب':1 }, base: { 100:0 }, paper: { '—':0 }, coating: { '—':0 }, sides: { '—':0 }, orientations: ['—'] },
    'table-paper':    { onRequest:true, unit:'sheets', sizes: { 'قياس واحد':1 }, base: { 5000:0 }, paper: { '—':0 }, coating: { '—':0 }, sides: { '—':0 }, orientations: ['—'] },
    'rizo-box':       { onRequest:true, unit:'pcs', sizes: { '600cc':1, '750cc':1, '1000cc':1 }, base: { 0:0 }, paper: { '—':0 }, coating: { '—':0 }, sides: { '—':0 }, orientations: ['—'] },
    // ورق الرايز (food wrapping paper) 25×35 cm — prices given by HUS, 1 Dec 2026, per 1,000 sheets:
    //   10,000 sheets: 75,000 colour / 70,000 single colour · 5,000 sheets: 95,000 colour
    'rice-paper': {
      unit: 'sheets',
      sizes: { '25×35 سم — طباعة ملونة':1, '25×35 سم — لون واحد':1 },
      matrixIQD: {
        '25×35 سم — طباعة ملونة': { 5000:475000, 10000:750000 },
        '25×35 سم — لون واحد': { 10000:700000 },
      },
      paper: { 'ورق رايز':0 },
      coating: { 'بدون':0 },
      sides: { 'وجه واحد':0 },
      orientations: ['—'],
    },
    // علبة برغر / علبة صاج — prices from HUS, 6 Dec 2026: 450,000 and 400,000 IQD per 3,000 (minimum 3,000).
    // Larger quantities are straight multiples of the 3,000 price until a volume price is given.
    'burger-box': { sizes: { 'قياس واحد':1 }, matrixIQD: { 'قياس واحد': { 3000:450000, 6000:900000, 9000:1350000 } }, paper: { 'كرتون':0 }, coating: { 'بدون':0 }, sides: { 'طباعة ملونة حسب الطلب':0 }, orientations: ['—'] },
    'saj-box':    { sizes: { 'قياس واحد':1 }, matrixIQD: { 'قياس واحد': { 3000:400000, 6000:800000, 9000:1200000 } }, paper: { 'كرتون':0 }, coating: { 'بدون':0 }, sides: { 'طباعة ملونة حسب الطلب':0 }, orientations: ['—'] },
    // كارتون بوكس اعتيادي بدون طباعة — supplier list sent by HUS 9 Dec 2026, +40%, rounded to 250 IQD.
    // Row 21 of the list (150x45cm) left out on HUS's instruction. Sizes assumed to be cm.
    'plain-carton': {
      sizes: { '25×25×20 سم':1, '30×30×30 سم':1, '40×40×30 سم':1, '40×40×30 سم — 5 طبقات':1, '60×30×20 سم':1, '35×45×60 سم — 3 طبقات':1, '35×45×60 سم — 5 طبقات':1 },
      matrixIQD: {
        '25×25×20 سم': { 25:30750, 50:54500, 100:105000, 200:198750, 500:477500, 1000:910000, 2000:1786500 },
        '30×30×30 سم': { 25:32250, 50:60250, 100:113500, 200:210000, 500:506750, 1000:966000, 2000:1884500 },
        '40×40×30 سم': { 25:35000, 50:64500, 100:123250, 200:232500, 500:569750, 1000:1090500, 2000:2136500 },
        '40×40×30 سم — 5 طبقات': { 25:50500, 50:99500, 100:193250, 200:379500, 500:924000, 1000:1799000, 2000:3458000 },
        '60×30×20 سم': { 25:33500, 50:65750, 100:127500, 200:243500, 500:588000, 1000:1134000, 2000:2221750 },
        '35×45×60 سم — 3 طبقات': { 25:53250, 50:96500, 100:180500, 200:348500, 500:851250, 1000:1659000, 2000:3270500 },
        '35×45×60 سم — 5 طبقات': { 25:68500, 50:131500, 100:256250, 200:487250, 500:1201250, 1000:2352000, 2000:4662000 },
      },
      paper: { 'كرتون مضلع':0 },
      coating: { 'بدون':0 },
      sides: { 'بدون طباعة':0 },
      orientations: ['—'],
    },
    // بوكس سداسي — 950 IQD per piece, minimum 1,000 (price set by HUS, 30 Nov 2026)
    'hexagonal-box': {
      sizes: { 'بوكس سداسي':1 },
      matrixIQD: { 'بوكس سداسي': { 1000:950000, 2000:1900000, 3000:2850000, 5000:4750000, 10000:9500000 } },
      paper: { 'كرتون':0 },
      coating: { 'بدون':0 },
      sides: { 'طباعة ملونة حسب الطلب':0 },
      orientations: ['—'],
    },
    // ستيكر ورقي — competitor list (Vyron, Nov 2026) + 30%, rounded to 250 IQD.
    // Vyron: 3cm 9,000/12,000 · 4cm 10,000/15,000 · 5cm 17,000/27,000 · 6cm 20,000/33,000 (500 / 1,000 pcs)
    'stickers': {
      sizes: { '3 سم':1, '4 سم':1, '5 سم':1, '6 سم':1 },
      matrixIQD: {
        '3 سم': { 500:11750, 1000:15500 },
        '4 سم': { 500:13000, 1000:19500 },
        '5 سم': { 500:22000, 1000:35000 },
        '6 سم': { 500:26000, 1000:43000 },
      },
      paper: { 'ستيكر ورقي':0 },
      coating: { 'بدون':0 },
      sides: { 'دائري':0, 'مربع':0, 'قصة خاصة':0 },
      orientations: ['—'],
    },
    // ANTETLİ — 20.5×29.5 cm, tek renk, 1. hamur 80 gr. (90 gr. +%15)
    'letterhead': {
      unit: 'sheets',
      sizes: { 'A4 (20.5×29.5 سم)':1 },
      matrixTL: { 'A4 (20.5×29.5 سم)': { 500:600, 1000:750, 2000:1150, 3000:1500, 5000:2200, 7500:3200, 10000:4000, 15000:5900, 20000:7500 } },
      paper: { 'ورق أبيض 80 جرام':0, 'ورق أبيض 90 جرام':{ pct:0.15 } },
      coating: { 'بدون':0 },
      sides: { 'لون واحد':0, 'لونان':{ tl:{ 500:450, 1000:450, 2000:600, 3000:750, 5000:1000, 7500:1250, 10000:1800, 15000:2250, 20000:3000 } } },
      orientations: ['عمودي','أفقي'],
    },
    'foil-business-card': {
      sizes: { '9×5 cm':1 },
      base: { 50:1600, 100:1200, 250:900, 500:700 },
      paper: { 'كوشيه 600 جرام':0 },
      coating: { 'ورق الذهب':0, 'ورق الفضة':0 },
      sides: { 'وجه واحد':0, 'وجهان':6000 },
      orientations: ['عمودي','أفقي'],
    },
    // A6 / A5 ÜSTTEN SPİRALLİ BLOKNOT — 50'lik, kapak renkli 270-300 gr. bristol, içler tek renk
    'spiral-notebook': {
      sizes: { 'A6 (10×14 سم) 50 ورقة':1, 'A5 (14×20 سم) 50 ورقة':1 },
      matrixTL: {
        'A6 (10×14 سم) 50 ورقة': { 100:4250, 250:6500, 500:9500, 1000:15000, 2000:24500 },
        'A5 (14×20 سم) 50 ورقة': { 100:4750, 250:8500, 500:14000, 1000:21000, 2000:38000 },
      },
      paper: { 'داخل بلون واحد':0, 'داخل بلونين':{ tl:{
        'A6 (10×14 سم) 50 ورقة': { 100:750, 250:1000, 500:1500, 1000:2000, 2000:2950 },
        'A5 (14×20 سم) 50 ورقة': { 100:750, 250:1000, 500:1800, 1000:2950, 2000:4500 },
      } } },
      coating: { 'غلاف بريستول 270-300 جرام':0 },
      sides: { 'غلاف ملون':0 },
      orientations: ['عمودي'],
    },
    // KARTON ÇANTA — 230 gr. amerikan bristol
    //   17×24×7, 20×30×10, 24.5×35×9: Genç Ofset Ocak 2026 (parlak / mat selefon, lak farkı)
    //   23×8×24, 24×8×30, 24×8×35, 35×8×24: bidolubaski.com "Ekonomik Karton Çanta" (read 25 Nov 2026) — these match the downloadable templates
    'advertising-bag': {
      sizes: { '17×24×7 سم':1, '20×30×10 سم':1, '24.5×35×9 سم':1, '23×8×24 سم (عمودي)':1, '24×8×30 سم (عمودي)':1, '24×8×35 سم (عمودي)':1, '35×8×24 سم (أفقي)':1 },
      matrixTL: {
        '17×24×7 سم': { 100:5250, 250:6500, 500:8500, 1000:11000, 2000:18000 },
        '20×30×10 سم': { 100:6500, 250:8000, 500:10500, 1000:14000, 2000:23000 },
        '24.5×35×9 سم': { 100:7000, 250:8250, 500:11000, 1000:15000, 2000:24500 },
        '23×8×24 سم (عمودي)': { 250:15587, 500:20436, 1000:31512, 2000:54193 },
        '24×8×30 سم (عمودي)': { 250:17203, 500:24527, 1000:41338, 2000:70856 },
        '24×8×35 سم (عمودي)': { 250:17203, 500:24527, 1000:41338, 2000:70856 },
        '35×8×24 سم (أفقي)': { 250:19905, 500:27580, 1000:44288, 2000:76581 },
      },
      paper: { 'كرتون بريستول 230 جرام':0 },
      coating: { 'سلوفان لامع':0, 'سلوفان مات':0, 'سلوفان + ورنيش (لاك)':{ tl:{
        '17×24×7 سم': { 100:2000, 250:2000, 500:2000, 1000:2000, 2000:4000 },
        '20×30×10 سم': { 100:2000, 250:2000, 500:2000, 1000:2000, 2000:4000 },
        '24.5×35×9 سم': { 100:2000, 250:2000, 500:2000, 1000:2000, 2000:4000 },
      } } },
      sides: { 'لون واحد':0, 'ألوان كاملة CMYK':{ tl:{
        '23×8×24 سم (عمودي)': { 250:2687, 500:2558, 1000:2456, 2000:2352 },
        '24×8×30 سم (عمودي)': { 250:1649, 500:2538, 1000:2457, 2000:2419 },
        '24×8×35 سم (عمودي)': { 250:1649, 500:2538, 1000:2457, 2000:2419 },
        '35×8×24 سم (أفقي)': { 250:2698, 500:2555, 1000:2456, 2000:2418 },
      } } },
      orientations: ['عمودي','أفقي'],
    },
    // DİPLOMAT ZARF + TORBA ZARF (110 gr. 1. hamur)
    'envelope': {
      sizes: { 'دبلومات DL (بنافذة أو بدون)':1, 'ظرف كيس 17×25 سم':1, 'ظرف كيس 24×32 سم':1, 'ظرف كيس 26×35 سم':1, 'ظرف كيس 32×42 سم':1 },
      matrixTL: {
        'دبلومات DL (بنافذة أو بدون)': { 500:900, 1000:1200, 2000:2100, 2500:2600, 3000:3000, 5000:4750, 10000:9000 },
        'ظرف كيس 17×25 سم': { 500:1500, 1000:2400, 2000:4500 },
        'ظرف كيس 24×32 سم': { 500:2000, 1000:3100, 2000:6000 },
        'ظرف كيس 26×35 سم': { 500:2400, 1000:3600, 2000:7000 },
        'ظرف كيس 32×42 سم': { 500:4000, 1000:7000, 2000:13750 },
      },
      paper: { 'ورق أبيض':0 },
      coating: { 'بدون':0 },
      sides: { 'لون واحد':0, 'لونان':{ tl:{
        'دبلومات DL (بنافذة أو بدون)': { 500:500, 1000:500, 2000:700, 2500:800, 3000:900, 5000:1300, 10000:2250 },
        'ظرف كيس 17×25 سم': { 500:500, 1000:500, 2000:700 },
        'ظرف كيس 24×32 سم': { 500:800, 1000:800, 2000:1100 },
        'ظرف كيس 26×35 سم': { 500:800, 1000:800, 2000:1100 },
        'ظرف كيس 32×42 سم': { 500:800, 1000:800, 2000:1100 },
      } } },
      orientations: ['أفقي'],
    },
  },

  // ── Admin overrides ────────────────────────────────────────────
  // Saved from the admin "الأسعار" screen and served by api/prices.php:
  //   { supplier:{rate,markup}, products:{ id:{ pct:+10, cells:{ size:{ qty: IQD } } } } }
  // `cells` replace the base price of one size/quantity; `pct` shifts the whole product.
  overrides: { products: {} },
  applyOverrides(ov) {
    if (!ov || typeof ov !== 'object') return;
    if (!this._defaults) this._defaults = { ...this.supplier };
    this.supplier = { ...this._defaults };
    if (ov.supplier) ['rate', 'markup'].forEach(k => { const v = Number(ov.supplier[k]); if (v > 0) this.supplier[k] = v; });
    this.overrides = { products: ov.products || {} };
    this.rebuild();
  },
  load(root = '') {
    return this._loading || (this._loading = fetch(root + 'api/prices.php', { cache: 'no-store' })
      .then(r => r.ok ? r.json() : null).then(d => { if (d && d.overrides) this.applyOverrides(d.overrides); }).catch(() => {}));
  },
  _ov(productId) { return this.overrides.products[productId] || {}; },
  _cell(productId, size, qty) { const c = (this._ov(productId).cells || {})[size]; const v = c ? Number(c[qty]) : NaN; return v > 0 ? v : null; },
  _adj(productId, total) {
    const p = Number(this._ov(productId).pct) || 0;
    if (!p) return total;
    const r = this.supplier.roundTo;
    return Math.round(total * (1 + p / 100) / r) * r;
  },
  // Every orderable combination with its total: the server checks order totals against this list.
  buildIndex() {
    const out = {};
    Object.entries(this.tables).forEach(([id, tbl]) => {
      const row = out[id] = {};
      if (tbl.onRequest) return;
      Object.keys(tbl.sizes).forEach(size => this.qtysFor(id, size).forEach(qty =>
        Object.keys(tbl.paper).forEach(paper => Object.keys(tbl.coating).forEach(coating => Object.keys(tbl.sides).forEach(sides => {
          const r = this.calculate(id, size, qty, paper, coating, sides);
          if (r.total > 0 && !r.unavailable) row[[size, qty, paper, coating, sides].join('|')] = r.total;
        })))));
    });
    return out;
  },

  calculate(productId, size, qty, paper, coating, sides) {
    const r = this._calc(productId, size, qty, paper, coating, sides);
    if (r.total > 0 && this._ov(productId).pct) { r.total = this._adj(productId, r.total); r.perUnit = Math.round(r.total / qty); }
    return r;
  },
  _calc(productId, size, qty, paper, coating, sides) {
    const tbl = this.tables[productId];
    if (!tbl) return { total: 0, perUnit: 0 };
    if (tbl.onRequest) return { total: 0, perUnit: 0, basePerUnit: 0, sizeMultiplier: 1, onRequest: true };

    if (tbl.matrixIQD) { // selling prices entered directly in IQD (no supplier conversion)
      let total = (tbl.matrixIQD[size] || {})[qty];
      if (total != null) total = this._cell(productId, size, qty) ?? total;
      if (total == null) return { total: 0, perUnit: 0, unavailable: true };
      return { total, perUnit: Math.round(total / qty), basePerUnit: total / qty, sizeMultiplier: 1, paperSurcharge: 0, coatingSurcharge: 0, sidesSurcharge: 0 };
    }
    if (tbl.matrixTL) {
      const baseTL = (tbl.matrixTL[size] || {})[qty];
      if (baseTL == null) return { total: 0, perUnit: 0, unavailable: true };
      const base = this._cell(productId, size, qty) ?? this.toIQD(baseTL);
      const paperSurcharge = this._extra(tbl.paper[paper], size, qty, baseTL);
      const coatingSurcharge = this._extra(tbl.coating[coating], size, qty, baseTL);
      const sidesSurcharge = this._extra(tbl.sides[sides], size, qty, baseTL);
      const total = base + paperSurcharge + coatingSurcharge + sidesSurcharge;
      return { total, perUnit: Math.round(total / qty), basePerUnit: base / qty, sizeMultiplier: 1, paperSurcharge, coatingSurcharge, sidesSurcharge };
    }

    // Find qty bracket
    const qtys = Object.keys(tbl.base).map(Number).sort((a,b)=>a-b);
    let bracket = qtys[0];
    for (const q of qtys) { if (qty >= q) bracket = q; }

    const sizeMultiplier = tbl.sizes[size] ?? 1;
    const basePerUnit = tbl.base[bracket] ?? tbl.base[qtys[0]];
    const paperSurcharge = (tbl.paper[paper] ?? 0);
    const coatingSurcharge = (tbl.coating[coating] ?? 0);
    const sidesSurcharge = (tbl.sides[sides] ?? 0);

    const total = Math.round(
      (basePerUnit * sizeMultiplier * qty) + paperSurcharge + coatingSurcharge + sidesSurcharge
    );
    const perUnit = qty > 0 ? Math.round(total / qty) : 0;
    return { total, perUnit, basePerUnit, sizeMultiplier, paperSurcharge, coatingSurcharge, sidesSurcharge };
  },

  getTable(productId) { return this.tables[productId] || null; },

  // What menus, cards and search show: the smallest quantity sold and its lowest total, or null when there is no price.
  // api/page.php prices() does the same for Google; keep the two equal.
  minOffer(productId) {
    const tbl = this.tables[productId];
    if (!tbl || tbl.onRequest) return null;
    const qty = Math.min(...Object.keys(tbl.base).map(Number)), totals = [];
    Object.keys(tbl.sizes).forEach(size => Object.keys(tbl.paper).forEach(paper => Object.keys(tbl.coating).forEach(coating => Object.keys(tbl.sides).forEach(sides => {
      const r = this.calculate(productId, size, qty, paper, coating, sides);
      if (r.total > 0 && !r.unavailable) totals.push(r.total);
    }))));
    return totals.length ? { qty, total: Math.min(...totals) } : null;
  },
  // "3,000 قطعة", with the Arabic forms for 1 and 3 to 10
  qtyLabel(productId, qty, lang = 'ar') {
    const key = (this.tables[productId] || {}).unit || 'pcs', u = this.units[key] || this.units.pcs;
    if (lang === 'ar' && qty === 1 && u.one) return u.one;
    if (lang === 'en' && qty === 1 && key === 'pcs') return '1 pc';
    return `${qty.toLocaleString('en-US')} ${lang === 'ar' && qty >= 3 && qty <= 10 && u.few ? u.few : u[lang] || u.ar}`;
  },
};

// Matrix products: derive the per-unit `base` table (used by product cards, sorting and the
// quantity picker) from the matrix, so there is one source of truth. Re-run after overrides change.
PriceCalc.rebuild = function () {
  Object.entries(this.tables).forEach(([id, tbl]) => {
    const M = tbl.matrixTL || tbl.matrixIQD;
    if (!M) return; // legacy per-unit tables keep their own `base`; the % adjustment is applied in calculate()
    tbl.base = {};
    Object.entries(M).forEach(([size, row]) => Object.entries(row).forEach(([q, v]) => {
      const total = this._adj(id, this._cell(id, size, q) ?? (tbl.matrixTL ? this.toIQD(v) : v));
      const unit = Math.round(total / q);
      if (tbl.base[q] == null || unit < tbl.base[q]) tbl.base[q] = unit;
    }));
  });
};
PriceCalc.rebuild();
if (typeof module !== 'undefined') module.exports = PriceCalc;
