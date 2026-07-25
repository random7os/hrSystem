<?php
/**
 * Leave Management Controller
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/Response.php';

class LeaveController {

    // Employee: Get own leave balance
    public static function getBalance() {
        require_once __DIR__ . '/../middleware/auth.php';
        $user = Auth::requireEmployee();

        $db = Database::getInstance();
        $year = intval($_GET['year'] ?? date('Y'));

        $balance = $db->fetch(
            "SELECT * FROM leave_balances WHERE user_id = ? AND year = ?",
            [$user['id'], $year]
        );

        if (!$balance) {
            $balance = [
                'annual_leave_total' => 21,
                'annual_leave_used' => 0,
                'sick_leave_total' => 14,
                'sick_leave_used' => 0,
                'annual_leave_remaining' => 21,
                'sick_leave_remaining' => 14
            ];
        } else {
            $balance['annual_leave_remaining'] = $balance['annual_leave_total'] - $balance['annual_leave_used'];
            $balance['sick_leave_remaining'] = $balance['sick_leave_total'] - $balance['sick_leave_used'];
        }

        Response::success($balance);
    }

    // Employee: Submit leave request
    public static function submitRequest() {
        require_once __DIR__ . '/../middleware/auth.php';
        $user = Auth::requireActiveEmployee();

        $input = json_decode(file_get_contents('php://input'), true);

        if (empty($input['leave_type']) || !in_array($input['leave_type'], ['annual', 'sick'])) {
            Response::error('Valid leave type is required (annual/sick)');
        }
        if (empty($input['start_date'])) Response::error('Start date is required');
        if (empty($input['end_date'])) Response::error('End date is required');

        $startDate = new DateTime($input['start_date']);
        $endDate = new DateTime($input['end_date']);

        if ($endDate < $startDate) {
            Response::error('End date must be after start date');
        }

        // Calculate total days (excluding weekends)
        $totalDays = 0;
        $current = clone $startDate;
        while ($current <= $endDate) {
            $dayOfWeek = $current->format('N');
            if ($dayOfWeek < 6) { // Monday=1 to Friday=5
                $totalDays++;
            }
            $current->modify('+1 day');
        }

        if ($totalDays <= 0) {
            Response::error('Leave period must include at least one working day');
        }

        $db = Database::getInstance();

        // Check for overlapping leave requests
        $overlap = $db->fetch(
            "SELECT id FROM leave_requests 
             WHERE user_id = ? AND status IN ('pending', 'approved') 
             AND start_date <= ? AND end_date >= ?",
            [$user['id'], $input['end_date'], $input['start_date']]
        );

        if ($overlap) {
            Response::error('You already have a leave request overlapping with these dates');
        }

        // Check balance
        $year = $startDate->format('Y');
        $balance = $db->fetch(
            "SELECT * FROM leave_balances WHERE user_id = ? AND year = ?",
            [$user['id'], $year]
        );

        if (!$balance) {
            // Create balance record
            $db->insert(
                "INSERT INTO leave_balances (user_id, year, annual_leave_total, annual_leave_used, sick_leave_total, sick_leave_used) VALUES (?, ?, 21, 0, 14, 0)",
                [$user['id'], $year]
            );
            $balance = $db->fetch("SELECT * FROM leave_balances WHERE user_id = ? AND year = ?", [$user['id'], $year]);
        }

        $typeKey = $input['leave_type'] . '_leave';
        $usedKey = $typeKey . '_used';
        $totalKey = $typeKey . '_total';
        $remaining = $balance[$totalKey] - $balance[$usedKey];

        if ($totalDays > $remaining) {
            Response::error("Insufficient {$input['leave_type']} leave balance. Available: {$remaining} days, Requested: {$totalDays} days");
        }

        $requestId = $db->insert(
            "INSERT INTO leave_requests (user_id, leave_type, start_date, end_date, total_days, reason, status)
             VALUES (?, ?, ?, ?, ?, ?, 'pending')",
            [
                $user['id'],
                $input['leave_type'],
                $input['start_date'],
                $input['end_date'],
                $totalDays,
                $input['reason'] ?? ''
            ]
        );

        Response::success([
            'id' => $requestId,
            'leave_type' => $input['leave_type'],
            'start_date' => $input['start_date'],
            'end_date' => $input['end_date'],
            'total_days' => $totalDays,
            'status' => 'pending'
        ], 'Leave request submitted successfully', 201);
    }

    // Employee: Get own leave requests
    public static function myRequests() {
        require_once __DIR__ . '/../middleware/auth.php';
        $user = Auth::requireEmployee();

        $db = Database::getInstance();
        $requests = $db->fetchAll(
            "SELECT lr.*, u.full_name as reviewed_by_name 
             FROM leave_requests lr 
             LEFT JOIN users u ON lr.reviewed_by = u.id 
             WHERE lr.user_id = ? 
             ORDER BY lr.created_at DESC",
            [$user['id']]
        );

        Response::success($requests);
    }

    // Employee: Cancel pending leave request
    public static function cancelRequest($id) {
        require_once __DIR__ . '/../middleware/auth.php';
        $user = Auth::requireActiveEmployee();

        $db = Database::getInstance();
        $request = $db->fetch(
            "SELECT id, status FROM leave_requests WHERE id = ? AND user_id = ?",
            [$id, $user['id']]
        );

        if (!$request) {
            Response::notFound('Leave request not found');
        }

        if ($request['status'] !== 'pending') {
            Response::error('Only pending requests can be cancelled');
        }

        $db->update("UPDATE leave_requests SET status = 'rejected', rejection_reason = 'Cancelled by employee' WHERE id = ?", [$id]);
        Response::success(null, 'Leave request cancelled');
    }

    // HR: Get pending leave requests
    public static function pendingApprovals() {
        require_once __DIR__ . '/../middleware/auth.php';
        Auth::requireAdmin();

        $db = Database::getInstance();

        $requests = $db->fetchAll(
            "SELECT lr.*, u.full_name as employee_name, u.national_id, u.department, u.position
             FROM leave_requests lr 
             JOIN users u ON lr.user_id = u.id 
             WHERE lr.status = 'pending' 
             ORDER BY lr.created_at ASC"
        );

        Response::success($requests);
    }

    // HR: Get all leave requests with filters
    public static function listAll() {
        require_once __DIR__ . '/../middleware/auth.php';
        Auth::requireAdmin();

        $db = Database::getInstance();
        $input = $_GET;

        $where = "1=1";
        $params = [];

        if (!empty($input['status'])) {
            $where .= " AND lr.status = ?";
            $params[] = $input['status'];
        }

        if (!empty($input['leave_type'])) {
            $where .= " AND lr.leave_type = ?";
            $params[] = $input['leave_type'];
        }

        if (!empty($input['user_id'])) {
            $where .= " AND lr.user_id = ?";
            $params[] = $input['user_id'];
        }

        if (!empty($input['employee_search'])) {
            $search = '%' . $input['employee_search'] . '%';
            $where .= " AND (u.full_name LIKE ? OR u.national_id LIKE ?)";
            $params[] = $search;
            $params[] = $search;
        }

        if (!empty($input['date_from'])) {
            $where .= " AND lr.start_date >= ?";
            $params[] = $input['date_from'];
        }

        if (!empty($input['date_to'])) {
            $where .= " AND lr.end_date <= ?";
            $params[] = $input['date_to'];
        }

        $requests = $db->fetchAll(
            "SELECT lr.*, u.full_name as employee_name, u.national_id, u.department, u.position,
                    rev.full_name as reviewed_by_name
             FROM leave_requests lr 
             JOIN users u ON lr.user_id = u.id 
             LEFT JOIN users rev ON lr.reviewed_by = rev.id
             WHERE $where 
             ORDER BY lr.created_at DESC",
            $params
        );

        Response::success($requests);
    }

    // HR: Approve/Reject leave request
    public static function reviewRequest($id) {
        require_once __DIR__ . '/../middleware/auth.php';
        $admin = Auth::requireAdmin();

        $input = json_decode(file_get_contents('php://input'), true);

        if (empty($input['action']) || !in_array($input['action'], ['approve', 'reject'])) {
            Response::error('Action must be approve or reject');
        }

        $db = Database::getInstance();
        $request = $db->fetch(
            "SELECT lr.*, u.full_name 
             FROM leave_requests lr 
             JOIN users u ON lr.user_id = u.id 
             WHERE lr.id = ?",
            [$id]
        );

        if (!$request) {
            Response::notFound('Leave request not found');
        }

        if ($request['status'] !== 'pending') {
            Response::error('This request has already been ' . $request['status']);
        }

        $newStatus = $input['action'] === 'approve' ? 'approved' : 'rejected';

        $db->update(
            "UPDATE leave_requests SET status = ?, reviewed_by = ?, reviewed_at = NOW(), rejection_reason = ? WHERE id = ?",
            [$newStatus, $admin['id'], $input['rejection_reason'] ?? null, $id]
        );

        // If approved, deduct from balance
        if ($newStatus === 'approved') {
            $year = date('Y', strtotime($request['start_date']));
            $balance = $db->fetch(
                "SELECT * FROM leave_balances WHERE user_id = ? AND year = ?",
                [$request['user_id'], $year]
            );

            if ($balance) {
                $usedKey = $request['leave_type'] . '_leave_used';
                $db->update(
                    "UPDATE leave_balances SET $usedKey = $usedKey + ? WHERE id = ?",
                    [$request['total_days'], $balance['id']]
                );
            }
        }

        Response::success(null, 'Leave request ' . $newStatus . ' successfully');
    }

    // HR: Get all leave balances
    public static function allBalances() {
        require_once __DIR__ . '/../middleware/auth.php';
        Auth::requireAdmin();

        $db = Database::getInstance();
        $year = intval($_GET['year'] ?? date('Y'));

        $balances = $db->fetchAll(
            "SELECT lb.*, u.full_name, u.national_id, u.department
             FROM leave_balances lb 
             JOIN users u ON lb.user_id = u.id 
             WHERE lb.year = ? AND u.status = 'active'
             ORDER BY u.full_name ASC",
            [$year]
        );

        Response::success($balances);
    }
}
