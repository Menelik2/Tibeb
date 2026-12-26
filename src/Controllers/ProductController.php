<?php
declare(strict_types=1);

namespace Tebeb\Controllers;

use PDO;
use Tebeb\Config\Database;
use Tebeb\Middleware\Auth;
use Tebeb\Middleware\Response;

final class ProductController
{
    public static function index(): never
    {
        $pdo = Database::connection();
        $sessionToken = Auth::sessionToken();

        $category = strtolower(trim((string) ($_GET['category'] ?? '')));
        $search = trim((string) ($_GET['search'] ?? ''));
        $sort = strtolower(trim((string) ($_GET['sort'] ?? 'featured')));
        $lookId = isset($_GET['look_id']) && $_GET['look_id'] !== '' ? (int) $_GET['look_id'] : null;

        $where = ['p.is_active = 1'];
        $params = [];

        if (in_array($category, ['clothing', 'accessories', 'beauty'], true)) {
            $where[] = 'p.category = ?';
            $params[] = $category;
        }

        if ($search !== '') {
            $where[] = '(p.name LIKE ? OR p.short_description LIKE ? OR p.description LIKE ? OR p.subcategory LIKE ? OR p.color LIKE ?)';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like, $like, $like);
        }

        $join = '';
        $select = 'p.*';
        if ($lookId !== null) {
            $join = 'JOIN look_products lp ON lp.product_id = p.id';
            $select = 'p.*, lp.sort_order AS look_sort';
            $where[] = 'lp.look_id = ?';
            $params[] = $lookId;
        }

        $orderBy = match ($sort) {
            'price_asc' => 'p.price_cents ASC',
            'price_desc' => 'p.price_cents DESC',
            'newest' => 'p.created_at DESC, p.id DESC',
            'name' => 'p.name ASC',
            default => $lookId !== null ? 'lp.sort_order ASC, p.id ASC' : 'p.is_featured DESC, p.id ASC',
        };

        $sql = "SELECT DISTINCT {$select} FROM products p {$join} WHERE " . implode(' AND ', $where) . " ORDER BY {$orderBy}";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $products = $stmt->fetchAll();

        $wishStmt = $pdo->prepare('SELECT product_id FROM wishlists WHERE session_token = ?');
        $wishStmt->execute([$sessionToken]);
        $wishIds = array_map('intval', $wishStmt->fetchAll(PDO::FETCH_COLUMN));

        $formatted = array_map(static fn(array $p): array => self::formatProduct($p, $wishIds), $products);

        Response::json([
            'ok' => true,
            'count' => count($formatted),
            'products' => $formatted,
        ]);
    }

    public static function show(int $id): never
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ? AND is_active = 1');
        $stmt->execute([$id]);
        $product = $stmt->fetch();
        if (!$product) {
            Response::error('Product not found.', 404);
        }

        $wishStmt = $pdo->prepare('SELECT product_id FROM wishlists WHERE session_token = ?');
        $wishStmt->execute([Auth::sessionToken()]);
        $wishIds = array_map('intval', $wishStmt->fetchAll(PDO::FETCH_COLUMN));

        // Associated looks
        $lookStmt = $pdo->prepare(
            'SELECT l.id, l.look_number, l.title, l.image_url FROM look_products lp JOIN looks l ON l.id = lp.look_id WHERE lp.product_id = ? ORDER BY l.look_number ASC'
        );
        $lookStmt->execute([$id]);
        $looks = $lookStmt->fetchAll();

        Response::json([
            'ok' => true,
            'product' => self::formatProduct($product, $wishIds),
            'looks' => $looks,
        ]);
    }

    public static function formatProduct(array $p, array $wishIds = []): array
    {
        $id = (int) $p['id'];
        $priceCents = (int) $p['price_cents'];
        return [
            'id' => $id,
            'sku' => $p['sku'],
            'slug' => $p['slug'],
            'name' => $p['name'],
            'category' => $p['category'],
            'subcategory' => $p['subcategory'],
            'price_cents' => $priceCents,
            'price_formatted' => Response::formatPrice($priceCents),
            'compare_at_cents' => $p['compare_at_cents'] !== null ? (int) $p['compare_at_cents'] : null,
            'stock_qty' => (int) $p['stock_qty'],
            'sizes' => json_decode((string) $p['sizes_json'], true) ?: ['S', 'M', 'L'],
            'color' => $p['color'],
            'fabric' => $p['fabric'],
            'origin' => $p['origin'],
            'short_description' => $p['short_description'],
            'description' => $p['description'],
            'image_url' => $p['image_url'],
            'hover_image_url' => $p['hover_image_url'] ?: $p['image_url'],
            'is_featured' => (bool) $p['is_featured'],
            'is_wishlisted' => in_array($id, $wishIds, true),
        ];
    }
}
