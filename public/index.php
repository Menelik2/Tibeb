<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Bootstrap.php';

use Tebeb\Config\Database;
use Tebeb\Controllers\CartController;
use Tebeb\Middleware\Auth;
use Tebeb\Middleware\Response;

$pdo = Database::connection();
$user = Auth::currentUser();
$sessionToken = Auth::sessionToken();
$csrfToken = Auth::csrfToken();

// Server-side initial hydration so page renders immediately with zero flicker
$collection = $pdo->query('SELECT * FROM collections WHERE is_featured = 1 ORDER BY sort_order ASC LIMIT 1')->fetch() ?: [
    'title' => 'THE TIBEB COLLECTION',
    'season' => 'SS26',
    'description' => 'A study in heritage and grace. The new season collection from Tebeb Design honors handwoven cotton and vivid tibeb borders, crafted for a proud tomorrow.',
];

$wishStmt = $pdo->prepare('SELECT product_id FROM wishlists WHERE session_token = ?');
$wishStmt->execute([$sessionToken]);
$wishIds = array_map('intval', $wishStmt->fetchAll(\PDO::FETCH_COLUMN));

$lookStmt = $pdo->prepare('SELECT * FROM looks WHERE collection_id = ? AND is_published = 1 ORDER BY sort_order ASC, look_number ASC');
$lookStmt->execute([$collection['id'] ?? 1]);
$looks = $lookStmt->fetchAll();

$lpStmt = $pdo->prepare(
    'SELECT p.*, lp.sort_order AS look_sort
     FROM look_products lp
     JOIN products p ON p.id = lp.product_id
     WHERE lp.look_id = ? AND p.is_active = 1
     ORDER BY lp.sort_order ASC, p.id ASC'
);

foreach ($looks as &$look) {
    $lpStmt->execute([$look['id']]);
    $products = $lpStmt->fetchAll();
    foreach ($products as &$p) {
        $p['id'] = (int) $p['id'];
        $p['price_cents'] = (int) $p['price_cents'];
        $p['price_formatted'] = Response::formatPrice($p['price_cents']);
        $p['stock_qty'] = (int) $p['stock_qty'];
        $p['sizes'] = json_decode((string) $p['sizes_json'], true) ?: ['S', 'M', 'L'];
        $p['is_wishlisted'] = in_array($p['id'], $wishIds, true);
        unset($p['sizes_json']);
    }
    $look['id'] = (int) $look['id'];
    $look['look_number'] = (int) $look['look_number'];
    $look['products'] = $products;
}
unset($look, $p);

