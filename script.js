/* ============================================================
   VR-Arms — script.js
   Данные из MySQL через PHP API (XAMPP)
   ============================================================ */

// Путь к API — относительный от index.html
const API_BASE = 'api';

/* ── STATE ───────────────────────────────────────────────── */
let currentUser    = null;
let isAdmin        = false;
let cart           = [];
let products       = [];
let chatOpen       = false;
let chatHistory    = [];
let regCode        = '';
let regData        = {};
let activeFilter   = 'all';
let currentProduct = null;
const loginAttempts = {};

/* ── INIT ────────────────────────────────────────────────── */
document.addEventListener('DOMContentLoaded', () => {
  setupNavBtns();
  setupCategoryFilters();
  setupAdminTabs();
  document.getElementById('theme-toggle').addEventListener('click', toggleTheme);
  loadProducts();
});

/* ── API HELPER ──────────────────────────────────────────── */
function showDebug(msg) {
  const el = document.getElementById('admin-debug');
  if (!el) return;
  el.style.display = 'block';
  el.textContent   = msg;
}
function hideDebug() {
  const el = document.getElementById('admin-debug');
  if (el) el.style.display = 'none';
}

async function apiCall(endpoint, method = 'GET', body = null) {
  const url  = `${API_BASE}/${endpoint}`;
  const opts = { method, headers: { 'Content-Type': 'application/json' } };
  if (body) opts.body = JSON.stringify(body);

  console.log(`→ ${method} ${url}`);

  try {
    const res  = await fetch(url, opts);
    const text = await res.text();
    console.log(`← ${url}:`, text.slice(0, 200));

    try {
      const json = JSON.parse(text);
      if (json && json.error) {
        showDebug(`Ошибка API [${endpoint}]: ${json.error}`);
      }
      return json;
    } catch (e) {
      const msg = `[${endpoint}] Сервер вернул не-JSON: ${text.slice(0, 200)}`;
      console.error(msg);
      showDebug(msg);
      return { error: msg };
    }
  } catch (e) {
    const msg = `Fetch ошибка [${endpoint}]: ${e.message}. Убедись что Apache запущен и сайт открыт через http://localhost/`;
    console.error(msg);
    showDebug(msg);
    return { error: msg };
  }
}

/* ── NAVIGATION ──────────────────────────────────────────── */
function navigate(page, data) {
  if (page === 'cabinet' && !currentUser) { navigate('login'); return; }
  if (page === 'admin'   && !isAdmin)     { navigate('home');  return; }
  if (page === 'product' && data)          { currentProduct = data; }

  document.querySelectorAll('.page').forEach(p => p.classList.remove('active'));
  const el = document.getElementById('page-' + page);
  if (el) el.classList.add('active');

  document.querySelectorAll('.nav-btn').forEach(b =>
    b.classList.toggle('active', b.dataset.page === page)
  );
  window.scrollTo({ top: 0, behavior: 'smooth' });

  if (page === 'product' && currentProduct) renderProductDetail(currentProduct);
  if (page === 'cart')    renderCart();
  if (page === 'cabinet') loadCabinet();
  if (page === "admin") setTimeout(() => loadAdminAll(), 50);
}

function setupNavBtns() {
  document.querySelectorAll('.nav-btn').forEach(btn =>
    btn.addEventListener('click', () => navigate(btn.dataset.page))
  );
}

/* ── THEME ───────────────────────────────────────────────── */
function toggleTheme() {
  const isDark = document.body.classList.contains('dark');
  document.body.classList.toggle('dark',  !isDark);
  document.body.classList.toggle('light',  isDark);
  document.getElementById('theme-toggle').textContent = isDark ? '🌙' : '☀️';
}

/* ── NOTIFY ──────────────────────────────────────────────── */
function notify(msg, type = 'success') {
  const el = document.getElementById('notification');
  el.textContent = msg;
  el.className   = 'notification ' + type;
  el.classList.remove('hidden');
  clearTimeout(el._t);
  el._t = setTimeout(() => el.classList.add('hidden'), 3500);
}

/* ──────────────────────────────────────────────────────────
   ТОВАРЫ
   ────────────────────────────────────────────────────────── */
async function loadProducts() {
  const data = await apiCall('products.php');
  if (!Array.isArray(data)) {
    console.error('products.php error:', data);
    notify(data.error || 'Ошибка загрузки товаров', 'error');
    return;
  }
  products = data;
  renderHomeProducts();
  renderCatalogProducts();
}

function productCardHTML(p) {
  const discount = p.old_price ? Math.round((1 - p.price / p.old_price) * 100) : 0;
  return `
    <div class="product-card">
      <div class="product-thumb" onclick="openProduct(${p.id})">${productImageHTML(p.image)}</div>
      <div class="product-body">
        ${discount ? `<div class="product-badge">СКИДКА ${discount}%</div>` : ''}
        <div class="product-name" onclick="openProduct(${p.id})">${p.name}</div>
        <div class="product-meta">
          <span class="product-rating">★ ${p.rating}</span>
          <span class="product-reviews">(${p.reviews})</span>
          ${p.stock < 10 ? `<span class="product-low-stock">Осталось ${p.stock}</span>` : ''}
        </div>
        <div class="product-footer">
          <div>
            <span class="product-price">${Number(p.price).toLocaleString('ru-RU')} ₽</span>
            ${p.old_price ? `<span class="product-old-price">${Number(p.old_price).toLocaleString('ru-RU')} ₽</span>` : ''}
          </div>
          <button class="btn-primary" onclick="addToCart(${p.id})">В корзину</button>
        </div>
      </div>
    </div>`;
}

function openProduct(id) {
  const p = products.find(x => x.id == id);
  if (p) navigate('product', p);
}

function renderHomeProducts() {
  const el = document.getElementById('home-products');
  if (el) el.innerHTML = products.map(productCardHTML).join('');
}


// Рендерим фото или эмодзи товара
function productImageHTML(src, size) {
  if (src && (src.startsWith('data:') || src.startsWith('http') || src.startsWith('/'))) {
    const imgStyle = size
      ? `width:${size};height:${size};object-fit:cover;border-radius:8px`
      : `width:100%;height:100%;object-fit:cover;display:block`;
    return `<img src="${src}" style="${imgStyle}" onerror="this.style.display='none'" />`;
  }
  const fontSize = size ? `calc(${size} * 0.65)` : '80px';
  return `<span class="gun-svg-placeholder"><svg width="100%" height="100%" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg" style="max-width:80px;max-height:80px"><rect x="2" y="22" width="36" height="10" rx="3" fill="#e63946"/><rect x="18" y="14" width="20" height="18" rx="3" fill="#e8ecf5"/><rect x="30" y="28" width="12" height="20" rx="3" fill="#e8ecf5"/><path d="M28 32 Q24 36 26 40 L30 38 Q28 35 30 32Z" fill="#e63946"/><path d="M28 38 Q30 44 34 44 L34 48 Q28 48 26 42Z" fill="#ccc"/><rect x="0" y="24" width="6" height="6" rx="1.5" fill="#e63946"/><rect x="4" y="21" width="3" height="3" rx="0.5" fill="#e8ecf5"/><rect x="20" y="16" width="16" height="4" rx="1" fill="#aab4cc"/><rect x="31" y="44" width="10" height="6" rx="2" fill="#aab4cc"/></svg></span>`;
}

/* ──────────────────────────────────────────────────────────
   КАТАЛОГ
   ────────────────────────────────────────────────────────── */
function applyFilters() {
  const search   = (document.getElementById('search-input').value || '').toLowerCase();
  const priceMin = parseFloat(document.getElementById('price-min').value) || 0;
  const priceMax = parseFloat(document.getElementById('price-max').value) || Infinity;
  const sort     = document.getElementById('sort-select').value;

  let filtered = products.filter(p =>
    p.name.toLowerCase().includes(search)
    && (activeFilter === 'all' || p.category === activeFilter)
    && p.price >= priceMin && p.price <= priceMax
  );
  if (sort === 'price_asc')  filtered.sort((a, b) => a.price - b.price);
  if (sort === 'price_desc') filtered.sort((a, b) => b.price - a.price);
  if (sort === 'rating')     filtered.sort((a, b) => b.rating - a.rating);

  document.getElementById('catalog-count').textContent = `Найдено: ${filtered.length} товаров`;
  document.getElementById('catalog-products').innerHTML = filtered.length
    ? filtered.map(productCardHTML).join('')
    : `<div class="empty-state"><div class="empty-icon">🔍</div><p class="muted">Товары не найдены</p></div>`;
}

function renderCatalogProducts() { applyFilters(); }

