<?php
session_start();
require_once __DIR__.'/includes/utils.php';
require_once __DIR__.'/config/db.php';
require_once __DIR__.'/includes/auth.php';
require_login();

$pid = (int)($_POST['project_id'] ?? 0);
$back = $_POST['back'] ?? '/dashboard.php';

if ($pid > 0) {
  try {
    $stmt = $pdo->prepare("SELECT id FROM projects WHERE id=?");
    $stmt->execute([$pid]);
    if ($stmt->fetch()) {
      $_SESSION['current_project_id'] = $pid;
      $_SESSION['last_project_id'] = $pid;
    }
  } catch (Throwable $e) { /* ignore */ }
} else {
  unset($_SESSION['current_project_id']);
}

header("Location: " . (strpos($back, '/')===0 ? $back : '/dashboard.php'));
exit;
