<?php
declare(strict_types=1);

namespace Tebeb\Controllers;

use PDO;
use Tebeb\Config\Database;
use Tebeb\Middleware\Auth;
use Tebeb\Middleware\Response;

final class CartController
{
    public static function index(): never
    {
        Response::json(self::buildCartPayload(Database::connection(), Auth::sessionToken()));
    }

    public static function add(): never
    {
        Auth::verifyCsrf();
        $data = Response::input();
        $productId = (int) ($data['product_id'] ?? 0);
        $size = trim((string) ($data['size'] ?? ''));
        $quantity = max(1, min(20, (int) ($data['quantity'] ?? 1)));

        if ($productId <= 0) {
            Response::error('Invalid product ID.', 422);
        }

        $pdo = Database::connection();
        $pStmt = $pdo->prepare('SELECT id, name, sizes_json, stock_qty FROM products WHERE id = ? AND is_active = 1');
        $pStmt->execute([$productId]);
        $product = $pStmt->fetch();
        if (!$product) {
            Response::error('Product not found or unavailable.', 404);
        }

        $stockQty = (int) $product['stock_qty'];
        if ($stockQty <= 0) {
            Response::error("Sorry, {$product['name']} is currently out of stock.", 409);
        }

        $sizes = json_decode((string) $product['sizes_json'], true) ?: ['One Size'];
        if ($size === '' || !in_array($size, $sizes, true)) {
            $size = (string) ($sizes[0] ?? 'M');
        }

        $token = Auth::sessionToken();
        $user = Auth::currentUser();
        $userId = $user ? (int) $user['id'] : null;

        $check = $pdo->prepare('SELECT id, quantity FROM cart_items WHERE session_token = ? AND product_id = ? AND size = ?');
        $check->execute([$token, $productId, $size]);
        $existing = $check->fetch();

        $maxAllowed = min(20, $stockQty);
        $message = "Added {$product['name']} to your bag.";
        if ($existing) {
            $requested = (int) $existing['quantity'] + $quantity;
            $newQty = min($maxAllowed, $requested);
            if ((int) $existing['quantity'] >= $maxAllowed) {
                $message = "Maximum available stock ({$maxAllowed}) already in your bag.";
            }
            $nowExpr = Database::driver() === 'mysql' ? 'NOW()' : "datetime('now')";
            $upd = $pdo->prepare("UPDATE cart_items SET quantity = ?, updated_at = {$nowExpr} WHERE id = ?");
            $upd->execute([$newQty, $existing['id']]);
        } else {
            $insQty = min($maxAllowed, $quantity);
            $ins = $pdo->prepare('INSERT INTO cart_items (session_token, user_id, product_id, size, quantity) VALUES (?, ?, ?, ?, ?)');
            $ins->execute([$token, $userId, $productId, $size, $insQty]);
        }

        $payload = self::buildCartPayload($pdo, $token);
        $payload['message'] = $message;
        Response::json($payload, 201);
    }

    public static function update(int $itemId): never
    {
        Auth::verifyCsrf();
        $data = Response::input();
        $quantity = (int) ($data['quantity'] ?? 1);
        $token = Auth::sessionToken();
        $pdo = Database::connection();

        if ($quantity <= 0) {
            $del = $pdo->prepare('DELETE FROM cart_items WHERE id = ? AND session_token = ?');
            $del->execute([$itemId, $token]);
            Response::json(self::buildCartPayload($pdo, $token));
        }

        $stmt = $pdo->prepare(
            'SELECT ci.id, p.name, p.stock_qty, p.is_active
             FROM cart_items ci
             JOIN products p ON p.id = ci.product_id
             WHERE ci.id = ? AND ci.session_token = ?'
        );
        $stmt->execute([$itemId, $token]);
        $item = $stmt->fetch();
        if (!$item) {
            Response::error('Cart item not found.', 404);
        }

        if (!(int) $item['is_active'] || (int) $item['stock_qty'] <= 0) {
            $pdo->prepare('DELETE FROM cart_items WHERE id = ? AND session_token = ?')->execute([$itemId, $token]);
            $payload = self::buildCartPayload($pdo, $token);
            $payload['message'] = "{$item['name']} is no longer available and was removed.";
            Response::json($payload);
        }

        $maxAllowed = min(20, (int) $item['stock_qty']);
        $clamped = min($maxAllowed, max(1, $quantity));
        $nowExpr = Database::driver() === 'mysql' ? 'NOW()' : "datetime('now')";
        $upd = $pdo->prepare("UPDATE cart_items SET quantity = ?, updated_at = {$nowExpr} WHERE id = ?");
        $upd->execute([$clamped, $itemId]);

        $payload = self::buildCartPayload($pdo, $token);
        if ($quantity > $maxAllowed) {
            $payload['message'] = "Only {$maxAllowed} unit(s) available.";
        }
        Response::json($payload);
    }

