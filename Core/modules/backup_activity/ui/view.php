
<?php
$root = dirname(dirname(dirname(__FILE__)));
require_once $root.'/../includes/utils.php';
require_once $root.'/../config/db.php';
require_once $root.'/../includes/auth.php';
require_once $root.'/../includes/modules_runtime.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$job = $pdo->prepare("SELECT * FROM backup_job WHERE id=?"); $job->execute([$id]); $job=$job->fetch();
$runs = $pdo->prepare("SELECT * FROM backup_run WHERE job_id=? ORDER BY started_at DESC LIMIT 100"); $runs->execute([$id]); $runs=$runs->fetchAll(PDO::FETCH_ASSOC);
$page_title = "Backup Job: " . ($job['name'] ?? '#'.$id);
ob_start();
?>
<div class="flex items-center justify-between mb-4">
  <h1 class="text-2xl font-semibold"><?= htmlspecialchars($page_title) ?></h1>
  <div class="flex items-center gap-2">
    <a href="/modules/backup_activity/ui/index.php" class="px-3 py-2 rounded border">Back</a>
    <a href="/modules/backup_activity/ui/edit.php?id=<?= (int)$job['id'] ?>" class="px-3 py-2 rounded border">Edit</a>
    <a href="/modules/backup_activity/ui/run.php?id=<?= (int)$job['id'] ?>" class="px-3 py-2 rounded border" onclick="return confirm('Run backup job now?');">Run now</a>
    <a href="/modules_open.php?slug=backup_activity" class="px-3 py-2 rounded border">Install / Repair</a>
  </div>
</div>

<?php if (!empty($_GET['deleted'])): ?>
  <div class="mb-3 p-3 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded">Backup deleted.</div>
<?php endif; ?>

<div class="bg-white border rounded-xl p-4">
  <h2 class="font-semibold mb-2">Runs</h2>
  <table class="min-w-full text-sm">
    <thead class="bg-gray-100">
      <tr><th class="p-2 text-left">Started</th><th class="p-2 text-left">Status</th><th class="p-2 text-left">Notes</th><th class="p-2 text-left">Actions</th></tr>
    </thead>
    <tbody>
    <?php foreach ($runs as $r): ?>
      <tr class="border-t align-top">
        <td class="p-2"><?= htmlspecialchars($r['started_at']) ?><div class="text-xs text-gray-500">Finished: <?= htmlspecialchars($r['finished_at'] ?: '-') ?></div></td>
        <td class="p-2"><?= htmlspecialchars($r['status']) ?></td>
        <td class="p-2 whitespace-pre-wrap max-w-[36rem]"><?= htmlspecialchars($r['notes'] ?: '') ?></td>
        <td class="p-2">
          <div class="flex flex-col gap-2">
            <?php if (!empty($r['archive_path'])): ?>
              <form method="post" action="/modules/backup_activity/ui/otp.php?run_id=<?= (int)$r['id'] ?>&action=download"><?php csrf_field(); ?><button class="px-2 py-1 border rounded">Get OTP to Download ZIP</button></form>
            <?php endif; ?>
            <?php if (!empty($r['sql_path'])): ?>
              <form method="post" action="/modules/backup_activity/ui/otp.php?run_id=<?= (int)$r['id'] ?>&action=download&type=sql"><?php csrf_field(); ?><button class="px-2 py-1 border rounded">Get OTP to Download SQL</button></form>
            <?php endif; ?>
            <form method="post" action="/modules/backup_activity/ui/delete_run.php?run_id=<?= (int)$r['id'] ?>" onsubmit="return confirm('Delete backup files for this run? This cannot be undone.');">
              <?php csrf_field(); ?>
              <button class="px-2 py-1 border rounded text-red-700">Delete Backup</button>
            </form>
            <?php if (!empty($r['archive_path'])): ?>
              <form method="post" action="/modules/backup_activity/ui/otp.php?run_id=<?= (int)$r['id'] ?>&action=restore"><?php csrf_field(); ?><button class="px-2 py-1 border rounded" onclick="return confirm('Restore will overwrite data. Proceed?');">Get OTP to Restore</button></form>
            <?php endif; ?>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$runs): ?><tr><td class="p-2" colspan="4">No runs yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php $content = ob_get_clean(); include $root . '/../templates/layout.php'; ?>
