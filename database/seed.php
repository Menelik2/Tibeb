<?php
declare(strict_types=1);

function seedDatabase(PDO $pdo): void
{
    $existingCount = (int) $pdo->query('SELECT COUNT(*) FROM collections')->fetchColumn();
    if ($existingCount > 0) {
        return;
    }

    $pdo->beginTransaction();
    try {
        // Users (Admin + Demo Customer)
        $userStmt = $pdo->prepare(
            'INSERT INTO users (name, email, password_hash, phone, role) VALUES (?, ?, ?, ?, ?)'
        );
        $userStmt->execute([
            'Tebeb Atelier Admin',
            'admin@tebebdesign.com',
            password_hash('TebebAdmin2026!', PASSWORD_DEFAULT),
            '+251 911 000 100',
            'admin',
        ]);
        $userStmt->execute([
            'Selamawit Bekele',
            'selam@tebebdesign.com',
            password_hash('Selam2026!', PASSWORD_DEFAULT),
            '+251 911 234 567',
            'customer',
        ]);
        $demoUserId = (int) $pdo->lastInsertId();

        // Collection
        $colStmt = $pdo->prepare(
            'INSERT INTO collections (slug, title, season, subtitle, description, is_featured, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $colStmt->execute([
            'the-tibeb-collection',
            'THE TIBEB COLLECTION',
            'SS26',
            'A study in heritage and grace.',
            'A study in heritage and grace. The new season collection from Tebeb Design honors handwoven cotton and vivid tibeb borders, crafted for a proud tomorrow.',
            1,
            1,
        ]);
        $collectionId = (int) $pdo->lastInsertId();

        // 7 Studio Runway Looks
        $looksData = [
            [
                1, 'look-1-classic-shemma', 'Classic Shemma Kemis',
                'Draped ivory netela over heritage woven borders',
                'Woven on traditional pit looms in Shiro Meda, Look 1 pairs a luminous floor-length Habesha Kemis with an airy gauze netela draped across the left shoulder. Forest green, antique gold, and subtle crimson geometric tibeb anchor the cuffs and hem.',
                'Shiro Meda, Addis Ababa', 'Hand-spun Shemma Cotton & Silk Tibeb',
                '/assets/images/looks/look-1.png',
            ],
            [
                2, 'look-2-olive-heritage', 'Olive Heritage Gown',
                'High-collar embroidered placket and sweeping flared skirt',
                'A serene silhouette celebrating the discipline of Ethiopian botanical embroidery. Deep olive and brushed gold diamonds trace the collar, cinched belt, cuffs, and deep architectural skirt border.',
                'Gondar & Addis Ababa Atelier', 'Medium-weight Organic Cotton & Metallic Thread',
                '/assets/images/looks/look-2.png',
            ],
            [
                3, 'look-3-tailored-tilet', 'Tailored Tilet Suit',
                'Modern structured tailoring meets ceremonial chest bib',
                'Reimagining traditional menelik-era bib embroidery into a sharp contemporary pantsuit. Pleated ivory trousers elongate the frame beneath an intricately worked olive, charcoal, and gold bib blouse.',
                'Bole Atelier, Addis Ababa', 'Brushed Handloom Cotton Twill',
                '/assets/images/looks/look-3.png',
            ],
            [
                4, 'look-4-indigo-ensemble', 'Indigo Border Ensemble',
                'Architectural cropped jacket with navy geometric skirt',
                'Clean Parisian tailoring filtered through northern Ethiopian weaving geometry. A collarless cropped ivory jacket frames a crisp knee-length skirt bordered with midnight indigo and gold diamonds.',
                'Bahir Dar & Addis Ababa', 'Structured Double-Weave Cotton',
                '/assets/images/looks/look-4.png',
            ],
            [
                5, 'look-5-one-shoulder-ceremony', 'Ceremonial One-Shoulder Kemis',
                'Indigo border draping paired with Harari fringed basketry',
                'An asymmetric ode to festival dress. Handwoven ivory cotton sweeps from one shoulder with a vivid indigo-gold border, cinched with a tasseled charcoal sash and accented by terracotta Harari woven basketry.',
                'Harar & Dorze Weavers', 'Fine Shemma Cotton & Hand-Dyed Raffia',
                '/assets/images/looks/look-5.png',
            ],
            [
                6, 'look-6-royal-tilet-set', 'Royal Tilet Two-Piece',
                'Deep cobalt crop top and pleated geometric midi skirt',
                'Rich royal indigo handloom cotton illuminates this contemporary two-piece set. Dense antique-gold tibeb weaves cross the square-neck bodice and cascade along the wide pleated midi hem.',
                'Tigray & Addis Ababa', 'Indigo-Dyed Handwoven Cotton & Gold Lurex',
                '/assets/images/looks/look-6.png',
            ],
            [
                7, 'look-7-midnight-evening', 'Midnight Ceremonial Gown',
                'Off-shoulder obsidian silk-cotton with silver filigree belt',
                'After-dark elegance steeped in royal heritage. Tonal woven obsidian stripes and delicate gold shoulder embroidery frame a sculpted off-the-shoulder bodice anchored by an heirloom Ethiopian silver filigree belt.',
                'Addis Ababa Haute Atelier', 'Black Handloom Silk-Cotton & Sterling Filigree',
                '/assets/images/looks/look-7.png',
            ],
        ];

        $lookIds = [];
        $lookStmt = $pdo->prepare(
            'INSERT INTO looks (collection_id, look_number, slug, title, subtitle, description, weaver_origin, fabric, image_url, sort_order, is_published)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
        );
        foreach ($looksData as $i => $l) {
            $lookStmt->execute([$collectionId, $l[0], $l[1], $l[2], $l[3], $l[4], $l[5], $l[6], $l[7], $i + 1]);
            $lookIds[$l[0]] = (int) $pdo->lastInsertId();
        }

        // Products (22 curated pieces matching screenshots + full look pairings)
        $productsData = [
            // Look 1
            ['TBD-KM-001', 'habesha-kemis-dress', 'HABESHA KEMIS DRESS', 'clothing', 'Dresses', 185000, null, 8, '["XS","S","M","L","XL","Custom"]', 'Ivory / Forest Gold', 'Hand-spun Shemma Cotton', 'Shiro Meda, Addis Ababa', 'Floor-length handwoven kemis with forest green and gold tibeb.', 'Our signature Habesha Kemis is woven over 18 days on traditional wooden looms. Finished with a delicate hand-loomed forest green, crimson, and antique gold geometric tibeb border along the hem and sleeves.', '/assets/images/products/habesha-kemis-dress.jpg', '/assets/images/products/shemma-netela-detail.jpg', 1],
            ['TBD-SH-002', 'netela-shawl', 'NETELA SHAWL', 'accessories', 'Shawls', 38000, null, 15, '["One Size"]', 'Ivory / Bronze', 'Sheer Handwoven Cotton Gauze', 'Shiro Meda, Addis Ababa', 'Featherlight traditional draped netela with woven border.', 'Airy double-layered cotton netela crafted for effortless shoulder draping. Edges are finished with hand-twisted fringe and a subtle metallic bronze-and-forest tibeb stripe.', '/assets/images/products/netela-shawl.jpg', '/assets/images/products/shemma-netela-detail.jpg', 1],
            ['TBD-TP-003', 'handwoven-shemma-blouse', 'HANDWOVEN SHEMMA BLOUSE', 'clothing', 'Tops', 32000, null, 14, '["XS","S","M","L","XL"]', 'Cream / Olive Gold', 'Organic Shemma Cotton', 'Addis Ababa Atelier', 'Relaxed bishop-sleeve blouse with embroidered mandarin collar.', 'Tailored from soft breathable shemma cotton with a high mandarin neckline, embroidered keyhole chest placket, and wide woven cuffs featuring botanical gold and emerald motifs.', '/assets/images/products/shemma-blouse.jpg', '/assets/images/products/olive-tibeb-bodice.jpg', 1],

            // Look 2
            ['TBD-SK-004', 'embroidered-tie-waist-skirt', 'EMBROIDERED TIE-WAIST SKIRT', 'clothing', 'Skirts', 28000, null, 12, '["XS","S","M","L","XL"]', 'Cream / Olive', 'Handwoven Cotton', 'Gondar Atelier', 'Full pleated maxi skirt with wide olive-gold tibeb hem.', 'A fluid floor-grazing skirt gathered cleanly at the waist with a matching embroidered band and generous woven border that moves gracefully with every step.', '/assets/images/products/olive-tie-skirt.jpg', '/assets/images/products/olive-woven-belt.jpg', 0],
            ['TBD-SH-005', 'green-tibeb-shawl', 'HERITAGE TIBEB SHAWL', 'accessories', 'Shawls', 36000, null, 16, '["One Size"]', 'Ivory / Emerald Gold', 'Fine Cotton & Silk Border', 'Addis Ababa Atelier', 'Sculpted folded shawl trimmed in rich emerald tibeb.', 'Woven for cool Addis evenings, this generous shawl showcases ornate green and antique gold brocade edges along both ends.', '/assets/images/products/green-embroidered-shawl.jpg', '/assets/images/products/olive-tibeb-bodice.jpg', 0],

            // Look 3
            ['TBD-TR-006', 'tilets-trousers', 'TILETS TROUSERS', 'clothing', 'Trousers', 74000, null, 10, '["XS","S","M","L","XL"]', 'Warm Ivory', 'Handloom Cotton Twill', 'Bole Atelier, Addis Ababa', 'High-waisted pleated tailored trousers with woven belt loops.', 'Architectural tapered trousers crafted from heavyweight ivory handloom cotton twill, pressed with sharp front pleats and paired seamlessly with our embroidered bib blouses.', '/assets/images/products/tilets-trousers.jpg', '/assets/images/products/ivory-tilet-trousers.jpg', 1],
            ['TBD-SH-007', 'kuta-netela-shawl', 'KUTA NETELA SHAWL', 'accessories', 'Shawls', 42000, null, 11, '["One Size"]', 'Pure Ivory', 'Double-Weight Handspun Cotton', 'Dorze Highlands', 'Heirloom double-weight ivory kuta shawl with hand-knotted fringe.', 'Warm, luminous, and impossibly soft, our kuta shawl is woven exclusively by master Dorze artisans for year-round layering.', '/assets/images/products/kuta-netela-shawl.jpg', '/assets/images/products/shemma-netela-detail.jpg', 0],
            ['TBD-TP-008', 'embroidered-bib-top', 'EMBROIDERED BIB TOP', 'clothing', 'Tops', 56000, null, 9, '["XS","S","M","L","XL"]', 'Ivory / Antique Gold', 'Structured Cotton & Metallic Tibeb', 'Addis Ababa Atelier', 'Mandarin-collar cropped blouse with diamond bib weaving.', 'Precision-tailored stand-collar blouse centered around a hand-applied antique gold, olive, and charcoal diamond bib panel with matching cuffs.', '/assets/images/products/embroidered-bib-top.jpg', '/assets/images/products/gold-bib-blouse.jpg', 1],

            // Look 4
            ['TBD-JK-009', 'indigo-trimmed-jacket', 'INDIGO TRIMMED JACKET', 'clothing', 'Outerwear', 89000, null, 7, '["XS","S","M","L"]', 'Cream / Navy Gold', 'Double-Weave Handloom Cotton', 'Bahir Dar & Addis Ababa', 'Collarless cropped tailored jacket with indigo tibeb cuffs.', 'An elevated minimalist silhouette featuring concealed front closures and sharp navy-gold woven piping encircling the neckline and cuffs.', '/assets/images/products/indigo-trim-jacket.jpg', '/assets/images/products/indigo-trim-jacket.jpg', 0],
            ['TBD-SK-010', 'indigo-border-skirt', 'INDIGO BORDER SKIRT', 'clothing', 'Skirts', 54000, null, 10, '["XS","S","M","L","XL"]', 'Cream / Midnight Indigo', 'Double-Weave Handloom Cotton', 'Bahir Dar & Addis Ababa', 'Structured knee-length pencil skirt with geometric hem band.', 'Cleanly tailored darted waist falling right to the knee, grounded by a dense midnight indigo and antique gold diamond tibeb border.', '/assets/images/products/indigo-border-skirt.jpg', '/assets/images/products/indigo-border-skirt.jpg', 0],

            // Look 5
            ['TBD-KM-011', 'embroidered-one-shoulder-dress', 'EMBROIDERED ONE-SHOULDER DRESS', 'clothing', 'Dresses', 125000, null, 6, '["XS","S","M","L","XL","Custom"]', 'Ivory / Indigo Gold', 'Fine Handwoven Shemma Cotton', 'Addis Ababa Atelier', 'Asymmetric one-shoulder kemis with indigo geometric hem.', 'Sculpted asymmetric draping inspired by classic ceremonial robes. Handwoven ivory cotton falls fluidly beneath a deep indigo and gold neckline sash and wide matching hem.', '/assets/images/products/one-shoulder-dress.jpg', '/assets/images/products/one-shoulder-kemis-detail.jpg', 1],
            ['TBD-BG-012', 'fringe-accent-basket-set', 'FRINGE ACCENT BASKET SET', 'accessories', 'Bags', 59000, null, 9, '["One Size"]', 'Terracotta / Crimson', 'Hand-Dyed Grass & Cowrie Leather', 'Harar Artisans', 'Two-piece ceremonial fringed woven basket handbag set.', 'An artisanal statement rooted in Harari basketry. Hand-coiled woven grass embellished with cowrie beadwork, scarlet leather trim, and vibrant kinetic fringe.', '/assets/images/products/fringe-basket-set.jpg', '/assets/images/products/harari-basket-detail.jpg', 1],
            ['TBD-JW-013', 'amulet-beaded-necklace', 'AMULET BEADED NECKLACE', 'accessories', 'Jewelry', 28000, null, 18, '["One Size"]', 'Silver / Onyx', 'Sterling Silver & Glass Beads', 'Axum & Addis Ababa', 'Hand-strung beaded collar with traditional Ethiopian cross charms.', 'Delicate hand-strung obsidian glass beads alternate with intricately cast silver filigree cross amulets inspired by historic Axumite metalwork.', '/assets/images/products/amulet-necklace-side.jpg', '/assets/images/products/silver-cross-pendant.jpg', 1],
            ['TBD-JW-014', 'gold-ceremonial-headpiece', 'GOLD CEREMONIAL HEADPIECE', 'accessories', 'Jewelry', 46000, null, 7, '["One Size"]', 'Antique Gold', 'Gold-Plated Brass Filigree', 'Addis Ababa Atelier', 'Articulated forehead crown inspired by Gondar royal adornment.', 'Lightweight hand-linked medallions drape delicately along the hairline, fastening cleanly behind the crown with adjustable chain clasps.', '/assets/images/products/gold-crown-headpiece.jpg', '/assets/images/products/gold-crown-headpiece.jpg', 0],

            // Look 6
            ['TBD-TP-015', 'embroidered-tilet-crop-top', 'EMBROIDERED TILET CROP TOP', 'clothing', 'Tops', 68000, null, 10, '["XS","S","M","L"]', 'Royal Navy / Gold', 'Indigo Cotton & Gold Thread', 'Tigray & Addis Ababa', 'Structured square-neck crop top with full geometric embroidery.', 'Tailored sleeveless bodice rendered in saturated royal indigo cotton and richly inlaid with symmetrical gold diamond tilet motifs.', '/assets/images/products/tilet-crop-top.jpg', '/assets/images/products/royal-crop-top-detail.jpg', 1],
            ['TBD-SK-016', 'pleated-tilet-skirt', 'PLEATED TILET SKIRT', 'clothing', 'Skirts', 72000, null, 9, '["XS","S","M","L","XL"]', 'Royal Navy / Gold', 'Indigo Cotton & Gold Thread', 'Tigray & Addis Ababa', 'Voluminous pleated midi skirt with dual gold woven bands.', 'Deep knife pleats lend dramatic movement to royal navy cotton, anchored by matching antique gold woven waist and hem borders.', '/assets/images/products/pleated-tilet-skirt.jpg', '/assets/images/products/royal-pleated-skirt-detail.jpg', 1],
            ['TBD-JW-017', 'cross-amulet-pendant', 'CROSS AMULET NECKLACE', 'accessories', 'Jewelry', 21000, null, 20, '["One Size"]', 'Sterling Silver', '925 Silver & Obsidian Cord', 'Lalibela Artisans', 'Minimal beaded cord featuring a signature Lalibela filigree cross.', 'Everyday talisman handcrafted by third-generation silversmiths, suspended from a sleek dark beaded collar.', '/assets/images/products/cross-amulet-necklace.jpg', '/assets/images/products/silver-cross-pendant.jpg', 1],

            // Look 7
            ['TBD-KM-018', 'midnight-evening-kemis', 'MIDNIGHT EVENING GOWN', 'clothing', 'Dresses', 195000, null, 5, '["XS","S","M","L","XL","Custom"]', 'Obsidian / Gold', 'Black Handloom Silk-Cotton', 'Addis Ababa Haute Atelier', 'Off-shoulder floor-length evening gown with gold edgework.', 'Woven with alternating matte and satin obsidian tonal stripes, sculpted off-shoulder lapels, and fine hand-stitched gold botanical embroidery.', '/assets/images/products/midnight-offshoulder-gown.jpg', '/assets/images/products/midnight-offshoulder-gown.jpg', 1],
            ['TBD-JW-019', 'filigree-silver-belt', 'FILIGREE SILVER BELT', 'accessories', 'Jewelry', 64000, null, 6, '["S/M","M/L"]', 'Antique Silver', 'Hand-Wrought Silver Alloy', 'Gondar & Addis Ababa', 'Ceremonial hinged waist belt with cascading teardrop charms.', 'An heirloom statement clasp crafted using ancient granulation and filigree techniques to cinch evening gowns and kemis silhouettes.', '/assets/images/products/filigree-silver-belt.jpg', '/assets/images/products/filigree-silver-belt.jpg', 1],
            ['TBD-BG-020', 'ivory-evening-clutch', 'IVORY MARBLE CLUTCH', 'accessories', 'Bags', 39000, null, 11, '["One Size"]', 'Ivory / Brass', 'Structured Resin & Brushed Brass', 'Addis Ababa Atelier', 'Minimal hard-shell evening minaudiere with brass clasp.', 'Clean rounded silhouette inspired by Ethiopian alabaster carvings, lined in raw silk cotton with a detachable shoulder chain.', '/assets/images/products/ivory-evening-clutch.jpg', '/assets/images/products/ivory-evening-clutch.jpg', 0],

            // Beauty Category (for secondary nav BEAUTY tab!)
            ['TBD-BT-021', 'koso-frankincense-oil', 'ADDIS FRANKINCENSE OIL', 'beauty', 'Fragrance', 14500, null, 25, '["50ml","100ml"]', 'Amber', 'Pure Boswellia & Cold-Pressed Moringa', 'Tigray & Addis Ababa', 'Botanical body and hair elixir infused with sacred frankincense.', 'Cold-pressed Ethiopian moringa and golden jojoba steeped in wild-harvested Boswellia frankincense resin for luminous skin and soft hair.', '/assets/images/products/kuta-netela-shawl.jpg', '/assets/images/products/kuta-netela-shawl.jpg', 0],
            ['TBD-BT-022', 'shea-rose-balm', 'HIGHLAND ROSE & SHEA BALM', 'beauty', 'Skincare', 9500, null, 30, '["60g"]', 'Warm Ivory', 'Unrefined Shea, Beeswax & Highland Rose', 'Addis Ababa Botanical Lab', 'Whipped botanical moisture balm scented with damask rose.', 'Small-batch balm formulated with raw highland honey, beeswax, and soothing rose distillate packaged in minimalist glass.', '/assets/images/products/netela-shawl.jpg', '/assets/images/products/netela-shawl.jpg', 0],
        ];

        $prodIds = [];
        $prodStmt = $pdo->prepare(
            'INSERT INTO products
             (sku, slug, name, category, subcategory, price_cents, compare_at_cents, stock_qty, sizes_json, color, fabric, origin, short_description, description, image_url, hover_image_url, is_featured, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
        );
        foreach ($productsData as $p) {
            $prodStmt->execute($p);
            $prodIds[$p[0]] = (int) $pdo->lastInsertId();
        }

        // Map Look -> Products (matches sidebar order in screenshots!)
        $lookMap = [
            1 => ['TBD-KM-001', 'TBD-SH-002', 'TBD-TP-003'],
            2 => ['TBD-TP-003', 'TBD-SK-004', 'TBD-SH-005'],
            3 => ['TBD-TR-006', 'TBD-SH-007', 'TBD-TP-008'],
            4 => ['TBD-JK-009', 'TBD-SK-010', 'TBD-SH-007'],
            5 => ['TBD-KM-011', 'TBD-BG-012', 'TBD-JW-013', 'TBD-JW-014'],
            6 => ['TBD-TP-015', 'TBD-SK-016', 'TBD-JW-017'],
            7 => ['TBD-KM-018', 'TBD-JW-019', 'TBD-BG-020'],
        ];

        $lpStmt = $pdo->prepare('INSERT INTO look_products (look_id, product_id, sort_order) VALUES (?, ?, ?)');
        foreach ($lookMap as $lookNum => $skus) {
            foreach ($skus as $idx => $sku) {
                $lpStmt->execute([$lookIds[$lookNum], $prodIds[$sku], $idx + 1]);
            }
        }

        // Sample completed order for admin analytics
        $ordStmt = $pdo->prepare(
            'INSERT INTO orders (order_number, user_id, session_token, customer_name, customer_email, customer_phone, shipping_address, shipping_city, shipping_country, payment_method, notes, subtotal_cents, shipping_cents, total_cents, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ordStmt->execute([
            'TBD-2026-1001',
            $demoUserId,
            'user:' . $demoUserId,
            'Selamawit Bekele',
            'selam@tebebdesign.com',
            '+251 911 234 567',
            'Bole Sub-City, Cameroon St, Bldg 14',
            'Addis Ababa',
            'Ethiopia',
            'telebirr',
            'Gift box with handwritten card please.',
            184000,
            0,
            184000,
            'tailoring',
        ]);
        $sampleOrderId = (int) $pdo->lastInsertId();

        $oiStmt = $pdo->prepare(
            'INSERT INTO order_items (order_id, product_id, product_name, sku, size, unit_price_cents, quantity, line_total_cents, image_url)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $oiStmt->execute([
            $sampleOrderId,
            $prodIds['TBD-KM-011'],
            'EMBROIDERED ONE-SHOULDER DRESS',
            'TBD-KM-011',
            'S',
            125000,
            1,
            125000,
            '/assets/images/products/one-shoulder-dress.jpg',
        ]);
        $oiStmt->execute([
            $sampleOrderId,
            $prodIds['TBD-BG-012'],
            'FRINGE ACCENT BASKET SET',
            'TBD-BG-012',
            'One Size',
            59000,
            1,
            59000,
            '/assets/images/products/fringe-basket-set.jpg',
        ]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
