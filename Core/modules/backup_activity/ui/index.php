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
$page_title = "Backup & Activity";
$jobs = $pdo->query("SELECT * FROM backup_job ORDER BY created_at DESC")->fetchAll();
$runs = $pdo->query("SELECT * FROM backup_run ORDER BY started_at DESC LIMIT 20")->fetchAll();
ob_start();
?>
<div class="flex items-center justify-between mb-4">
  <h1 class="text-2xl font-semibold">Backup & Activity</h1>
  <div class="flex items-center gap-2">
    <a href="/modules_open.php?slug=backup_activity" class="px-3 py-2 rounded border">Install / Repair</a>
    <?php if (can('manage_modules')): ?><a href="/modules/backup_activity/ui/new.php" class="px-3 py-2 rounded bg-gray-900 text-white">New Job</a><?php endif; ?>
  </div>
</div>

<?php if ($__note): ?>
  <div class="mb-3 p-3 bg-amber-50 text-amber-800 border border-amber-200 rounded"><?= htmlspecialchars($__note) ?></div>
<?php endif; ?>

<div class="grid md:grid-cols-2 gap-4">
  <div class="bg-white border rounded-xl p-4">
    <h2 class="font-semibold mb-2">Jobs</h2>
    <ul class="text-sm">
      <?php foreach ($jobs as $j): ?>
        <li class="border-b py-2 flex items-center justify-between">
          <div>
            <a class="text-indigo-700 hover:underline" href="/modules/backup_activity/ui/view.php?id=<?= (int)$j['id'] ?>"><?= htmlspecialchars($j['name']) ?></a>
            <span class="ml-2 text-xs text-gray-500">[<?= htmlspecialchars($j['scope']) ?>] • <?= htmlspecialchars($j['status']) ?> • Full site: <?= $j['full_site']?'Yes':'No' ?></span>
          </div>
          <div class="text-right">
            <div class="text-xs text-gray-500">Last run: <?= htmlspecialchars($j['last_run'] ?: 'never') ?></div>
            <a class="px-2 py-1 border rounded" href="/modules/backup_activity/ui/run.php?id=<?= (int)$j['id'] ?>" onclick="return confirm('Run backup job now?');">Run now</a>
          </div>
        </li>
      <?php endforeach; ?>
      <?php if (!$jobs): ?><li class="text-gray-500">No jobs yet.</li><?php endif; ?>
    </ul>
  </div>
  <div class="bg-white border rounded-xl p-4">
    <h2 class="font-semibold mb-2">Recent Runs</h2>
    <ul class="text-sm">
      <?php foreach ($runs as $r): ?>
        <li class="border-b py-1 text-xs"><?= htmlspecialchars($r['started_at']) ?> — Job #<?= (int)$r['job_id'] ?> — <?= htmlspecialchars($r['status']) ?></li>
      <?php endforeach; ?>
      <?php if (!$runs): ?><li class="text-gray-500">No runs yet.</li><?php endif; ?>
    </ul>
  </div>
</div>
<?php $content = ob_get_clean(); include $root . '/../templates/layout.php'; ?>
