// Customer accounts. The account lives on the server (api/account.php); the browser only keeps a
// copy of the signed-in customer's name for the header, refreshed from the server on every page.
const Auth = (() => {
  const KEY = 'itb3_me';
  const getRootPath = () => {
    const p = window.location.pathname;
    return (p.includes('/account/') || p.includes('/admin/') || p.includes('/products/')) ? '../' : '';
  };
  const api = getRootPath() + 'api/account.php';
  const cached = () => { try { return JSON.parse(sessionStorage.getItem(KEY)); } catch { return null; } };
  const cache = u => { try { u ? sessionStorage.setItem(KEY, JSON.stringify(u)) : sessionStorage.removeItem(KEY); } catch {} };
  const post = async fields => {
    const fd = new FormData(); Object.entries(fields).forEach(([k, v]) => fd.append(k, v));
    try { return await (await fetch(api, { method: 'POST', body: fd, credentials: 'same-origin' })).json(); }
    catch { return { success: false, error: 'network' }; }
  };
  const done = r => { if (r.success) { cache(r.user); updateNavAuth(); } return { ok: !!r.success, error: r.error, user: r.user }; };

  const register = async (name, email, phone, password) => done(await post({ action: 'register', name, email, phone, password }));
  const login = async (email, password) => done(await post({ action: 'login', email, password }));
  const saveProfile = async (name, phone) => done(await post({ action: 'profile', name, phone }));
  const logout = async () => { await post({ action: 'logout' }); cache(null); window.location.href = getRootPath() + 'index.html'; };

  // Ask the server who is signed in. Pages that need the answer await this.
  let _me;
  const refresh = () => _me || (_me = fetch(api + '?me=1', { credentials: 'same-origin', cache: 'no-store' })
    .then(r => r.json()).then(d => { cache(d.user || null); updateNavAuth(); return d.user || null; })
    .catch(() => cached()));
  const current = () => cached();
  const isLoggedIn = () => !!cached();
  const requireAuth = async () => {
    const u = await refresh();
    if (!u) window.location.href = getRootPath() + 'account/login.html?redirect=' + encodeURIComponent(window.location.href);
    return u;
  };
  const getOrders = async () => {
    try { return (await (await fetch(api + '?orders=1', { credentials: 'same-origin', cache: 'no-store' })).json()).orders || []; }
    catch { return []; }
  };

  function updateNavAuth() {
    const user = current();
    const show = (id, on) => { const el = document.getElementById(id); if (el) el.style.display = on ? 'flex' : 'none'; };
    show('nav-login', !user); show('nav-dashboard', !!user); show('nav-logout', !!user);
    const n = document.getElementById('nav-username');
    if (n && user) n.textContent = user.name.split(' ')[0];
  }
  return { register, login, logout, saveProfile, refresh, current, isLoggedIn, requireAuth, updateNavAuth, getRootPath, getOrders };
})();
document.addEventListener('DOMContentLoaded', () => { Auth.updateNavAuth(); Auth.refresh(); });
