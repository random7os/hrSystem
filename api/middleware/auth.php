<?php
/**
 * Authentication & Authorization Middleware
 */

require_once __DIR__ . '/../helpers/JWT.php';
require_once __DIR__ . '/../helpers/Response.php';
require_once __DIR__ . '/../config/database.php';

class Auth {
    public static function authenticate() {
        $headers = getallheaders();
        $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';

        if (empty($authHeader) || !preg_match('/^Bearer\s+(.+)$/i', $authHeader, $matches)) {
            Response::unauthorized('Missing or invalid authorization header');
        }

        $token = $matches[1];
        $decoded = JWT::decode($token);

        if (!$decoded) {
            Response::unauthorized('Invalid or expired token');
        }

        $db = Database::getInstance();
        $user = $db->fetch(
            "SELECT id, national_id, full_name, email, role, status, resignation_date, resignation_notes, resignation_submitted_at FROM users WHERE id = ?",
            [$decoded['user_id']]
        );

        if (!$user) {
            Response::unauthorized('User not found');
        }

        // Auto-resign: if active employee's resignation date has passed
        if ($user['status'] === 'active' && $user['resignation_date'] !== null) {
            if (date('Y-m-d') >= $user['resignation_date']) {
                $db->update("UPDATE users SET status = 'resigned' WHERE id = ?", [$user['id']]);
                $user['status'] = 'resigned';
            }
        }

        // Block terminated employees
        if ($user['status'] === 'terminated') {
            Response::forbidden('This employee has been terminated');
        }

        // Block resigned employees
        if ($user['status'] === 'resigned') {
            Response::forbidden('This employee has been resigned');
        }

        // Suspended employees are allowed to login (read-only)
        return $user;
    }

    public static function requireAdmin() {
        $user = self::authenticate();
        if ($user['role'] !== 'admin') {
            Response::forbidden('HR Admin access required');
        }
        return $user;
    }

    public static function requireEmployee() {
        $user = self::authenticate();
        return $user;
    }

    // Blocks suspended employees from performing actions (punch, leave, etc.)
    public static function requireActiveEmployee() {
        $user = self::authenticate();
        if ($user['status'] === 'suspended') {
            Response::forbidden('Your account is suspended. You cannot perform this action. Contact HR.');
        }
        return $user;
    }
}