function resetFilters() {
  document.getElementById('search-input').value = '';
  document.getElementById('price-min').value    = '';
  document.getElementById('price-max').value    = '';
  document.getElementById('sort-select').value  = 'popular';
  activeFilter = 'all';
  document.querySelectorAll('.cat-btn').forEach(b =>
    b.classList.toggle('active', b.dataset.cat === 'all')
  );
  applyFilters();
}

function setupCategoryFilters() {
  document.querySelectorAll('.cat-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      activeFilter = btn.dataset.cat;
      document.querySelectorAll('.cat-btn').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      applyFilters();
    });
  });
}

/* ──────────────────────────────────────────────────────────
   КАРТОЧКА ТОВАРА
   ────────────────────────────────────────────────────────── */
function renderProductDetail(p) {
  const discount = p.old_price ? Math.round((1 - p.price / p.old_price) * 100) : 0;
  document.getElementById('product-detail-content').innerHTML = `
    <div class="product-detail-image">${productImageHTML(p.image)}</div>
    <div class="product-detail-info">
      <div class="product-detail-cat">${p.category === 'rifles' ? 'Автоматы' : 'Пистолеты'}</div>
      <h1>${p.name}</h1>
      <div class="product-meta" style="margin-bottom:16px">
        <span class="product-rating">★ ${p.rating}</span>
        <span class="product-reviews">(${p.reviews} отзывов)</span>
        ${p.stock < 10 ? `<span class="product-low-stock">Осталось ${p.stock} шт.</span>` : ''}
      </div>
      <div class="product-detail-price">
        ${Number(p.price).toLocaleString('ru-RU')} ₽
        ${p.old_price ? `<span class="product-old-price" style="font-size:18px">${Number(p.old_price).toLocaleString('ru-RU')} ₽</span>` : ''}
        ${discount ? `<span class="product-badge" style="font-size:13px;margin-left:8px">−${discount}%</span>` : ''}
      </div>
      <div class="product-detail-desc">${(p.description || '').replace(/\n/g, '<br>')}</div>
      <button class="btn-primary btn-lg" style="width:100%;margin-bottom:16px" onclick="addToCart(${p.id})">В корзину</button>
      <div class="product-guarantee">
        ✅ Гарантия 12 месяцев &nbsp;|&nbsp; 🚚 Доставка 2–5 дней &nbsp;|&nbsp; 🔄 Возврат 14 дней
      </div>
    </div>`;
}

/* ──────────────────────────────────────────────────────────
   КОРЗИНА
   ────────────────────────────────────────────────────────── */
function addToCart(id) {
  const p = products.find(x => x.id == id);
  if (!p) return;
  const ex = cart.find(i => i.id == id);
  if (ex) ex.qty++; else cart.push({ ...p, qty: 1 });
  updateCartBadge();
  notify(p.name.slice(0, 42) + '... добавлен в корзину');
}

function updateCartBadge() {
  const total = cart.reduce((s, i) => s + i.qty, 0);
  const badge = document.getElementById('cart-badge');
  badge.textContent = total;
  badge.classList.toggle('hidden', total === 0);
}

function renderCart() {
  const empty   = document.getElementById('cart-empty');
  const content = document.getElementById('cart-content');
  if (!cart.length) { empty.classList.remove('hidden'); content.classList.add('hidden'); return; }
  empty.classList.add('hidden'); content.classList.remove('hidden');

  document.getElementById('cart-items').innerHTML = cart.map(item => `
    <div class="cart-item">
      <div class="cart-item-thumb">${productImageHTML(item.image)}</div>
      <div class="cart-item-info">
        <div class="cart-item-name">${item.name.slice(0, 55)}...</div>
        <div class="cart-item-price">${Number(item.price).toLocaleString('ru-RU')} ₽</div>
      </div>
      <div class="qty-ctrl">
        <button class="qty-btn" onclick="changeQty(${item.id},-1)">−</button>
        <span class="qty-val">${item.qty}</span>
        <button class="qty-btn" onclick="changeQty(${item.id},+1)">+</button>
      </div>
      <div class="cart-item-total">${(item.price * item.qty).toLocaleString('ru-RU')} ₽</div>
      <button class="remove-btn" onclick="removeFromCart(${item.id})">✕</button>
    </div>`).join('');

  const total = cart.reduce((s, i) => s + i.price * i.qty, 0);
  document.getElementById('cart-summary-items').innerHTML = cart.map(i =>
    `<div class="cart-summary-line"><span>${i.name.slice(0,30)}… ×${i.qty}</span><span>${(i.price*i.qty).toLocaleString('ru-RU')} ₽</span></div>`
  ).join('');
  document.getElementById('cart-total-price').textContent = total.toLocaleString('ru-RU') + ' ₽';
  document.getElementById('cart-login-hint').textContent  = currentUser ? '' : 'Для оформления нужно войти в аккаунт';
}

function changeQty(id, delta) {
  const item = cart.find(i => i.id == id);
  if (item) item.qty = Math.max(1, item.qty + delta);
  updateCartBadge(); renderCart();
}

function removeFromCart(id) {
  cart = cart.filter(i => i.id != id);
  updateCartBadge(); renderCart();
}

async function checkout() {
  if (!currentUser) { navigate('login'); return; }

  const total  = cart.reduce((s, i) => s + i.price * i.qty, 0);
  const btn    = document.getElementById('checkout-btn');
  if (btn) { btn.disabled = true; btn.textContent = 'Создаём заказ...'; }

  // 1. Создаём заказ в БД
  const result = await apiCall('orders.php', 'POST', {
    user_id: currentUser.id, total,
    items: cart.map(i => ({ id: i.id, name: i.name, qty: i.qty, price: i.price })),
  });

  if (btn) { btn.disabled = false; btn.textContent = 'Оформить заказ'; }

  if (!result.success) {
    notify(result.error || 'Ошибка оформления заказа', 'error');
    return;
  }

  notify('Заказ №ORD-' + String(result.order_id).padStart(3,'0') + ' создан! Выберите способ оплаты.');

  // 2. Открываем платёжный модал
  openPaymentModal(result.order_id, total);
}

/* ──────────────────────────────────────────────────────────
   АВТОРИЗАЦИЯ
   ────────────────────────────────────────────────────────── */
async function doLogin() {
  const login    = document.getElementById('login-username').value.trim();
  const password = document.getElementById('login-password').value;
  const errEl    = document.getElementById('login-error');
  errEl.classList.add('hidden');

  const key = login.toLowerCase();
  if (!loginAttempts[key]) loginAttempts[key] = { count: 0, lockedUntil: 0 };
  const att = loginAttempts[key];
  if (Date.now() < att.lockedUntil) {
    showErr(errEl, `⛔ Повторите через ${Math.ceil((att.lockedUntil - Date.now()) / 1000)} сек.`);
    return;
  }

  const result = await apiCall('login.php', 'POST', { login, password });
  if (result.error) {
    att.count++;
    if (att.count >= 5) { att.lockedUntil = Date.now() + 30000; att.count = 0; }
    showErr(errEl, result.error);
    return;
  }

  att.count   = 0;
  currentUser = result.user;
  isAdmin     = result.user.role === 'admin';
  updateAuthUI();
  notify('Добро пожаловать, ' + currentUser.name + '! 👋');
  navigate(isAdmin ? 'admin' : 'cabinet');
}

function showErr(el, msg) { el.textContent = msg; el.classList.remove('hidden'); }

function updateAuthUI() {
  const area = document.getElementById('auth-area');
  const SVG_U = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>';
  const SVG_O = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>';
  if (currentUser) {
    area.innerHTML = `
      <button class="btn-outline" onclick="navigate('cabinet')" style="display:flex;align-items:center;gap:6px">${SVG_U} ${currentUser.name}</button>
      <button class="btn-outline" style="margin-left:8px;display:flex;align-items:center;gap:5px" onclick="doLogout()">${SVG_O} Выйти</button>`;
  } else {
    const SVG_L = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>';
    area.innerHTML = `<button class="btn-primary" onclick="navigate('login')" style="display:flex;align-items:center;gap:6px">${SVG_L} Войти</button>`;
  }
  document.querySelector('.admin-btn').classList.toggle('hidden', !isAdmin);
}

function doLogout() {
  currentUser = null; isAdmin = false;
  updateAuthUI(); navigate('home');
  notify('Вы вышли из аккаунта');
}

/* ──────────────────────────────────────────────────────────
   РЕГИСТРАЦИЯ
   ────────────────────────────────────────────────────────── */
function regStep1() {
  const name    = document.getElementById('reg-name').value.trim();
  const email   = document.getElementById('reg-email').value.trim();
  const pass    = document.getElementById('reg-pass').value;
  const confirm = document.getElementById('reg-confirm').value;
  if (!name || !email || !pass) { notify('Заполните все поля', 'error'); return; }
  if (pass !== confirm)         { notify('Пароли не совпадают', 'error'); return; }
  regData = { name, email, pass };
  regCode = String(Math.floor(100000 + Math.random() * 900000));
  document.getElementById('reg-email-show').textContent = email;
  document.getElementById('reg-demo-code').textContent  = `Демо-код: ${regCode} (TTL: 5 мин)`;
  document.getElementById('reg-step1').classList.add('hidden');
  document.getElementById('reg-step2').classList.remove('hidden');
  document.getElementById('reg-step-label').textContent = '2';
}

