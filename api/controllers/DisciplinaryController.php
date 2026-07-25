<?php
/**
 * Disciplinary Actions Controller
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/Response.php';

class DisciplinaryController {

    // HR: Log a disciplinary action
    public static function create() {
        require_once __DIR__ . '/../middleware/auth.php';
        $admin = Auth::requireAdmin();

        $input = json_decode(file_get_contents('php://input'), true);

        if (empty($input['user_id'])) Response::error('Employee ID is required');
        if (empty($input['action_type']) || !in_array($input['action_type'], ['first_warning', 'second_warning', 'final_warning', 'termination'])) {
            Response::error('Valid action type is required');
        }
        if (empty($input['reason'])) Response::error('Reason is required');

        $db = Database::getInstance();

        // Verify employee exists
        $employee = $db->fetch("SELECT id, full_name, status FROM users WHERE id = ?", [$input['user_id']]);
        if (!$employee) {
            Response::notFound('Employee not found');
        }

        // Validate escalation order
        $latestAction = $db->fetch(
            "SELECT action_type FROM disciplinary_actions WHERE user_id = ? ORDER BY action_date DESC LIMIT 1",
            [$input['user_id']]
        );

        $actionOrder = ['first_warning' => 1, 'second_warning' => 2, 'final_warning' => 3, 'termination' => 4];
        $requestedLevel = $actionOrder[$input['action_type']];

        if ($latestAction) {
            $currentLevel = $actionOrder[$latestAction['action_type']] ?? 0;
            if ($requestedLevel <= $currentLevel) {
                Response::error("Cannot issue a {$input['action_type']} when employee already has a {$latestAction['action_type']}. Must escalate.");
            }
        }

        $actionId = $db->insert(
            "INSERT INTO disciplinary_actions (user_id, admin_id, action_type, reason) VALUES (?, ?, ?, ?)",
            [$input['user_id'], $admin['id'], $input['action_type'], $input['reason']]
        );

        // If termination, disable the employee's account
        if ($input['action_type'] === 'termination') {
            $db->update("UPDATE users SET status = 'terminated' WHERE id = ?", [$input['user_id']]);
        }

        $action = $db->fetch(
            "SELECT da.*, u.full_name as admin_name 
             FROM disciplinary_actions da 
             JOIN users u ON da.admin_id = u.id 
             WHERE da.id = ?",
            [$actionId]
        );

        $message = 'Disciplinary action recorded';
        if ($input['action_type'] === 'termination') {
            $message = 'Employee has been terminated and their account has been deactivated';
        }

        Response::success($action, $message, 201);
    }

    // Employee: Get own disciplinary actions
    public static function myRecord() {
        require_once __DIR__ . '/../middleware/auth.php';
        $user = Auth::requireEmployee();

        $db = Database::getInstance();
        $actions = $db->fetchAll(
            "SELECT da.*, u.full_name as admin_name 
             FROM disciplinary_actions da 
             JOIN users u ON da.admin_id = u.id 
             WHERE da.user_id = ? 
             ORDER BY da.action_date DESC",
            [$user['id']]
        );

        Response::success($actions);
    }

    // HR: Get all disciplinary actions for an employee
    public static function byEmployee($userId) {
        require_once __DIR__ . '/../middleware/auth.php';
        Auth::requireAdmin();

        $db = Database::getInstance();
        $actions = $db->fetchAll(
            "SELECT da.*, u.full_name as admin_name 
             FROM disciplinary_actions da 
             JOIN users u ON da.admin_id = u.id 
             WHERE da.user_id = ? 
             ORDER BY da.action_date DESC",
            [$userId]
        );

        Response::success($actions);
    }

    // HR: Get all disciplinary actions
    public static function listAll() {
        require_once __DIR__ . '/../middleware/auth.php';
        Auth::requireAdmin();

        $db = Database::getInstance();
        $input = $_GET;

        $where = "1=1";
        $params = [];

        if (!empty($input['action_type'])) {
            $where .= " AND da.action_type = ?";
            $params[] = $input['action_type'];
        }

        if (!empty($input['user_id'])) {
            $where .= " AND da.user_id = ?";
            $params[] = $input['user_id'];
        }

        if (!empty($input['employee_search'])) {
            $search = '%' . $input['employee_search'] . '%';
            $where .= " AND (emp.full_name LIKE ? OR emp.national_id LIKE ?)";
            $params[] = $search;
            $params[] = $search;
        }

        $actions = $db->fetchAll(
            "SELECT da.*, 
                    emp.full_name as employee_name, emp.national_id as employee_national_id, emp.department,
                    u.full_name as admin_name 
             FROM disciplinary_actions da 
             JOIN users emp ON da.user_id = emp.id 
             JOIN users u ON da.admin_id = u.id 
             WHERE $where 
             ORDER BY da.action_date DESC",
            $params
        );

        Response::success($actions);
    }

    // HR: Delete a disciplinary action (only if no higher escalation exists)
    public static function delete($id) {
        require_once __DIR__ . '/../middleware/auth.php';
        Auth::requireAdmin();

        $db = Database::getInstance();
        $action = $db->fetch("SELECT * FROM disciplinary_actions WHERE id = ?", [$id]);
        if (!$action) {
            Response::notFound('Disciplinary action not found');
        }

        // Only allow deleting the latest action and only warnings (not terminations)
        $latestAction = $db->fetch(
            "SELECT id, action_type FROM disciplinary_actions WHERE user_id = ? ORDER BY action_date DESC LIMIT 1",
            [$action['user_id']]
        );

        if ($latestAction['id'] != $id) {
            Response::error('Can only delete the most recent disciplinary action');
        }

        if ($action['action_type'] === 'termination') {
            Response::error('Cannot delete a termination record');
        }

        $db->update("DELETE FROM disciplinary_actions WHERE id = ?", [$id]);
        Response::success(null, 'Disciplinary action deleted');
    }
}
