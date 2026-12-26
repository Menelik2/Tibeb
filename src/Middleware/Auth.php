<?php
declare(strict_types=1);

namespace Tebeb\Middleware;

use PDO;
use Tebeb\Config\Database;

final class Auth
{
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $sessionName = Database::env('SESSION_NAME', 'tebeb_session');
        session_name($sessionName);

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        session_set_cookie_params([
            'lifetime' => 60 * 60 * 24 * 14,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => $isHttps,
        ]);

        session_start();

        if (empty($_SESSION['guest_token'])) {
            $_SESSION['guest_token'] = bin2hex(random_bytes(24));
        }
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    public static function sessionToken(): string
    {
        self::startSession();
        if (!empty($_SESSION['user_id'])) {
            return 'user:' . (int) $_SESSION['user_id'];
        }
        return (string) $_SESSION['guest_token'];
    }

    public static function guestToken(): string
    {
        self::startSession();
        return (string) $_SESSION['guest_token'];
    }

    public static function csrfToken(): string
    {
        self::startSession();
        return (string) $_SESSION['csrf_token'];
    }

    public static function verifyCsrf(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }
        $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
        if (!is_string($sent) || $sent === '' || !hash_equals(self::csrfToken(), $sent)) {
            Response::error('Invalid or missing CSRF token. Please refresh the page.', 419);
        }
    }

    public static function currentUser(): ?array
    {
        self::startSession();
        $userId = $_SESSION['user_id'] ?? null;
        if (!$userId) {
            return null;
        }
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT id, name, email, phone, role, created_at FROM users WHERE id = ?');
        $stmt->execute([(int) $userId]);
        $user = $stmt->fetch();
        if (!$user) {
            unset($_SESSION['user_id']);
            return null;
        }
        return $user;
    }

    public static function requireUser(): array
    {
        $user = self::currentUser();
        if (!$user) {
            Response::error('Authentication required.', 401);
        }
        return $user;
    }

    public static function requireAdmin(): array
    {
        $user = self::requireUser();
        if (($user['role'] ?? '') !== 'admin') {
            Response::error('Administrator access required.', 403);
        }
        return $user;
    }

    public static function loginUser(int $userId): void
    {
        self::startSession();
        $oldGuestToken = (string) ($_SESSION['guest_token'] ?? '');
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        if ($oldGuestToken !== '') {
            self::mergeGuestDataIntoUser(Database::connection(), $oldGuestToken, $userId);
        }
    }

    public static function logoutUser(): void
    {
        self::startSession();
        unset($_SESSION['user_id']);
        session_regenerate_id(true);
        $_SESSION['guest_token'] = bin2hex(random_bytes(24));
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    private static function mergeGuestDataIntoUser(PDO $pdo, string $guestToken, int $userId): void
    {
        $userToken = 'user:' . $userId;
        $nowExpr = Database::driver() === 'mysql' ? 'NOW()' : "datetime('now')";

        // Merge cart items while respecting active products and live stock limits
        $guestCart = $pdo->prepare(
            'SELECT ci.product_id, ci.size, ci.quantity, p.stock_qty, p.is_active
             FROM cart_items ci
             JOIN products p ON p.id = ci.product_id
             WHERE ci.session_token = ?'
        );
        $guestCart->execute([$guestToken]);
        foreach ($guestCart->fetchAll() as $row) {
            $stock = (int) $row['stock_qty'];
            if (!(int) $row['is_active'] || $stock <= 0) {
                continue;
            }
            $maxQty = min(20, $stock);
            $existing = $pdo->prepare('SELECT id, quantity FROM cart_items WHERE session_token = ? AND product_id = ? AND size = ?');
            $existing->execute([$userToken, $row['product_id'], $row['size']]);
            $found = $existing->fetch();
            if ($found) {
                $newQty = min($maxQty, (int) $found['quantity'] + (int) $row['quantity']);
                $upd = $pdo->prepare("UPDATE cart_items SET quantity = ?, updated_at = {$nowExpr} WHERE id = ?");
                $upd->execute([$newQty, $found['id']]);
            } else {
                $insQty = min($maxQty, max(1, (int) $row['quantity']));
                $ins = $pdo->prepare('INSERT INTO cart_items (session_token, user_id, product_id, size, quantity) VALUES (?, ?, ?, ?, ?)');
                $ins->execute([$userToken, $userId, $row['product_id'], $row['size'], $insQty]);
            }
        }
        $pdo->prepare('DELETE FROM cart_items WHERE session_token = ?')->execute([$guestToken]);

        // Merge wishlist items
        $guestWish = $pdo->prepare('SELECT product_id FROM wishlists WHERE session_token = ?');
        $guestWish->execute([$guestToken]);
        foreach ($guestWish->fetchAll() as $row) {
            $check = $pdo->prepare('SELECT id FROM wishlists WHERE session_token = ? AND product_id = ?');
            $check->execute([$userToken, $row['product_id']]);
            if (!$check->fetch()) {
                $ins = $pdo->prepare('INSERT INTO wishlists (session_token, user_id, product_id) VALUES (?, ?, ?)');
                $ins->execute([$userToken, $userId, $row['product_id']]);
            }
        }
        $pdo->prepare('DELETE FROM wishlists WHERE session_token = ?')->execute([$guestToken]);
    }
}