async function regVerify() {
  if (document.getElementById('reg-code').value.trim() !== regCode) {
    notify('Неверный код подтверждения', 'error'); return;
  }
  const result = await apiCall('register.php', 'POST', {
    name: regData.name, email: regData.email, password: regData.pass,
  });
  if (result.success) {
    notify('Регистрация прошла успешно! Войдите в аккаунт 🎉');
    navigate('login');
  } else {
    notify(result.error || 'Ошибка регистрации', 'error');
  }
}

/* ──────────────────────────────────────────────────────────
   ЛИЧНЫЙ КАБИНЕТ
   ────────────────────────────────────────────────────────── */
async function loadCabinet() {
  if (!currentUser) return;
  document.getElementById('cabinet-name').textContent  = currentUser.name;
  document.getElementById('cabinet-email').textContent = currentUser.email;

  const orders = await apiCall(`orders.php?user_id=${currentUser.id}`);
  const el     = document.getElementById('orders-list');
  if (!Array.isArray(orders) || !orders.length) {
    el.innerHTML = '<p class="muted" style="padding:20px 0">Заказов пока нет.</p>'; return;
  }

  const SC = { delivered:'#10b981', shipping:'#3b82f6', processing:'#f59e0b', new:'#8b5cf6', cancelled:'#ef4444' };
  const SL = { delivered:'Доставлен', shipping:'В пути', processing:'Обработка', new:'Новый', cancelled:'Отменён' };

  document.getElementById('cabinet-orders-count').textContent = orders.length;
  const spent = orders.filter(o => o.status !== 'cancelled').reduce((s, o) => s + Number(o.total), 0);
  document.getElementById('cabinet-spent').textContent = spent.toLocaleString('ru-RU') + ' ₽';

  el.innerHTML = orders.map(o => `
    <div class="order-row">
      <span class="order-id">ORD-${String(o.id).padStart(3,'0')}</span>
      <span class="order-meta">${(o.created_at||'').slice(0,10)} · ${o.items||'—'}</span>
      <span class="status-badge" style="background:${SC[o.status]||'#888'}22;color:${SC[o.status]||'#888'}">${SL[o.status]||o.status}</span>
      <span style="font-weight:700;margin-left:auto">${Number(o.total).toLocaleString('ru-RU')} ₽</span>
    </div>`).join('');
}

/* ──────────────────────────────────────────────────────────
   АДМИН-ПАНЕЛЬ — загружаем всё сразу при входе
   ────────────────────────────────────────────────────────── */
async function loadAdminAll() {
  hideDebug();

  // Грузим данные пока табы скрыты — innerHTML работает на display:none элементах
  await Promise.all([
    loadAdminDashboard(),
    loadAdminProducts(),
    loadAdminOrders(),
    loadAdminUsers(),
    loadAdminPayments(),
    loadAdminChat(),
  ]);

  // После загрузки показываем дашборд
  showAdminTab('dashboard');
}

/* ── Табы ─────────────────────────────────────────────────── */
const TAB_LOADERS = {
  dashboard: () => loadAdminDashboard(),
  products:  () => loadAdminProducts(),
  orders:    () => loadAdminOrders(),
  users:     () => loadAdminUsers(),
  payments:  () => loadAdminPayments(),
  chat:      () => loadAdminChat(),
  ozon:      () => loadOzonProducts(),
};

function showAdminTab(tabId) {
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  document.querySelectorAll('.tab-content').forEach(t => { t.style.display = 'none'; });
  const btn = document.querySelector('.tab-btn[data-tab="' + tabId + '"]');
  if (btn) btn.classList.add('active');
  const tab = document.getElementById('tab-' + tabId);
  if (tab) tab.style.display = 'block';
  // Вызываем загрузчик данных для таба
  if (TAB_LOADERS[tabId]) TAB_LOADERS[tabId]();
}

function setupAdminTabs() {
  document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', () => showAdminTab(btn.dataset.tab));
  });
}

/* ── Дашборд ─────────────────────────────────────────────── */
async function loadAdminDashboard() {
  const data = await apiCall('users.php?action=dashboard');
  if (data.error) { console.error('dashboard error:', data.error); return; }

  setText('m-revenue',  Number(data.revenue).toLocaleString('ru-RU') + ' ₽');
  setText('m-products', data.products);
  setText('m-orders',   data.orders);
  setText('m-users',    data.users);

  renderAdminChart(data.chart || []);
}

function renderAdminChart(chartData) {
  const el = document.getElementById('chart-bars');
  if (!el) return;
  const MONTHS = ['Янв','Фев','Мар','Апр','Май','Июн','Июл','Авг','Сен','Окт','Ноя','Дек'];
  const cur    = new Date().getMonth() + 1;
  const map    = {};
  chartData.forEach(r => { map[Number(r.month)] = Number(r.revenue); });
  const vals = Array.from({ length: 12 }, (_, i) => map[i + 1] || 0);
  const max  = Math.max(...vals, 1);

  el.innerHTML = vals.map((v, i) => `
    <div class="chart-col">
      <div class="chart-value">${v > 0 ? (v / 1000).toFixed(0) + 'к' : ''}</div>
      <div class="chart-bar ${i + 1 === cur ? 'current' : ''}"
           style="height:${Math.round((v / max) * 140)}px"></div>
      <div class="chart-label">${MONTHS[i]}</div>
    </div>`).join('');
}

/* ── Товары (admin) ──────────────────────────────────────── */
async function loadAdminProducts() {
  const tbody = document.getElementById('products-tbody');
  if (!tbody) return;

  tbody.innerHTML = `<tr><td colspan="6" style="text-align:center;color:var(--muted);padding:20px">Загрузка...</td></tr>`;

  const data = await apiCall('products.php');
  if (!Array.isArray(data)) {
    tbody.innerHTML = `<tr><td colspan="6" style="color:#ef4444;padding:16px">Ошибка: ${data.error || 'нет данных'}</td></tr>`;
    return;
  }

  products = data; // обновляем глобальный список
  renderHomeProducts();
  renderCatalogProducts();

  if (!data.length) {
    tbody.innerHTML = `<tr><td colspan="6" style="text-align:center;color:var(--muted);padding:20px">Товаров нет в базе данных</td></tr>`;
    return;
  }

  tbody.innerHTML = data.map(p => `
    <tr>
      <td style="display:flex;align-items:center;gap:10px">${productImageHTML(p.image,'40px')} <span>${p.name.slice(0, 40)}…</span></td>
      <td>${p.category === 'rifles' ? 'Автоматы' : 'Пистолеты'}</td>
      <td style="font-weight:700;color:var(--accent)">${Number(p.price).toLocaleString('ru-RU')} ₽</td>
      <td style="color:${p.stock < 10 ? '#ef4444' : '#10b981'};font-weight:600">${p.stock}</td>
      <td style="color:#f59e0b">★ ${p.rating}</td>
      <td>
        <button class="action-btn edit-btn" onclick='openProductForm(${JSON.stringify(p)})'>✏️ Изм.</button>
        <button class="action-btn del-btn" onclick="deleteProduct(${p.id})" style="margin-left:6px">🗑️ Удал.</button>
      </td>
    </tr>`).join('');
}

/* ── Заказы (admin) ──────────────────────────────────────── */
async function loadAdminOrders() {
  const tbody = document.getElementById('orders-tbody');
  if (!tbody) return;

  tbody.innerHTML = `<tr><td colspan="6" style="text-align:center;color:var(--muted);padding:20px">Загрузка...</td></tr>`;

  const data = await apiCall('orders.php');
  if (!Array.isArray(data)) {
    tbody.innerHTML = `<tr><td colspan="6" style="color:#ef4444;padding:16px">Ошибка: ${data.error || 'нет данных'}</td></tr>`;
    return;
  }

  if (!data.length) {
    tbody.innerHTML = `<tr><td colspan="6" style="text-align:center;color:var(--muted);padding:20px">Заказов нет</td></tr>`;
    return;
  }

  const SC = { delivered:'#10b981', shipping:'#3b82f6', processing:'#f59e0b', new:'#8b5cf6', cancelled:'#ef4444' };
  const SL = { delivered:'Доставлен', shipping:'В пути', processing:'Обработка', new:'Новый', cancelled:'Отменён' };
  const statuses = Object.keys(SL);

  tbody.innerHTML = data.map(o => `
    <tr>
      <td style="font-weight:700">ORD-${String(o.id).padStart(3,'0')}</td>
      <td style="color:var(--muted);font-size:13px">${(o.created_at||'').slice(0,10)}</td>
      <td>${o.user_name || '—'}</td>
      <td style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${o.items || '—'}</td>
      <td style="font-weight:700">${Number(o.total).toLocaleString('ru-RU')} ₽</td>
      <td>
        <select onchange="updateOrderStatus(${o.id}, this.value)"
                style="width:auto;padding:5px 8px;font-size:12px;border-radius:6px">
          ${statuses.map(s =>
            `<option value="${s}"${o.status === s ? ' selected' : ''}>${SL[s]}</option>`
          ).join('')}
        </select>
      </td>
    </tr>`).join('');
}

