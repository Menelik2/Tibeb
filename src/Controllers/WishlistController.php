<?php
declare(strict_types=1);

namespace Tebeb\Controllers;

use Tebeb\Config\Database;
use Tebeb\Middleware\Auth;
use Tebeb\Middleware\Response;

final class WishlistController
{
    public static function index(): never
    {
        $pdo = Database::connection();
        $token = Auth::sessionToken();

        $stmt = $pdo->prepare(
            'SELECT p.*, w.created_at AS saved_at
             FROM wishlists w
             JOIN products p ON p.id = w.product_id
             WHERE w.session_token = ? AND p.is_active = 1
             ORDER BY w.id DESC'
        );
        $stmt->execute([$token]);
        $rows = $stmt->fetchAll();
        $wishIds = array_map(static fn(array $r): int => (int) $r['id'], $rows);
        $items = array_map(static fn(array $r): array => ProductController::formatProduct($r, $wishIds), $rows);

        Response::json([
            'ok' => true,
            'count' => count($items),
            'product_ids' => $wishIds,
            'items' => $items,
        ]);
    }

    public static function toggle(): never
    {
        Auth::verifyCsrf();
        $data = Response::input();
        $productId = (int) ($data['product_id'] ?? 0);
        if ($productId <= 0) {
            Response::error('Invalid product ID.', 422);
        }

        $pdo = Database::connection();
        $exists = $pdo->prepare('SELECT id, name FROM products WHERE id = ? AND is_active = 1');
        $exists->execute([$productId]);
        $product = $exists->fetch();
        if (!$product) {
            Response::error('Product not found.', 404);
        }

        $token = Auth::sessionToken();
        $user = Auth::currentUser();
        $userId = $user ? (int) $user['id'] : null;

        $check = $pdo->prepare('SELECT id FROM wishlists WHERE session_token = ? AND product_id = ?');
        $check->execute([$token, $productId]);
        $row = $check->fetch();

        if ($row) {
            $pdo->prepare('DELETE FROM wishlists WHERE id = ?')->execute([$row['id']]);
            $wishlisted = false;
            $message = "Removed {$product['name']} from wishlist.";
        } else {
            $pdo->prepare('INSERT INTO wishlists (session_token, user_id, product_id) VALUES (?, ?, ?)')->execute([$token, $userId, $productId]);
            $wishlisted = true;
            $message = "Saved {$product['name']} to wishlist.";
        }

        $idsStmt = $pdo->prepare('SELECT product_id FROM wishlists WHERE session_token = ?');
        $idsStmt->execute([$token]);
        $productIds = array_map('intval', $idsStmt->fetchAll(\PDO::FETCH_COLUMN));

        Response::json([
            'ok' => true,
            'wishlisted' => $wishlisted,
            'product_id' => $productId,
            'count' => count($productIds),
            'product_ids' => $productIds,
            'message' => $message,
        ]);
    }
}
