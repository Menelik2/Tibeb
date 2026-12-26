<?php
declare(strict_types=1);

namespace Tebeb\Controllers;

use Tebeb\Config\Database;
use Tebeb\Middleware\Auth;
use Tebeb\Middleware\Response;

final class CollectionController
{
    public static function index(): never
    {
        $pdo = Database::connection();
        $collections = $pdo->query('SELECT * FROM collections ORDER BY sort_order ASC, id ASC')->fetchAll();
        Response::json(['ok' => true, 'collections' => $collections]);
    }

    public static function runway(): never
    {
        $pdo = Database::connection();
        $sessionToken = Auth::sessionToken();

        $collection = $pdo->query('SELECT * FROM collections WHERE is_featured = 1 ORDER BY sort_order ASC LIMIT 1')->fetch();
        if (!$collection) {
            Response::json(['ok' => true, 'collection' => null, 'looks' => []]);
        }

        // Load wishlisted product IDs for current user/session
        $wishStmt = $pdo->prepare('SELECT product_id FROM wishlists WHERE session_token = ?');
        $wishStmt->execute([$sessionToken]);
        $wishIds = array_map('intval', $wishStmt->fetchAll(\PDO::FETCH_COLUMN));

        $lookStmt = $pdo->prepare(
            'SELECT * FROM looks WHERE collection_id = ? AND is_published = 1 ORDER BY sort_order ASC, look_number ASC'
        );
        $lookStmt->execute([$collection['id']]);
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

        Response::json([
            'ok' => true,
            'collection' => $collection,
            'looks' => $looks,
        ]);
    }
}