async function updateOrderStatus(id, status) {
  const r = await apiCall('orders.php', 'PUT', { id, status });
  notify(r.success ? 'Статус обновлён ✓' : (r.error || 'Ошибка'), r.success ? 'success' : 'error');
}

/* ── Пользователи (admin) ────────────────────────────────── */
async function loadAdminUsers() {
  const tbody = document.getElementById('users-tbody');
  if (!tbody) return;

  tbody.innerHTML = `<tr><td colspan="6" style="text-align:center;color:var(--muted);padding:20px">Загрузка...</td></tr>`;

  const data = await apiCall('users.php');
  if (!Array.isArray(data)) {
    tbody.innerHTML = `<tr><td colspan="6" style="color:#ef4444;padding:16px">Ошибка: ${data.error || 'нет данных'}</td></tr>`;
    return;
  }

  if (!data.length) {
    tbody.innerHTML = `<tr><td colspan="6" style="text-align:center;color:var(--muted);padding:20px">Пользователей нет</td></tr>`;
    return;
  }

  const SC = { active:'#10b981', vip:'#f59e0b', new:'#8b5cf6' };
  const SL = { active:'Активный', vip:'VIP', new:'Новый' };

  tbody.innerHTML = data.map(u => `
    <tr>
      <td style="font-weight:600">${u.name}</td>
      <td style="color:var(--muted);font-size:13px">${u.email}</td>
      <td style="text-align:center">${u.orders_count}</td>
      <td style="font-weight:700">${Number(u.spent).toLocaleString('ru-RU')} ₽</td>
      <td style="color:var(--muted);font-size:13px">${(u.created_at||'').slice(0,10)}</td>
      <td>
        <span class="status-badge"
              style="background:${SC[u.status]||'#888'}22;color:${SC[u.status]||'#888'}">
          ${SL[u.status] || u.status}
        </span>
      </td>
    </tr>`).join('');
}


/* ──────────────────────────────────────────────────────────
   ФОТО ТОВАРА
   ────────────────────────────────────────────────────────── */

// Загрузка файла с компьютера → сразу на сервер → получаем URL
async function handleImageUpload(input) {
  const file = input.files[0];
  if (!file) return;

  if (file.size > 5 * 1024 * 1024) {
    notify('Файл слишком большой. Максимум 5 МБ', 'error');
    input.value = '';
    return;
  }

  // Показываем превью сразу (локально)
  const reader = new FileReader();
  reader.onload = function(e) {
    setProductImage(e.target.result); // временно показываем base64
  };
  reader.readAsDataURL(file);

  // Загружаем на сервер через FormData
  notify('Загружаем фото...', 'success');
  try {
    const formData = new FormData();
    formData.append('image', file);
    const res  = await fetch(`${API_BASE}/upload.php`, { method: 'POST', body: formData });
    const data = await res.json();

    if (data.success) {
      // Заменяем превью на реальный URL с сервера
      document.getElementById('pf-image-data').value = data.url;
      document.getElementById('pf-image-url').value  = data.url;
      setProductImage(data.url);
      notify('Фото загружено ✓');
    } else {
      notify('Ошибка загрузки: ' + (data.error || 'неизвестно'), 'error');
    }
  } catch(e) {
    notify('Ошибка соединения при загрузке фото', 'error');
    console.error(e);
  }
}

// Вставка по URL
function handleImageUrl(url) {
  if (!url.trim()) {
    setProductImage(document.getElementById('pf-image').value || 'gun_svg');
    return;
  }
  setProductImage(url.trim());
  // Очищаем файл
  document.getElementById('pf-file').value = '';
}

// Устанавливаем превью и сохраняем значение
function setProductImage(src) {
  const preview = document.getElementById('pf-preview');
  const hidden  = document.getElementById('pf-image-data');
  if (!preview || !hidden) return;

  hidden.value = src;

  if (!src || src === 'gun_svg') {
    preview.innerHTML = '<svg width="60" height="60" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="2" y="22" width="36" height="10" rx="3" fill="#e63946"/><rect x="18" y="14" width="20" height="18" rx="3" fill="#e8ecf5"/><rect x="30" y="28" width="12" height="20" rx="3" fill="#e8ecf5"/><path d="M28 32 Q24 36 26 40 L30 38 Q28 35 30 32Z" fill="#e63946"/><path d="M28 38 Q30 44 34 44 L34 48 Q28 48 26 42Z" fill="#ccc"/><rect x="0" y="24" width="6" height="6" rx="1.5" fill="#e63946"/><rect x="4" y="21" width="3" height="3" rx="0.5" fill="#e8ecf5"/><rect x="20" y="16" width="16" height="4" rx="1" fill="#aab4cc"/><rect x="31" y="44" width="10" height="6" rx="2" fill="#aab4cc"/></svg>';
    preview.style.fontSize = '';
    return;
  }

  // Если это base64 или URL — показываем <img>, иначе эмодзи
  if (src.startsWith('data:') || src.startsWith('http') || src.startsWith('/')) {
    preview.innerHTML = `<img src="${src}" style="width:100%;height:100%;object-fit:cover;border-radius:10px" onerror="this.parentElement.innerHTML='<svg width="60" height="60" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="2" y="22" width="36" height="10" rx="3" fill="#e63946"/><rect x="18" y="14" width="20" height="18" rx="3" fill="#e8ecf5"/><rect x="30" y="28" width="12" height="20" rx="3" fill="#e8ecf5"/><path d="M28 32 Q24 36 26 40 L30 38 Q28 35 30 32Z" fill="#e63946"/><path d="M28 38 Q30 44 34 44 L34 48 Q28 48 26 42Z" fill="#ccc"/><rect x="0" y="24" width="6" height="6" rx="1.5" fill="#e63946"/><rect x="4" y="21" width="3" height="3" rx="0.5" fill="#e8ecf5"/><rect x="20" y="16" width="16" height="4" rx="1" fill="#aab4cc"/><rect x="31" y="44" width="10" height="6" rx="2" fill="#aab4cc"/></svg>';notify('Не удалось загрузить фото','error')" />`;
  } else {
    preview.innerHTML = src.includes('<svg') ? src : (src === '🔫' || !src ? '<svg width="60" height="60" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="2" y="22" width="36" height="10" rx="3" fill="#e63946"/><rect x="18" y="14" width="20" height="18" rx="3" fill="#e8ecf5"/><rect x="30" y="28" width="12" height="20" rx="3" fill="#e8ecf5"/><path d="M28 32 Q24 36 26 40 L30 38 Q28 35 30 32Z" fill="#e63946"/><path d="M28 38 Q30 44 34 44 L34 48 Q28 48 26 42Z" fill="#ccc"/><rect x="0" y="24" width="6" height="6" rx="1.5" fill="#e63946"/><rect x="4" y="21" width="3" height="3" rx="0.5" fill="#e8ecf5"/><rect x="20" y="16" width="16" height="4" rx="1" fill="#aab4cc"/><rect x="31" y="44" width="10" height="6" rx="2" fill="#aab4cc"/></svg>' : `<span style="font-size:60px">${src}</span>`);
    preview.style.fontSize = '';
  }
}

// Сброс формы фото
function resetImageForm() {
  document.getElementById('pf-file').value       = '';
  document.getElementById('pf-image-url').value  = '';
  document.getElementById('pf-image-data').value = '';
  const preview = document.getElementById('pf-preview');
  if (preview) { preview.innerHTML = '<svg width="60" height="60" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="2" y="22" width="36" height="10" rx="3" fill="#e63946"/><rect x="18" y="14" width="20" height="18" rx="3" fill="#e8ecf5"/><rect x="30" y="28" width="12" height="20" rx="3" fill="#e8ecf5"/><path d="M28 32 Q24 36 26 40 L30 38 Q28 35 30 32Z" fill="#e63946"/><path d="M28 38 Q30 44 34 44 L34 48 Q28 48 26 42Z" fill="#ccc"/><rect x="0" y="24" width="6" height="6" rx="1.5" fill="#e63946"/><rect x="4" y="21" width="3" height="3" rx="0.5" fill="#e8ecf5"/><rect x="20" y="16" width="16" height="4" rx="1" fill="#aab4cc"/><rect x="31" y="44" width="10" height="6" rx="2" fill="#aab4cc"/></svg>'; preview.style.fontSize = ''; }
}

