# اطبع.com · ITB3 — E-Commerce Printing Website

## SETUP (3 steps)

### 1. Update contact info
Open `assets/js/app.js` — edit CONFIG:
```js
const CONFIG = {
  whatsapp: '964780XXXXXXX',   // WhatsApp without +
  phone: '+964 780 XXX XXXX',
  email: 'info@itb3.com',
};
```

### 2. New-order alerts
Open `/admin/` → الإشعارات: turn on phone/desktop alerts per device, set the alert emails, and press "إرسال تجربة".
Settings, the push key pair and the devices are stored in `data/notify.json` on the server (never in the repo). Deleting it disconnects every device.
If mail from PHP `mail()` lands in spam, enter a Hostinger mailbox on the same screen to send through SMTP.

### 3. Admin panel
- URL: `yourdomain.com/admin/`
- **First visit:** the panel asks for a setup code and a new password (10+ characters). The code is in `data/setup-code.txt`: open it in the Hostinger File Manager. The file deletes itself after setup. The password is stored only as a hash in `data/admin.json` on the server, never in the repo or the browser.
- Change it later from the Settings tab (needs the current password; signs out every other device).
- **Forgot it?** Delete `data/admin.json` in the Hostinger File Manager and open `/admin/` again.
- Orders list, status updates, price saving, messages and design-file downloads all require this login.

---

## Add product images
Put images in: `assets/images/products/`
Filename must match product `image` field in `data/products.json`
Example: `standard-business-card.jpg`

---

## Brand
Colours and type follow the اطبع.com / ITB3 identity. Tokens live in `assets/css/style.css` `:root`:
```css
--primary: #BB1E50;    /* magenta: CTAs */
--accent: #1BB3B7;     /* teal: never with white text */
--teal-text: #0B7A7E;  /* teal as text on white */
--secondary: #1F1F20;  /* charcoal */
```
Fonts: Noto Kufi Arabic (headings), Vazirmatn (text). Header and footer are rendered once from `assets/js/app.js` (`renderChrome`), so edit them there, not per page.

---

## Features
- Trilingual: Arabic (RTL default), English, Kurdish
- Dynamic price calculator (size × qty × paper × coating × sides)
- Sign in / Sign up (localStorage)
- Full cart with WhatsApp ordering
- Order tracking
- Admin panel: orders management + price editing
- PHP backend: orders, contact form, file upload
- Fully responsive mobile

---
Made in Baghdad 🇮🇶

## SEO
- `api/page.php` serves the home, product list and product pages: it takes the `.html` file and adds title, description, share image, structured data and an Arabic info section. It also serves `/sitemap.xml`. Routes are in `.htaccess`.
- Search texts are in `data/seo.json`, one entry per product and category. **New product?** Add its entry there and a 1200×630 JPG at `assets/images/og/<id>.jpg`. Without them the page falls back to the product name and the home share image.
