<?php

declare(strict_types=1);

namespace App;

final class Auth
{
    private const SESSION_KEY = 'admin_user';

    public static function attempt(string $email, string $password): bool
    {
        $admin = Database::fetchOne(
            'SELECT id, name, email, password_hash FROM admins WHERE email = ? LIMIT 1',
            [trim(strtolower($email))]
        );
        if (!$admin || !password_verify($password, $admin['password_hash'])) {
            return false;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        $_SESSION[self::SESSION_KEY] = [
            'id' => (int) $admin['id'],
            'name' => $admin['name'],
            'email' => $admin['email'],
        ];
        return true;
    }

    public static function user(): ?array
    {
        return $_SESSION[self::SESSION_KEY] ?? null;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int) $u['id'] : null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function requireAdmin(): void
    {
        if (!self::check()) {
            redirect('login.php');
        }
    }

    public static function logout(): void
    {
        unset($_SESSION[self::SESSION_KEY]);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function verifyCurrentPassword(int $adminId, string $password): bool
    {
        $row = Database::fetchOne('SELECT password_hash FROM admins WHERE id = ?', [$adminId]);
        return $row !== null && password_verify($password, $row['password_hash']);
    }

    public static function updatePassword(int $adminId, string $newPassword): void
    {
        Database::execute(
            'UPDATE admins SET password_hash = ? WHERE id = ?',
            [password_hash($newPassword, PASSWORD_DEFAULT), $adminId]
        );
    }
}
