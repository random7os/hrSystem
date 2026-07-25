<?php
/**
 * Database Setup Script
 * Run this once to initialize the database and create the default admin account.
 * 
 * Access: http://localhost/hrSystem/setup.php
 * 
 * Default Admin Account:
 *   National ID: 10000000000001
 *   Password:    Admin@123
 */

$host = 'localhost';
$user = 'root';
$pass = '';

try {
    // Connect without database
    $pdo = new PDO("mysql:host=$host", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);

    echo "<h2>HR Management System - Setup</h2>";

    // Create database
    $pdo->exec("CREATE DATABASE IF NOT EXISTS hr_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    echo "<p style='color:green'>Database 'hr_system' created/verified.</p>";

    $pdo->exec("USE hr_system");

    // Create tables
    $schema = file_get_contents(__DIR__ . '/database/schema.sql');
    
    // Remove the CREATE DATABASE and USE statements and seed data
    $schema = preg_replace('/CREATE DATABASE.*?;/s', '', $schema);
    $schema = preg_replace('/USE hr_system;/s', '', $schema);
    $schema = preg_replace('/-- SEED DATA.*$/s', '', $schema);

    // Split by semicolons and execute each statement
    $statements = array_filter(array_map('trim', explode(';', $schema)));
    foreach ($statements as $stmt) {
        if (!empty($stmt) && !preg_match('/^--/', $stmt)) {
            try {
                $pdo->exec($stmt);
            } catch (PDOException $e) {
                echo "<p style='color:orange'>Table may already exist: " . $e->getMessage() . "</p>";
            }
        }
    }
    echo "<p style='color:green'>Tables created/verified.</p>";

    // Create admin user with proper password hash
    $adminPassword = password_hash('Admin@123', PASSWORD_BCRYPT);
    $adminDob = '1985-01-15';
    $adminStart = '2020-01-01';

    $stmt = $pdo->prepare("SELECT id FROM users WHERE national_id = ?");
    $stmt->execute(['10000000000001']);
    
    if (!$stmt->fetch()) {
        $stmt = $pdo->prepare("
            INSERT INTO users (national_id, full_name, email, password_hash, date_of_birth, phone, department, position, employment_start_date, role, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            '10000000000001',
            'System Administrator',
            'admin@hrsystem.com',
            $adminPassword,
            $adminDob,
            '+1234567890',
            'Human Resources',
            'HR Director',
            $adminStart,
            'admin',
            'active'
        ]);
        $adminId = $pdo->lastInsertId();

        // Create leave balance for admin
        $stmt = $pdo->prepare("INSERT INTO leave_balances (user_id, year, annual_leave_total, annual_leave_used, sick_leave_total, sick_leave_used) VALUES (?, YEAR(CURDATE()), 21, 0, 14, 0)");
        $stmt->execute([$adminId]);

        echo "<p style='color:green'>Admin account created successfully!</p>";
    } else {
        echo "<p style='color:blue'>Admin account already exists.</p>";
    }

    echo "<hr>";
    echo "<h3>Setup Complete!</h3>";
    echo "<p><a href='index.html'>Go to Login Page &rarr;</a></p>";
    echo "<h4>Default Admin Credentials:</h4>";
    echo "<ul>";
    echo "<li><strong>National ID:</strong> 10000000000001</li>";
    echo "<li><strong>Password:</strong> Admin@123</li>";
    echo "</ul>";

} catch (PDOException $e) {
    echo "<p style='color:red'>Error: " . $e->getMessage() . "</p>";
    echo "<p>Make sure MySQL is running in XAMPP.</p>";
}