$initialCart = CartController::buildCartPayload($pdo, $sessionToken);
$bootstrapData = [
    'csrfToken' => $csrfToken,
    'user' => $user,
    'collection' => $collection,
    'looks' => $looks,
    'cart' => $initialCart,
    'wishlistIds' => $wishIds,
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#f8f9fc">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="Tebeb Design">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <title>Tebeb Design — <?= htmlspecialchars($collection['title'], ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' fill='%23111113'/%3E%3Ctext x='16' y='22' text-anchor='middle' font-family='Arial' font-size='16' fill='%23ffffff'%3ET%3C/text%3E%3C/svg%3E">
    <meta name="description" content="<?= htmlspecialchars($collection['description'], ENT_QUOTES, 'UTF-8') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600&family=Syncopate:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/style.css?v=5">
</head>
<body>
    <!-- Fixed Luxury Header -->
    <header class="site-header" id="siteHeader">
        <div class="header-top">
            <div class="header-left-group">
                <button class="icon-btn mobile-menu-btn" id="mobileMenuTrigger" aria-label="Open menu">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
                </button>
                <a href="#runway" class="brand-logo" data-view="runway">TEBEB DESIGN</a>
            </div>

            <nav class="primary-nav" aria-label="Primary Navigation">
                <button class="nav-link is-active" data-view="runway">RUNWAY</button>
                <button class="nav-link nav-outline" data-view="maison">THE MAISON</button>
                <button class="nav-link nav-outline" data-view="lookbook">LOOKBOOK</button>
                <button class="nav-link nav-outline" data-view="shop">SHOP</button>
            </nav>

            <div class="header-utilities">
                <a href="/admin.php" class="util-btn admin-pill" id="adminPillLink" <?= ($user && ($user['role'] ?? '') === 'admin') ? '' : 'hidden' ?>>ADMIN</a>
                <button class="util-btn util-auth" id="authTrigger" aria-label="Account">
                    <?= $user ? htmlspecialchars(strtoupper(explode(' ', $user['name'])[0]), ENT_QUOTES, 'UTF-8') : 'LOGIN' ?>
                </button>
                <button class="icon-btn" id="searchTrigger" aria-label="Search">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                </button>
                <button class="icon-btn" id="wishlistTrigger" aria-label="Wishlist">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 20.5s-7.5-4.6-9.5-9.1C1.1 8.1 3.1 4.5 6.8 4.5c2.1 0 3.7 1.1 5.2 2.9 1.5-1.8 3.1-2.9 5.2-2.9 3.7 0 5.7 3.6 4.3 6.9-2 4.5-9.5 9.1-9.5 9.1z"/></svg>
                    <span class="util-dot" id="wishlistDot" <?= empty($wishIds) ? 'hidden' : '' ?>><?= count($wishIds) ?></span>
                </button>
                <button class="util-btn cart-trigger" id="cartTrigger" aria-label="Shopping Bag">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M6 7h12l1 13H5L6 7z"/><path d="M9 7V5a3 3 0 0 1 6 0v2"/></svg>
                    <span class="cart-label">CART (<span id="cartCount"><?= (int) $initialCart['count'] ?></span>)</span>
                    <span class="util-dot mobile-cart-badge" id="mobileCartDot" <?= empty($initialCart['count']) ? 'hidden' : '' ?>><?= (int) $initialCart['count'] ?></span>
                </button>
            </div>
        </div>

        <div class="header-sub">
            <button class="sub-link" data-view="runway">COLLECTIONS</button>
            <button class="sub-link" data-view="shop" data-category="clothing">CLOTHING</button>
            <button class="sub-link" data-view="lookbook">LOOKBOOK</button>
            <button class="sub-link" data-view="shop" data-category="beauty">BEAUTY</button>
            <button class="sub-link" data-view="shop" data-category="accessories">ACCESSORIES</button>
            <button class="sub-link" data-view="maison">OUR WORLD</button>
        </div>
    </header>

    <!-- Main App Container -->
    <main id="appMain">
        <!-- 1. RUNWAY VIEW (Default Hero matching screenshots exactly) -->
        <section class="view view-runway is-active" id="view-runway" aria-label="The Tibeb Collection Runway">
            <div class="runway-layout">
                <!-- Left / Center Stage -->
                <div class="runway-stage" id="runwayStage">
                    <div class="stage-intro">
                        <h1 class="collection-title"><?= htmlspecialchars($collection['title'], ENT_QUOTES, 'UTF-8') ?></h1>
                        <p class="collection-desc"><?= htmlspecialchars($collection['description'], ENT_QUOTES, 'UTF-8') ?></p>
                    </div>

                    <!-- Interactive 3D Depth Queue -->
                    <div class="carousel-arena" id="carouselArena" tabindex="0" aria-label="Runway look carousel">
                        <div class="carousel-track" id="carouselTrack"></div>
                        <div class="runway-cursor" id="runwayCursor" aria-hidden="true"></div>
                    </div>

                    <!-- Stage bottom controls -->
                    <div class="stage-controls">
                        <div class="look-indicator">
                            <div class="look-meta-row">
                                <div class="look-number" id="lookNumberLabel">LOOK 1</div>
                                <span class="look-title-tag" id="lookTitleTag"></span>
                            </div>
                            <button class="shop-look-link" id="shopTheLookBtn">SHOP THE LOOK</button>
                        </div>

                        <div class="carousel-nav-group">
                            <button class="round-arrow" id="prevLookBtn" aria-label="Previous look">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M15 18l-6-6 6-6"/></svg>
                            </button>
                            <div class="look-dots" id="lookDots"></div>
                            <button class="round-arrow" id="nextLookBtn" aria-label="Next look">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M9 18l6-6-6-6"/></svg>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Right Sidebar: Dynamic Pieces for Active Look -->
                <aside class="look-sidebar" id="lookSidebar" aria-label="Shop pieces from this look">
                    <div class="sidebar-top-bar" id="sidebarTopBar">
                        <span id="sidebarLookIndex">LOOK 01 / <?= str_pad((string) count($looks), 2, '0', STR_PAD_LEFT) ?></span>
                        <span id="sidebarPieceCount"><?= count($looks[0]['products'] ?? []) ?> PIECES</span>
                    </div>
                    <div class="sidebar-products" id="sidebarProducts"></div>
                </aside>
            </div>
        </section>

        <!-- 2. SHOP / CATALOG VIEW -->
        <section class="view view-shop" id="view-shop" aria-label="Shop Catalog">
            <div class="page-shell">
                <div class="section-header-bar">
                    <div>
                        <span class="eyebrow">TEBEB DESIGN / <?= htmlspecialchars($collection['season'], ENT_QUOTES, 'UTF-8') ?> &bull; <span id="shopResultCount">ALL PIECES</span></span>
                        <h2 class="section-title" id="shopHeading">SHOP ALL</h2>
                    </div>
                    <div class="shop-controls">
                        <div class="filter-pills" id="shopCategoryTabs">
                            <button class="filter-pill is-active" data-cat="">ALL</button>
                            <button class="filter-pill" data-cat="clothing">CLOTHING</button>
                            <button class="filter-pill" data-cat="accessories">ACCESSORIES</button>
                            <button class="filter-pill" data-cat="beauty">BEAUTY</button>
                        </div>
                        <input type="search" id="shopInlineSearch" class="minimal-input" placeholder="FILTER BY NAME..." aria-label="Filter catalog">
                        <select id="shopSortSelect" class="minimal-select" aria-label="Sort products">
                            <option value="featured">SORT: FEATURED</option>
                            <option value="price_asc">PRICE: LOW TO HIGH</option>
                            <option value="price_desc">PRICE: HIGH TO LOW</option>
                            <option value="newest">NEW ARRIVALS</option>
                            <option value="name">NAME: A–Z</option>
                        </select>
                    </div>
                </div>
                <div class="product-grid" id="shopProductGrid"></div>
            </div>
        </section>

        <!-- 3. LOOKBOOK VIEW -->
        <section class="view view-lookbook" id="view-lookbook" aria-label="Lookbook Archive">
            <div class="page-shell">
                <div class="section-header-bar">
                    <div>
                        <span class="eyebrow">EDITORIAL ARCHIVE / <?= htmlspecialchars($collection['season'], ENT_QUOTES, 'UTF-8') ?></span>
                        <h2 class="section-title">LOOKBOOK</h2>
                    </div>
                    <button class="btn-outline-dark" data-view="runway">RETURN TO RUNWAY</button>
                </div>
                <div class="lookbook-grid" id="lookbookGrid"></div>
            </div>
        </section>

        <!-- 4. THE MAISON / OUR WORLD VIEW -->
        <section class="view view-maison" id="view-maison" aria-label="The Maison">
            <div class="page-shell maison-shell">
                <div class="maison-hero">
                    <div class="maison-copy">
                        <span class="eyebrow">ADDIS ABABA &bull; EST. 2018</span>
                        <h2 class="section-title">THE MAISON</h2>
                        <p class="maison-lead">
                            Tebeb Design honors the unbroken lineage of Ethiopian handloom artistry—translating centuries-old
                            <em>shemma</em> cotton weaving and luminous geometric <em>tibeb</em> borders into architectural silhouettes
                            crafted for a global, modern wardrobe.
                        </p>
                        <p class="maison-body">
                            Every kemis, shawl, and tailored ensemble is woven by master artisans across Shiro Meda, Dorze,
                            Bahir Dar, Gondar, and Harar. Single garments require between twelve and twenty-four days on
                            traditional wooden pit looms before arriving at our Bole atelier for couture finishing.
                        </p>
                        <div class="maison-stats">
                            <div><strong>42+</strong><span>Master Weavers</span></div>
                            <div><strong>5</strong><span>Heritage Regions</span></div>
                            <div><strong>18 Days</strong><span>Avg. Loom Time</span></div>
                        </div>
                    </div>
                    <div class="maison-visual">
                        <img src="/assets/images/looks/look-1.png" alt="Tebeb Design Atelier Craftsmanship">
                    </div>
                </div>

                <div class="maison-pillars">
                    <article class="pillar">
                        <span class="pillar-num">01</span>
                        <h3>SHIRO MEDA</h3>
                        <p>Fine double-gauze cotton <em>netela</em> shawls and ceremonial <em>habesha kemis</em> borders finished with hand-twisted tassels.</p>
                    </article>
                    <article class="pillar">
                        <span class="pillar-num">02</span>
                        <h3>HARAR &amp; GONDAR</h3>
                        <p>Terracotta fringed basketry inlaid with cowrie beadwork alongside sterling filigree belts forged by third-generation silversmiths.</p>
                    </article>
                    <article class="pillar">
                        <span class="pillar-num">03</span>
                        <h3>BOLE ATELIER</h3>
                        <p>Contemporary tailoring, made-to-measure consultations, and worldwide express dispatch from the heart of Addis Ababa.</p>
                    </article>
                </div>

                <div class="maison-craft-strip">
                    <div class="craft-card">
                        <img src="/assets/images/looks/look-5.png" alt="Harari Ceremonial Look">
                        <div class="craft-overlay">
                            <span class="eyebrow">BESPOKE &amp; BRIDAL</span>
                            <h3>PRIVATE ATELIER FITTINGS</h3>
                            <p>Custom measurements, heirloom border palettes, and ceremonial ensembles crafted to order in Addis Ababa.</p>
                            <button class="shop-look-link" id="openSizeGuideFromMaison">VIEW SIZE GUIDE</button>
                        </div>
                    </div>
                    <div class="craft-card">
                        <img src="/assets/images/looks/look-7.png" alt="Midnight Evening Gown">
                        <div class="craft-overlay">
                            <span class="eyebrow">GLOBAL DISPATCH</span>
                            <h3>COMPLIMENTARY SHIPPING $500+</h3>
                            <p>DHL Express worldwide shipping and same-day white-glove courier delivery across Addis Ababa.</p>
                            <button class="shop-look-link" id="openTrackFromMaison">TRACK AN ORDER</button>
                        </div>
                    </div>
                </div>

                <div class="newsletter-band">
                    <div>
                        <span class="eyebrow">PRIVATE DISPATCH</span>
                        <h3>JOIN THE MAISON JOURNAL</h3>
                        <p>Receive private invitations to runway presentations, trunk shows, and limited loom releases.</p>
                    </div>
                    <form id="newsletterForm" class="newsletter-form">
                        <input type="email" id="newsletterEmail" placeholder="EMAIL ADDRESS" required>
                        <button type="submit" class="btn-solid-dark">SUBSCRIBE</button>
                    </form>
                </div>
            </div>
        </section>

        <!-- Minimal Editorial Footer (shown on scrollable pages) -->
        <footer class="site-footer" id="siteFooter">
            <div class="footer-grid">
                <div>
                    <div class="brand-logo" style="margin-bottom:12px;">TEBEB DESIGN</div>
                    <p class="footer-note">Contemporary Ethiopian heritage couture, handwoven on pit looms in Addis Ababa, Dorze, Gondar, and Harar.</p>
                </div>
                <div>
                    <span class="eyebrow">EXPLORE</span>
                    <button class="footer-link" data-view="runway">Runway</button>
                    <button class="footer-link" data-view="lookbook">Lookbook</button>
                    <button class="footer-link" data-view="shop" data-category="">Shop All</button>
                    <button class="footer-link" data-view="maison">The Maison</button>
                </div>
                <div>
                    <span class="eyebrow">CLIENT CARE</span>
                    <button class="footer-link" id="footerTrackBtn">Track Order</button>
                    <button class="footer-link" id="footerSizeGuideBtn">Size Guide</button>
                    <button class="footer-link" id="footerWishlistBtn">Saved Wishlist</button>
                    <a class="footer-link" href="/admin.php">Atelier Admin</a>
                </div>
                <div>
                    <span class="eyebrow">BOLE ATELIER</span>
                    <p class="footer-note">Cameroon Street, Bole Sub-City<br>Addis Ababa, Ethiopia<br>Mon–Sat &bull; 10:00 – 19:00 EAT</p>
                </div>
            </div>
            <div class="footer-bottom">
                <span>&copy; <?= date('Y') ?> TEBEB DESIGN. ALL RIGHTS RESERVED.</span>
                <span>HANDWOVEN IN ETHIOPIA</span>
            </div>
        </footer>
    </main>

    <!-- Slide-over: Mobile Navigation Drawer -->
    <aside class="drawer drawer-left" id="mobileNavDrawer" aria-label="Mobile Navigation">
        <div class="drawer-header">
            <span class="brand-logo">TEBEB DESIGN</span>
            <button class="drawer-close" data-close="mobileNavDrawer" aria-label="Close">&times;</button>
        </div>
        <div class="drawer-body mobile-nav-body">
            <button class="mobile-nav-link" data-view="runway" data-close-drawer="1">RUNWAY</button>
            <button class="mobile-nav-link" data-view="lookbook" data-close-drawer="1">LOOKBOOK</button>
            <button class="mobile-nav-link" data-view="shop" data-category="" data-close-drawer="1">SHOP ALL</button>
            <button class="mobile-nav-sub" data-view="shop" data-category="clothing" data-close-drawer="1">CLOTHING</button>
            <button class="mobile-nav-sub" data-view="shop" data-category="accessories" data-close-drawer="1">ACCESSORIES</button>
            <button class="mobile-nav-sub" data-view="shop" data-category="beauty" data-close-drawer="1">BEAUTY</button>
            <button class="mobile-nav-link" data-view="maison" data-close-drawer="1">THE MAISON</button>
            <button class="mobile-nav-sub" id="mobileTrackOrderBtn">TRACK ORDER</button>
        </div>
    </aside>

    <!-- Slide-over: Shop the Look Drawer -->
    <div class="drawer-backdrop" id="lookDrawerBackdrop"></div>
    <aside class="drawer drawer-right" id="lookDrawer" aria-label="Shop the Look">
        <div class="drawer-header">
            <div>
                <span class="eyebrow" id="lookDrawerEyebrow">THE TIBEB COLLECTION</span>
                <h3 id="lookDrawerTitle">LOOK 1</h3>
            </div>
            <button class="drawer-close" data-close="lookDrawer" aria-label="Close">&times;</button>
        </div>
        <div class="drawer-body" id="lookDrawerBody"></div>
        <div class="drawer-footer">
            <button class="btn-solid-dark btn-full" id="addAllLookBtn">ADD COMPLETE LOOK TO BAG</button>
        </div>
    </aside>

    <!-- Slide-over: Cart & Checkout Drawer -->
    <aside class="drawer drawer-right" id="cartDrawer" aria-label="Shopping Bag">
        <div class="drawer-header">
            <div>
                <span class="eyebrow">TEBEB ATELIER</span>
                <h3>SHOPPING BAG (<span id="drawerCartCount">0</span>)</h3>
            </div>
            <button class="drawer-close" data-close="cartDrawer" aria-label="Close">&times;</button>
        </div>
        <div class="shipping-meter" id="shippingMeter"></div>
        <div class="drawer-body" id="cartDrawerBody"></div>
        <div class="drawer-footer" id="cartDrawerFooter"></div>
    </aside>

    <!-- Slide-over: Wishlist Drawer -->
    <aside class="drawer drawer-right" id="wishlistDrawer" aria-label="Wishlist">
        <div class="drawer-header">
            <div>
                <span class="eyebrow">SAVED PIECES</span>
                <h3>WISHLIST</h3>
            </div>
            <button class="drawer-close" data-close="wishlistDrawer" aria-label="Close">&times;</button>
        </div>
        <div class="drawer-body" id="wishlistDrawerBody"></div>
    </aside>

    <!-- Overlay: Search -->
    <div class="search-overlay" id="searchOverlay" aria-label="Search catalog">
        <div class="search-inner">
            <div class="search-bar-row">
                <input type="search" id="searchInput" placeholder="SEARCH KEMIS, SHAWL, TILET, BASKET..." autocomplete="off">
                <button class="drawer-close" id="closeSearchBtn" aria-label="Close search">&times;</button>
            </div>
            <div class="search-results" id="searchResults"></div>
        </div>
    </div>

    <!-- Modal: Product Quick View -->
    <div class="modal" id="productModal" aria-label="Product details">
        <div class="modal-card product-modal-card">
            <button class="drawer-close modal-close-abs" data-close="productModal" aria-label="Close">&times;</button>
            <div id="productModalContent"></div>
        </div>
    </div>

    <!-- Modal: Login / Register / Account Orders -->
    <div class="modal" id="authModal" aria-label="Account">
        <div class="modal-card auth-modal-card">
            <button class="drawer-close modal-close-abs" data-close="authModal" aria-label="Close">&times;</button>
            <div id="authModalContent"></div>
        </div>
    </div>

    <!-- Modal: Size Guide -->
    <div class="modal" id="sizeGuideModal" aria-label="Size Guide">
        <div class="modal-card auth-modal-card" style="max-width:560px;">
            <button class="drawer-close modal-close-abs" data-close="sizeGuideModal" aria-label="Close">&times;</button>
            <span class="eyebrow">TEBEB ATELIER MEASUREMENTS</span>
            <h2 class="section-title" style="font-size:16px;margin-bottom:16px;">SIZE GUIDE</h2>
            <p style="font-size:12px;color:var(--ink-soft);line-height:1.6;margin-bottom:18px;">
                Handwoven cotton garments carry a graceful drape. Measurements are listed in centimeters (cm). Select <strong>Custom</strong> on eligible kemis pieces for made-to-measure tailoring.
            </p>
            <table class="size-table">
                <thead>
                    <tr><th>SIZE</th><th>BUST</th><th>WAIST</th><th>HIP</th><th>LENGTH</th></tr>
                </thead>
                <tbody>
                    <tr><td>XS</td><td>81–84</td><td>63–66</td><td>89–92</td><td>142</td></tr>
                    <tr><td>S</td><td>85–89</td><td>67–71</td><td>93–97</td><td>144</td></tr>
                    <tr><td>M</td><td>90–95</td><td>72–77</td><td>98–103</td><td>146</td></tr>
                    <tr><td>L</td><td>96–102</td><td>78–84</td><td>104–110</td><td>148</td></tr>
                    <tr><td>XL</td><td>103–110</td><td>85–92</td><td>111–118</td><td>150</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Toast Notification -->
    <div class="toast-stack" id="toastStack" aria-live="polite"></div>

    <script>
        window.__TEBEB_BOOTSTRAP__ = <?= json_encode($bootstrapData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
    </script>
    <script src="/assets/js/app.js?v=5"></script>
</body>
</html>
