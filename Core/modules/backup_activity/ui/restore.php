<?php
$root = dirname(dirname(dirname(__FILE__)));
require_once $root.'/../includes/utils.php';
require_once $root.'/../config/db.php';
require_once $root.'/../includes/auth.php';
require_once $root.'/../includes/modules_runtime.php';
require_login();
?><?php
$__health = ensure_module_ready($pdo, 'backup_activity', ['backup_job','backup_run','activity','backup_otp']);
$__note = '';
if (!$__health['ok']) { $__note = 'Module not fully installed. Missing: '.implode(', ', $__health['missing']).'. Use Install / Repair.'; }
?>
<?php
if (!can('manage_modules')) { http_response_code(403); echo "Forbidden"; exit; }
$run_id = (int)($_GET['run_id'] ?? 0);
if ($run_id<=0) { http_response_code(400); echo "Missing run_id"; exit; }
if (!(isset($_SESSION['backup_otp_ok']['restore'][$run_id]) && time() < $_SESSION['backup_otp_ok']['restore'][$run_id])) {
  header("Location: /modules/backup_activity/ui/otp.php?run_id=".$run_id."&action=restore"); exit;
}
$run = $pdo->prepare("SELECT * FROM backup_run WHERE id=?"); $run->execute([$run_id]); $run=$run->fetch();
$job = $pdo->prepare("SELECT * FROM backup_job WHERE id=?"); $job->execute([$run['job_id']]); $job=$job->fetch();
if (!$run || !$run['archive_path']) { http_response_code(404); echo "Archive not found"; exit; }

$err=null; $ok=null;
if ($_SERVER['REQUEST_METHOD']==='POST') {
  try { csrf_check();
    $do_files = isset($_POST['do_files']);
    $do_db    = isset($_POST['do_db']);
    if (!$do_files && !$do_db) throw new Exception('Select at least one restore scope.');
    $abs = $root . '/..' . $run['archive_path'];
    if (!is_file($abs)) throw new Exception('Archive file missing.');

    $zip = new ZipArchive();
    if ($zip->open($abs)!==TRUE) throw new Exception('Could not open archive.');

    if ($do_db) {
      $sql = $zip->getFromName('database.sql');
      if (!$sql) throw new Exception('database.sql not found in archive.');
      $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
      foreach (array_filter(array_map('trim', explode(";", $sql))) as $stmt) {
        if ($stmt==='') continue;
        try { $pdo->exec($stmt.';'); } catch (Throwable $e) { /* continue */ }
      }
      $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    }

    if ($do_files) {
      for ($i=0; $i<$zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        if ($name === 'database.sql') continue;
        $dest = $root . '/..' . '/' . ltrim($name,'/');
        if (strpos($dest, $root . '/../storage/backups') === 0) continue;
        $dir = dirname($dest);
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $stream = $zip->getStream($name);
        if ($stream) {
          $out = fopen($dest, 'wb');
          stream_copy_to_stream($stream, $out);
          fclose($out); fclose($stream);
        }
      }
    }
    $zip->close();
    $ok = 'Restore completed.';
  } catch (Throwable $e) { $err=$e->getMessage(); }
}

$page_title = "Restore — Run #".$run_id;
ob_start();
?>
<h1 class="text-2xl font-semibold mb-4"><?= htmlspecialchars($page_title) ?></h1>
<?php if ($err): ?><div class="mb-3 p-3 bg-red-50 text-red-700 border border-red-200 rounded"><?= htmlspecialchars($err) ?></div><?php endif; ?>
<?php if ($ok): ?><div class="mb-3 p-3 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded"><?= htmlspecialchars($ok) ?></div><?php endif; ?>
<div class="bg-amber-50 border border-amber-200 text-amber-800 p-3 rounded mb-3 text-sm"><strong>Warning:</strong> Restoring files or DB will overwrite existing data.</div>
<form method="post" class="bg-white border rounded-xl p-4">
  <?php csrf_field(); ?>
  <div class="mb-2 flex items-center gap-2"><input type="checkbox" name="do_files" id="do_files"><label for="do_files">Restore Files</label></div>
  <div class="mb-2 flex items-center gap-2"><input type="checkbox" name="do_db" id="do_db"><label for="do_db">Restore Database</label></div>
  <div class="mt-4 flex gap-2">
    <a href="/modules/backup_activity/ui/view.php?id=<?= (int)$job['id'] ?>" class="px-3 py-2 rounded border">Cancel</a>
    <button class="px-3 py-2 rounded bg-gray-900 text-white" onclick="return confirm('This will overwrite data. Proceed?');">Restore</button>
  </div>
</form>
<?php $content = ob_get_clean(); include $root . '/../templates/layout.php'; ?>
