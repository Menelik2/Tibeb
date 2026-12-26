/* =========================================================
   TEBEB DESIGN — Interactive Runway & PHP API Client
   ========================================================= */
(() => {
    'use strict';

    const boot = window.__TEBEB_BOOTSTRAP__ || {};
    const state = {
        csrfToken: boot.csrfToken || '',
        user: boot.user || null,
        collection: boot.collection || null,
        looks: Array.isArray(boot.looks) ? boot.looks : [],
        activeIndex: 0,
        cart: boot.cart || {
            currency_symbol: '$',
            count: 0,
            items: [],
            subtotal_cents: 0,
            subtotal_formatted: '$0',
            total_formatted: '$0',
            shipping_formatted: 'COMPLIMENTARY',
            free_shipping_threshold_cents: 50000,
        },
        wishlistIds: new Set((boot.wishlistIds || []).map(Number)),
        currentView: 'runway',
        shopCategory: '',
        shopSort: 'featured',
        checkoutMode: false,
        dragStartX: null,
        didDrag: false,
        wheelLocked: false,
    };

    const $ = (sel, root = document) => root.querySelector(sel);
    const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

    const esc = (str) => String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    const heartSvg = `<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M12 20.5s-7.5-4.6-9.5-9.1C1.1 8.1 3.1 4.5 6.8 4.5c2.1 0 3.7 1.1 5.2 2.9 1.5-1.8 3.1-2.9 5.2-2.9 3.7 0 5.7 3.6 4.3 6.9-2 4.5-9.5 9.1-9.5 9.1z"/></svg>`;

    async function api(path, options = {}) {
        const headers = {
            Accept: 'application/json',
            ...(options.headers || {}),
        };
        if (options.body && !(options.body instanceof FormData)) {
            headers['Content-Type'] = 'application/json';
        }
        if (options.method && options.method !== 'GET') {
            headers['X-CSRF-Token'] = state.csrfToken;
        }
        const res = await fetch(`/api${path}`, {
            credentials: 'same-origin',
            ...options,
            headers,
        });
        const data = await res.json().catch(() => ({
            ok: false,
            error: res.status ? `Server error (HTTP ${res.status})` : 'Invalid server response',
        }));
        if (data.csrf_token) {
            state.csrfToken = data.csrf_token;
        }
        if (!res.ok || data.ok === false) {
            throw new Error(data.error || `Request failed (${res.status})`);
        }
        return data;
    }

    function toast(msg) {
        const stack = $('#toastStack');
        if (!stack) return;
        const el = document.createElement('div');
        el.className = 'toast';
        el.textContent = msg;
        stack.appendChild(el);
        setTimeout(() => {
            el.style.opacity = '0';
            el.style.transform = 'translateY(8px)';
            el.style.transition = 'all 0.25s ease';
            setTimeout(() => el.remove(), 260);
        }, 2800);
    }

    function syncBadges() {
        const count = Number(state.cart.count || 0);
        const cc = $('#cartCount');
        if (cc) cc.textContent = String(count);
        const dcc = $('#drawerCartCount');
        if (dcc) dcc.textContent = String(count);
        const mcd = $('#mobileCartDot');
        if (mcd) {
            mcd.textContent = String(count);
            mcd.hidden = count === 0;
        }

        const dot = $('#wishlistDot');
        if (dot) {
            const wCount = state.wishlistIds.size;
            dot.textContent = String(wCount);
            dot.hidden = wCount === 0;
        }

        const authBtn = $('#authTrigger');
        if (authBtn) {
            authBtn.textContent = state.user ? state.user.name.split(' ')[0].toUpperCase() : 'LOGIN';
        }

        const adminPill = $('#adminPillLink');
        if (adminPill) {
            adminPill.hidden = !(state.user && state.user.role === 'admin');
        }
    }

    async function refreshRunwayState() {
        try {
            const data = await api('/runway');
            if (Array.isArray(data.looks) && data.looks.length) {
                state.looks = data.looks;
                if (state.activeIndex >= state.looks.length) state.activeIndex = 0;
                buildRunway();
            }
        } catch (_) {
            // Keep existing hydrated state on transient failure
        }
    }

    function updateUrlHash() {
        let hash = '#runway';
        if (state.currentView === 'runway') {
            const look = state.looks[state.activeIndex];
            hash = look ? `#runway/look-${look.look_number}` : '#runway';
        } else if (state.currentView === 'shop') {
            hash = state.shopCategory ? `#shop/${state.shopCategory}` : '#shop';
        } else {
            hash = `#${state.currentView}`;
        }
        if (window.location.hash !== hash) {
            history.replaceState(null, '', hash);
        }
    }

    function restoreFromHash() {
        const raw = window.location.hash.replace(/^#/, '').toLowerCase();
        if (!raw) return;
        if (raw.startsWith('runway/look-')) {
            const num = Number(raw.replace('runway/look-', ''));
            const idx = state.looks.findIndex((l) => Number(l.look_number) === num);
            if (idx >= 0) state.activeIndex = idx;
            switchView('runway', null, false);
        } else if (raw === 'lookbook') {
            switchView('lookbook', null, false);
        } else if (raw === 'maison' || raw === 'our-world') {
            switchView('maison', null, false);
        } else if (raw === 'shop') {
            switchView('shop', '', false);
        } else if (raw.startsWith('shop/')) {
            const cat = raw.replace('shop/', '');
            if (['clothing', 'accessories', 'beauty'].includes(cat)) {
                switchView('shop', cat, false);
            } else {
                switchView('shop', '', false);
            }
        }
    }

    /* ==================== NAVIGATION / VIEWS ==================== */
    function switchView(viewName, category = null, syncHash = true) {
        if (!['runway', 'shop', 'lookbook', 'maison'].includes(viewName)) {
            viewName = 'runway';
        }
        state.currentView = viewName;
        $$('.view').forEach((v) => v.classList.toggle('is-active', v.id === `view-${viewName}`));
        $$('.nav-link').forEach((btn) => {
            const isActive = btn.dataset.view === viewName;
            btn.classList.toggle('is-active', isActive);
            btn.classList.toggle('nav-outline', !isActive);
        });
        $$('.sub-link').forEach((btn) => {
            const matchView = btn.dataset.view === viewName;
            const matchCat = category === null ? !btn.dataset.category : btn.dataset.category === category;
            btn.classList.toggle('is-active', matchView && matchCat);
        });

        window.scrollTo({ top: 0, behavior: 'smooth' });

        if (viewName === 'shop') {
            if (category !== null) state.shopCategory = category;
            renderShop();
        } else if (viewName === 'lookbook') {
            renderLookbook();
        } else if (viewName === 'runway') {
            positionRunwayItems();
            renderSidebarProducts();
        }

        const footer = $('#siteFooter');
        if (footer) {
            footer.hidden = (viewName === 'runway');
        }

        if (syncHash) updateUrlHash();
    }

    /* ==================== 3D DEPTH RUNWAY CAROUSEL ==================== */
    function buildRunway() {
        const track = $('#carouselTrack');
        const dots = $('#lookDots');
        if (!track || !dots) return;

        if (!state.looks.length) {
            track.innerHTML = `<div class="empty-state"><p>No published runway looks yet.</p></div>`;
            dots.innerHTML = '';
            return;
        }

        track.innerHTML = state.looks.map((look, i) => `
            <div class="runway-look-item" data-index="${i}" role="button" aria-label="Look ${look.look_number}: ${esc(look.title)}">
                <img src="${esc(look.image_url)}" alt="Look ${look.look_number} — ${esc(look.title)}" loading="${i < 3 ? 'eager' : 'lazy'}">
            </div>
        `).join('');

        dots.innerHTML = state.looks.map((look, i) => `
            <button class="look-dot ${i === state.activeIndex ? 'is-active' : ''}" data-index="${i}" aria-label="Go to Look ${look.look_number}"></button>
        `).join('');

        positionRunwayItems();
        renderSidebarProducts();
    }

    function positionRunwayItems() {
        const items = $$('.runway-look-item');
        const isMobile = window.innerWidth <= 820;
        const n = state.looks.length;

        items.forEach((el, i) => {
            let offset = i - state.activeIndex;
            if (offset > n / 2) offset -= n;
            if (offset < -n / 2) offset += n;

            let tx, ty, scale, blur, opacity, zIndex;
            if (offset === 0) {
                tx = isMobile ? '58%' : '62%';
                ty = '0%';
                scale = 1;
                blur = 0;
                opacity = 1;
                zIndex = 12;
            } else if (offset === -1) {
                tx = isMobile ? '18%' : '36%';
                ty = '-5%';
                scale = isMobile ? 0.72 : 0.74;
                blur = 1.4;
                opacity = 0.94;
                zIndex = 9;
            } else if (offset === -2) {
                tx = isMobile ? '-8%' : '18%';
                ty = '-9%';
                scale = 0.54;
                blur = 3.8;
                opacity = 0.74;
                zIndex = 6;
            } else if (offset === -3) {
                tx = '5%';
                ty = '-12%';
                scale = 0.37;
                blur = 6.8;
                opacity = 0.45;
                zIndex = 4;
            } else if (offset === 1) {
                tx = isMobile ? '112%' : '104%';
                ty = '-2%';
                scale = 0.9;
                blur = 2.6;
                opacity = 0.48;
                zIndex = 10;
            } else if (offset > 1) {
                tx = '140%';
                ty = '-6%';
                scale = 0.7;
                blur = 8;
                opacity = 0;
                zIndex = 2;
            } else {
                tx = '-20%';
                ty = '-14%';
                scale = 0.28;
                blur = 9;
                opacity = 0;
                zIndex = 1;
            }

            el.style.left = tx;
            el.style.transform = `translate(-50%, ${ty}) scale(${scale})`;
            el.style.filter = `blur(${blur}px)`;
            el.style.opacity = String(opacity);
            el.style.zIndex = String(zIndex);
        });

        const activeLook = state.looks[state.activeIndex];
        const label = $('#lookNumberLabel');
        if (label && activeLook) {
            label.textContent = `LOOK ${activeLook.look_number}`;
        }
        const titleTag = $('#lookTitleTag');
        if (titleTag && activeLook) {
            titleTag.textContent = activeLook.title || '';
        }
        const sIdx = $('#sidebarLookIndex');
        if (sIdx && activeLook) {
            const cur = String(activeLook.look_number).padStart(2, '0');
            const tot = String(state.looks.length).padStart(2, '0');
            sIdx.textContent = `LOOK ${cur} / ${tot}`;
        }
        $$('.look-dot').forEach((d, i) => d.classList.toggle('is-active', i === state.activeIndex));
    }

    function setActiveLook(idx) {
        const n = state.looks.length;
        if (!n) return;
        state.activeIndex = ((idx % n) + n) % n;
        positionRunwayItems();
        renderSidebarProducts();
        if (state.currentView === 'runway') updateUrlHash();
    }

    function renderSidebarProducts() {
        const container = $('#sidebarProducts');
        const activeLook = state.looks[state.activeIndex];
        if (!container || !activeLook) return;

        const products = activeLook.products || [];
        const pc = $('#sidebarPieceCount');
        if (pc) {
            pc.textContent = `${products.length} ${products.length === 1 ? 'PIECE' : 'PIECES'}`;
        }
        if (!products.length) {
            container.innerHTML = `<div class="empty-state"><p>Pieces for this look are coming soon.</p></div>`;
            return;
        }

        container.innerHTML = products.map((p, idx) => {
            const saved = state.wishlistIds.has(Number(p.id));
            const outOfStock = Number(p.stock_qty) <= 0;
            return `
                <article class="sidebar-card" data-product-id="${p.id}" style="animation-delay:${idx * 55}ms">
                    <button class="card-wish ${saved ? 'is-saved' : ''}" data-action="wish" data-id="${p.id}" aria-label="Save to wishlist">
                        ${heartSvg}
                    </button>
                    <div class="card-img-wrap" data-action="view" data-id="${p.id}">
                        <img src="${esc(p.image_url)}" alt="${esc(p.name)}" loading="lazy">
                    </div>
                    <div class="card-meta">
                        <div class="card-info" data-action="view" data-id="${p.id}">
                            <div class="card-name">${esc(p.name)}</div>
                            <div class="card-price">${esc(p.price_formatted)}</div>
                            ${outOfStock ? '<span class="out-of-stock-tag">SOLD OUT</span>' : ''}
                        </div>
                        <button class="card-add" data-action="add" data-id="${p.id}" ${outOfStock ? 'disabled title="Out of stock"' : ''} aria-label="Quick add ${esc(p.name)}">+</button>
                    </div>
                </article>
            `;
        }).join('');
    }

    /* ==================== SHOP CATALOG ==================== */
    async function renderShop() {
        const grid = $('#shopProductGrid');
        const heading = $('#shopHeading');
        const resultCount = $('#shopResultCount');
        const inlineSearch = ($('#shopInlineSearch')?.value || '').trim();
        if (!grid) return;

        heading.textContent = state.shopCategory ? state.shopCategory.toUpperCase() : 'SHOP ALL';
        $$('#shopCategoryTabs .filter-pill').forEach((p) => {
            p.classList.toggle('is-active', p.dataset.cat === state.shopCategory);
        });
        grid.innerHTML = `<div style="padding:40px;grid-column:1/-1;color:var(--ink-muted);font-size:12px;">Loading pieces...</div>`;

        try {
            const params = new URLSearchParams();
            if (state.shopCategory) params.set('category', state.shopCategory);
            if (state.shopSort) params.set('sort', state.shopSort);
            if (inlineSearch) params.set('search', inlineSearch);
            const data = await api(`/products?${params.toString()}`);
            if (resultCount) {
                resultCount.textContent = `${data.products.length} ${data.products.length === 1 ? 'PIECE' : 'PIECES'}`;
            }
            if (!data.products.length) {
                grid.innerHTML = `<div class="empty-state" style="grid-column:1/-1;"><p>No pieces match your current filter.</p></div>`;
                return;
            }
            grid.innerHTML = data.products.map((p) => renderGridCard(p)).join('');
        } catch (err) {
            grid.innerHTML = `<div class="empty-state" style="grid-column:1/-1;"><p>${esc(err.message)}</p></div>`;
        }
    }

    function renderGridCard(p) {
        const saved = state.wishlistIds.has(Number(p.id));
        const outOfStock = Number(p.stock_qty) <= 0;
        return `
            <article class="grid-card" data-product-id="${p.id}">
                <button class="card-wish ${saved ? 'is-saved' : ''}" data-action="wish" data-id="${p.id}" aria-label="Save to wishlist">
                    ${heartSvg}
                </button>
                <div class="card-img-wrap" data-action="view" data-id="${p.id}">
                    <img src="${esc(p.image_url)}" alt="${esc(p.name)}" loading="lazy">
                </div>
                <div class="card-category-tag">${esc(p.subcategory || p.category)}</div>
                <div class="card-meta">
                    <div class="card-info" data-action="view" data-id="${p.id}">
                        <div class="card-name">${esc(p.name)}</div>
                        <div class="card-price">${esc(p.price_formatted)}</div>
                        ${outOfStock ? '<span class="out-of-stock-tag">SOLD OUT</span>' : ''}
                    </div>
                    <button class="card-add" data-action="add" data-id="${p.id}" ${outOfStock ? 'disabled title="Out of stock"' : ''} aria-label="Add to bag">+</button>
                </div>
            </article>
        `;
    }

    /* ==================== LOOKBOOK ==================== */
    function renderLookbook() {
        const grid = $('#lookbookGrid');
        if (!grid) return;
        grid.innerHTML = state.looks.map((look, i) => `
            <article class="lookbook-card">
                <div class="lookbook-card-img" data-jump-look="${i}">
                    <img src="${esc(look.image_url)}" alt="Look ${look.look_number}" loading="lazy">
                </div>
                <div class="lookbook-card-body">
                    <div class="lookbook-card-top">
                        <span class="lookbook-card-num">LOOK ${look.look_number}</span>
                        <span class="lookbook-card-origin">${esc(look.weaver_origin)}</span>
                    </div>
                    <h3 class="lookbook-card-title">${esc(look.title)}</h3>
                    <p class="lookbook-card-desc">${esc(look.description)}</p>
                    <div class="lookbook-actions">
                        <button class="shop-look-link" data-jump-look="${i}">VIEW ON RUNWAY</button>
                        <button class="shop-look-link" data-shop-look-idx="${i}">SHOP LOOK</button>
                    </div>
                </div>
            </article>
        `).join('');
    }

    /* ==================== DRAWERS & MODALS ==================== */
    function closeAllOverlays() {
        $$('.drawer').forEach((d) => d.classList.remove('is-open'));
        $$('.modal').forEach((m) => m.classList.remove('is-open'));
        $('#lookDrawerBackdrop')?.classList.remove('is-open');
        $('#searchOverlay')?.classList.remove('is-open');
    }

    function openDrawer(id) {
        closeAllOverlays();
        $('#lookDrawerBackdrop')?.classList.add('is-open');
        $(`#${id}`)?.classList.add('is-open');
    }

    function openModal(id) {
        closeAllOverlays();
        $(`#${id}`)?.classList.add('is-open');
    }

    /* Shop the Look Drawer */
    function openLookDrawer() {
        const look = state.looks[state.activeIndex];
        if (!look) return;
        $('#lookDrawerEyebrow').textContent = `${state.collection?.title || 'THE TIBEB COLLECTION'} — ${(look.weaver_origin || '').toUpperCase()}`;
        $('#lookDrawerTitle').textContent = `LOOK ${look.look_number}`;

        const products = look.products || [];
        const addAllBtn = $('#addAllLookBtn');
        const hasAvailable = products.some((p) => Number(p.stock_qty) > 0);
        if (addAllBtn) {
            addAllBtn.disabled = !hasAvailable;
            addAllBtn.textContent = hasAvailable ? 'ADD COMPLETE LOOK TO BAG' : 'CURRENTLY SOLD OUT';
        }

        const body = $('#lookDrawerBody');
        body.innerHTML = `
            <p style="font-size:12px;color:var(--ink-soft);line-height:1.65;margin-bottom:20px;">${esc(look.description)}</p>
            ${products.length ? products.map((p) => {
                const out = Number(p.stock_qty) <= 0;
                return `
                <div class="drawer-item" data-look-prod-id="${p.id}">
                    <div class="drawer-item-img" data-action="view" data-id="${p.id}" style="cursor:pointer;"><img src="${esc(p.image_url)}" alt="${esc(p.name)}"></div>
                    <div>
                        <div class="drawer-item-title" data-action="view" data-id="${p.id}" style="cursor:pointer;">${esc(p.name)}</div>
                        <div class="drawer-item-sub">${esc(p.price_formatted)} &bull; ${esc(p.color)}${out ? ' &bull; SOLD OUT' : ''}</div>
                        <div class="drawer-item-row">
                            <select class="minimal-select look-size-select" data-product-id="${p.id}" style="padding:5px 8px;" ${out ? 'disabled' : ''}>
                                ${(p.sizes || ['M']).map((s) => `<option value="${esc(s)}">${esc(s)}</option>`).join('')}
                            </select>
                            <button class="btn-outline-dark" data-action="add-sized" data-id="${p.id}" style="padding:6px 12px;font-size:8px;" ${out ? 'disabled' : ''}>${out ? 'SOLD OUT' : 'ADD'}</button>
                        </div>
                    </div>
                </div>
            `;
            }).join('') : '<div class="empty-state"><p>No pieces linked to this look yet.</p></div>'}
        `;
        openDrawer('lookDrawer');
    }

    /* Cart & Checkout Drawer */
    async function openCartDrawer(checkout = false) {
        state.checkoutMode = checkout;
        openDrawer('cartDrawer');
        try {
            state.cart = await api('/cart');
            syncBadges();
        } catch (err) {
            toast(err.message);
        }
        renderCartDrawer();
    }

    function renderCartDrawer() {
        const meter = $('#shippingMeter');
        const body = $('#cartDrawerBody');
        const footer = $('#cartDrawerFooter');
        const cart = state.cart;
        const sym = cart.currency_symbol || '$';

        const threshold = cart.free_shipping_threshold_cents || 50000;
        const pct = Math.min(100, Math.round(((cart.subtotal_cents || 0) / threshold) * 100));
        if (meter) {
            meter.innerHTML = (cart.subtotal_cents || 0) >= threshold
                ? `COMPLIMENTARY EXPRESS SHIPPING UNLOCKED.<div class="meter-bar"><div class="meter-fill" style="width:100%"></div></div>`
                : `Add ${sym}${Math.ceil((threshold - (cart.subtotal_cents || 0)) / 100)} more for complimentary express shipping.<div class="meter-bar"><div class="meter-fill" style="width:${pct}%"></div></div>`;
        }

        if (!cart.items || !cart.items.length) {
            body.innerHTML = `
                <div class="empty-state">
                    <p>Your shopping bag is currently empty.</p>
                    <button class="btn-outline-dark" data-close-and-shop="1">EXPLORE COLLECTION</button>
                </div>
            `;
            footer.innerHTML = '';
            return;
        }

        if (state.checkoutMode) {
            const u = state.user || {};
            body.innerHTML = `
                <form id="checkoutForm" class="form-stack">
                    <div class="form-field">
                        <label>FULL NAME</label>
                        <input name="customer_name" required value="${esc(u.name || '')}" placeholder="Selamawit Bekele">
                    </div>
                    <div class="form-row-2">
                        <div class="form-field">
                            <label>EMAIL</label>
                            <input type="email" name="customer_email" required value="${esc(u.email || '')}" placeholder="name@example.com">
                        </div>
                        <div class="form-field">
                            <label>PHONE</label>
                            <input name="customer_phone" required value="${esc(u.phone || '')}" placeholder="+251 9...">
                        </div>
                    </div>
                    <div class="form-field">
                        <label>DELIVERY ADDRESS</label>
                        <input name="shipping_address" required placeholder="Bole Sub-City, Street / Apt">
                    </div>
                    <div class="form-row-2">
                        <div class="form-field">
                            <label>CITY</label>
                            <input name="shipping_city" required value="Addis Ababa">
                        </div>
                        <div class="form-field">
                            <label>COUNTRY</label>
                            <input name="shipping_country" required value="Ethiopia">
                        </div>
                    </div>
                    <div class="form-field">
                        <label>PAYMENT METHOD</label>
                        <select name="payment_method">
                            <option value="telebirr">Telebirr Mobile Money</option>
                            <option value="cbe_birr">CBE Birr</option>
                            <option value="card">International Card (Visa / Mastercard)</option>
                            <option value="bank_transfer">Bank Transfer</option>
                            <option value="cod">Cash on Delivery (Addis Ababa)</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label>TAILORING / GIFT NOTES (OPTIONAL)</label>
                        <textarea name="notes" rows="2" placeholder="Custom hem length, event date, gift note..."></textarea>
                    </div>
                </form>
            `;
            footer.innerHTML = `
                <div class="summary-row total"><span>TOTAL DUE</span><span>${esc(cart.total_formatted)}</span></div>
                <div style="display:flex;gap:10px;">
                    <button class="btn-outline-dark" id="backToBagBtn" style="flex:0.4;">BACK</button>
                    <button class="btn-solid-dark" id="submitOrderBtn" style="flex:1;">PLACE ORDER</button>
                </div>
            `;
            return;
        }

        body.innerHTML = cart.items.map((item) => `
            <div class="drawer-item">
                <div class="drawer-item-img" data-action="view" data-id="${item.product_id}" style="cursor:pointer;"><img src="${esc(item.image_url)}" alt="${esc(item.name)}"></div>
                <div>
                    <div class="drawer-item-title">${esc(item.name)}</div>
                    <div class="drawer-item-sub">Size: ${esc(item.size)} &bull; ${esc(item.unit_price_formatted)}</div>
                    <div class="drawer-item-row">
                        <div class="qty-control">
                            <button data-cart-qty="${item.id}" data-qty="${item.quantity - 1}" aria-label="Decrease">−</button>
                            <span>${item.quantity}</span>
                            <button data-cart-qty="${item.id}" data-qty="${item.quantity + 1}" ${item.quantity >= Math.min(20, item.stock_qty) ? 'disabled' : ''} aria-label="Increase">+</button>
                        </div>
                        <span style="font-size:12px;font-weight:500;">${esc(item.line_total_formatted)}</span>
                    </div>
                    ${!item.in_stock ? '<div class="out-of-stock-tag">INSUFFICIENT STOCK — REDUCE QTY</div>' : ''}
                    <button class="link-remove" data-cart-remove="${item.id}" style="margin-top:8px;">Remove</button>
                </div>
            </div>
        `).join('');

        footer.innerHTML = `
            <div class="summary-row"><span>SUBTOTAL</span><span>${esc(cart.subtotal_formatted)}</span></div>
            <div class="summary-row"><span>SHIPPING</span><span>${esc(cart.shipping_formatted)}</span></div>
            <div class="summary-row total"><span>TOTAL</span><span>${esc(cart.total_formatted)}</span></div>
            <button class="btn-solid-dark btn-full" id="proceedCheckoutBtn">PROCEED TO CHECKOUT</button>
        `;
    }

    /* Wishlist Drawer */
    async function openWishlistDrawer() {
        openDrawer('wishlistDrawer');
        const body = $('#wishlistDrawerBody');
        body.innerHTML = `<p style="font-size:12px;color:var(--ink-muted);">Loading saved pieces...</p>`;
        try {
            const data = await api('/wishlist');
            state.wishlistIds = new Set((data.product_ids || []).map(Number));
            syncBadges();
            if (!data.items.length) {
                body.innerHTML = `<div class="empty-state"><p>You haven't saved any pieces yet.</p></div>`;
                return;
            }
            body.innerHTML = data.items.map((p) => {
                const out = Number(p.stock_qty) <= 0;
                return `
                <div class="drawer-item">
                    <div class="drawer-item-img" data-action="view" data-id="${p.id}" style="cursor:pointer;"><img src="${esc(p.image_url)}" alt="${esc(p.name)}"></div>
                    <div>
                        <div class="drawer-item-title">${esc(p.name)}</div>
                        <div class="drawer-item-sub">${esc(p.price_formatted)}${out ? ' &bull; SOLD OUT' : ''}</div>
                        <div class="drawer-item-row">
                            <button class="btn-solid-dark" data-action="add" data-id="${p.id}" ${out ? 'disabled' : ''} style="padding:7px 14px;font-size:8px;">${out ? 'SOLD OUT' : 'ADD TO BAG'}</button>
                            <button class="link-remove" data-action="wish" data-id="${p.id}">Remove</button>
                        </div>
                    </div>
                </div>
            `;
            }).join('');
        } catch (err) {
            body.innerHTML = `<div class="empty-state"><p>${esc(err.message)}</p></div>`;
        }
    }

    /* Product Quick View Modal */
    async function openProductModal(id) {
        const container = $('#productModalContent');
        container.innerHTML = `<div style="padding:60px;text-align:center;color:var(--ink-muted);font-size:12px;">Loading piece details...</div>`;
        openModal('productModal');
        try {
            const data = await api(`/products/${id}`);
            const p = data.product;
            const saved = state.wishlistIds.has(Number(p.id));
            const out = Number(p.stock_qty) <= 0;
            const images = [p.image_url, ...(p.hover_image_url && p.hover_image_url !== p.image_url ? [p.hover_image_url] : [])];
            let selectedSize = (p.sizes && p.sizes[0]) || 'M';

            container.innerHTML = `
                <div class="pm-layout">
                    <div class="pm-gallery">
                        <img src="${esc(images[0])}" alt="${esc(p.name)}" class="pm-main-img" id="pmMainImg">
                        ${images.length > 1 ? `
                            <div class="pm-thumbs">
                                ${images.map((url, idx) => `<div class="pm-thumb ${idx === 0 ? 'is-active' : ''}" data-img="${esc(url)}"><img src="${esc(url)}" alt=""></div>`).join('')}
                            </div>
                        ` : ''}
                    </div>
                    <div class="pm-details">
                        <span class="eyebrow">${esc(p.sku)} &bull; ${esc(p.category.toUpperCase())}</span>
                        <h2 class="pm-title">${esc(p.name)}</h2>
                        <div class="pm-price">${esc(p.price_formatted)}</div>
                        <p class="pm-desc">${esc(p.description || p.short_description)}</p>
                        <div>
                            <span class="eyebrow">SELECT SIZE</span>
                            <div class="size-row" id="pmSizeRow">
                                ${(p.sizes || ['M']).map((s, idx) => `<button class="size-chip ${idx === 0 ? 'is-active' : ''}" data-size="${esc(s)}">${esc(s)}</button>`).join('')}
                            </div>
                        </div>
                        <div class="pm-actions">
                            <button class="btn-solid-dark" id="pmAddBtn" style="flex:1;" ${out ? 'disabled' : ''}>${out ? 'OUT OF STOCK' : 'ADD TO BAG'}</button>
                            <button class="btn-outline-dark ${saved ? 'is-saved' : ''}" id="pmWishBtn" data-id="${p.id}">${saved ? 'SAVED' : 'SAVE'}</button>
                        </div>
                        <div class="pm-specs">
                            <div><strong>Color:</strong> ${esc(p.color)}</div>
                            <div><strong>Fabric:</strong> ${esc(p.fabric)}</div>
                            <div><strong>Origin:</strong> ${esc(p.origin)}</div>
                            <div><strong>Availability:</strong> ${out ? 'Currently sold out — contact atelier' : `${p.stock_qty} piece(s) ready to dispatch`}</div>
                        </div>
                    </div>
                </div>
            `;

            $$('.pm-thumb', container).forEach((t) => {
                t.addEventListener('click', () => {
                    $('#pmMainImg', container).src = t.dataset.img;
                    $$('.pm-thumb', container).forEach((x) => x.classList.remove('is-active'));
                    t.classList.add('is-active');
                });
            });

            $$('.size-chip', container).forEach((chip) => {
                chip.addEventListener('click', () => {
                    selectedSize = chip.dataset.size;
                    $$('.size-chip', container).forEach((x) => x.classList.remove('is-active'));
                    chip.classList.add('is-active');
                });
            });

            $('#pmAddBtn', container)?.addEventListener('click', async () => {
                const ok = await addToCart(p.id, selectedSize);
                if (ok) openCartDrawer(false);
            });

            $('#pmWishBtn', container)?.addEventListener('click', async () => {
                const nowSaved = await toggleWishlist(p.id);
                const btn = $('#pmWishBtn', container);
                if (btn) {
                    btn.textContent = nowSaved ? 'SAVED' : 'SAVE';
                    btn.classList.toggle('is-saved', nowSaved);
                }
            });
        } catch (err) {
            container.innerHTML = `<div class="empty-state"><p>${esc(err.message)}</p></div>`;
        }
    }

    /* Auth / Account / Track Order Modal */
    async function openAuthModal(defaultTab = 'login') {
        const container = $('#authModalContent');
        openModal('authModal');

        if (state.user && defaultTab !== 'track') {
            container.innerHTML = `
                <span class="eyebrow">CLIENT ACCOUNT</span>
                <h2 class="section-title" style="font-size:16px;margin-bottom:6px;">${esc(state.user.name.toUpperCase())}</h2>
                <p style="font-size:12px;color:var(--ink-muted);margin-bottom:20px;">${esc(state.user.email)}</p>
                <div style="display:flex;gap:10px;margin-bottom:24px;">
                    ${state.user.role === 'admin' ? `<a href="/admin.php" class="btn-solid-dark" style="flex:1;text-align:center;">OPEN ADMIN</a>` : ''}
                    <button class="btn-outline-dark" id="logoutBtn" style="flex:1;">SIGN OUT</button>
                </div>
                <span class="eyebrow">ORDER HISTORY</span>
                <div id="accountOrdersList"><p style="font-size:12px;color:var(--ink-muted);">Loading orders...</p></div>
            `;
            $('#logoutBtn')?.addEventListener('click', async () => {
                try {
                    await api('/auth/logout', { method: 'POST' });
                    state.user = null;
                    state.cart = await api('/cart');
                    const w = await api('/wishlist');
                    state.wishlistIds = new Set((w.product_ids || []).map(Number));
                    syncBadges();
                    renderSidebarProducts();
                    closeAllOverlays();
                    toast('SIGNED OUT');
                } catch (err) {
                    toast(err.message);
                }
            });
            try {
                const data = await api('/orders');
                const list = $('#accountOrdersList');
                if (!data.orders.length) {
                    list.innerHTML = `<p style="font-size:12px;color:var(--ink-muted);">No orders placed yet.</p>`;
                } else {
                    list.innerHTML = data.orders.map((o) => `
                        <div class="order-mini-card">
                            <div class="order-mini-top">
                                <span>${esc(o.order_number)}</span>
                                <span class="status-pill">${esc(o.status)}</span>
                            </div>
                            <div style="color:var(--ink-muted);font-size:11px;">${o.items.length} item(s) &bull; ${esc(o.total_formatted)} &bull; ${esc(o.payment_method.toUpperCase())}</div>
                        </div>
                    `).join('');
                }
            } catch (err) {
                const list = $('#accountOrdersList');
                if (list) list.innerHTML = `<p style="font-size:12px;color:#b91c1c;">${esc(err.message)}</p>`;
            }
            return;
        }

        renderAuthForm(defaultTab);
    }

    function renderAuthForm(mode) {
        const container = $('#authModalContent');
        const isTrack = mode === 'track';
        container.innerHTML = `
            <span class="eyebrow" style="text-align:center;margin-bottom:14px;">TEBEB DESIGN ATELIER</span>
            <div class="auth-tabs">
                <button class="auth-tab ${mode === 'login' ? 'is-active' : ''}" data-auth-mode="login">SIGN IN</button>
                <button class="auth-tab ${mode === 'register' ? 'is-active' : ''}" data-auth-mode="register">REGISTER</button>
                <button class="auth-tab ${isTrack ? 'is-active' : ''}" data-auth-mode="track">TRACK</button>
            </div>
            ${isTrack ? `
                <form id="trackForm" class="form-stack">
                    <div class="form-field"><label>ORDER NUMBER</label><input name="order_number" required placeholder="TBD-2026-1001"></div>
                    <div class="form-field"><label>ORDER EMAIL</label><input type="email" name="email" required placeholder="you@example.com"></div>
                    <button type="submit" class="btn-solid-dark btn-full" style="margin-top:6px;">CHECK STATUS</button>
                </form>
                <div id="trackResult" style="margin-top:16px;"></div>
            ` : `
                <form id="authForm" class="form-stack">
                    ${mode === 'register' ? `
                        <div class="form-field"><label>FULL NAME</label><input name="name" required placeholder="Selamawit Bekele"></div>
                        <div class="form-field"><label>PHONE</label><input name="phone" placeholder="+251 9..."></div>
                    ` : ''}
                    <div class="form-field"><label>EMAIL</label><input type="email" name="email" required placeholder="you@example.com"></div>
                    <div class="form-field"><label>PASSWORD</label><input type="password" name="password" required minlength="6" placeholder="••••••••"></div>
                    <button type="submit" class="btn-solid-dark btn-full" style="margin-top:6px;">${mode === 'login' ? 'SIGN IN' : 'CREATE ACCOUNT'}</button>
                </form>
                <div class="demo-hint">
                    <strong>Demo Customer:</strong> selam@tebebdesign.com / Selam2026!<br>
                    <strong>Admin Dashboard:</strong> admin@tebebdesign.com / TebebAdmin2026!
                </div>
            `}
        `;

        $$('.auth-tab', container).forEach((tab) => {
            tab.addEventListener('click', () => renderAuthForm(tab.dataset.authMode));
        });

        $('#trackForm', container)?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            const num = String(fd.get('order_number') || '').trim();
            const email = String(fd.get('email') || '').trim();
            const out = $('#trackResult', container);
            out.innerHTML = `<p style="font-size:12px;color:var(--ink-muted);">Looking up order...</p>`;
            try {
                const res = await api(`/orders/${encodeURIComponent(num)}?email=${encodeURIComponent(email)}`);
                const o = res.order;
                out.innerHTML = `
                    <div class="order-mini-card">
                        <div class="order-mini-top">
                            <span>${esc(o.order_number)}</span>
                            <span class="status-pill">${esc(o.status)}</span>
                        </div>
                        <div style="font-size:11.5px;color:var(--ink-soft);margin-bottom:6px;">
                            ${esc(o.customer_name)} &bull; ${esc(o.shipping_city)}, ${esc(o.shipping_country)}
                        </div>
                        <div style="font-size:11px;color:var(--ink-muted);">
                            ${o.items.map((it) => `${esc(it.quantity)}× ${esc(it.product_name)} (${esc(it.size)})`).join('<br>')}
                        </div>
                        <div style="margin-top:8px;font-weight:500;font-size:12px;">Total: ${esc(o.total_formatted)}</div>
                    </div>
                `;
            } catch (err) {
                out.innerHTML = `<p style="font-size:12px;color:#b91c1c;">${esc(err.message)}</p>`;
            }
        });

        $('#authForm', container)?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const payload = Object.fromEntries(new FormData(e.target).entries());
            const btn = e.target.querySelector('button[type="submit"]');
            if (btn) btn.disabled = true;
            try {
                const res = await api(mode === 'login' ? '/auth/login' : '/auth/register', {
                    method: 'POST',
                    body: JSON.stringify(payload),
                });
                state.user = res.user;
                state.cart = await api('/cart');
                const w = await api('/wishlist');
                state.wishlistIds = new Set((w.product_ids || []).map(Number));
                syncBadges();
                renderSidebarProducts();
                toast(res.message || 'WELCOME');
                closeAllOverlays();
            } catch (err) {
                toast(err.message);
                if (btn) btn.disabled = false;
            }
        });
    }

    /* ==================== DATA ACTIONS ==================== */
    async function addToCart(productId, size = '', quantity = 1, silent = false) {
        try {
            const data = await api('/cart', {
                method: 'POST',
                body: JSON.stringify({ product_id: Number(productId), size, quantity }),
            });
            state.cart = data;
            syncBadges();
            if (!silent) toast(data.message || 'ADDED TO BAG');
            return true;
        } catch (err) {
            if (!silent) toast(err.message);
            return false;
        }
    }

    async function toggleWishlist(productId) {
        try {
            const data = await api('/wishlist/toggle', {
                method: 'POST',
                body: JSON.stringify({ product_id: Number(productId) }),
            });
            state.wishlistIds = new Set((data.product_ids || []).map(Number));
            syncBadges();
            $$(`[data-action="wish"][data-id="${productId}"]`).forEach((btn) => {
                btn.classList.toggle('is-saved', data.wishlisted);
            });
            if ($('#wishlistDrawer')?.classList.contains('is-open')) {
                openWishlistDrawer();
            }
            toast(data.message);
            return data.wishlisted;
        } catch (err) {
            toast(err.message);
            return false;
        }
    }

    /* ==================== EVENT BINDINGS ==================== */
    function bindEvents() {
        document.addEventListener('click', (e) => {
            const navTarget = e.target.closest('[data-view]');
            if (navTarget) {
                e.preventDefault();
                if (navTarget.dataset.closeDrawer) closeAllOverlays();
                const cat = navTarget.dataset.category !== undefined ? navTarget.dataset.category : null;
                switchView(navTarget.dataset.view, cat);
                return;
            }

            const jumpLook = e.target.closest('[data-jump-look]');
            if (jumpLook) {
                switchView('runway');
                setActiveLook(Number(jumpLook.dataset.jumpLook));
                return;
            }

            const shopLookBtn = e.target.closest('[data-shop-look-idx]');
            if (shopLookBtn) {
                setActiveLook(Number(shopLookBtn.dataset.shopLookIdx));
                openLookDrawer();
                return;
            }

            if (e.target.closest('[data-close]')) {
                closeAllOverlays();
                return;
            }

            if (e.target.closest('[data-close-and-shop]')) {
                closeAllOverlays();
                switchView('shop', '');
                return;
            }

            const actionEl = e.target.closest('[data-action]');
            if (actionEl && !actionEl.disabled) {
                const { action, id } = actionEl.dataset;
                if (action === 'add') addToCart(id);
                if (action === 'add-sized') {
                    const sel = $(`.look-size-select[data-product-id="${id}"]`);
                    addToCart(id, sel ? sel.value : '');
                }
                if (action === 'wish') toggleWishlist(id);
                if (action === 'view') openProductModal(id);
                return;
            }

            const qtyBtn = e.target.closest('[data-cart-qty]');
            if (qtyBtn && !qtyBtn.disabled) {
                const itemId = qtyBtn.dataset.cartQty;
                const qty = Number(qtyBtn.dataset.qty);
                api(`/cart/${itemId}`, { method: 'PATCH', body: JSON.stringify({ quantity: qty }) })
                    .then((data) => {
                        state.cart = data;
                        syncBadges();
                        renderCartDrawer();
                        if (data.message) toast(data.message);
                    })
                    .catch((err) => toast(err.message));
                return;
            }

            const rmBtn = e.target.closest('[data-cart-remove]');
            if (rmBtn) {
                api(`/cart/${rmBtn.dataset.cartRemove}`, { method: 'DELETE' })
                    .then((data) => { state.cart = data; syncBadges(); renderCartDrawer(); toast('REMOVED FROM BAG'); })
                    .catch((err) => toast(err.message));
                return;
            }

            if (e.target.id === 'proceedCheckoutBtn') {
                state.checkoutMode = true;
                renderCartDrawer();
                return;
            }

            if (e.target.id === 'backToBagBtn') {
                state.checkoutMode = false;
                renderCartDrawer();
                return;
            }

            if (e.target.id === 'submitOrderBtn') {
                const form = $('#checkoutForm');
                if (!form || !form.reportValidity()) return;
                const payload = Object.fromEntries(new FormData(form).entries());
                e.target.disabled = true;
                e.target.textContent = 'PLACING ORDER...';
                api('/orders', { method: 'POST', body: JSON.stringify(payload) })
                    .then(async (res) => {
                        state.cart = {
                            currency_symbol: state.cart.currency_symbol || '$',
                            count: 0,
                            items: [],
                            subtotal_cents: 0,
                            subtotal_formatted: '$0',
                            total_formatted: '$0',
                            shipping_formatted: 'COMPLIMENTARY',
                            free_shipping_threshold_cents: state.cart.free_shipping_threshold_cents || 50000,
                        };
                        state.checkoutMode = false;
                        syncBadges();
                        await refreshRunwayState();
                        $('#cartDrawerBody').innerHTML = `
                            <div class="empty-state">
                                <span class="eyebrow">ORDER CONFIRMED</span>
                                <h3 style="font-family:var(--font-display);font-size:16px;margin:10px 0;">${esc(res.order.order_number)}</h3>
                                <p>Thank you, ${esc(res.order.customer_name)}. Our Addis Ababa atelier has received your order (${esc(res.order.total_formatted)}).</p>
                                <p style="font-size:11px;">Save your order number to track status anytime under Login &rarr; Track.</p>
                                <button class="btn-outline-dark" data-close="cartDrawer">CONTINUE BROWSING</button>
                            </div>
                        `;
                        $('#cartDrawerFooter').innerHTML = '';
                        toast('ORDER CONFIRMED');
                    })
                    .catch((err) => {
                        toast(err.message);
                        e.target.disabled = false;
                        e.target.textContent = 'PLACE ORDER';
                    });
                return;
            }

            if (e.target.id === 'lookDrawerBackdrop' || e.target.classList.contains('modal')) {
                closeAllOverlays();
            }
        });

        // Header & Footer triggers
        $('#mobileMenuTrigger')?.addEventListener('click', () => openDrawer('mobileNavDrawer'));
        $('#mobileTrackOrderBtn')?.addEventListener('click', () => openAuthModal('track'));
        $('#footerTrackBtn')?.addEventListener('click', () => openAuthModal('track'));
        $('#openTrackFromMaison')?.addEventListener('click', () => openAuthModal('track'));
        $('#footerSizeGuideBtn')?.addEventListener('click', () => openModal('sizeGuideModal'));
        $('#openSizeGuideFromMaison')?.addEventListener('click', () => openModal('sizeGuideModal'));
        $('#footerWishlistBtn')?.addEventListener('click', openWishlistDrawer);
        $('#prevLookBtn')?.addEventListener('click', () => setActiveLook(state.activeIndex - 1));
        $('#nextLookBtn')?.addEventListener('click', () => setActiveLook(state.activeIndex + 1));
        $('#shopTheLookBtn')?.addEventListener('click', openLookDrawer);
        $('#cartTrigger')?.addEventListener('click', () => openCartDrawer(false));
        $('#wishlistTrigger')?.addEventListener('click', openWishlistDrawer);
        $('#authTrigger')?.addEventListener('click', () => openAuthModal('login'));

        // Carousel click (bound once, guards against post-drag accidental clicks!)
        $('#carouselTrack')?.addEventListener('click', (e) => {
            if (state.didDrag) {
                state.didDrag = false;
                return;
            }
            const item = e.target.closest('.runway-look-item');
            if (!item) return;
            const idx = Number(item.dataset.index);
            if (idx === state.activeIndex) {
                openLookDrawer();
            } else {
                setActiveLook(idx);
            }
        });

        $('#lookDots')?.addEventListener('click', (e) => {
            const dot = e.target.closest('.look-dot');
            if (dot) setActiveLook(Number(dot.dataset.index));
        });

        // Add complete look to bag (skips sold-out items cleanly + single toast)
        $('#addAllLookBtn')?.addEventListener('click', async () => {
            const look = state.looks[state.activeIndex];
            const btn = $('#addAllLookBtn');
            if (!look || !btn) return;
            btn.disabled = true;
            btn.textContent = 'ADDING PIECES...';
            let added = 0;
            for (const p of (look.products || [])) {
                if (Number(p.stock_qty) <= 0) continue;
                const sel = $(`.look-size-select[data-product-id="${p.id}"]`);
                const ok = await addToCart(p.id, sel ? sel.value : '', 1, true);
                if (ok) added += 1;
            }
            btn.disabled = false;
            btn.textContent = 'ADD COMPLETE LOOK TO BAG';
            if (added > 0) {
                toast(`ADDED ${added} PIECE(S) FROM LOOK ${look.look_number}`);
                openCartDrawer(false);
            } else {
                toast('NO AVAILABLE PIECES IN THIS LOOK');
            }
        });

        // Shop filter tabs, inline search & sort
        $('#shopCategoryTabs')?.addEventListener('click', (e) => {
            const pill = e.target.closest('.filter-pill');
            if (!pill) return;
            state.shopCategory = pill.dataset.cat;
            updateUrlHash();
            renderShop();
        });
        $('#shopSortSelect')?.addEventListener('change', (e) => {
            state.shopSort = e.target.value;
            renderShop();
        });
        let inlineSearchTimer;
        $('#shopInlineSearch')?.addEventListener('input', () => {
            clearTimeout(inlineSearchTimer);
            inlineSearchTimer = setTimeout(renderShop, 200);
        });

        // Search overlay
        const searchOverlay = $('#searchOverlay');
        const searchInput = $('#searchInput');
        const searchResults = $('#searchResults');
        let searchTimer;

        const runSearch = async () => {
            const q = searchInput.value.trim();
            if (!q) {
                searchResults.innerHTML = '';
                return;
            }
            try {
                const data = await api(`/products?search=${encodeURIComponent(q)}`);
                searchResults.innerHTML = data.products.length
                    ? data.products.map((p) => renderGridCard(p)).join('')
                    : `<div class="empty-state" style="grid-column:1/-1;"><p>No results for "${esc(q)}".</p></div>`;
            } catch (err) {
                searchResults.innerHTML = `<div class="empty-state" style="grid-column:1/-1;"><p>${esc(err.message)}</p></div>`;
            }
        };

        $('#searchTrigger')?.addEventListener('click', () => {
            closeAllOverlays();
            searchOverlay.classList.add('is-open');
            setTimeout(() => searchInput.focus(), 60);
        });
        $('#closeSearchBtn')?.addEventListener('click', () => searchOverlay.classList.remove('is-open'));
        searchInput?.addEventListener('input', () => {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(runSearch, 200);
        });
        searchInput?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                clearTimeout(searchTimer);
                runSearch();
            }
        });

        // Newsletter
        $('#newsletterForm')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const email = $('#newsletterEmail').value.trim();
            const btn = e.target.querySelector('button[type="submit"]');
            if (btn) btn.disabled = true;
            try {
                const res = await api('/newsletter', { method: 'POST', body: JSON.stringify({ email }) });
                toast(res.message);
                e.target.reset();
            } catch (err) {
                toast(err.message);
            } finally {
                if (btn) btn.disabled = false;
            }
        });

        // Runway pointer/touch swipe, wheel navigation & floating circular reticle cursor
        const arena = $('#carouselArena');
        const cursor = $('#runwayCursor');
        if (arena) {
            arena.addEventListener('pointerdown', (e) => {
                state.dragStartX = e.clientX;
                state.didDrag = false;
            });
            arena.addEventListener('pointermove', (e) => {
                if (state.dragStartX !== null && Math.abs(e.clientX - state.dragStartX) > 12) {
                    state.didDrag = true;
                }
                if (cursor && window.innerWidth > 820 && e.pointerType === 'mouse') {
                    cursor.style.left = `${e.clientX}px`;
                    cursor.style.top = `${e.clientY}px`;
                    cursor.classList.add('is-visible');
                    const hoverItem = e.target.closest('.runway-look-item');
                    const isHero = hoverItem && Number(hoverItem.dataset.index) === state.activeIndex;
                    cursor.classList.toggle('is-shop', Boolean(isHero));
                    if (isHero) {
                        cursor.textContent = 'SHOP';
                    } else if (hoverItem) {
                        cursor.textContent = 'VIEW';
                    } else {
                        cursor.textContent = '';
                    }
                }
            });
            arena.addEventListener('pointerup', (e) => {
                if (state.dragStartX === null) return;
                const dx = e.clientX - state.dragStartX;
                state.dragStartX = null;
                if (Math.abs(dx) > 45) {
                    state.didDrag = true;
                    setActiveLook(dx < 0 ? state.activeIndex + 1 : state.activeIndex - 1);
                } else {
                    state.didDrag = false;
                }
            });
            arena.addEventListener('pointercancel', () => {
                state.dragStartX = null;
                cursor?.classList.remove('is-visible');
            });
            arena.addEventListener('pointerleave', () => {
                state.dragStartX = null;
                cursor?.classList.remove('is-visible');
            });
            arena.addEventListener('wheel', (e) => {
                const delta = Math.abs(e.deltaX) > Math.abs(e.deltaY) ? e.deltaX : e.deltaY;
                if (Math.abs(delta) < 18 || state.wheelLocked) return;
                e.preventDefault();
                state.wheelLocked = true;
                setActiveLook(delta > 0 ? state.activeIndex + 1 : state.activeIndex - 1);
                setTimeout(() => { state.wheelLocked = false; }, 480);
            }, { passive: false });
        }

        // Keyboard shortcuts
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeAllOverlays();
            if (state.currentView === 'runway' && !e.target.matches('input,textarea,select')) {
                if (e.key === 'ArrowRight') setActiveLook(state.activeIndex + 1);
                if (e.key === 'ArrowLeft') setActiveLook(state.activeIndex - 1);
            }
        });

        window.addEventListener('resize', positionRunwayItems);
        window.addEventListener('hashchange', restoreFromHash);
    }

    // Boot
    const initFooter = $('#siteFooter');
    if (initFooter) initFooter.hidden = true;
    syncBadges();
    buildRunway();
    bindEvents();
    restoreFromHash();
})();
