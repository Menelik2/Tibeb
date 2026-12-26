<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Bootstrap.php';

use Tebeb\Middleware\Auth;

$user = Auth::currentUser();
$isAdmin = $user && ($user['role'] ?? '') === 'admin';
$csrfToken = Auth::csrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <title>Tebeb Design — Atelier Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600&family=Syncopate:wght@400;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #f6f7fa;
            --card: #ffffff;
            --ink: #111113;
            --muted: #6f7582;
            --line: #e4e6ec;
            --display: 'Syncopate', sans-serif;
            --body: 'Inter', sans-serif;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: var(--body); background: var(--bg); color: var(--ink); min-height: 100vh; }
        a { color: inherit; text-decoration: none; }
        .topbar {
            background: #fff; border-bottom: 1px solid var(--line);
            padding: 18px 32px; display: flex; align-items: center; justify-content: space-between;
            position: sticky; top: 0; z-index: 20;
        }
        .brand { font-family: var(--display); font-size: 12px; letter-spacing: 0.18em; }
        .topbar-right { display: flex; gap: 12px; align-items: center; font-size: 11px; flex-wrap: wrap; }
        .btn {
            font-family: var(--display); font-size: 8.5px; letter-spacing: 0.14em;
            padding: 10px 16px; border: 1px solid var(--ink); background: transparent;
            cursor: pointer; transition: 0.2s ease; color: var(--ink); white-space: nowrap;
        }
        .btn:disabled { opacity: 0.4; cursor: not-allowed; }
        .btn-dark { background: var(--ink); color: #fff; }
        .btn-sm { padding: 6px 10px; font-size: 7.5px; }
        .btn-danger { border-color: #c44; color: #c44; }
        .btn:hover:not(:disabled) { opacity: 0.78; }
        .wrap { max-width: 1360px; margin: 0 auto; padding: 36px 28px 80px; }
        .login-box {
            max-width: 420px; margin: 12vh auto; background: #fff; border: 1px solid var(--line); padding: 40px 36px;
        }
        .eyebrow { font-family: var(--display); font-size: 8px; letter-spacing: 0.2em; color: var(--muted); display: block; margin-bottom: 8px; }
        h1, h2 { font-family: var(--display); font-weight: 400; letter-spacing: 0.12em; }
        .kpi-grid {
            display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 14px; margin-bottom: 28px;
        }
        .kpi { background: #fff; border: 1px solid var(--line); padding: 20px; }
        .kpi-val { font-family: var(--display); font-size: 19px; margin-top: 8px; }
        .tabs { display: flex; flex-wrap: wrap; border: 1px solid var(--line); margin-bottom: 24px; background: #fff; }
        .tab {
            padding: 14px 22px; font-family: var(--display); font-size: 9px; letter-spacing: 0.14em;
            border: none; background: transparent; cursor: pointer; color: var(--muted);
            border-bottom: 2px solid transparent;
        }
        .tab.is-active { color: var(--ink); border-bottom-color: var(--ink); }
        .panel { display: none; background: #fff; border: 1px solid var(--line); padding: 24px; overflow-x: auto; }
        .panel.is-active { display: block; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; }
        th {
            text-align: left; font-family: var(--display); font-size: 8px; letter-spacing: 0.14em;
            color: var(--muted); padding: 12px 10px; border-bottom: 1px solid var(--line); font-weight: 400;
        }
        td { padding: 12px 10px; border-bottom: 1px solid var(--line); vertical-align: middle; }
        .thumb { width: 44px; height: 52px; object-fit: contain; background: var(--bg); border: 1px solid var(--line); }
        .field { display: flex; flex-direction: column; gap: 5px; margin-bottom: 12px; }
        .field label { font-family: var(--display); font-size: 7.5px; letter-spacing: 0.14em; color: var(--muted); }
        .field input, .field select, .field textarea {
            padding: 10px 12px; border: 1px solid #cdd1da; font-size: 12px; font-family: var(--body); background: #fff;
        }
        .form-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
        .form-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .section-split { display: grid; grid-template-columns: 350px 1fr; gap: 24px; align-items: start; }
        .actions-cell { display: flex; gap: 6px; flex-wrap: wrap; }
        .toast {
            position: fixed; bottom: 20px; right: 20px; background: var(--ink); color: #fff;
            padding: 12px 20px; font-family: var(--display); font-size: 8.5px; letter-spacing: 0.14em; z-index: 999;
        }
        .looks-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; }
        .look-mini { border: 1px solid var(--line); background: var(--bg); display: flex; flex-direction: column; }
        .look-mini img { width: 100%; aspect-ratio: 2/3; object-fit: contain; object-position: bottom center; background: radial-gradient(circle, #fff 0%, #eef0f5 100%); }
        .look-mini-body { padding: 14px; background: #fff; border-top: 1px solid var(--line); font-size: 11.5px; display: flex; flex-direction: column; gap: 6px; flex: 1; }
        .badge-low { color: #b45309; font-weight: 600; }
        .badge-off { display: inline-block; font-size: 9px; color: #991b1b; background: #fee2e2; padding: 2px 6px; margin-left: 4px; }
        /* Modal */
        .modal-bg {
            position: fixed; inset: 0; background: rgba(17, 17, 19, 0.45); z-index: 200;
            display: none; align-items: center; justify-content: center; padding: 20px;
        }
        .modal-bg.is-open { display: flex; }
        .modal-box {
            background: #fff; width: min(600px, 100%); max-height: 90vh; overflow-y: auto; padding: 28px;
            border: 1px solid var(--line);
        }
        .modal-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; }
        .check-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; max-height: 300px; overflow-y: auto; border: 1px solid var(--line); padding: 12px; margin-bottom: 16px; }
        .check-item { display: flex; align-items: center; gap: 8px; font-size: 11.5px; padding: 4px; }
        @media (max-width: 1024px) {
            .kpi-grid { grid-template-columns: repeat(2, 1fr); }
            .looks-grid { grid-template-columns: repeat(2, 1fr); }
            .section-split, .form-grid, .form-grid-2, .check-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<?php if (!$isAdmin): ?>
    <div class="login-box">
        <span class="eyebrow">TEBEB DESIGN &bull; BACK OFFICE</span>
        <h1 style="font-size:16px;margin-bottom:24px;">ATELIER ADMIN</h1>
        <form id="adminLoginForm">
            <div class="field">
                <label>ADMIN EMAIL</label>
                <input type="email" name="email" required value="admin@tebebdesign.com">
            </div>
            <div class="field">
                <label>PASSWORD</label>
                <input type="password" name="password" required placeholder="••••••••">
            </div>
            <button type="submit" class="btn btn-dark" style="width:100%;margin-top:8px;">SIGN IN TO ADMIN</button>
        </form>
        <p style="margin-top:18px;font-size:11px;color:var(--muted);line-height:1.6;">
            Default seeded admin:<br>
            <code>admin@tebebdesign.com</code> / <code>TebebAdmin2026!</code>
        </p>
        <p id="loginErr" style="margin-top:10px;font-size:11.5px;color:#b91c1c;"></p>
        <div style="margin-top:20px;"><a href="/" class="btn">&larr; RETURN TO STOREFRONT</a></div>
    </div>
    <script>
        let csrf = document.querySelector('meta[name="csrf-token"]').content;
        document.getElementById('adminLoginForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const errEl = document.getElementById('loginErr');
            const btn = e.target.querySelector('button[type="submit"]');
            errEl.textContent = '';
            btn.disabled = true;
            try {
                const fd = new FormData(e.target);
                const res = await fetch('/api/auth/login', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                    body: JSON.stringify(Object.fromEntries(fd.entries()))
                });
                const data = await res.json();
                if (data.csrf_token) csrf = data.csrf_token;
                if (!res.ok || !data.ok) {
                    errEl.textContent = data.error || 'Login failed';
                    btn.disabled = false;
                    return;
                }
                if (data.user.role !== 'admin') {
                    errEl.textContent = 'This account does not have admin privileges.';
                    btn.disabled = false;
                    return;
                }
                location.reload();
            } catch (err) {
                errEl.textContent = err.message || 'Network error';
                btn.disabled = false;
            }
        });
    </script>
<?php else: ?>
    <header class="topbar">
        <a href="/admin.php" class="brand">TEBEB DESIGN &bull; ADMIN</a>
        <div class="topbar-right">
            <span><?= htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') ?></span>
            <a href="/" class="btn">VIEW STORE</a>
            <button class="btn" id="adminLogoutBtn">SIGN OUT</button>
        </div>
    </header>

    <main class="wrap">
        <div class="kpi-grid">
            <div class="kpi"><span class="eyebrow">REVENUE</span><div class="kpi-val" id="kpiRevenue">—</div></div>
            <div class="kpi"><span class="eyebrow">ORDERS</span><div class="kpi-val" id="kpiOrders">—</div></div>
            <div class="kpi"><span class="eyebrow">PENDING</span><div class="kpi-val" id="kpiPending">—</div></div>
            <div class="kpi"><span class="eyebrow">ACTIVE PIECES</span><div class="kpi-val" id="kpiProducts">—</div></div>
            <div class="kpi"><span class="eyebrow">SUBSCRIBERS</span><div class="kpi-val" id="kpiSubscribers">—</div></div>
        </div>

        <div class="tabs">
            <button class="tab is-active" data-tab="orders">ORDERS</button>
            <button class="tab" data-tab="products">PRODUCTS</button>
            <button class="tab" data-tab="looks">RUNWAY LOOKS</button>
            <button class="tab" data-tab="subscribers">SUBSCRIBERS</button>
        </div>

        <!-- ORDERS PANEL -->
        <section class="panel is-active" id="panel-orders">
            <table>
                <thead>
                    <tr>
                        <th>ORDER</th>
                        <th>CLIENT</th>
                        <th>ITEMS</th>
                        <th>PAYMENT</th>
                        <th>TOTAL</th>
                        <th>STATUS</th>
                    </tr>
                </thead>
                <tbody id="ordersBody"></tbody>
            </table>
        </section>

        <!-- PRODUCTS PANEL -->
        <section class="panel" id="panel-products">
            <div class="section-split">
                <form id="createProductForm" enctype="multipart/form-data" style="border:1px solid var(--line);padding:20px;background:var(--bg);">
                    <span class="eyebrow">NEW PIECE</span>
                    <h2 style="font-size:12px;margin-bottom:16px;">ADD PRODUCT</h2>
                    <div class="field"><label>NAME</label><input name="name" required placeholder="EMBROIDERED KEMIS"></div>
                    <div class="form-grid-2">
                        <div class="field"><label>SKU</label><input name="sku" placeholder="TBD-KM-099"></div>
                        <div class="field"><label>PRICE (USD)</label><input name="price" type="number" step="0.01" min="0.01" required placeholder="890"></div>
                    </div>
                    <div class="form-grid-2">
                        <div class="field">
                            <label>CATEGORY</label>
                            <select name="category">
                                <option value="clothing">Clothing</option>
                                <option value="accessories">Accessories</option>
                                <option value="beauty">Beauty</option>
                            </select>
                        </div>
                        <div class="field"><label>STOCK</label><input name="stock_qty" type="number" min="0" value="10"></div>
                    </div>
                    <div class="field"><label>ASSIGN TO LOOK</label><select name="look_id" id="lookSelect"><option value="">— None —</option></select></div>
                    <div class="field"><label>SIZES (COMMA SEPARATED)</label><input name="sizes" value="XS,S,M,L,XL"></div>
                    <div class="field"><label>COLOR</label><input name="color" value="Ivory / Gold"></div>
                    <div class="field"><label>SHORT DESCRIPTION</label><textarea name="short_description" rows="2"></textarea></div>
                    <div class="field"><label>UPLOAD PHOTO (JPG/PNG/WEBP)</label><input type="file" name="image_file" accept="image/jpeg,image/png,image/webp"></div>
                    <button type="submit" class="btn btn-dark" style="width:100%;margin-top:6px;">SAVE PRODUCT</button>
                </form>

                <div>
                    <table>
                        <thead>
                            <tr>
                                <th>IMG</th>
                                <th>PIECE</th>
                                <th>CATEGORY</th>
                                <th>PRICE</th>
                                <th>STOCK</th>
                                <th>ACTIONS</th>
                            </tr>
                        </thead>
                        <tbody id="productsBody"></tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- LOOKS PANEL -->
        <section class="panel" id="panel-looks">
            <form id="createLookForm" enctype="multipart/form-data" style="border:1px solid var(--line);padding:20px;background:var(--bg);margin-bottom:24px;">
                <span class="eyebrow">ADD TO THE TIBEB COLLECTION</span>
                <div class="form-grid">
                    <div class="field"><label>LOOK NUMBER</label><input name="look_number" type="number" min="1" placeholder="8"></div>
                    <div class="field"><label>TITLE</label><input name="title" required placeholder="Crimson Striped Ceremonial Gown"></div>
                    <div class="field"><label>WEAVER ORIGIN</label><input name="weaver_origin" value="Addis Ababa Atelier"></div>
                </div>
                <div class="form-grid" style="grid-template-columns:2fr 1fr;">
                    <div class="field"><label>DESCRIPTION</label><input name="description" placeholder="Editorial styling notes..."></div>
                    <div class="field"><label>RUNWAY PHOTO</label><input type="file" name="image_file" accept="image/jpeg,image/png,image/webp"></div>
                </div>
                <button type="submit" class="btn btn-dark">PUBLISH RUNWAY LOOK</button>
            </form>
            <div class="looks-grid" id="looksGrid"></div>
        </section>

        <!-- SUBSCRIBERS PANEL -->
        <section class="panel" id="panel-subscribers">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>EMAIL</th>
                        <th>JOINED</th>
                    </tr>
                </thead>
                <tbody id="subscribersBody"></tbody>
            </table>
        </section>
    </main>

    <!-- Edit Product Modal -->
    <div class="modal-bg" id="editProductModal">
        <div class="modal-box">
            <div class="modal-head">
                <h2 style="font-size:13px;">EDIT PRODUCT</h2>
                <button class="btn btn-sm" data-close-modal="editProductModal">&times;</button>
            </div>
            <form id="editProductForm" enctype="multipart/form-data">
                <input type="hidden" name="id" id="epId">
                <div class="field"><label>NAME</label><input name="name" id="epName" required></div>
                <div class="form-grid-2">
                    <div class="field"><label>PRICE (USD)</label><input name="price" id="epPrice" type="number" step="0.01" min="0.01" required></div>
                    <div class="field"><label>STOCK</label><input name="stock_qty" id="epStock" type="number" min="0" required></div>
                </div>
                <div class="form-grid-2">
                    <div class="field">
                        <label>CATEGORY</label>
                        <select name="category" id="epCategory">
                            <option value="clothing">Clothing</option>
                            <option value="accessories">Accessories</option>
                            <option value="beauty">Beauty</option>
                        </select>
                    </div>
                    <div class="field"><label>COLOR</label><input name="color" id="epColor"></div>
                </div>
                <div class="field"><label>SIZES (COMMA SEPARATED)</label><input name="sizes" id="epSizes"></div>
                <div class="field"><label>SHORT DESCRIPTION</label><textarea name="short_description" id="epShortDesc" rows="2"></textarea></div>
                <div class="form-grid-2">
                    <div class="field">
                        <label>STATUS</label>
                        <select name="is_active" id="epActive">
                            <option value="1">Active</option>
                            <option value="0">Hidden</option>
                        </select>
                    </div>
                    <div class="field"><label>REPLACE PHOTO (OPTIONAL)</label><input type="file" name="image_file" accept="image/jpeg,image/png,image/webp"></div>
                </div>
                <button type="submit" class="btn btn-dark" style="width:100%;">UPDATE PRODUCT</button>
            </form>
        </div>
    </div>

    <!-- Edit Look & Linked Products Modal -->
    <div class="modal-bg" id="editLookModal">
        <div class="modal-box">
            <div class="modal-head">
                <h2 style="font-size:13px;">MANAGE RUNWAY LOOK</h2>
                <button class="btn btn-sm" data-close-modal="editLookModal">&times;</button>
            </div>
            <form id="editLookForm" enctype="multipart/form-data">
                <input type="hidden" name="id" id="elId">
                <div class="form-grid-2">
                    <div class="field"><label>LOOK NUMBER</label><input name="look_number" id="elNum" type="number" min="1" required></div>
                    <div class="field"><label>PUBLISHED</label>
                        <select name="is_published" id="elPub">
                            <option value="1">Published</option>
                            <option value="0">Draft</option>
                        </select>
                    </div>
                </div>
                <div class="field"><label>TITLE</label><input name="title" id="elTitle" required></div>
                <div class="field"><label>WEAVER ORIGIN</label><input name="weaver_origin" id="elOrigin"></div>
                <div class="field"><label>DESCRIPTION</label><textarea name="description" id="elDesc" rows="2"></textarea></div>
                <div class="field"><label>REPLACE PHOTO (OPTIONAL)</label><input type="file" name="image_file" accept="image/jpeg,image/png,image/webp"></div>
                <span class="eyebrow" style="margin-top:8px;">LINKED SIDEBAR PIECES</span>
                <div class="check-grid" id="elProductsChecks"></div>
                <button type="submit" class="btn btn-dark" style="width:100%;">SAVE LOOK &amp; PIECES</button>
            </form>
        </div>
    </div>

    <script>
        let csrf = document.querySelector('meta[name="csrf-token"]').content;
        let state = { products: [], looks: [], orders: [], subscribers: [] };

        const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        const notify = (msg) => {
            const t = document.createElement('div');
            t.className = 'toast';
            t.textContent = msg;
            document.body.appendChild(t);
            setTimeout(() => t.remove(), 2800);
        };

        document.querySelectorAll('.tab').forEach((tab) => {
            tab.addEventListener('click', () => {
                document.querySelectorAll('.tab').forEach((x) => x.classList.remove('is-active'));
                document.querySelectorAll('.panel').forEach((x) => x.classList.remove('is-active'));
                tab.classList.add('is-active');
                document.getElementById('panel-' + tab.dataset.tab).classList.add('is-active');
            });
        });

        async function loadOverview() {
            try {
                const res = await fetch('/api/admin/overview', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
                const data = await res.json();
                if (!res.ok) return notify(data.error || 'Failed to load admin data');

                state.orders = data.orders || [];
                state.products = data.products || [];
                state.looks = data.looks || [];
                state.subscribers = data.subscribers || [];

                document.getElementById('kpiRevenue').textContent = data.stats.revenue_formatted;
                document.getElementById('kpiOrders').textContent = data.stats.total_orders;
                document.getElementById('kpiPending').textContent = data.stats.pending_orders;
                document.getElementById('kpiProducts').textContent = data.stats.total_products;
                document.getElementById('kpiSubscribers').textContent = data.stats.total_subscribers ?? 0;

                // Orders
                document.getElementById('ordersBody').innerHTML = state.orders.map((o) => `
                    <tr>
                        <td><strong>${esc(o.order_number)}</strong><br><span style="color:var(--muted);font-size:10px;">${esc(o.created_at)}</span></td>
                        <td>${esc(o.customer_name)}<br><span style="color:var(--muted);font-size:11px;">${esc(o.customer_email)} &bull; ${esc(o.shipping_city)}</span></td>
                        <td>${(o.items || []).map((it) => `${esc(it.quantity)}× ${esc(it.product_name)} (${esc(it.size)})`).join('<br>')}</td>
                        <td style="text-transform:uppercase;font-size:10.5px;">${esc(o.payment_method)}</td>
                        <td><strong>${esc(o.total_formatted)}</strong></td>
                        <td>
                            <select data-order-status="${o.id}" style="padding:6px;border:1px solid #cdd1da;font-size:11px;">
                                ${['pending','confirmed','tailoring','shipped','delivered','cancelled'].map((st) =>
                                    `<option value="${st}" ${o.status === st ? 'selected' : ''}>${st.toUpperCase()}</option>`
                                ).join('')}
                            </select>
                        </td>
                    </tr>
                `).join('') || '<tr><td colspan="6">No orders yet.</td></tr>';

                // Products
                document.getElementById('productsBody').innerHTML = state.products.map((p) => `
                    <tr>
                        <td><img src="${esc(p.image_url)}" class="thumb" alt=""></td>
                        <td>
                            <strong>${esc(p.name)}</strong>${!p.is_active ? '<span class="badge-off">HIDDEN</span>' : ''}<br>
                            <span style="color:var(--muted);font-size:10.5px;">${esc(p.sku)} &bull; ${esc(p.color)}</span>
                        </td>
                        <td style="text-transform:uppercase;font-size:10.5px;">${esc(p.category)}</td>
                        <td>${esc(p.price_formatted)}</td>
                        <td class="${p.stock_qty <= 5 ? 'badge-low' : ''}">${esc(p.stock_qty)}</td>
                        <td>
                            <div class="actions-cell">
                                <button class="btn btn-sm" data-edit-prod="${p.id}">EDIT</button>
                                <button class="btn btn-sm btn-danger" data-del-prod="${p.id}">DEL</button>
                            </div>
                        </td>
                    </tr>
                `).join('');

                // Looks dropdown & grid
                const lookSel = document.getElementById('lookSelect');
                lookSel.innerHTML = '<option value="">— None —</option>' + state.looks.map((l) =>
                    `<option value="${l.id}">Look ${l.look_number}: ${esc(l.title)}</option>`
                ).join('');

                document.getElementById('looksGrid').innerHTML = state.looks.map((l) => `
                    <div class="look-mini">
                        <img src="${esc(l.image_url)}" alt="">
                        <div class="look-mini-body">
                            <strong>LOOK ${l.look_number} ${!l.is_published ? '<span class="badge-off">DRAFT</span>' : ''}</strong>
                            <span>${esc(l.title)}</span>
                            <small style="color:var(--muted);">${l.product_ids.length} linked pieces</small>
                            <div class="actions-cell" style="margin-top:auto;padding-top:8px;">
                                <button class="btn btn-sm" data-edit-look="${l.id}">EDIT / PIECES</button>
                                <button class="btn btn-sm btn-danger" data-del-look="${l.id}">DEL</button>
                            </div>
                        </div>
                    </div>
                `).join('');

                // Subscribers
                document.getElementById('subscribersBody').innerHTML = state.subscribers.map((s) => `
                    <tr>
                        <td>#${esc(s.id)}</td>
                        <td>${esc(s.email)}</td>
                        <td style="color:var(--muted);font-size:11px;">${esc(s.created_at)}</td>
                    </tr>
                `).join('') || '<tr><td colspan="3">No subscribers yet.</td></tr>';
            } catch (err) {
                notify(err.message || 'Failed to load data');
            }
        }

        document.addEventListener('change', async (e) => {
            if (e.target.dataset.orderStatus) {
                try {
                    const res = await fetch(`/api/admin/orders/${e.target.dataset.orderStatus}/status`, {
                        method: 'PATCH',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                        body: JSON.stringify({ status: e.target.value })
                    });
                    const data = await res.json();
                    notify(data.message || data.error);
                    if (res.ok) loadOverview();
                } catch (err) {
                    notify(err.message);
                }
            }
        });

        document.addEventListener('click', async (e) => {
            const closeBtn = e.target.closest('[data-close-modal]');
            if (closeBtn) {
                document.getElementById(closeBtn.dataset.closeModal).classList.remove('is-open');
                return;
            }
            if (e.target.classList.contains('modal-bg')) {
                e.target.classList.remove('is-open');
                return;
            }

            if (e.target.dataset.editProd) {
                const p = state.products.find((x) => x.id === Number(e.target.dataset.editProd));
                if (!p) return;
                document.getElementById('epId').value = p.id;
                document.getElementById('epName').value = p.name;
                document.getElementById('epPrice').value = (p.price_cents / 100).toFixed(2);
                document.getElementById('epStock').value = p.stock_qty;
                document.getElementById('epCategory').value = p.category;
                document.getElementById('epColor').value = p.color;
                document.getElementById('epSizes').value = (p.sizes || []).join(',');
                document.getElementById('epShortDesc').value = p.short_description || '';
                document.getElementById('epActive').value = p.is_active ? '1' : '0';
                document.getElementById('editProductModal').classList.add('is-open');
                return;
            }

            if (e.target.dataset.delProd) {
                if (!confirm('Delete this product permanently?')) return;
                try {
                    const res = await fetch(`/api/admin/products/${e.target.dataset.delProd}`, {
                        method: 'DELETE',
                        credentials: 'same-origin',
                        headers: { 'X-CSRF-Token': csrf }
                    });
                    const data = await res.json();
                    notify(data.message || data.error);
                    loadOverview();
                } catch (err) {
                    notify(err.message);
                }
                return;
            }

            if (e.target.dataset.editLook) {
                const l = state.looks.find((x) => x.id === Number(e.target.dataset.editLook));
                if (!l) return;
                document.getElementById('elId').value = l.id;
                document.getElementById('elNum').value = l.look_number;
                document.getElementById('elPub').value = l.is_published ? '1' : '0';
                document.getElementById('elTitle').value = l.title;
                document.getElementById('elOrigin').value = l.weaver_origin || '';
                document.getElementById('elDesc').value = l.description || '';
                const linked = new Set(l.product_ids || []);
                document.getElementById('elProductsChecks').innerHTML = state.products.map((p) => `
                    <label class="check-item">
                        <input type="checkbox" value="${p.id}" ${linked.has(p.id) ? 'checked' : ''}>
                        <span>${esc(p.name)} (${esc(p.price_formatted)})</span>
                    </label>
                `).join('');
                document.getElementById('editLookModal').classList.add('is-open');
                return;
            }

            if (e.target.dataset.delLook) {
                if (!confirm('Delete this runway look permanently?')) return;
                try {
                    const res = await fetch(`/api/admin/looks/${e.target.dataset.delLook}`, {
                        method: 'DELETE',
                        credentials: 'same-origin',
                        headers: { 'X-CSRF-Token': csrf }
                    });
                    const data = await res.json();
                    notify(data.message || data.error);
                    loadOverview();
                } catch (err) {
                    notify(err.message);
                }
            }
        });

        document.getElementById('createProductForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = e.target.querySelector('button[type="submit"]');
            btn.disabled = true;
            try {
                const fd = new FormData(e.target);
                const res = await fetch('/api/admin/products', {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'X-CSRF-Token': csrf }, body: fd
                });
                const data = await res.json();
                notify(data.message || data.error);
                if (res.ok) { e.target.reset(); loadOverview(); }
            } catch (err) {
                notify(err.message);
            } finally {
                btn.disabled = false;
            }
        });

        document.getElementById('editProductForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const id = document.getElementById('epId').value;
            const btn = e.target.querySelector('button[type="submit"]');
            btn.disabled = true;
            try {
                const fd = new FormData(e.target);
                const res = await fetch(`/api/admin/products/${id}`, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'X-CSRF-Token': csrf }, body: fd
                });
                const data = await res.json();
                notify(data.message || data.error);
                if (res.ok) {
                    document.getElementById('editProductModal').classList.remove('is-open');
                    loadOverview();
                }
            } catch (err) {
                notify(err.message);
            } finally {
                btn.disabled = false;
            }
        });

        document.getElementById('createLookForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = e.target.querySelector('button[type="submit"]');
            btn.disabled = true;
            try {
                const fd = new FormData(e.target);
                const res = await fetch('/api/admin/looks', {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'X-CSRF-Token': csrf }, body: fd
                });
                const data = await res.json();
                notify(data.message || data.error);
                if (res.ok) { e.target.reset(); loadOverview(); }
            } catch (err) {
                notify(err.message);
            } finally {
                btn.disabled = false;
            }
        });

        document.getElementById('editLookForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const id = document.getElementById('elId').value;
            const btn = e.target.querySelector('button[type="submit"]');
            btn.disabled = true;
            try {
                const fd = new FormData(e.target);
                const res1 = await fetch(`/api/admin/looks/${id}`, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'X-CSRF-Token': csrf }, body: fd
                });
                const d1 = await res1.json();
                if (!res1.ok) {
                    notify(d1.error || 'Failed to save look');
                    return;
                }
                const checked = Array.from(document.querySelectorAll('#elProductsChecks input[type="checkbox"]:checked')).map((cb) => Number(cb.value));
                const res2 = await fetch(`/api/admin/looks/${id}/products`, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                    body: JSON.stringify({ product_ids: checked })
                });
                const d2 = await res2.json();
                notify(res2.ok ? 'LOOK & LINKED PIECES UPDATED' : (d2.error || 'Failed updating pieces'));
                if (res2.ok) {
                    document.getElementById('editLookModal').classList.remove('is-open');
                    loadOverview();
                }
            } catch (err) {
                notify(err.message);
            } finally {
                btn.disabled = false;
            }
        });

        document.getElementById('adminLogoutBtn').addEventListener('click', async () => {
            await fetch('/api/auth/logout', { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-Token': csrf } });
            location.reload();
        });

        loadOverview();
    </script>
<?php endif; ?>
</body>
</html>
