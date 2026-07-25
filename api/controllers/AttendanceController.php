<?php
/**
 * Attendance Controller
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/Response.php';

class AttendanceController {

    // Employee: Punch In
    public static function punchIn() {
        require_once __DIR__ . '/../middleware/auth.php';
        $user = Auth::requireActiveEmployee();

        $db = Database::getInstance();
        $today = date('Y-m-d');
        $now = date('Y-m-d H:i:s');

        // Check if already punched in today and hasn't punched out
        $activeLog = $db->fetch(
            "SELECT id FROM attendance_logs WHERE user_id = ? AND date = ? AND punch_out IS NULL",
            [$user['id'], $today]
        );

        if ($activeLog) {
            Response::error('You are already punched in. Please punch out first.');
        }

        $logId = $db->insert(
            "INSERT INTO attendance_logs (user_id, punch_in, date) VALUES (?, ?, ?)",
            [$user['id'], $now, $today]
        );

        Response::success([
            'id' => $logId,
            'punch_in' => $now,
            'date' => $today
        ], 'Punched in successfully', 201);
    }

    // Employee: Punch Out
    public static function punchOut() {
        require_once __DIR__ . '/../middleware/auth.php';
        $user = Auth::requireActiveEmployee();

        $db = Database::getInstance();
        $today = date('Y-m-d');
        $now = date('Y-m-d H:i:s');

        $activeLog = $db->fetch(
            "SELECT id, punch_in FROM attendance_logs WHERE user_id = ? AND date = ? AND punch_out IS NULL",
            [$user['id'], $today]
        );

        if (!$activeLog) {
            Response::error('No active punch-in session found for today.');
        }

        $punchIn = new DateTime($activeLog['punch_in']);
        $punchOut = new DateTime($now);
        $diff = $punchIn->diff($punchOut);
        $totalHours = round($diff->h + $diff->i / 60 + $diff->s / 3600, 2);

        $db->update(
            "UPDATE attendance_logs SET punch_out = ?, total_hours = ? WHERE id = ?",
            [$now, $totalHours, $activeLog['id']]
        );

        Response::success([
            'id' => $activeLog['id'],
            'punch_in' => $activeLog['punch_in'],
            'punch_out' => $now,
            'total_hours' => $totalHours
        ], 'Punched out successfully');
    }

    // Employee: Get own current status
    public static function getStatus() {
        require_once __DIR__ . '/../middleware/auth.php';
        $user = Auth::requireEmployee();

        $db = Database::getInstance();
        $today = date('Y-m-d');

        $activeLog = $db->fetch(
            "SELECT id, punch_in FROM attendance_logs WHERE user_id = ? AND date = ? AND punch_out IS NULL",
            [$user['id'], $today]
        );

        // Get today's completed logs
        $todayLogs = $db->fetchAll(
            "SELECT id, punch_in, punch_out, total_hours FROM attendance_logs WHERE user_id = ? AND date = ? ORDER BY punch_in ASC",
            [$user['id'], $today]
        );

        // Get this month's summary
        $monthStart = date('Y-m-01');
        $monthSummary = $db->fetch(
            "SELECT COUNT(DISTINCT date) as days_worked, COALESCE(SUM(total_hours), 0) as total_hours 
             FROM attendance_logs WHERE user_id = ? AND date >= ? AND date <= ?",
            [$user['id'], $monthStart, $today]
        );

        Response::success([
            'is_punched_in' => $activeLog !== false,
            'active_session' => $activeLog ?: null,
            'today_logs' => $todayLogs,
            'month_summary' => $monthSummary
        ]);
    }

    // Employee: Get own full attendance history
    public static function myHistory() {
        require_once __DIR__ . '/../middleware/auth.php';
        $user = Auth::requireEmployee();

        $db = Database::getInstance();
        $input = $_GET;

        $where = "al.user_id = ?";
        $params = [$user['id']];

        if (!empty($input['date_from'])) {
            $where .= " AND al.date >= ?";
            $params[] = $input['date_from'];
        }

        if (!empty($input['date_to'])) {
            $where .= " AND al.date <= ?";
            $params[] = $input['date_to'];
        }

        $page = max(1, intval($input['page'] ?? 1));
        $limit = min(100, max(1, intval($input['limit'] ?? 30)));
        $offset = ($page - 1) * $limit;

        $countResult = $db->fetch("SELECT COUNT(*) as total FROM attendance_logs al WHERE $where", $params);
        $total = $countResult['total'];

        $params[] = $limit;
        $params[] = $offset;

        $logs = $db->fetchAll(
            "SELECT al.id, al.punch_in, al.punch_out, al.date, al.total_hours
             FROM attendance_logs al
             WHERE $where
             ORDER BY al.date DESC, al.punch_in DESC
             LIMIT ? OFFSET ?",
            $params
        );

        Response::success([
            'logs' => $logs,
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'limit' => $limit,
                'pages' => ceil($total / $limit)
            ]
        ]);
    }

    // HR: Get all attendance logs with filters
    public static function listLogs() {
        require_once __DIR__ . '/../middleware/auth.php';
        Auth::requireAdmin();

        $db = Database::getInstance();
        $input = $_GET;

        $where = "1=1";
        $params = [];

        if (!empty($input['user_id'])) {
            $where .= " AND al.user_id = ?";
            $params[] = $input['user_id'];
        }

        if (!empty($input['employee_search'])) {
            $search = '%' . $input['employee_search'] . '%';
            $where .= " AND (u.full_name LIKE ? OR u.national_id LIKE ?)";
            $params[] = $search;
            $params[] = $search;
        }

        if (!empty($input['date_from'])) {
            $where .= " AND al.date >= ?";
            $params[] = $input['date_from'];
        }

        if (!empty($input['date_to'])) {
            $where .= " AND al.date <= ?";
            $params[] = $input['date_to'];
        }

        if (!empty($input['date'])) {
            $where .= " AND al.date = ?";
            $params[] = $input['date'];
        }

        if (!empty($input['department'])) {
            $where .= " AND u.department = ?";
            $params[] = $input['department'];
        }

        $page = max(1, intval($input['page'] ?? 1));
        $limit = min(500, max(1, intval($input['limit'] ?? 50)));
        $offset = ($page - 1) * $limit;

        $countResult = $db->fetch(
            "SELECT COUNT(*) as total FROM attendance_logs al JOIN users u ON al.user_id = u.id WHERE $where",
            $params
        );
        $total = $countResult['total'];

        $params[] = $limit;
        $params[] = $offset;

        $logs = $db->fetchAll(
            "SELECT al.*, u.full_name, u.national_id, u.department, u.position
             FROM attendance_logs al 
             JOIN users u ON al.user_id = u.id 
             WHERE $where 
             ORDER BY al.date DESC, al.punch_in DESC 
             LIMIT ? OFFSET ?",
            $params
        );

        Response::success([
            'logs' => $logs,
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'limit' => $limit,
                'pages' => ceil($total / $limit)
            ]
        ]);
    }

    // HR: Export attendance logs as CSV
    public static function export() {
        require_once __DIR__ . '/../middleware/auth.php';
        Auth::requireAdmin();

        $db = Database::getInstance();
        $input = $_GET;

        $where = "1=1";
        $params = [];

        if (!empty($input['user_id'])) {
            $where .= " AND al.user_id = ?";
            $params[] = $input['user_id'];
        }

        if (!empty($input['date_from'])) {
            $where .= " AND al.date >= ?";
            $params[] = $input['date_from'];
        }

        if (!empty($input['date_to'])) {
            $where .= " AND al.date <= ?";
            $params[] = $input['date_to'];
        }

        if (!empty($input['department'])) {
            $where .= " AND u.department = ?";
            $params[] = $input['department'];
        }

        $logs = $db->fetchAll(
            "SELECT al.*, u.full_name, u.national_id, u.department, u.position
             FROM attendance_logs al 
             JOIN users u ON al.user_id = u.id 
             WHERE $where 
             ORDER BY al.date DESC, al.punch_in DESC",
            $params
        );

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=attendance_report_' . date('Y-m-d') . '.csv');

        $output = fopen('php://output', 'w');
        fputcsv($output, ['Employee Name', 'National ID', 'Department', 'Position', 'Date', 'Punch In', 'Punch Out', 'Total Hours']);

        foreach ($logs as $log) {
            fputcsv($output, [
                $log['full_name'],
                $log['national_id'],
                $log['department'],
                $log['position'],
                $log['date'],
                $log['punch_in'],
                $log['punch_out'] ?? 'Still Active',
                $log['total_hours']
            ]);
        }

        fclose($output);
        exit;
    }
}
