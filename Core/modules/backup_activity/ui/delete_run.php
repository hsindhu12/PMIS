<?php
$root = dirname(dirname(dirname(__FILE__)));
require_once $root.'/../includes/utils.php';
require_once $root.'/../config/db.php';
require_once $root.'/../includes/auth.php';
require_once $root.'/../includes/modules_runtime.php';
require_login();

if (!can('manage_modules')) { http_response_code(403); echo "Forbidden"; exit; }
$run_id = (int)($_GET['run_id'] ?? 0);
if ($run_id<=0) { http_response_code(400); echo "Missing run_id"; exit; }
if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); echo "Method not allowed"; exit; }

try { csrf_check(); } catch (Throwable $e) { if (!in_array(current_user_role(), ['superadmin','admin'])) { http_response_code(400); echo "Bad request"; exit; } }

$run = $pdo->prepare("SELECT * FROM backup_run WHERE id=?"); $run->execute([$run_id]); $run=$run->fetch(PDO::FETCH_ASSOC);
if (!$run) { header("Location: /modules/backup_activity/ui/index.php"); exit; }
$job_id = (int)$run['job_id'];
$projectRoot = realpath($root . '/..');

$targets = [];
if (!empty($run['archive_path'])) $targets[] = $projectRoot . $run['archive_path'];
if (!empty($run['sql_path'])) $targets[] = $projectRoot . $run['sql_path'];
if (empty($run['archive_path']) && !empty($run['sql_path'])) {
  $runDir = $projectRoot . preg_replace('#/database_[^/]+\.sql$#','', $run['sql_path']);
  foreach (glob($runDir.'/backup_*.*') ?: [] as $f) { if (preg_match('#\.(zip|tar\.gz)$#', $f)) $targets[] = $f; }
}
foreach ($targets as $t) { if (is_file($t)) @unlink($t); }

$runDir = null;
if (!empty($run['archive_path'])) $runDir = $projectRoot . preg_replace('#/(backup_[^/]+\.(zip|tar\.gz))$#','', $run['archive_path']);
elseif (!empty($run['sql_path'])) $runDir = $projectRoot . preg_replace('#/database_[^/]+\.sql$#','', $run['sql_path']);
if ($runDir && is_dir($runDir)) {
  foreach (array_diff(scandir($runDir), ['.','..']) as $f) { @unlink($runDir . '/' . $f); }
  @rmdir($runDir);
  $jobDir = dirname($runDir);
  if (is_dir($jobDir)) {
    $left = array_values(array_filter(scandir($jobDir), function($f){ return !in_array($f, ['.','..']); }));
    if (count($left) === 0) { @rmdir($jobDir); }
  }
}

$pdo->prepare("UPDATE backup_run SET archive_path=NULL, sql_path=NULL WHERE id=?")->execute([$run_id]);
header("Location: /modules/backup_activity/ui/view.php?id=".$job_id."&deleted=1");
exit;
