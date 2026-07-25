<?php
/**
 * Resignation Controller
 * Handles employee self-resignation with 30-day notice period
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/Response.php';

class ResignationController {

    // Employee: Submit resignation
    public static function submit() {
        require_once __DIR__ . '/../middleware/auth.php';
        $user = Auth::requireActiveEmployee();

        $db = Database::getInstance();

        // Check if already has a pending resignation
        $existing = $db->fetch(
            "SELECT id FROM users WHERE id = ? AND resignation_date IS NOT NULL AND status = 'active'",
            [$user['id']]
        );
        if ($existing && $existing['resignation_date'] !== null) {
            Response::error('You already have a pending resignation. You cannot submit another one.');
        }

        $input = json_decode(file_get_contents('php://input'), true);

        if (empty($input['resignation_date'])) {
            Response::error('Resignation date is required');
        }

        $resignationDate = new DateTime($input['resignation_date']);
        $minDate = new DateTime('+30 days');
        $minDate->setTime(0, 0, 0);

        if ($resignationDate < $minDate) {
            Response::error('Resignation date must be at least 30 days from today. Earliest allowed: ' . $minDate->format('Y-m-d'));
        }

        $notes = trim($input['notes'] ?? '');

        $db->update(
            "UPDATE users SET resignation_date = ?, resignation_notes = ?, resignation_submitted_at = NOW() WHERE id = ?",
            [$input['resignation_date'], $notes, $user['id']]
        );

        Response::success([
            'resignation_date' => $input['resignation_date'],
            'notes' => $notes,
            'submitted_at' => date('Y-m-d H:i:s'),
            'days_remaining' => (new DateTime())->diff($resignationDate)->days
        ], 'Resignation submitted successfully. Your access will be disabled on ' . $resignationDate->format('F j, Y'));
    }

    // Employee: Cancel pending resignation
    public static function cancel() {
        require_once __DIR__ . '/../middleware/auth.php';
        $user = Auth::requireActiveEmployee();

        $db = Database::getInstance();

        $employee = $db->fetch(
            "SELECT resignation_date FROM users WHERE id = ? AND resignation_date IS NOT NULL",
            [$user['id']]
        );

        if (!$employee) {
            Response::error('No pending resignation found');
        }

        $db->update(
            "UPDATE users SET resignation_date = NULL, resignation_notes = NULL, resignation_submitted_at = NULL WHERE id = ?",
            [$user['id']]
        );

        Response::success(null, 'Resignation cancelled successfully');
    }

    // Employee: Get own resignation status
    public static function status() {
        require_once __DIR__ . '/../middleware/auth.php';
        $user = Auth::authenticate();

        $db = Database::getInstance();
        $employee = $db->fetch(
            "SELECT resignation_date, resignation_notes, resignation_submitted_at FROM users WHERE id = ?",
            [$user['id']]
        );

        $hasResignation = $employee && $employee['resignation_date'] !== null;
        $daysRemaining = 0;

        if ($hasResignation) {
            $resignDate = new DateTime($employee['resignation_date']);
            $today = new DateTime();
            $daysRemaining = max(0, $today->diff($resignDate)->days);
        }

        Response::success([
            'has_resignation' => $hasResignation,
            'resignation_date' => $employee['resignation_date'] ?? null,
            'resignation_notes' => $employee['resignation_notes'] ?? null,
            'resignation_submitted_at' => $employee['resignation_submitted_at'] ?? null,
            'days_remaining' => $daysRemaining,
            'status' => $user['status']
        ]);
    }
}
