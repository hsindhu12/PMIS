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
$id = (int)($_GET['id'] ?? 0);
$job = $pdo->prepare("SELECT * FROM backup_job WHERE id=?"); $job->execute([$id]); $job=$job->fetch();
if (!$job) { http_response_code(404); echo "Not found"; exit; }
$err=null;
if ($_SERVER['REQUEST_METHOD']==='POST') {
  try { csrf_check();
    if (!can('manage_modules')) throw new Exception('No permission');
    $full_site = isset($_POST['full_site']) ? 1 : 0;
    $stmt=$pdo->prepare("UPDATE backup_job SET name=?, scope=?, include_paths=?, exclude_paths=?, schedule_cron=?, status=?, storage_path=?, keep_days=?, notify_email=?, full_site=? WHERE id=?");
    $stmt->execute([
      trim($_POST['name']??$job['name']),
      $_POST['scope']??$job['scope'],
      $full_site ? null : trim($_POST['include_paths']??$job['include_paths']),
      trim($_POST['exclude_paths']??$job['exclude_paths']),
      trim($_POST['schedule_cron']??$job['schedule_cron']),
      $_POST['status']??$job['status'],
      trim($_POST['storage_path']??$job['storage_path']),
      (int)($_POST['keep_days']??$job['keep_days']),
      trim($_POST['notify_email']??$job['notify_email']),
      $full_site, $id
    ]);
    header("Location: /modules/backup_activity/ui/view.php?id={$id}"); exit;
  } catch (Throwable $e) { $err=$e->getMessage(); }
}
$page_title = "Edit Backup Job";
ob_start();
?>
<h1 class="text-2xl font-semibold mb-4">Edit Backup Job</h1>
<?php if ($err): ?><div class="mb-3 p-3 bg-red-50 text-red-700 border border-red-200 rounded"><?= htmlspecialchars($err) ?></div><?php endif; ?>
<form method="post" class="bg-white border rounded-xl p-4 grid md:grid-cols-2 gap-4">
  <?php csrf_field(); ?>
  <div><label class="text-sm">Name</label><input name="name" class="w-full border rounded px-3 py-2" value="<?= htmlspecialchars($job['name']) ?>"></div>
  <div><label class="text-sm">Scope</label><select name="scope" class="w-full border rounded px-3 py-2"><?php foreach (['db','files','db_files'] as $s): ?><option value="<?= $s ?>" <?= $job['scope']===$s?'selected':'' ?>><?= $s ?></option><?php endforeach; ?></select></div>
  <div class="md:col-span-2 flex items-center gap-2"><input type="checkbox" id="full_site" name="full_site" value="1" <?= $job['full_site']?'checked':'' ?>><label for="full_site" class="text-sm font-medium">Full site backup</label></div>
  <div class="md:col-span-2"><label class="text-sm">Include Paths</label><textarea id="include_paths" name="include_paths" rows="3" class="w-full border rounded px-3 py-2"><?= htmlspecialchars($job['include_paths'] ?: '') ?></textarea></div>
  <div class="md:col-span-2"><label class="text-sm">Exclude Paths</label><textarea name="exclude_paths" rows="3" class="w-full border rounded px-3 py-2"><?= htmlspecialchars($job['exclude_paths'] ?: '') ?></textarea></div>
  <div><label class="text-sm">Schedule (cron)</label><input name="schedule_cron" class="w-full border rounded px-3 py-2" value="<?= htmlspecialchars($job['schedule_cron'] ?: '') ?>"></div>
  <div><label class="text-sm">Status</label><select name="status" class="w-full border rounded px-3 py-2"><?php foreach (['active','paused'] as $s): ?><option value="<?= $s ?>" <?= $job['status']===$s?'selected':'' ?>><?= $s ?></option><?php endforeach; ?></select></div>
  <div><label class="text-sm">Storage Path</label><input name="storage_path" class="w-full border rounded px-3 py-2" value="<?= htmlspecialchars($job['storage_path'] ?: '/storage/backups') ?>"></div>
  <div><label class="text-sm">Retention (days)</label><input type="number" name="keep_days" class="w-full border rounded px-3 py-2" value="<?= (int)($job['keep_days'] ?: 30) ?>"></div>
  <div class="md:col-span-2"><label class="text-sm">Notify/OTP Email</label><input name="notify_email" class="w-full border rounded px-3 py-2" value="<?= htmlspecialchars($job['notify_email'] ?: '') ?>"></div>
  <div class="md:col-span-2 flex justify-end gap-2">
    <a href="/modules/backup_activity/ui/view.php?id=<?= (int)$job['id'] ?>" class="px-3 py-2 rounded border">Cancel</a>
    <button class="px-3 py-2 rounded bg-gray-900 text-white">Save</button>
  </div>
</form>
<script>
  const fullBox = document.getElementById('full_site');
  const inc = document.getElementById('include_paths');
  const sync = () => { inc.disabled = fullBox.checked; inc.classList.toggle('opacity-60', fullBox.checked); };
  fullBox.addEventListener('change', sync); sync();
</script>
<?php $content = ob_get_clean(); include $root . '/../templates/layout.php'; ?>
