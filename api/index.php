<?php
/**
 * API Router - Single Entry Point
 */

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/Response.php';
require_once __DIR__ . '/helpers/JWT.php';
require_once __DIR__ . '/middleware/auth.php';

// Load controllers
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/controllers/EmployeeController.php';
require_once __DIR__ . '/controllers/AttendanceController.php';
require_once __DIR__ . '/controllers/LeaveController.php';
require_once __DIR__ . '/controllers/DisciplinaryController.php';
require_once __DIR__ . '/controllers/ResignationController.php';

// Parse the request - supports PATH_INFO, query param, and direct URI
$method = $_SERVER['REQUEST_METHOD'];

// Try PATH_INFO first (e.g., /api.php/auth/login)
$uri = '';
if (!empty($_SERVER['PATH_INFO'])) {
    $uri = $_SERVER['PATH_INFO'];
} elseif (!empty($_SERVER['QUERY_STRING']) && preg_match('/route=([^&]+)/', $_SERVER['QUERY_STRING'], $m)) {
    // Query param fallback: ?route=auth/login
    $uri = '/' . $m[1];
} else {
    // Fall back to REQUEST_URI
    $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
}

$uri = rtrim($uri, '/');

// Remove /api prefix if present
if (strpos($uri, '/api') === 0) {
    $uri = substr($uri, 4);
}
// Remove /api.php prefix if present
if (strpos($uri, '/api.php') === 0) {
    $uri = substr($uri, 8);
}

// Route matching
try {
    // Auth routes
    if ($uri === '/auth/login' && $method === 'POST') {
        AuthController::login();
    }
    elseif ($uri === '/auth/profile' && $method === 'GET') {
        AuthController::getProfile();
    }
    // Employee management (HR)
    elseif ($uri === '/employees' && $method === 'GET') {
        EmployeeController::list();
    }
    elseif ($uri === '/employees' && $method === 'POST') {
        EmployeeController::create();
    }
    elseif ($uri === '/employees/departments' && $method === 'GET') {
        EmployeeController::getDepartments();
    }
    elseif (preg_match('#^/employees/(\d+)$#', $uri, $m) && $method === 'GET') {
        EmployeeController::get($m[1]);
    }
    elseif (preg_match('#^/employees/(\d+)$#', $uri, $m) && $method === 'PUT') {
        EmployeeController::update($m[1]);
    }
    elseif (preg_match('#^/employees/(\d+)$#', $uri, $m) && $method === 'DELETE') {
        EmployeeController::delete($m[1]);
    }
    elseif (preg_match('#^/employees/(\d+)/status$#', $uri, $m) && $method === 'PUT') {
        EmployeeController::changeStatus($m[1]);
    }
    elseif (preg_match('#^/employees/(\d+)/reactivate$#', $uri, $m) && $method === 'PUT') {
        EmployeeController::reactivate($m[1]);
    }
    // Attendance
    elseif ($uri === '/attendance/punch-in' && $method === 'POST') {
        AttendanceController::punchIn();
    }
    elseif ($uri === '/attendance/punch-out' && $method === 'POST') {
        AttendanceController::punchOut();
    }
    elseif ($uri === '/attendance/status' && $method === 'GET') {
        AttendanceController::getStatus();
    }
    elseif ($uri === '/attendance/my-history' && $method === 'GET') {
        AttendanceController::myHistory();
    }
    elseif ($uri === '/attendance/logs' && $method === 'GET') {
        AttendanceController::listLogs();
    }
    elseif ($uri === '/attendance/export' && $method === 'GET') {
        AttendanceController::export();
    }
    // Leave management
    elseif ($uri === '/leave/balance' && $method === 'GET') {
        LeaveController::getBalance();
    }
    elseif ($uri === '/leave/request' && $method === 'POST') {
        LeaveController::submitRequest();
    }
    elseif ($uri === '/leave/my-requests' && $method === 'GET') {
        LeaveController::myRequests();
    }
    elseif (preg_match('#^/leave/request/(\d+)/cancel$#', $uri, $m) && $method === 'POST') {
        LeaveController::cancelRequest($m[1]);
    }
    elseif ($uri === '/leave/pending' && $method === 'GET') {
        LeaveController::pendingApprovals();
    }
    elseif ($uri === '/leave/all' && $method === 'GET') {
        LeaveController::listAll();
    }
    elseif (preg_match('#^/leave/request/(\d+)/review$#', $uri, $m) && $method === 'POST') {
        LeaveController::reviewRequest($m[1]);
    }
    elseif ($uri === '/leave/balances' && $method === 'GET') {
        LeaveController::allBalances();
    }
    // Disciplinary actions
    elseif ($uri === '/disciplinary' && $method === 'POST') {
        DisciplinaryController::create();
    }
    elseif ($uri === '/disciplinary' && $method === 'GET') {
        DisciplinaryController::listAll();
    }
    elseif ($uri === '/disciplinary/my-record' && $method === 'GET') {
        DisciplinaryController::myRecord();
    }
    elseif (preg_match('#^/disciplinary/employee/(\d+)$#', $uri, $m) && $method === 'GET') {
        DisciplinaryController::byEmployee($m[1]);
    }
    elseif (preg_match('#^/disciplinary/(\d+)$#', $uri, $m) && $method === 'DELETE') {
        DisciplinaryController::delete($m[1]);
    }
    // Resignation
    elseif ($uri === '/resignation' && $method === 'POST') {
        ResignationController::submit();
    }
    elseif ($uri === '/resignation/submit' && $method === 'POST') {
        ResignationController::submit();
    }
    elseif ($uri === '/resignation/cancel' && $method === 'POST') {
        ResignationController::cancel();
    }
    elseif ($uri === '/resignation/status' && $method === 'GET') {
        ResignationController::status();
    }
    else {
        Response::error('Endpoint not found', 404);
    }
} catch (Exception $e) {
    error_log('API Error: ' . $e->getMessage());
    Response::error('Internal server error', 500);
}
