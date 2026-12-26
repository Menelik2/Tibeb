<?php
declare(strict_types=1);

namespace Tebeb\Controllers;

use Tebeb\Config\Database;
use Tebeb\Middleware\Auth;
use Tebeb\Middleware\Response;

final class AdminController
{
    public static function overview(): never
    {
        Auth::requireAdmin();
        $pdo = Database::connection();

        $totalRevenue = (int) $pdo->query("SELECT COALESCE(SUM(total_cents), 0) FROM orders WHERE status != 'cancelled'")->fetchColumn();
        $totalOrders = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
        $pendingOrders = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('pending','confirmed','tailoring')")->fetchColumn();
        $totalProducts = (int) $pdo->query('SELECT COUNT(*) FROM products WHERE is_active = 1')->fetchColumn();
        $totalLooks = (int) $pdo->query('SELECT COUNT(*) FROM looks WHERE is_published = 1')->fetchColumn();
        $totalCustomers = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();
        $totalSubscribers = (int) $pdo->query('SELECT COUNT(*) FROM newsletter_subscribers')->fetchColumn();
        $lowStock = (int) $pdo->query('SELECT COUNT(*) FROM products WHERE is_active = 1 AND stock_qty <= 5')->fetchColumn();

        $orders = $pdo->query('SELECT * FROM orders ORDER BY id DESC LIMIT 100')->fetchAll();
        $itemStmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id ASC');
        foreach ($orders as &$order) {
            $order['id'] = (int) $order['id'];
            $order['subtotal_cents'] = (int) $order['subtotal_cents'];
            $order['shipping_cents'] = (int) $order['shipping_cents'];
            $order['total_cents'] = (int) $order['total_cents'];
            $order['total_formatted'] = Response::formatPrice($order['total_cents']);
            $order['subtotal_formatted'] = Response::formatPrice($order['subtotal_cents']);
            $itemStmt->execute([$order['id']]);
            $order['items'] = $itemStmt->fetchAll();
        }
        unset($order);

        $products = $pdo->query('SELECT * FROM products ORDER BY id DESC')->fetchAll();
        $prodLookStmt = $pdo->prepare('SELECT look_id FROM look_products WHERE product_id = ? ORDER BY sort_order ASC');
        foreach ($products as &$p) {
            $p['id'] = (int) $p['id'];
            $p['price_cents'] = (int) $p['price_cents'];
            $p['price_formatted'] = Response::formatPrice($p['price_cents']);
            $p['stock_qty'] = (int) $p['stock_qty'];
            $p['sizes'] = json_decode((string) $p['sizes_json'], true) ?: ['S', 'M', 'L'];
            $p['is_active'] = (bool) $p['is_active'];
            $p['is_featured'] = (bool) $p['is_featured'];
            $prodLookStmt->execute([$p['id']]);
            $p['look_ids'] = array_map('intval', $prodLookStmt->fetchAll(\PDO::FETCH_COLUMN));
        }
        unset($p);

        $looks = $pdo->query('SELECT * FROM looks ORDER BY sort_order ASC, look_number ASC, id ASC')->fetchAll();
        $lpStmt = $pdo->prepare('SELECT product_id FROM look_products WHERE look_id = ? ORDER BY sort_order ASC, id ASC');
        foreach ($looks as &$l) {
            $l['id'] = (int) $l['id'];
            $l['look_number'] = (int) $l['look_number'];
            $l['sort_order'] = (int) $l['sort_order'];
            $l['is_published'] = (bool) $l['is_published'];
            $lpStmt->execute([$l['id']]);
            $l['product_ids'] = array_map('intval', $lpStmt->fetchAll(\PDO::FETCH_COLUMN));
        }
        unset($l);

        $subscribers = $pdo->query('SELECT id, email, created_at FROM newsletter_subscribers ORDER BY id DESC LIMIT 100')->fetchAll();

        Response::json([
            'ok' => true,
            'stats' => [
                'revenue_cents' => $totalRevenue,
                'revenue_formatted' => Response::formatPrice($totalRevenue),
                'total_orders' => $totalOrders,
                'pending_orders' => $pendingOrders,
                'total_products' => $totalProducts,
                'total_looks' => $totalLooks,
                'total_customers' => $totalCustomers,
                'total_subscribers' => $totalSubscribers,
                'low_stock' => $lowStock,
            ],
            'orders' => $orders,
            'products' => $products,
            'looks' => $looks,
            'subscribers' => $subscribers,
        ]);
    }