/* ── Форма товара ────────────────────────────────────────── */
function openProductForm(p) {
  const form = document.getElementById('product-form');
  form.classList.remove('hidden');

  if (p && typeof p === 'object' && p.id) {
    // Редактирование
    document.getElementById('pf-id').value        = p.id;
    document.getElementById('pf-name').value      = p.name;
    document.getElementById('pf-price').value     = p.price;
    document.getElementById('pf-old-price').value = p.old_price || '';
    document.getElementById('pf-stock').value     = p.stock;
    document.getElementById('pf-category').value  = p.category;
    document.getElementById('pf-image').value     = p.image && !p.image.startsWith('/') && !p.image.startsWith('http') ? p.image : '';
    document.getElementById('pf-desc').value      = p.description || '';
    document.getElementById('product-form-title').textContent = 'Редактировать товар';

    // Показываем текущее фото
    const imgSrc = p.image_url || p.image || 'gun_svg';
    document.getElementById('pf-image-data').value = imgSrc;
    document.getElementById('pf-image-url').value  = (imgSrc.startsWith('http') || imgSrc.startsWith('/')) ? imgSrc : '';
    setProductImage(imgSrc);

  } else {
    // Новый товар
    ['pf-id','pf-name','pf-price','pf-old-price','pf-desc'].forEach(id =>
      document.getElementById(id).value = ''
    );
    document.getElementById('pf-stock').value    = '10';
    document.getElementById('pf-category').value = 'rifles';
    document.getElementById('pf-image').value    = '';
    document.getElementById('product-form-title').textContent = 'Новый товар';
    resetImageForm();
  }

  form.scrollIntoView({ behavior: 'smooth' });
}

function closeProductForm() {
  document.getElementById('product-form').classList.add('hidden');
}

async function saveProduct() {
  const id       = document.getElementById('pf-id').value;
  const name     = document.getElementById('pf-name').value.trim();
  const price    = parseFloat(document.getElementById('pf-price').value);
  const oldPrice = parseFloat(document.getElementById('pf-old-price').value) || null;
  const stock    = parseInt(document.getElementById('pf-stock').value) || 0;
  const category = document.getElementById('pf-category').value;
  const emoji    = document.getElementById('pf-image').value || '';
  const desc     = document.getElementById('pf-desc').value.trim();

  // Берём URL фото (уже загруженного на сервер) или эмодзи
  const imageUrl = document.getElementById('pf-image-url').value.trim();
  const image    = imageUrl || emoji || 'gun_svg';

  if (!name || isNaN(price)) { notify('Заполните название и цену', 'error'); return; }

  const payload = { name, price, old_price: oldPrice, stock, category, image, description: desc };
  const result  = id
    ? await apiCall(`products.php?id=${id}`, 'PUT', { ...payload, id: +id })
    : await apiCall('products.php', 'POST', payload);

  if (result.success || result.id) {
    notify(id ? 'Товар обновлён ✓' : 'Товар добавлен ✓');
    closeProductForm();
    loadAdminProducts();
    loadProducts();
  } else {
    notify(result.error || 'Ошибка сохранения', 'error');
  }
}

async function deleteProduct(id) {
  if (!confirm('Удалить товар? Это действие нельзя отменить.')) return;
  const result = await apiCall(`products.php?id=${id}`, 'DELETE');
  if (result.success) { notify('Товар удалён'); loadAdminProducts(); }
  else notify(result.error || 'Ошибка удаления', 'error');
}

/* ──────────────────────────────────────────────────────────
   УТИЛИТЫ
   ────────────────────────────────────────────────────────── */
function setText(id, val) {
  const el = document.getElementById(id);
  if (el) el.textContent = val;
}

/* Чат через БД — см. ниже */

/* ══════════════════════════════════════════════════════════
   ПЛАТЁЖНЫЙ API (ЮKassa)
   ══════════════════════════════════════════════════════════ */

const PAY_METHODS = {
  bank_card: '💳 Банковская карта',
  sbp:       '⚡ СБП (быстрый платёж)',
  yoomoney:  '💛 ЮMoney',
  cash:      '💵 Наличными при получении',
};

// ── Открыть окно выбора оплаты ────────────────────────────
function openPaymentModal(orderId, amount) {
  // Удалим старый модал если есть
  const old = document.getElementById('payment-modal');
  if (old) old.remove();

  const modal = document.createElement('div');
  modal.id = 'payment-modal';
  modal.style.cssText = `
    position:fixed;inset:0;background:rgba(0,0,0,0.7);
    display:flex;align-items:center;justify-content:center;
    z-index:9999;padding:20px;backdrop-filter:blur(4px)
  `;

  modal.innerHTML = `
    <div style="background:var(--surface);border-radius:20px;border:1px solid var(--border);
                padding:36px;max-width:460px;width:100%;position:relative">
      <button onclick="document.getElementById('payment-modal').remove()"
              style="position:absolute;top:16px;right:16px;background:none;border:none;
                     color:var(--muted);font-size:22px;cursor:pointer">×</button>

      <h2 style="margin-bottom:6px">Оплата заказа</h2>
      <p class="muted" style="margin-bottom:24px">Заказ №ORD-${String(orderId).padStart(3,'0')} · <strong style="color:var(--accent)">${Number(amount).toLocaleString('ru-RU')} ₽</strong></p>

      <div style="margin-bottom:20px">
        <label style="font-size:12px;color:var(--muted);font-weight:600;text-transform:uppercase;letter-spacing:.5px;display:block;margin-bottom:10px">Способ оплаты</label>
        ${Object.entries(PAY_METHODS).map(([val, label]) => `
          <label style="display:flex;align-items:center;gap:12px;padding:12px 16px;
                        border:1px solid var(--border);border-radius:10px;cursor:pointer;
                        margin-bottom:8px;transition:border .2s"
                 onmouseover="this.style.borderColor='var(--accent)'"
                 onmouseout="this.style.borderColor='var(--border)'">
            <input type="radio" name="pay-method" value="${val}" ${val==='bank_card'?'checked':''} style="width:auto;accent-color:var(--accent)">
            <span>${label}</span>
          </label>`).join('')}
      </div>

      <div id="pay-status-box" style="display:none;padding:12px 16px;border-radius:10px;margin-bottom:16px;font-size:14px"></div>

      <button onclick="submitPayment(${orderId}, ${amount})"
              id="pay-submit-btn"
              style="width:100%;padding:14px;border-radius:12px;border:none;
                     background:var(--accent);color:#fff;font-weight:700;font-size:16px;cursor:pointer">
        Оплатить ${Number(amount).toLocaleString('ru-RU')} ₽
      </button>
      <p style="text-align:center;margin-top:12px;font-size:11px;color:var(--muted)">
        🔒 Защищённое соединение · ЮKassa
      </p>
    </div>`;

  document.body.appendChild(modal);
}

// ── Отправить платёж ──────────────────────────────────────
async function submitPayment(orderId, amount) {
  const method  = document.querySelector('input[name="pay-method"]:checked')?.value || 'bank_card';
  const btn     = document.getElementById('pay-submit-btn');
  const statusBox = document.getElementById('pay-status-box');

  btn.disabled    = true;
  btn.textContent = 'Создаём платёж...';

  const result = await apiCall('payment.php?action=create', 'POST', {
    order_id:       orderId,
    amount:         amount,
    payment_method: method,
  });

  if (result.error) {
    showPayStatus('error', '❌ ' + result.error);
    btn.disabled    = false;
    btn.textContent = `Оплатить ${Number(amount).toLocaleString('ru-RU')} ₽`;
    return;
  }

  if (result.simulation) {
    // Симуляция — показываем прогресс и проверяем статус
    showPayStatus('pending', '⏳ Обрабатываем платёж...');
    btn.textContent = 'Ожидаем подтверждения...';

    // Проверяем статус каждые 2 секунды
    let attempts = 0;
    const interval = setInterval(async () => {
      attempts++;
      const status = await apiCall(`payment.php?action=status&payment_id=${result.payment_id}`);

      if (status.status === 'succeeded') {
        clearInterval(interval);
        showPayStatus('success', '✅ Платёж успешно проведён! Заказ принят в обработку.');
        btn.textContent = 'Оплачено ✓';
        btn.style.background = '#10b981';
        notify('Оплата прошла успешно! Заказ №ORD-' + String(orderId).padStart(3,'0') + ' в обработке 🎉');
        cart = []; updateCartBadge(); renderCart();
        setTimeout(() => {
          document.getElementById('payment-modal')?.remove();
          navigate('cabinet');
        }, 2500);
      }

      if (attempts >= 10) {
        clearInterval(interval);
        showPayStatus('warn', '⚠️ Время ожидания истекло. Статус: ' + status.status);
        btn.disabled = false;
      }
    }, 2000);

  } else if (result.confirmation_url) {
    // Боевой режим — редирект на страницу ЮKassa
    showPayStatus('success', '✅ Переходим на страницу оплаты...');
    setTimeout(() => { window.location.href = result.confirmation_url; }, 1000);
  }
}