    public static function remove(int $itemId): never
    {
        Auth::verifyCsrf();
        $pdo = Database::connection();
        $del = $pdo->prepare('DELETE FROM cart_items WHERE id = ? AND session_token = ?');
        $del->execute([$itemId, Auth::sessionToken()]);
        Response::json(self::buildCartPayload($pdo, Auth::sessionToken()));
    }

    public static function clear(): never
    {
        Auth::verifyCsrf();
        $pdo = Database::connection();
        $del = $pdo->prepare('DELETE FROM cart_items WHERE session_token = ?');
        $del->execute([Auth::sessionToken()]);
        Response::json(self::buildCartPayload($pdo, Auth::sessionToken()));
    }

    public static function buildCartPayload(PDO $pdo, string $token): array
    {
        $stmt = $pdo->prepare(
            'SELECT ci.id, ci.product_id, ci.size, ci.quantity,
                    p.name, p.sku, p.price_cents, p.image_url, p.stock_qty, p.category, p.color
             FROM cart_items ci
             JOIN products p ON p.id = ci.product_id
             WHERE ci.session_token = ? AND p.is_active = 1
             ORDER BY ci.id DESC'
        );
        $stmt->execute([$token]);
        $rows = $stmt->fetchAll();

        $subtotal = 0;
        $totalCount = 0;
        $items = [];
        foreach ($rows as $row) {
            $priceCents = (int) $row['price_cents'];
            $stock = (int) $row['stock_qty'];
            $qty = (int) $row['quantity'];
            $lineTotal = $priceCents * $qty;
            $subtotal += $lineTotal;
            $totalCount += $qty;
            $items[] = [
                'id' => (int) $row['id'],
                'product_id' => (int) $row['product_id'],
                'name' => $row['name'],
                'sku' => $row['sku'],
                'size' => $row['size'],
                'color' => $row['color'],
                'category' => $row['category'],
                'quantity' => $qty,
                'stock_qty' => $stock,
                'in_stock' => $stock >= $qty && $stock > 0,
                'unit_price_cents' => $priceCents,
                'unit_price_formatted' => Response::formatPrice($priceCents),
                'line_total_cents' => $lineTotal,
                'line_total_formatted' => Response::formatPrice($lineTotal),
                'image_url' => $row['image_url'],
            ];
        }

        $freeThresholdDollars = (int) Database::env('FREE_SHIPPING_THRESHOLD', '500');
        $freeThresholdCents = $freeThresholdDollars * 100;
        $shippingCents = ($subtotal === 0 || $subtotal >= $freeThresholdCents) ? 0 : 2500;
        $totalCents = $subtotal + $shippingCents;

        return [
            'ok' => true,
            'currency_symbol' => Response::currencySymbol(),
            'count' => $totalCount,
            'items' => $items,
            'subtotal_cents' => $subtotal,
            'subtotal_formatted' => Response::formatPrice($subtotal),
            'shipping_cents' => $shippingCents,
            'shipping_formatted' => $shippingCents === 0 ? 'COMPLIMENTARY' : Response::formatPrice($shippingCents),
            'free_shipping_threshold_cents' => $freeThresholdCents,
            'total_cents' => $totalCents,
            'total_formatted' => Response::formatPrice($totalCents),
        ];
    }
}
