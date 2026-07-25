<?php
/**
 * Employee Management Controller (HR Portal)
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/Response.php';

class EmployeeController {

    public static function list() {
        require_once __DIR__ . '/../middleware/auth.php';
        Auth::requireAdmin();

        $db = Database::getInstance();
        $input = $_GET;

        $where = "1=1";
        $params = [];

        if (!empty($input['search'])) {
            $search = '%' . $input['search'] . '%';
            $where .= " AND (full_name LIKE ? OR national_id LIKE ? OR email LIKE ? OR department LIKE ? OR position LIKE ?)";
            $params = array_merge($params, [$search, $search, $search, $search, $search]);
        }

        if (!empty($input['department'])) {
            $where .= " AND department = ?";
            $params[] = $input['department'];
        }

        if (!empty($input['status'])) {
            $where .= " AND status = ?";
            $params[] = $input['status'];
        }

        if (!empty($input['role'])) {
            $where .= " AND role = ?";
            $params[] = $input['role'];
        }

        $page = max(1, intval($input['page'] ?? 1));
        $limit = min(100, max(1, intval($input['limit'] ?? 20)));
        $offset = ($page - 1) * $limit;

        $countResult = $db->fetch("SELECT COUNT(*) as total FROM users WHERE $where", $params);
        $total = $countResult['total'];

        $params[] = $limit;
        $params[] = $offset;

        $employees = $db->fetchAll(
            "SELECT id, national_id, full_name, email, date_of_birth, phone, department, position, employment_start_date, role, status, resignation_date, created_at 
             FROM users WHERE $where ORDER BY full_name ASC LIMIT ? OFFSET ?",
            $params
        );

        // Calculate tenure for each employee
        $now = new DateTime();
        foreach ($employees as &$emp) {
            $startDate = new DateTime($emp['employment_start_date']);
            $interval = $startDate->diff($now);
            $emp['tenure'] = $interval->y . 'y ' . $interval->m . 'm ' . $interval->d . 'd';
        }

        Response::success([
            'employees' => $employees,
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'limit' => $limit,
                'pages' => ceil($total / $limit)
            ]
        ]);
    }

    public static function get($id) {
        require_once __DIR__ . '/../middleware/auth.php';
        Auth::requireAdmin();

        $db = Database::getInstance();
        $employee = $db->fetch(
            "SELECT id, national_id, full_name, email, date_of_birth, phone, department, position, employment_start_date, role, status, resignation_date, resignation_notes, resignation_submitted_at, created_at 
             FROM users WHERE id = ?",
            [$id]
        );

        if (!$employee) {
            Response::notFound('Employee not found');
        }

        // Calculate tenure
        $startDate = new DateTime($employee['employment_start_date']);
        $now = new DateTime();
        $interval = $startDate->diff($now);
        $employee['tenure'] = [
            'years' => $interval->y,
            'months' => $interval->m,
            'days' => $interval->d,
            'formatted' => $interval->y . ' years, ' . $interval->m . ' months, ' . $interval->d . ' days'
        ];

        // Get disciplinary actions
        $employee['disciplinary_actions'] = $db->fetchAll(
            "SELECT da.*, u.full_name as admin_name 
             FROM disciplinary_actions da 
             JOIN users u ON da.admin_id = u.id 
             WHERE da.user_id = ? 
             ORDER BY da.action_date DESC",
            [$id]
        );

        // Get leave balances
        $employee['leave_balance'] = $db->fetch(
            "SELECT * FROM leave_balances WHERE user_id = ? AND year = YEAR(CURDATE())",
            [$id]
        );

        Response::success($employee);
    }

    public static function create() {
        require_once __DIR__ . '/../middleware/auth.php';
        Auth::requireAdmin();

        $input = json_decode(file_get_contents('php://input'), true);

        // Validation
        $errors = self::validateEmployeeInput($input, true);
        if (!empty($errors)) {
            Response::error('Validation failed', 422, $errors);
        }

        $db = Database::getInstance();

        // Check unique national_id
        $existing = $db->fetch("SELECT id FROM users WHERE national_id = ?", [$input['national_id']]);
        if ($existing) {
            Response::error('National ID already exists', 422, ['national_id' => 'This National ID is already registered']);
        }

        // Check unique email
        $existing = $db->fetch("SELECT id FROM users WHERE email = ?", [$input['email']]);
        if ($existing) {
            Response::error('Email already exists', 422, ['email' => 'This email is already registered']);
        }

        // Default password is the national ID
        $defaultPassword = $input['national_id'];
        $passwordHash = password_hash($defaultPassword, PASSWORD_BCRYPT);

        $userId = $db->insert(
            "INSERT INTO users (national_id, full_name, email, password_hash, date_of_birth, phone, department, position, employment_start_date, role, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')",
            [
                $input['national_id'],
                $input['full_name'],
                $input['email'],
                $passwordHash,
                $input['date_of_birth'],
                $input['phone'] ?? '',
                $input['department'],
                $input['position'],
                $input['employment_start_date'],
                $input['role'] ?? 'employee'
            ]
        );

        // Create leave balance for current year
        $db->insert(
            "INSERT INTO leave_balances (user_id, year, annual_leave_total, annual_leave_used, sick_leave_total, sick_leave_used)
             VALUES (?, YEAR(CURDATE()), 21, 0, 14, 0)",
            [$userId]
        );

        $newEmployee = $db->fetch(
            "SELECT id, national_id, full_name, email, department, position, role, status FROM users WHERE id = ?",
            [$userId]
        );

        Response::success($newEmployee, 'Employee created successfully', 201);
    }

    public static function update($id) {
        require_once __DIR__ . '/../middleware/auth.php';
        Auth::requireAdmin();

        $input = json_decode(file_get_contents('php://input'), true);
        $db = Database::getInstance();

        $employee = $db->fetch("SELECT id FROM users WHERE id = ?", [$id]);
        if (!$employee) {
            Response::notFound('Employee not found');
        }

        $errors = self::validateEmployeeInput($input, false);
        if (!empty($errors)) {
            Response::error('Validation failed', 422, $errors);
        }

        // Check unique national_id (excluding current)
        if (!empty($input['national_id'])) {
            $existing = $db->fetch("SELECT id FROM users WHERE national_id = ? AND id != ?", [$input['national_id'], $id]);
            if ($existing) {
                Response::error('National ID already exists', 422, ['national_id' => 'This National ID is already registered']);
            }
        }

        // Check unique email (excluding current)
        if (!empty($input['email'])) {
            $existing = $db->fetch("SELECT id FROM users WHERE email = ? AND id != ?", [$input['email'], $id]);
            if ($existing) {
                Response::error('Email already exists', 422, ['email' => 'This email is already registered']);
            }
        }

        $fields = [];
        $params = [];
        $updatable = ['full_name', 'email', 'phone', 'department', 'position', 'date_of_birth', 'employment_start_date', 'role', 'status', 'national_id'];

        foreach ($updatable as $field) {
            if (isset($input[$field])) {
                $fields[] = "$field = ?";
                $params[] = $input[$field];
            }
        }

        if (empty($fields)) {
            Response::error('No fields to update');
        }

        $params[] = $id;
        $db->update("UPDATE users SET " . implode(', ', $fields) . " WHERE id = ?", $params);

        Response::success(null, 'Employee updated successfully');
    }

    public static function delete($id) {
        require_once __DIR__ . '/../middleware/auth.php';
        $currentUser = Auth::requireAdmin();

        if ($currentUser['id'] == $id) {
            Response::error('Cannot delete your own account');
        }

        $db = Database::getInstance();
        $employee = $db->fetch("SELECT id, role FROM users WHERE id = ?", [$id]);
        if (!$employee) {
            Response::notFound('Employee not found');
        }

        $db->update("DELETE FROM users WHERE id = ?", [$id]);
        Response::success(null, 'Employee deleted successfully');
    }

    public static function getDepartments() {
        require_once __DIR__ . '/../middleware/auth.php';
        Auth::authenticate();

        $db = Database::getInstance();
        $departments = $db->fetchAll("SELECT DISTINCT department FROM users ORDER BY department ASC");
        Response::success(array_column($departments, 'department'));
    }

    public static function changeStatus($id) {
        require_once __DIR__ . '/../middleware/auth.php';
        $admin = Auth::requireAdmin();

        if ($admin['id'] == $id) {
            Response::error('Cannot change your own status');
        }

        $input = json_decode(file_get_contents('php://input'), true);

        $validStatuses = ['terminated', 'resigned', 'suspended'];
        if (empty($input['status']) || !in_array($input['status'], $validStatuses)) {
            Response::error('Status must be one of: ' . implode(', ', $validStatuses));
        }
        if (empty($input['reason'])) {
            Response::error('Reason is required for status change');
        }

        $db = Database::getInstance();
        $employee = $db->fetch("SELECT id, full_name, status FROM users WHERE id = ?", [$id]);
        if (!$employee) {
            Response::notFound('Employee not found');
        }

        $newStatus = $input['status'];
        $db->update("UPDATE users SET status = ? WHERE id = ?", [$newStatus, $id]);

        $statusLabels = ['terminated' => 'Terminated', 'resigned' => 'Resigned', 'suspended' => 'Suspended'];

        $actionType = $newStatus === 'terminated' ? 'termination' : null;
        if ($actionType) {
            $db->insert(
                "INSERT INTO disciplinary_actions (user_id, admin_id, action_type, reason) VALUES (?, ?, ?, ?)",
                [$id, $admin['id'], $actionType, $input['reason']]
            );
        }

        Response::success([
            'id' => $id,
            'previous_status' => $employee['status'],
            'new_status' => $newStatus,
            'employee_name' => $employee['full_name']
        ], "{$employee['full_name']} has been {$statusLabels[$newStatus]}");
    }

    public static function reactivate($id) {
        require_once __DIR__ . '/../middleware/auth.php';
        Auth::requireAdmin();

        $db = Database::getInstance();
        $employee = $db->fetch("SELECT id, full_name, status FROM users WHERE id = ?", [$id]);
        if (!$employee) {
            Response::notFound('Employee not found');
        }

        if ($employee['status'] === 'active') {
            Response::error('Employee is already active');
        }

        $db->update("UPDATE users SET status = 'active', resignation_date = NULL, resignation_notes = NULL, resignation_submitted_at = NULL WHERE id = ?", [$id]);
        Response::success(null, "{$employee['full_name']} has been reactivated to active status");
    }

    private static function validateEmployeeInput($input, $isCreate) {
        $errors = [];

        if ($isCreate) {
            if (empty($input['national_id'])) {
                $errors['national_id'] = 'National ID is required';
            } elseif (!preg_match('/^[0-9]{14}$/', $input['national_id'])) {
                $errors['national_id'] = 'National ID must be exactly 14 numeric digits';
            }
            if (empty($input['full_name'])) $errors['full_name'] = 'Full name is required';
            if (empty($input['email'])) {
                $errors['email'] = 'Email is required';
            } elseif (!filter_var($input['email'], FILTER_VALIDATE_EMAIL)) {
                $errors['email'] = 'Invalid email format';
            }
            if (empty($input['date_of_birth'])) $errors['date_of_birth'] = 'Date of birth is required';
            if (empty($input['department'])) $errors['department'] = 'Department is required';
            if (empty($input['position'])) $errors['position'] = 'Position is required';
            if (empty($input['employment_start_date'])) $errors['employment_start_date'] = 'Employment start date is required';
        } else {
            if (isset($input['national_id']) && !preg_match('/^[0-9]{14}$/', $input['national_id'])) {
                $errors['national_id'] = 'National ID must be exactly 14 numeric digits';
            }
            if (isset($input['email']) && !filter_var($input['email'], FILTER_VALIDATE_EMAIL)) {
                $errors['email'] = 'Invalid email format';
            }
        }

        return $errors;
    }
}