function showPayStatus(type, msg) {
  const box = document.getElementById('pay-status-box');
  if (!box) return;
  const colors = {
    success: { bg: '#10b98122', color: '#10b981', border: '#10b98144' },
    error:   { bg: '#ef444422', color: '#ef4444', border: '#ef444444' },
    pending: { bg: '#f59e0b22', color: '#f59e0b', border: '#f59e0b44' },
    warn:    { bg: '#f59e0b22', color: '#f59e0b', border: '#f59e0b44' },
  };
  const c = colors[type] || colors.pending;
  box.style.cssText = `display:block;background:${c.bg};color:${c.color};border:1px solid ${c.border};padding:12px 16px;border-radius:10px;margin-bottom:16px;font-size:14px`;
  box.textContent = msg;
}

// ── Вкладка платежей в админке ────────────────────────────
async function loadAdminPayments() {
  const tbody = document.getElementById('payments-tbody');
  if (!tbody) return;

  tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;color:var(--muted);padding:20px">Загрузка...</td></tr>';

  const data = await apiCall('payment.php?action=list');
  if (!Array.isArray(data)) {
    tbody.innerHTML = `<tr><td colspan="8" style="color:#ef4444;padding:16px">Ошибка: ${data.error || 'нет данных'}</td></tr>`;
    return;
  }

  // Считаем статистику
  const succeeded = data.filter(p => p.status === 'succeeded');
  const pending   = data.filter(p => p.status === 'pending');
  const revenue   = succeeded.reduce((s, p) => s + Number(p.amount), 0);

  setText('pay-success-total', succeeded.length);
  setText('pay-pending-total', pending.length);
  setText('pay-revenue-total', revenue.toLocaleString('ru-RU') + ' ₽');

  const SC = { succeeded:'#10b981', pending:'#f59e0b', cancelled:'#ef4444', refunded:'#8b5cf6' };
  const SL = { succeeded:'Успешно', pending:'В ожидании', cancelled:'Отменён', refunded:'Возврат' };
  const ML = { bank_card:'💳 Карта', sbp:'⚡ СБП', yoomoney:'💛 ЮMoney', cash:'💵 Наличные' };

  if (!data.length) {
    tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;color:var(--muted);padding:20px">Платежей нет</td></tr>';
    return;
  }

  tbody.innerHTML = data.map(p => `
    <tr>
      <td style="font-size:11px;color:var(--muted);font-family:monospace">${p.payment_id}</td>
      <td style="font-weight:700">ORD-${String(p.order_id).padStart(3,'0')}</td>
      <td>${p.user_name || '—'}</td>
      <td style="font-weight:700;color:var(--accent)">${Number(p.amount).toLocaleString('ru-RU')} ₽</td>
      <td>${ML[p.payment_method] || p.payment_method}</td>
      <td><span class="status-badge" style="background:${SC[p.status]||'#888'}22;color:${SC[p.status]||'#888'}">${SL[p.status]||p.status}</span></td>
      <td style="color:var(--muted);font-size:12px">${(p.created_at||'').slice(0,16)}</td>
      <td>
        ${p.status === 'pending'
          ? `<button onclick="checkPaymentStatus('${p.payment_id}')" class="action-btn edit-btn">🔄 Проверить</button>`
          : '—'}
      </td>
    </tr>`).join('');
}

async function checkPaymentStatus(paymentId) {
  const result = await apiCall(`payment.php?action=status&payment_id=${paymentId}`);
  notify(result.error
    ? result.error
    : `Статус платежа: ${result.status === 'succeeded' ? '✅ Успешно' : result.status}`
  , result.error ? 'error' : 'success');
  loadAdminPayments();
}

/* ══════════════════════════════════════════════════════════
   ЛИЧНЫЙ КАБИНЕТ — ТАБЫ, ПРОФИЛЬ, ПАРОЛЬ, СБРОС
   ══════════════════════════════════════════════════════════ */

function showCabTab(tabId) {
  document.querySelectorAll('.cab-tab').forEach(t => t.style.display = 'none');
  document.querySelectorAll('.cab-nav-btn').forEach(b => b.classList.remove('active'));
  const tab = document.getElementById('cab-' + tabId);
  if (tab) tab.style.display = 'block';
  const btn = document.querySelector(`.cab-nav-btn[onclick*="${tabId}"]`);
  if (btn) btn.classList.add('active');
}

// Переопределяем loadCabinet с заполнением полей профиля
async function loadCabinet() {
  if (!currentUser) return;
  setText('cabinet-name',  currentUser.name);
  setText('cabinet-email', currentUser.email);

  // Заполняем поля профиля
  const nameEl  = document.getElementById('profile-name');
  const emailEl = document.getElementById('profile-email');
  if (nameEl)  nameEl.value  = currentUser.name  || '';
  if (emailEl) emailEl.value = currentUser.email || '';

  // Показываем вкладку заказов по умолчанию
  showCabTab('orders');

  const orders = await apiCall(`orders.php?user_id=${currentUser.id}`);
  const el     = document.getElementById('orders-list');
  if (!el) return;

  if (!Array.isArray(orders) || !orders.length) {
    el.innerHTML = '<p class="muted" style="padding:20px 0">Заказов пока нет.</p>';
    setText('cabinet-orders-count', '0');
    setText('cabinet-spent', '0 ₽');
    return;
  }

  const SC = { delivered:'#10b981', shipping:'#3b82f6', processing:'#f59e0b', new:'#8b5cf6', cancelled:'#ef4444' };
  const SL = { delivered:'Доставлен', shipping:'В пути', processing:'Обработка', new:'Новый', cancelled:'Отменён' };

  setText('cabinet-orders-count', orders.length);
  const spent = orders.filter(o => o.status !== 'cancelled').reduce((s, o) => s + Number(o.total), 0);
  setText('cabinet-spent', spent.toLocaleString('ru-RU') + ' ₽');

  el.innerHTML = orders.map(o => `
    <div class="order-row">
      <span class="order-id">ORD-${String(o.id).padStart(3,'0')}</span>
      <span class="order-meta">${(o.created_at||'').slice(0,10)} · ${o.items||'—'}</span>
      <span class="status-badge" style="background:${SC[o.status]||'#888'}22;color:${SC[o.status]||'#888'}">${SL[o.status]||o.status}</span>
      <span style="font-weight:700;margin-left:auto">${Number(o.total).toLocaleString('ru-RU')} ₽</span>
    </div>`).join('');
}

// ── Сохранить профиль (имя + email) ──────────────────────
async function saveProfile() {
  const name  = document.getElementById('profile-name')?.value.trim();
  const email = document.getElementById('profile-email')?.value.trim();
  const ok    = document.getElementById('profile-success');

  if (!name || !email) { notify('Заполните имя и email', 'error'); return; }

  const result = await apiCall('profile.php', 'POST', {
    action: 'update_profile',
    user_id: currentUser.id,
    name, email,
  });

  if (result.success) {
    currentUser.name  = result.name;
    currentUser.email = result.email;
    updateAuthUI();
    setText('cabinet-name',  result.name);
    setText('cabinet-email', result.email);
    if (ok) { ok.style.display = 'flex'; setTimeout(() => ok.style.display = 'none', 3000); }
    notify('Профиль обновлён ✓');
  } else {
    notify(result.error || 'Ошибка сохранения', 'error');
  }
}

// ── Изменить пароль ───────────────────────────────────────
async function changePassword() {
  const cur  = document.getElementById('pwd-current')?.value;
  const nw   = document.getElementById('pwd-new')?.value;
  const conf = document.getElementById('pwd-confirm')?.value;
  const errEl = document.getElementById('password-error');
  const okEl  = document.getElementById('password-success');

  errEl.classList.add('hidden');
  okEl.classList.add('hidden');

  const result = await apiCall('profile.php', 'POST', {
    action:           'change_password',
    user_id:          currentUser.id,
    current_password: cur,
    new_password:     nw,
    confirm_password: conf,
  });

  if (result.success) {
    okEl.classList.remove('hidden');
    document.getElementById('pwd-current').value = '';
    document.getElementById('pwd-new').value     = '';
    document.getElementById('pwd-confirm').value = '';
    notify('Пароль успешно изменён ✓');
  } else {
    errEl.textContent = result.error || 'Ошибка';
    errEl.classList.remove('hidden');
  }
}

