<?php
/**
 * Authentication Controller
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/Response.php';
require_once __DIR__ . '/../helpers/JWT.php';

class AuthController {

    public static function login() {
        $input = json_decode(file_get_contents('php://input'), true);

        if (empty($input['national_id']) || empty($input['password'])) {
            Response::error('National ID and password are required');
        }

        $nationalId = trim($input['national_id']);
        if (!preg_match('/^[0-9]{14}$/', $nationalId)) {
            Response::error('National ID must be exactly 14 numeric digits');
        }

        $db = Database::getInstance();
        $user = $db->fetch(
            "SELECT id, national_id, full_name, email, password_hash, role, status, department, position, resignation_date, resignation_notes FROM users WHERE national_id = ?",
            [$nationalId]
        );

        if (!$user || !password_verify($input['password'], $user['password_hash'])) {
            Response::error('Invalid credentials', 401);
        }

        // Auto-resign: if active employee's resignation date has passed
        if ($user['status'] === 'active' && $user['resignation_date'] !== null) {
            if (date('Y-m-d') >= $user['resignation_date']) {
                $db->update("UPDATE users SET status = 'resigned' WHERE id = ?", [$user['id']]);
                $user['status'] = 'resigned';
            }
        }

        // Specific error messages per status
        if ($user['status'] === 'terminated') {
            Response::error('This employee has been terminated', 403);
        }
        if ($user['status'] === 'resigned') {
            Response::error('This employee has been resigned', 403);
        }
        // Suspended employees CAN login (read-only access)

        $token = JWT::encode([
            'user_id' => $user['id'],
            'role' => $user['role'],
            'national_id' => $user['national_id']
        ]);

        unset($user['password_hash']);

        Response::success([
            'token' => $token,
            'user' => $user
        ], 'Login successful');
    }

    public static function getProfile() {
        require_once __DIR__ . '/../middleware/auth.php';
        $currentUser = Auth::authenticate();

        $db = Database::getInstance();
        $user = $db->fetch(
            "SELECT id, national_id, full_name, email, date_of_birth, phone, department, position, employment_start_date, role, status, resignation_date, resignation_notes, resignation_submitted_at, created_at FROM users WHERE id = ?",
            [$currentUser['id']]
        );

        if (!$user) {
            Response::notFound('User not found');
        }

        $startDate = new DateTime($user['employment_start_date']);
        $now = new DateTime();
        $interval = $startDate->diff($now);
        $user['tenure'] = [
            'years' => $interval->y,
            'months' => $interval->m,
            'days' => $interval->d,
            'formatted' => $interval->y . ' years, ' . $interval->m . ' months, ' . $interval->d . ' days'
        ];

        Response::success($user);
    }
}
