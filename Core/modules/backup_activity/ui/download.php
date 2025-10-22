<?php
$root = dirname(dirname(dirname(__FILE__)));
require_once $root.'/../includes/utils.php';
require_once $root.'/../config/db.php';
require_once $root.'/../includes/auth.php';
require_once $root.'/../includes/modules_runtime.php';
require_login();

if (!can('manage_modules')) { http_response_code(403); echo "Forbidden"; exit; }
$run_id = (int)($_GET['run_id'] ?? 0);
$type = $_GET['type'] ?? 'zip'; // 'zip' or 'sql'
if ($run_id<=0) { http_response_code(400); echo "Missing run_id"; exit; }
if (!(isset($_SESSION['backup_otp_ok']['download'][$run_id]) && time() < $_SESSION['backup_otp_ok']['download'][$run_id])) {
  $redir = '/modules/backup_activity/ui/otp.php?run_id='.$run_id.'&action=download';
  if ($type==='sql') $redir .= '&type=sql';
  header('Location: '.$redir); exit;
}
$run = $pdo->prepare("SELECT * FROM backup_run WHERE id=?"); $run->execute([$run_id]); $run=$run->fetch();
if (!$run) { http_response_code(404); echo "Run not found"; exit; }

if ($type === 'sql') {
  if (empty($run['sql_path'])) { http_response_code(404); echo "SQL file not available for this run"; exit; }
  $abs = $root . '/..' . $run['sql_path'];
  if (!is_file($abs)) { http_response_code(404); echo "SQL file missing"; exit; }
  header('Content-Type: application/sql');
  header('Content-Disposition: attachment; filename="'.basename($abs).'"');
  header('Content-Length: '.filesize($abs));
  readfile($abs); exit;
} else {
  if (empty($run['archive_path'])) { http_response_code(404); echo "Archive not available for this run"; exit; }
  $abs = $root . '/..' . $run['archive_path'];
  if (!is_file($abs)) { http_response_code(404); echo "Archive missing"; exit; }
  header('Content-Type: application/zip');
  header('Content-Disposition: attachment; filename="'.basename($abs).'"');
  header('Content-Length: '.filesize($abs));
  readfile($abs); exit;
}
