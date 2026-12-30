<?php
require_once __DIR__ . '/includes/init.php';
require_permission('settings');

$pdo = db();
$action = $_REQUEST['action'] ?? '';

if ($action === 'download') {
    $csrf = $_GET['csrf'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrf)) {
        die('Invalid security token.');
    }
    $filename = 'omnipos_backup_' . date('Ymd_His') . '.sql';
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    echo "-- OmniPOS Database Backup\n";
    echo "-- Generated: " . date('Y-m-d H:i:s') . "\n\n";
    echo "SET FOREIGN_KEY_CHECKS=0;\n";
    echo "SET NAMES utf8mb4;\n\n";

    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $tbl) {
        $create = $pdo->query("SHOW CREATE TABLE `$tbl`")->fetch();
        echo "DROP TABLE IF EXISTS `$tbl`;\n";
        echo $create['Create Table'] . ";\n\n";
        $rows = $pdo->query("SELECT * FROM `$tbl`")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $cols = array_map(fn($c) => "`$c`", array_keys($row));
            $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), array_values($row));
            echo "INSERT INTO `$tbl` (" . implode(',', $cols) . ") VALUES (" . implode(',', $vals) . ");\n";
        }
        echo "\n";
    }
    echo "SET FOREIGN_KEY_CHECKS=1;\n";
    log_activity('backup', 'settings', 'Downloaded SQL backup: ' . $filename);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'restore') {
    require_csrf();
    try {
        if (empty($_FILES['sql_file']['tmp_name'])) {
            throw new RuntimeException('Please choose an SQL file.');
        }
        $ext = strtolower(pathinfo($_FILES['sql_file']['name'], PATHINFO_EXTENSION));
        if ($ext !== 'sql') {
            throw new RuntimeException('Only .sql files are allowed.');
        }
        $sql = file_get_contents($_FILES['sql_file']['tmp_name']);
        if (!$sql) throw new RuntimeException('Backup file is empty.');
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0;');
        $pdo->exec($sql);
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1;');
        log_activity('restore', 'settings', 'Restored database from SQL backup');
        set_flash('success', 'Database restored successfully!');
    } catch (Throwable $e) {
        set_flash('danger', 'Restore failed: ' . $e->getMessage());
    }
    redirect('settings.php');
}

redirect('settings.php');