// ── Модал «Забыл пароль» ──────────────────────────────────
let forgotResetCode = '';
let forgotResetEmail = '';

function forgotPassword() {
  const modal = document.getElementById('forgot-modal');
  if (modal) {
    modal.style.display = 'flex';
    document.getElementById('forgot-step1').style.display = 'block';
    document.getElementById('forgot-step2').style.display = 'none';
    const emailInp = document.getElementById('forgot-email');
    if (emailInp && currentUser) emailInp.value = currentUser.email || '';
  }
}

function closeForgotModal() {
  const modal = document.getElementById('forgot-modal');
  if (modal) modal.style.display = 'none';
}

async function sendResetCode() {
  const email = document.getElementById('forgot-email')?.value.trim();
  if (!email) { notify('Введите email', 'error'); return; }

  const result = await apiCall('profile.php', 'POST', {
    action: 'forgot_password', email,
  });

  if (result.success) {
    forgotResetEmail = email;
    forgotResetCode  = result.demo_code || '';
    document.getElementById('forgot-email-show').textContent = email;
    document.getElementById('forgot-demo-code').textContent  =
      forgotResetCode ? `Демо-код: ${forgotResetCode} (TTL: 5 мин)` : '';
    document.getElementById('forgot-step1').style.display = 'none';
    document.getElementById('forgot-step2').style.display = 'block';
  } else {
    notify(result.error || 'Ошибка', 'error');
  }
}

async function confirmResetCode() {
  const code = document.getElementById('forgot-code')?.value.trim();
  const pwd  = document.getElementById('forgot-new-pwd')?.value;

  const result = await apiCall('profile.php', 'POST', {
    action:   'reset_password',
    email:    forgotResetEmail,
    code,
    password: pwd,
  });

  if (result.success) {
    notify('Пароль изменён! Войдите с новым паролем.');
    closeForgotModal();
    navigate('login');
  } else {
    notify(result.error || 'Ошибка', 'error');
  }
}

/* ══════════════════════════════════════════════════════════
   OZON ИНТЕГРАЦИЯ
   ══════════════════════════════════════════════════════════ */

function showOzonStatus(msg, type = 'info') {
  const el = document.getElementById('ozon-status');
  if (!el) return;
  const c = { success:'#10b981', error:'#ef4444', info:'#3b82f6', warn:'#f59e0b' };
  el.style.cssText = `display:block;background:${c[type]||c.info}22;color:${c[type]||c.info};border:1px solid ${c[type]||c.info}44;padding:10px 14px;border-radius:8px;font-size:13px`;
  el.textContent = msg;
}

async function loadOzonProducts() {
  showOzonStatus('⏳ Загружаем товары с Ozon...', 'info');
  const grid = document.getElementById('ozon-products-grid');
  if (grid) grid.innerHTML = '<div style="text-align:center;color:var(--muted);padding:40px;grid-column:1/-1">Загрузка...</div>';

  const data = await apiCall('ozon.php?action=list');
  if (data.error) { showOzonStatus('❌ ' + data.error, 'error'); return; }

  const products = data.products || [];
  setText('ozon-import-count', `Найдено: ${products.length} товаров`);

  if (!products.length) {
    showOzonStatus('Товаров на Ozon не найдено', 'warn');
    return;
  }

  if (data.simulation) showOzonStatus('✅ Режим симуляции. Показаны тестовые товары Ozon.', 'info');

  grid.innerHTML = products.map(p => `
    <div class="card" style="padding:0;overflow:hidden">
      <div style="height:160px;background:linear-gradient(135deg,rgba(245,114,0,.12),rgba(59,130,246,.1));display:flex;align-items:center;justify-content:center;font-size:60px;position:relative">
        ${p.images && p.images[0] && !p.images[0].includes('cdn.ozon.ru')
          ? `<img src="${p.images[0]}" style="width:100%;height:100%;object-fit:cover" onerror="this.outerHTML='🔫'" />`
          : productImageHTML(null)}
        <span style="position:absolute;top:8px;right:8px;background:#f57200;color:#fff;font-size:10px;font-weight:700;padding:3px 8px;border-radius:10px">OZON</span>
      </div>
      <div style="padding:14px">
        <div style="font-size:10px;color:var(--muted);margin-bottom:4px">Артикул: ${p.article} · ${p.ozon_id}</div>
        <div style="font-size:13px;font-weight:700;line-height:1.3;margin-bottom:10px;min-height:40px">${p.name.slice(0,70)}…</div>
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
          <div>
            <span style="font-size:18px;font-weight:800;color:var(--accent)">${Number(p.price).toLocaleString('ru-RU')} ₽</span>
            ${p.old_price ? `<span style="font-size:12px;color:var(--muted);text-decoration:line-through;margin-left:6px">${Number(p.old_price).toLocaleString('ru-RU')} ₽</span>` : ''}
          </div>
          <span style="font-size:12px;color:${p.stock > 10 ? '#10b981' : '#f59e0b'}">Остаток: ${p.stock}</span>
        </div>
        <div style="display:flex;gap:8px">
          <button onclick="importOzonProduct('${p.ozon_id}')" class="btn-primary" style="flex:1;font-size:12px;padding:8px">⬇ Импорт</button>
          <a href="${p.ozon_url}" target="_blank" class="btn-outline" style="flex:1;font-size:12px;padding:8px;text-align:center;text-decoration:none;display:block">🔗 Ozon</a>
        </div>
      </div>
    </div>`).join('');
}

async function importOzonProduct(ozonId) {
  const result = await apiCall('ozon.php?action=import', 'POST', { ozon_ids: [ozonId] });
  if (result.success) {
    notify(`${result.message} ✓`);
    loadProducts();       // обновить каталог
    loadAdminProducts();  // обновить таблицу
  } else {
    notify(result.error || 'Ошибка импорта', 'error');
  }
}

async function syncOzonPrices() {
  showOzonStatus('⏳ Синхронизируем цены...', 'info');
  const result = await apiCall('ozon.php?action=sync_prices', 'POST', {});
  if (result.success) {
    showOzonStatus('✅ ' + result.message, 'success');
    notify(result.message);
    loadProducts();
    loadAdminProducts();
  } else {
    showOzonStatus('❌ ' + (result.error || 'Ошибка'), 'error');
  }
}

/* ══════════════════════════════════════════════════════════
   ЧАТ — реальный через БД (без Claude API)
   ══════════════════════════════════════════════════════════ */

let chatUserId   = null;
let chatPollTimer = null;
let lastMsgId    = 0;

// ── Открыть/закрыть чат ───────────────────────────────────
function toggleChat() {
  chatOpen = !chatOpen;
  const widget = document.getElementById('chat-widget');
  widget.classList.toggle('hidden', !chatOpen);

  const inputArea  = document.getElementById('chat-input-area');
  const notLogged  = document.getElementById('chat-not-logged');

  if (chatOpen) {
    if (currentUser) {
      // Авторизован — показываем поле ввода, загружаем историю
      chatUserId = currentUser.id;
      if (inputArea)  inputArea.style.display  = 'flex';
      if (notLogged)  notLogged.style.display  = 'none';
      loadChatMessages();
      startChatPoll();
    } else {
      // Не авторизован — показываем подсказку
      if (inputArea)  inputArea.style.display  = 'none';
      if (notLogged)  notLogged.style.display  = 'block';
    }
  } else {
    stopChatPoll();
  }
}

// ── Загрузить сообщения ───────────────────────────────────
async function loadChatMessages() {
  if (!chatUserId) return;
  const msgs = await apiCall(`chat.php?action=get&user_id=${chatUserId}`);
  if (!Array.isArray(msgs)) return;

  const container = document.getElementById('chat-messages');
  if (!container) return;

  // Очищаем и рендерим
  container.innerHTML = '';

  if (!msgs.length) {
    const empty = document.createElement('div');
    empty.className = 'chat-msg bot';
    empty.textContent = 'Здравствуйте! Чем могу помочь?';
    container.appendChild(empty);
  } else {
    msgs.forEach(m => {
      const el = document.createElement('div');
      el.className = 'chat-msg ' + (m.from_admin == 1 ? 'bot' : 'user');
      el.textContent = m.message;
      if (m.id > lastMsgId) lastMsgId = m.id;
      container.appendChild(el);
    });
  }
  container.scrollTop = container.scrollHeight;
}

