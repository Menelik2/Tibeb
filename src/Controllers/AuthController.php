<?php
declare(strict_types=1);

namespace Tebeb\Controllers;

use Tebeb\Config\Database;
use Tebeb\Middleware\Auth;
use Tebeb\Middleware\Response;

final class AuthController
{
    public static function me(): never
    {
        $user = Auth::currentUser();
        Response::json([
            'ok' => true,
            'authenticated' => $user !== null,
            'user' => $user,
            'csrf_token' => Auth::csrfToken(),
        ]);
    }

    public static function register(): never
    {
        Auth::verifyCsrf();
        $data = Response::input();

        $name = trim((string) ($data['name'] ?? ''));
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $phone = trim((string) ($data['phone'] ?? ''));
        $password = (string) ($data['password'] ?? '');

        if (mb_strlen($name) < 2) {
            Response::error('Please enter your full name.', 422);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::error('Please enter a valid email address.', 422);
        }
        if (strlen($password) < 6) {
            Response::error('Password must be at least 6 characters.', 422);
        }

        $pdo = Database::connection();
        $dup = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $dup->execute([$email]);
        if ($dup->fetch()) {
            Response::error('An account with that email already exists.', 409);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO users (name, email, password_hash, phone, role) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $phone, 'customer']);
        $userId = (int) $pdo->lastInsertId();

        Auth::loginUser($userId);

        Response::json([
            'ok' => true,
            'message' => 'Welcome to Tebeb Design.',
            'user' => Auth::currentUser(),
            'csrf_token' => Auth::csrfToken(),
        ], 201);
    }

    public static function login(): never
    {
        Auth::verifyCsrf();
        $data = Response::input();

        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');

        if ($email === '' || $password === '') {
            Response::error('Email and password are required.', 422);
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT id, password_hash FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            Response::error('Invalid email or password.', 401);
        }

        Auth::loginUser((int) $user['id']);

        Response::json([
            'ok' => true,
            'message' => 'Signed in successfully.',
            'user' => Auth::currentUser(),
            'csrf_token' => Auth::csrfToken(),
        ]);
    }

    public static function logout(): never
    {
        Auth::verifyCsrf();
        Auth::logoutUser();
        Response::json([
            'ok' => true,
            'message' => 'Signed out.',
            'csrf_token' => Auth::csrfToken(),
        ]);
    }

    public static function subscribeNewsletter(): never
    {
        Auth::verifyCsrf();
        $data = Response::input();
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::error('Please enter a valid email address.', 422);
        }
        $pdo = Database::connection();
        $check = $pdo->prepare('SELECT id FROM newsletter_subscribers WHERE email = ?');
        $check->execute([$email]);
        if (!$check->fetch()) {
            $pdo->prepare('INSERT INTO newsletter_subscribers (email) VALUES (?)')->execute([$email]);
        }
        Response::json(['ok' => true, 'message' => 'Thank you for joining the Tebeb Maison journal.']);
    }
}
