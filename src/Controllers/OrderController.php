<?php
declare(strict_types=1);

namespace Tebeb\Controllers;

use Tebeb\Config\Database;
use Tebeb\Middleware\Auth;
use Tebeb\Middleware\Response;

final class OrderController
{
    public static function index(): never
    {
        $user = Auth::requireUser();
        $pdo = Database::connection();

        $stmt = $pdo->prepare('SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC');
        $stmt->execute([(int) $user['id']]);
        $orders = $stmt->fetchAll();

        $itemStmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id ASC');
        foreach ($orders as &$order) {
            $order['id'] = (int) $order['id'];
            $order['subtotal_formatted'] = Response::formatPrice((int) $order['subtotal_cents']);
            $order['shipping_formatted'] = (int) $order['shipping_cents'] === 0 ? 'COMPLIMENTARY' : Response::formatPrice((int) $order['shipping_cents']);
            $order['total_formatted'] = Response::formatPrice((int) $order['total_cents']);
            $itemStmt->execute([$order['id']]);
            $order['items'] = $itemStmt->fetchAll();
        }

        Response::json(['ok' => true, 'orders' => $orders]);
    }

    public static function track(string $orderNumber): never
    {
        $orderNumber = strtoupper(trim($orderNumber));
        $email = strtolower(trim((string) ($_GET['email'] ?? '')));
        if ($orderNumber === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::error('Order number and a valid email address are required.', 422);
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM orders WHERE UPPER(order_number) = ? AND LOWER(customer_email) = ? LIMIT 1');
        $stmt->execute([$orderNumber, $email]);
        $order = $stmt->fetch();
        if (!$order) {
            Response::error('No matching order found for that number and email.', 404);
        }

        $itemStmt = $pdo->prepare('SELECT product_name, sku, size, quantity, unit_price_cents, line_total_cents, image_url FROM order_items WHERE order_id = ? ORDER BY id ASC');
        $itemStmt->execute([(int) $order['id']]);
        $items = $itemStmt->fetchAll();

        Response::json([
            'ok' => true,
            'order' => [
                'order_number' => $order['order_number'],
                'customer_name' => $order['customer_name'],
                'shipping_city' => $order['shipping_city'],
                'shipping_country' => $order['shipping_country'],
                'payment_method' => $order['payment_method'],
                'status' => $order['status'],
                'subtotal_formatted' => Response::formatPrice((int) $order['subtotal_cents']),
                'shipping_formatted' => (int) $order['shipping_cents'] === 0 ? 'COMPLIMENTARY' : Response::formatPrice((int) $order['shipping_cents']),
                'total_formatted' => Response::formatPrice((int) $order['total_cents']),
                'created_at' => $order['created_at'],
                'items' => $items,
            ],
        ]);
    }

    public static function checkout(): never
    {
        Auth::verifyCsrf();
        $data = Response::input();

        $name = trim((string) ($data['customer_name'] ?? ''));
        $email = strtolower(trim((string) ($data['customer_email'] ?? '')));
        $phone = trim((string) ($data['customer_phone'] ?? ''));
        $address = trim((string) ($data['shipping_address'] ?? ''));
        $city = trim((string) ($data['shipping_city'] ?? ''));
        $country = trim((string) ($data['shipping_country'] ?? 'Ethiopia'));
        $paymentMethod = strtolower(trim((string) ($data['payment_method'] ?? 'telebirr')));
        $notes = trim((string) ($data['notes'] ?? ''));

        $allowedMethods = ['telebirr', 'card', 'cbe_birr', 'bank_transfer', 'cod'];
        if (!in_array($paymentMethod, $allowedMethods, true)) {
            $paymentMethod = 'telebirr';
        }

        if (mb_strlen($name) < 2) {
            Response::error('Full name is required.', 422);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::error('A valid email address is required.', 422);
        }
        if (mb_strlen($phone) < 6) {
            Response::error('Phone number is required.', 422);
        }
        if (mb_strlen($address) < 4 || mb_strlen($city) < 2) {
            Response::error('Complete shipping address and city are required.', 422);
        }

        $pdo = Database::connection();
        $token = Auth::sessionToken();
        $user = Auth::currentUser();
        $userId = $user ? (int) $user['id'] : null;

        $pdo->beginTransaction();
        try {
            $cart = CartController::buildCartPayload($pdo, $token);
            if (empty($cart['items'])) {
                $pdo->rollBack();
                Response::error('Your shopping bag is empty.', 422);
            }

            // Re-verify sufficient stock atomically per line item
            $stockCheckStmt = $pdo->prepare('UPDATE products SET stock_qty = stock_qty - ? WHERE id = ? AND is_active = 1 AND stock_qty >= ?');
            foreach ($cart['items'] as $item) {
                $stockCheckStmt->execute([$item['quantity'], $item['product_id'], $item['quantity']]);
                if ($stockCheckStmt->rowCount() === 0) {
                    $pdo->rollBack();
                    Response::error("Insufficient stock for {$item['name']}. Please update your bag quantity.", 409);
                }
            }

            // Guarantee unique order number
            $orderNumber = 'TBD-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
            $dup = $pdo->prepare('SELECT id FROM orders WHERE order_number = ?');
            $dup->execute([$orderNumber]);
            if ($dup->fetch()) {
                $orderNumber = 'TBD-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
            }

            $ordStmt = $pdo->prepare(
                'INSERT INTO orders
                 (order_number, user_id, session_token, customer_name, customer_email, customer_phone, shipping_address, shipping_city, shipping_country, payment_method, notes, subtotal_cents, shipping_cents, total_cents, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $ordStmt->execute([
                $orderNumber,
                $userId,
                $token,
                $name,
                $email,
                $phone,
                $address,
                $city,
                $country,
                $paymentMethod,
                $notes,
                $cart['subtotal_cents'],
                $cart['shipping_cents'],
                $cart['total_cents'],
                'pending',
            ]);
            $orderId = (int) $pdo->lastInsertId();

            $itemStmt = $pdo->prepare(
                'INSERT INTO order_items (order_id, product_id, product_name, sku, size, unit_price_cents, quantity, line_total_cents, image_url)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($cart['items'] as $item) {
                $itemStmt->execute([
                    $orderId,
                    $item['product_id'],
                    $item['name'],
                    $item['sku'],
                    $item['size'],
                    $item['unit_price_cents'],
                    $item['quantity'],
                    $item['line_total_cents'],
                    $item['image_url'],
                ]);
            }

            $pdo->prepare('DELETE FROM cart_items WHERE session_token = ?')->execute([$token]);
            $pdo->commit();

            Response::json([
                'ok' => true,
                'message' => 'Your order has been received by the Tebeb Design Atelier.',
                'order' => [
                    'id' => $orderId,
                    'order_number' => $orderNumber,
                    'customer_name' => $name,
                    'customer_email' => $email,
                    'total_cents' => $cart['total_cents'],
                    'total_formatted' => $cart['total_formatted'],
                    'payment_method' => $paymentMethod,
                    'status' => 'pending',
                ],
            ], 201);
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Response::error('Could not complete checkout. Please try again.', 500);
        }
    }
}