// ── Отправить сообщение ───────────────────────────────────
async function sendChat() {
  const inputEl = document.getElementById('chat-input');
  const text    = inputEl.value.trim();
  if (!text) return;
  inputEl.value = '';

  if (!currentUser) {
    // Если не авторизован — показываем подсказку
    const msgs = document.getElementById('chat-messages');
    const el   = document.createElement('div');
    el.className   = 'chat-msg bot';
    el.textContent = 'Для общения с поддержкой необходимо войти в аккаунт.';
    msgs.appendChild(el);
    msgs.scrollTop = msgs.scrollHeight;
    return;
  }

  // Показываем сообщение сразу
  const msgs = document.getElementById('chat-messages');
  const el   = document.createElement('div');
  el.className   = 'chat-msg user';
  el.textContent = text;
  msgs.appendChild(el);
  msgs.scrollTop = msgs.scrollHeight;

  // Отправляем в БД
  const result = await apiCall('chat.php?action=send', 'POST', {
    user_id:    currentUser.id,
    message:    text,
    from_admin: 0,
  });

  if (result.error) {
    notify(result.error, 'error');
  }
}

// ── Автообновление чата ───────────────────────────────────
function startChatPoll() {
  stopChatPoll();
  chatPollTimer = setInterval(async () => {
    if (!chatUserId || !chatOpen) return;
    const msgs = await apiCall(`chat.php?action=get&user_id=${chatUserId}`);
    if (!Array.isArray(msgs)) return;

    const newMsgs = msgs.filter(m => m.id > lastMsgId);
    if (!newMsgs.length) return;

    const container = document.getElementById('chat-messages');
    newMsgs.forEach(m => {
      const el = document.createElement('div');
      el.className   = 'chat-msg ' + (m.from_admin == 1 ? 'bot' : 'user');
      el.textContent = m.message;
      lastMsgId = Math.max(lastMsgId, m.id);
      container.appendChild(el);
    });
    container.scrollTop = container.scrollHeight;

    // Показываем уведомление если новое от админа
    const adminMsgs = newMsgs.filter(m => m.from_admin == 1);
    if (adminMsgs.length && !chatOpen) {
      notify('💬 Новый ответ от поддержки');
    }
  }, 3000); // каждые 3 секунды
}

function stopChatPoll() {
  if (chatPollTimer) clearInterval(chatPollTimer);
  chatPollTimer = null;
}

/* ══════════════════════════════════════════════════════════
   АДМИН-ЧАТ — управление диалогами
   ══════════════════════════════════════════════════════════ */

let adminCurrentUserId   = null;
let adminCurrentUserName = '';
let adminPollTimer       = null;
let adminLastMsgId       = 0;

async function loadAdminChat() {
  const dialogs = await apiCall('chat.php?action=dialogs');
  const container = document.getElementById('admin-dialogs');
  if (!container || !Array.isArray(dialogs)) return;

  // Общее кол-во непрочитанных
  const totalUnread = dialogs.reduce((s, d) => s + Number(d.unread || 0), 0);
  const badge = document.getElementById('admin-chat-badge');
  if (badge) {
    badge.textContent = totalUnread;
    badge.style.display = totalUnread > 0 ? 'inline-flex' : 'none';
  }

  if (!dialogs.length) {
    container.innerHTML = '<div style="padding:20px;color:var(--muted);font-size:13px;text-align:center">Сообщений нет</div>';
    return;
  }

  container.innerHTML = dialogs.map(d => `
    <div onclick="openAdminDialog(${d.id},'${escHtml(d.name)}')"
         id="dialog-${d.id}"
         style="padding:14px 16px;cursor:pointer;border-bottom:1px solid var(--border);
                transition:background .15s;${d.id===adminCurrentUserId?'background:var(--surface2)':''}"
         onmouseover="this.style.background='var(--surface2)'"
         onmouseout="this.style.background='${d.id===adminCurrentUserId?'var(--surface2)':'transparent'}'">
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:4px">
        <span style="font-weight:700;font-size:14px">${escHtml(d.name)}</span>
        ${Number(d.unread)>0
          ? `<span style="background:#e63946;color:#fff;border-radius:50%;width:18px;height:18px;font-size:10px;font-weight:700;display:flex;align-items:center;justify-content:center">${d.unread}</span>`
          : ''}
      </div>
      <div style="font-size:12px;color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
        ${escHtml((d.last_msg||'').slice(0,40))}
      </div>
      <div style="font-size:11px;color:var(--muted);margin-top:4px">${(d.last_time||'').slice(0,16)}</div>
    </div>`).join('');
}

function escHtml(s) {
  return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

async function openAdminDialog(userId, userName) {
  adminCurrentUserId   = userId;
  adminCurrentUserName = userName;
  adminLastMsgId       = 0;

  // Заголовок
  setText('admin-chat-header', '💬 ' + userName);

  // Показываем поле ввода
  const inputArea = document.getElementById('admin-chat-input-area');
  if (inputArea) { inputArea.style.display = 'flex'; inputArea.style.alignItems = 'center'; }

  // Помечаем как прочитанные
  await apiCall('chat.php?action=read', 'POST', { user_id: userId });

  // Загружаем историю
  await loadAdminChatMessages();

  // Запускаем автообновление
  stopAdminPoll();
  adminPollTimer = setInterval(loadAdminChatMessages, 3000);

  // Обновляем выделение в списке
  document.querySelectorAll('[id^="dialog-"]').forEach(el => {
    el.style.background = 'transparent';
  });
  const selected = document.getElementById('dialog-' + userId);
  if (selected) selected.style.background = 'var(--surface2)';

  // Обновляем счётчик
  loadAdminChat();
}

async function loadAdminChatMessages() {
  if (!adminCurrentUserId) return;
  const msgs = await apiCall(`chat.php?action=get&user_id=${adminCurrentUserId}`);
  if (!Array.isArray(msgs)) return;

  const container = document.getElementById('admin-chat-messages');
  if (!container) return;

  container.innerHTML = '';

  if (!msgs.length) {
    container.innerHTML = '<div style="text-align:center;color:var(--muted);padding:40px 0">Нет сообщений</div>';
    return;
  }

  msgs.forEach(m => {
    if (m.id > adminLastMsgId) adminLastMsgId = m.id;
    const isAdmin = m.from_admin == 1;
    const el = document.createElement('div');
    el.style.cssText = `display:flex;justify-content:${isAdmin?'flex-end':'flex-start'};margin-bottom:2px`;
    el.innerHTML = `
      <div style="max-width:70%;padding:10px 14px;border-radius:${isAdmin?'14px 14px 4px 14px':'14px 14px 14px 4px'};
                  background:${isAdmin?'var(--accent)':'var(--surface2)'};
                  color:${isAdmin?'#fff':'var(--text)'};font-size:14px;line-height:1.5">
        ${isAdmin ? '' : `<div style="font-size:11px;color:${isAdmin?'rgba(255,255,255,.7)':'var(--muted)'};margin-bottom:4px">${escHtml(adminCurrentUserName)}</div>`}
        ${escHtml(m.message)}
        <div style="font-size:10px;color:${isAdmin?'rgba(255,255,255,.6)':'var(--muted)'};margin-top:4px;text-align:right">${(m.created_at||'').slice(11,16)}</div>
      </div>`;
    container.appendChild(el);
  });

  container.scrollTop = container.scrollHeight;
}

async function adminSendMsg() {
  const inputEl = document.getElementById('admin-chat-input');
  const text    = inputEl?.value.trim();
  if (!text || !adminCurrentUserId) return;
  inputEl.value = '';

  const result = await apiCall('chat.php?action=send', 'POST', {
    user_id:    adminCurrentUserId,
    message:    text,
    from_admin: 1,
  });

  if (result.success) {
    await loadAdminChatMessages();
    notify('Сообщение отправлено ✓');
  } else {
    notify(result.error || 'Ошибка', 'error');
  }
}

function stopAdminPoll() {
  if (adminPollTimer) clearInterval(adminPollTimer);
  adminPollTimer = null;
}

/* ══════════════════════════════════════════════════════════
   OAuth — обработка возврата от Google / VK
   ══════════════════════════════════════════════════════════ */

function checkOAuthReturn() {
  const params = new URLSearchParams(window.location.search);
  const token  = params.get('oauth_token');
  if (!token) return;

  try {
    const userData = JSON.parse(atob(token));

    if (!userData.id || !userData.email) throw new Error('bad token');

    // Авторизуем пользователя
    currentUser = {
      id:    userData.id,
      name:  userData.name,
      email: userData.email,
      role:  userData.role || 'user',
    };
    isAdmin = currentUser.role === 'admin';

    updateAuthUI();
    notify('Добро пожаловать, ' + currentUser.name + '! 👋');

    // Убираем токен из URL
    const cleanUrl = window.location.pathname;
    window.history.replaceState({}, '', cleanUrl);

    // Переходим на нужную страницу
    navigate(isAdmin ? 'admin' : 'cabinet');

  } catch (e) {
    console.error('OAuth token parse error:', e);
    notify('Ошибка авторизации через социальную сеть', 'error');
  }
}

// Запускаем проверку при загрузке страницы
document.addEventListener('DOMContentLoaded', () => {
  checkOAuthReturn();
});