    public static function createProduct(): never
    {
        Auth::requireAdmin();
        Auth::verifyCsrf();
        $data = Response::input();

        $name = trim((string) ($data['name'] ?? ''));
        $sku = strtoupper(trim((string) ($data['sku'] ?? '')));
        $category = strtolower(trim((string) ($data['category'] ?? 'clothing')));
        $subcategory = trim((string) ($data['subcategory'] ?? 'Dresses'));
        $priceDollars = (float) ($data['price'] ?? 0);
        $stockQty = max(0, (int) ($data['stock_qty'] ?? 10));
        $color = trim((string) ($data['color'] ?? 'Ivory'));
        $fabric = trim((string) ($data['fabric'] ?? 'Handwoven Ethiopian Cotton'));
        $origin = trim((string) ($data['origin'] ?? 'Addis Ababa Atelier'));
        $shortDesc = trim((string) ($data['short_description'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));
        $imageUrl = trim((string) ($data['image_url'] ?? ''));
        $sizesRaw = trim((string) ($data['sizes'] ?? 'XS,S,M,L,XL'));

        if ($name === '' || $priceDollars <= 0) {
            Response::error('Product name and a positive price are required.', 422);
        }
        if (!in_array($category, ['clothing', 'accessories', 'beauty'], true)) {
            $category = 'clothing';
        }
        if ($sku === '') {
            $sku = 'TBD-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        }
        $slug = self::slugify($name) . '-' . strtolower(substr(bin2hex(random_bytes(2)), 0, 4));
        $priceCents = (int) round($priceDollars * 100);
        $sizes = array_values(array_filter(array_map('trim', explode(',', $sizesRaw))));
        if (empty($sizes)) {
            $sizes = ['One Size'];
        }

        if ($uploaded = self::handleImageUpload('image_file', 'products')) {
            $imageUrl = $uploaded;
        }
        if ($imageUrl === '') {
            $imageUrl = '/assets/images/products/habesha-kemis-dress.jpg';
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO products
             (sku, slug, name, category, subcategory, price_cents, stock_qty, sizes_json, color, fabric, origin, short_description, description, image_url, hover_image_url, is_featured, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
        );
        try {
            $stmt->execute([
                $sku, $slug, strtoupper($name), $category, $subcategory, $priceCents, $stockQty,
                json_encode($sizes), $color, $fabric, $origin, $shortDesc, $description,
                $imageUrl, $imageUrl, !empty($data['is_featured']) ? 1 : 0,
            ]);
            $productId = (int) $pdo->lastInsertId();

            if (!empty($data['look_id'])) {
                $lookId = (int) $data['look_id'];
                self::linkProductToLook($pdo, $lookId, $productId);
            }
        } catch (\Throwable $e) {
            Response::error('Failed to create product (SKU may already exist).', 422);
        }

        Response::json(['ok' => true, 'id' => $productId, 'message' => 'Product created.'], 201);
    }

    public static function updateProduct(int $id): never
    {
        Auth::requireAdmin();
        Auth::verifyCsrf();
        $data = Response::input();
        $pdo = Database::connection();

        $existing = $pdo->prepare('SELECT * FROM products WHERE id = ?');
        $existing->execute([$id]);
        $row = $existing->fetch();
        if (!$row) {
            Response::error('Product not found.', 404);
        }

        $name = trim((string) ($data['name'] ?? $row['name']));
        if ($name === '') {
            Response::error('Product name cannot be empty.', 422);
        }

        $category = strtolower(trim((string) ($data['category'] ?? $row['category'])));
        if (!in_array($category, ['clothing', 'accessories', 'beauty'], true)) {
            $category = (string) $row['category'];
        }
        $subcategory = trim((string) ($data['subcategory'] ?? $row['subcategory']));

        $priceCents = (int) $row['price_cents'];
        if (array_key_exists('price', $data) && $data['price'] !== '') {
            $priceDollars = (float) $data['price'];
            if ($priceDollars <= 0) {
                Response::error('Price must be greater than zero.', 422);
            }
            $priceCents = (int) round($priceDollars * 100);
        }

        $stockQty = array_key_exists('stock_qty', $data) && $data['stock_qty'] !== ''
            ? max(0, (int) $data['stock_qty'])
            : (int) $row['stock_qty'];
        $shortDesc = trim((string) ($data['short_description'] ?? $row['short_description']));
        $description = trim((string) ($data['description'] ?? $row['description']));
        $color = trim((string) ($data['color'] ?? $row['color']));
        $fabric = trim((string) ($data['fabric'] ?? $row['fabric']));
        $origin = trim((string) ($data['origin'] ?? $row['origin']));
        $isActive = array_key_exists('is_active', $data) ? ((int) $data['is_active'] ? 1 : 0) : (int) $row['is_active'];
        $isFeatured = array_key_exists('is_featured', $data) ? ((int) $data['is_featured'] ? 1 : 0) : (int) $row['is_featured'];

        $sizesJson = (string) $row['sizes_json'];
        if (isset($data['sizes']) && is_string($data['sizes']) && trim($data['sizes']) !== '') {
            $sizes = array_values(array_filter(array_map('trim', explode(',', $data['sizes']))));
            if (!empty($sizes)) {
                $sizesJson = (string) json_encode($sizes);
            }
        }

        $imageUrl = trim((string) ($data['image_url'] ?? $row['image_url']));
        if ($imageUrl === '') {
            $imageUrl = (string) $row['image_url'];
        }
        if ($uploaded = self::handleImageUpload('image_file', 'products')) {
            $imageUrl = $uploaded;
        }

        $nowExpr = Database::driver() === 'mysql' ? 'NOW()' : "datetime('now')";
        $stmt = $pdo->prepare(
            "UPDATE products
             SET name = ?, category = ?, subcategory = ?, price_cents = ?, stock_qty = ?,
                 sizes_json = ?, color = ?, fabric = ?, origin = ?, short_description = ?,
                 description = ?, image_url = ?, is_active = ?, is_featured = ?, updated_at = {$nowExpr}
             WHERE id = ?"
        );
        $stmt->execute([
            strtoupper($name), $category, $subcategory, $priceCents, $stockQty,
            $sizesJson, $color, $fabric, $origin, $shortDesc,
            $description, $imageUrl, $isActive, $isFeatured, $id,
        ]);

        if (array_key_exists('look_id', $data)) {
            $lookId = (int) $data['look_id'];
            if ($lookId > 0) {
                self::linkProductToLook($pdo, $lookId, $id);
            }
        }

        Response::json(['ok' => true, 'message' => 'Product updated.']);
    }

    public static function deleteProduct(int $id): never
    {
        Auth::requireAdmin();
        Auth::verifyCsrf();
        $pdo = Database::connection();
        $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) {
            Response::error('Product not found.', 404);
        }
        Response::json(['ok' => true, 'message' => 'Product deleted.']);
    }

    public static function createLook(): never
    {
        Auth::requireAdmin();
        Auth::verifyCsrf();
        $data = Response::input();
        $pdo = Database::connection();

        $collectionId = (int) $pdo->query('SELECT id FROM collections ORDER BY is_featured DESC, id ASC LIMIT 1')->fetchColumn();
        if ($collectionId <= 0) {
            Response::error('No collection found.', 400);
        }

        $nextNum = (int) $pdo->query('SELECT COALESCE(MAX(look_number), 0) + 1 FROM looks')->fetchColumn();
        $lookNumber = max(1, (int) ($data['look_number'] ?? $nextNum));
        $title = trim((string) ($data['title'] ?? "Runway Look {$lookNumber}"));
        if ($title === '') {
            Response::error('Look title is required.', 422);
        }
        $subtitle = trim((string) ($data['subtitle'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));
        $origin = trim((string) ($data['weaver_origin'] ?? 'Addis Ababa, Ethiopia'));
        $fabric = trim((string) ($data['fabric'] ?? 'Handwoven Shemma Cotton'));
        $imageUrl = trim((string) ($data['image_url'] ?? ''));

        if ($uploaded = self::handleImageUpload('image_file', 'looks')) {
            $imageUrl = $uploaded;
        }
        if ($imageUrl === '') {
            $imageUrl = '/assets/images/looks/look-1.png';
        }

        $slug = 'look-' . $lookNumber . '-' . self::slugify($title) . '-' . strtolower(substr(bin2hex(random_bytes(2)), 0, 3));
        $stmt = $pdo->prepare(
            'INSERT INTO looks (collection_id, look_number, slug, title, subtitle, description, weaver_origin, fabric, image_url, sort_order, is_published)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
        );
        $stmt->execute([$collectionId, $lookNumber, $slug, $title, $subtitle, $description, $origin, $fabric, $imageUrl, $lookNumber]);
        $lookId = (int) $pdo->lastInsertId();

        Response::json(['ok' => true, 'id' => $lookId, 'message' => "Look {$lookNumber} created."], 201);
    }

    public static function updateLook(int $id): never
    {
        Auth::requireAdmin();
        Auth::verifyCsrf();
        $data = Response::input();
        $pdo = Database::connection();

        $existing = $pdo->prepare('SELECT * FROM looks WHERE id = ?');
        $existing->execute([$id]);
        $row = $existing->fetch();
        if (!$row) {
            Response::error('Look not found.', 404);
        }

        $lookNumber = max(1, (int) ($data['look_number'] ?? $row['look_number']));
        $sortOrder = (int) ($data['sort_order'] ?? $lookNumber);
        $title = trim((string) ($data['title'] ?? $row['title']));
        if ($title === '') {
            Response::error('Look title cannot be empty.', 422);
        }
        $subtitle = trim((string) ($data['subtitle'] ?? $row['subtitle']));
        $description = trim((string) ($data['description'] ?? $row['description']));
        $origin = trim((string) ($data['weaver_origin'] ?? $row['weaver_origin']));
        $fabric = trim((string) ($data['fabric'] ?? $row['fabric']));
        $isPublished = array_key_exists('is_published', $data) ? ((int) $data['is_published'] ? 1 : 0) : (int) $row['is_published'];

        $imageUrl = trim((string) ($data['image_url'] ?? $row['image_url']));
        if ($imageUrl === '') {
            $imageUrl = (string) $row['image_url'];
        }
        if ($uploaded = self::handleImageUpload('image_file', 'looks')) {
            $imageUrl = $uploaded;
        }

        $stmt = $pdo->prepare(
            'UPDATE looks
             SET look_number = ?, sort_order = ?, title = ?, subtitle = ?, description = ?,
                 weaver_origin = ?, fabric = ?, image_url = ?, is_published = ?
             WHERE id = ?'
        );
        $stmt->execute([$lookNumber, $sortOrder, $title, $subtitle, $description, $origin, $fabric, $imageUrl, $isPublished, $id]);

        Response::json(['ok' => true, 'message' => "Look {$lookNumber} updated."]);
    }

    public static function deleteLook(int $id): never
    {
        Auth::requireAdmin();
        Auth::verifyCsrf();
        $pdo = Database::connection();
        $stmt = $pdo->prepare('DELETE FROM looks WHERE id = ?');
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) {
            Response::error('Look not found.', 404);
        }
        Response::json(['ok' => true, 'message' => 'Look deleted.']);
    }

    public static function syncLookProducts(int $lookId): never
    {
        Auth::requireAdmin();
        Auth::verifyCsrf();
        $data = Response::input();
        $pdo = Database::connection();

        $check = $pdo->prepare('SELECT id FROM looks WHERE id = ?');
        $check->execute([$lookId]);
        if (!$check->fetch()) {
            Response::error('Look not found.', 404);
        }

        $productIds = array_values(array_unique(array_filter(array_map('intval', (array) ($data['product_ids'] ?? [])), static fn(int $pid): bool => $pid > 0)));

        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM look_products WHERE look_id = ?')->execute([$lookId]);
            $ins = $pdo->prepare('INSERT INTO look_products (look_id, product_id, sort_order) VALUES (?, ?, ?)');
            foreach ($productIds as $idx => $pid) {
                $ins->execute([$lookId, $pid, $idx + 1]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            Response::error('Could not update linked products.', 500);
        }

        Response::json(['ok' => true, 'message' => 'Look pieces updated.', 'product_ids' => $productIds]);
    }

    public static function updateOrderStatus(int $id): never
    {
        Auth::requireAdmin();
        Auth::verifyCsrf();
        $data = Response::input();
        $status = strtolower(trim((string) ($data['status'] ?? '')));
        $allowed = ['pending', 'confirmed', 'tailoring', 'shipped', 'delivered', 'cancelled'];
        if (!in_array($status, $allowed, true)) {
            Response::error('Invalid order status.', 422);
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT id, status FROM orders WHERE id = ?');
            $stmt->execute([$id]);
            $order = $stmt->fetch();
            if (!$order) {
                $pdo->rollBack();
                Response::error('Order not found.', 404);
            }

            $oldStatus = (string) $order['status'];
            if ($oldStatus !== $status) {
                // Restore or re-deduct stock when cancelling / un-cancelling an order
                if ($status === 'cancelled' && $oldStatus !== 'cancelled') {
                    $items = $pdo->prepare('SELECT product_id, quantity FROM order_items WHERE order_id = ? AND product_id IS NOT NULL');
                    $items->execute([$id]);
                    $restore = $pdo->prepare('UPDATE products SET stock_qty = stock_qty + ? WHERE id = ?');
                    foreach ($items->fetchAll() as $it) {
                        $restore->execute([(int) $it['quantity'], (int) $it['product_id']]);
                    }
                } elseif ($oldStatus === 'cancelled' && $status !== 'cancelled') {
                    $items = $pdo->prepare('SELECT product_id, quantity FROM order_items WHERE order_id = ? AND product_id IS NOT NULL');
                    $items->execute([$id]);
                    $deduct = $pdo->prepare('UPDATE products SET stock_qty = CASE WHEN stock_qty >= ? THEN stock_qty - ? ELSE 0 END WHERE id = ?');
                    foreach ($items->fetchAll() as $it) {
                        $q = (int) $it['quantity'];
                        $deduct->execute([$q, $q, (int) $it['product_id']]);
                    }
                }

                $nowExpr = Database::driver() === 'mysql' ? 'NOW()' : "datetime('now')";
                $upd = $pdo->prepare("UPDATE orders SET status = ?, updated_at = {$nowExpr} WHERE id = ?");
                $upd->execute([$status, $id]);
            }

            $pdo->commit();
            Response::json(['ok' => true, 'message' => "Order status updated to {$status}."]);
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Response::error('Failed to update order status.', 500);
        }
    }

    private static function linkProductToLook(\PDO $pdo, int $lookId, int $productId): void
    {
        $lpSql = Database::driver() === 'mysql'
            ? 'INSERT IGNORE INTO look_products (look_id, product_id, sort_order) VALUES (?, ?, 99)'
            : 'INSERT OR IGNORE INTO look_products (look_id, product_id, sort_order) VALUES (?, ?, 99)';
        $pdo->prepare($lpSql)->execute([$lookId, $productId]);
    }

    private static function handleImageUpload(string $field, string $subdir): ?string
    {
        if (empty($_FILES[$field]['name'])) {
            return null;
        }
        $file = $_FILES[$field];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 6 * 1024 * 1024) {
            Response::error('Image upload failed or exceeded 6MB.', 422);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($extMap[$mime])) {
            Response::error('Only JPG, PNG, and WEBP images are allowed.', 422);
        }

        $filename = $subdir . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $extMap[$mime];
        $destDir = dirname(__DIR__, 2) . '/public/assets/images/' . $subdir;
        if (!is_dir($destDir) && !mkdir($destDir, 0775, true) && !is_dir($destDir)) {
            Response::error('Could not prepare image directory.', 500);
        }
        if (!move_uploaded_file($file['tmp_name'], $destDir . '/' . $filename)) {
            Response::error('Could not save uploaded image.', 500);
        }
        return '/assets/images/' . $subdir . '/' . $filename;
    }

    private static function slugify(string $text): string
    {
        $slug = strtolower(trim($text));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? 'item';
        return trim($slug, '-') ?: 'item';
    }
}
