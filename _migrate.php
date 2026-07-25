<?php
$pdo = new PDO('mysql:host=localhost', 'root', '');
$pdo->exec('USE hr_system');
$pdo->exec("ALTER TABLE users ADD COLUMN resignation_date DATE DEFAULT NULL AFTER status");
$pdo->exec("ALTER TABLE users ADD COLUMN resignation_notes TEXT DEFAULT NULL AFTER resignation_date");
$pdo->exec("ALTER TABLE users ADD COLUMN resignation_submitted_at DATETIME DEFAULT NULL AFTER resignation_notes");
echo "Migration OK: added resignation_date, resignation_notes, resignation_submitted_at\n";
