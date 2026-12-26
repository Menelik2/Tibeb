<?php
declare(strict_types=1);

namespace Tebeb\Middleware;

final class Response
{
    public static function json(array $payload, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function error(string $message, int $status = 400, array $details = []): never
    {
        $body = ['ok' => false, 'error' => $message];
        if (!empty($details)) {
            $body['details'] = $details;
        }
        self::json($body, $status);
    }

    public static function input(): array
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (str_contains($contentType, 'application/json')) {
            $raw = file_get_contents('php://input');
            if ($raw === false || trim($raw) === '') {
                return [];
            }
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                self::error('Invalid JSON request body.', 400);
            }
            return $decoded;
        }
        return $_POST;
    }

    public static function currencySymbol(): string
    {
        return \Tebeb\Config\Database::env('CURRENCY_SYMBOL', '$');
    }

    public static function formatPrice(int $cents): string
    {
        $symbol = self::currencySymbol();
        $dollars = $cents / 100;
        if ($cents % 100 === 0) {
            return $symbol . number_format($dollars, 0);
        }
        return $symbol . number_format($dollars, 2);
    }
}
