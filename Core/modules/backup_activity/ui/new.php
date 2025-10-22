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
$page_title = "New Backup Job";
$err=null;
if ($_SERVER['REQUEST_METHOD']==='POST') {
  try { csrf_check();
    if (!can('manage_modules')) throw new Exception('No permission');
    $full_site = isset($_POST['full_site']) ? 1 : 0;
    $stmt=$pdo->prepare("INSERT INTO backup_job(name,scope,include_paths,exclude_paths,schedule_cron,status,storage_path,keep_days,notify_email,full_site) VALUES(?,?,?,?,?,?,?,?,?,?)");
    $stmt->execute([
      trim($_POST['name']??''),
      $_POST['scope']??'db',
      $full_site ? null : trim($_POST['include_paths']??''),
      trim($_POST['exclude_paths']??''),
      trim($_POST['schedule_cron']??''),
      $_POST['status']??'active',
      trim($_POST['storage_path']??'/storage/backups'),
      (int)($_POST['keep_days']??30),
      trim($_POST['notify_email']??''),
      $full_site
    ]);
    header("Location: /modules/backup_activity/ui/index.php"); exit;
  } catch (Throwable $e) { $err=$e->getMessage(); }
}
ob_start();
?>
<h1 class="text-2xl font-semibold mb-4">New Backup Job</h1>
<?php if ($err): ?><div class="mb-3 p-3 bg-red-50 text-red-700 border border-red-200 rounded"><?= htmlspecialchars($err) ?></div><?php endif; ?>
<form method="post" class="bg-white border rounded-xl p-4 grid md:grid-cols-2 gap-4">
  <?php csrf_field(); ?>
  <div><label class="text-sm">Name</label><input name="name" class="w-full border rounded px-3 py-2" required></div>
  <div><label class="text-sm">Scope</label><select name="scope" class="w-full border rounded px-3 py-2"><option value="db">Database</option><option value="files">Files</option><option value="db_files">DB + Files</option></select></div>
  <div class="md:col-span-2 flex items-center gap-2"><input type="checkbox" id="full_site" name="full_site" value="1"><label for="full_site" class="text-sm font-medium">Full site backup (entire project files)</label></div>
  <div class="md:col-span-2"><label class="text-sm">Include Paths</label><textarea id="include_paths" name="include_paths" rows="3" class="w-full border rounded px-3 py-2" placeholder="/storage/uploads"></textarea><div class="text-xs text-gray-500 mt-1">Leave empty or check "Full site" to include the entire project.</div></div>
  <div class="md:col-span-2"><label class="text-sm">Exclude Paths</label><textarea name="exclude_paths" rows="3" class="w-full border rounded px-3 py-2" placeholder="/storage/backups
/node_modules
.git"></textarea></div>
  <div><label class="text-sm">Schedule (cron)</label><input name="schedule_cron" class="w-full border rounded px-3 py-2" placeholder="0 3 * * *"></div>
  <div><label class="text-sm">Status</label><select name="status" class="w-full border rounded px-3 py-2"><option value="active">Active</option><option value="paused">Paused</option></select></div>
  <div><label class="text-sm">Storage Path</label><input name="storage_path" class="w-full border rounded px-3 py-2" value="/storage/backups"></div>
  <div><label class="text-sm">Retention (days)</label><input type="number" name="keep_days" class="w-full border rounded px-3 py-2" value="30" min="0"></div>
  <div class="md:col-span-2"><label class="text-sm">Notify/OTP Email</label><input name="notify_email" class="w-full border rounded px-3 py-2"></div>
  <div class="md:col-span-2 flex justify-end gap-2">
    <a href="/modules/backup_activity/ui/index.php" class="px-3 py-2 rounded border">Cancel</a>
    <button class="px-3 py-2 rounded bg-gray-900 text-white">Create</button>
  </div>
</form>
<script>
  const fullBox = document.getElementById('full_site');
  const inc = document.getElementById('include_paths');
  const sync = () => { inc.disabled = fullBox.checked; inc.classList.toggle('opacity-60', fullBox.checked); };
  fullBox.addEventListener('change', sync); sync();
</script>
<?php $content = ob_get_clean(); include $root . '/../templates/layout.php'; ?>
