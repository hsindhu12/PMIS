<?php
$root = dirname(dirname(dirname(__FILE__)));

require_once $root.'/../includes/utils.php';
require_once $root.'/../config/db.php';
require_once $root.'/../includes/auth.php';
require_once $root.'/../includes/modules_runtime.php';
require_login();
?><?php
$__health = ensure_module_ready($pdo, 'photos', ['photo','photo_tag','geo_cache']);
$__note = '';
if (!$__health['ok']) { $__note = 'Module not fully installed. Missing: '.implode(', ', $__health['missing']).'. Use Install / Repair.'; }
?>
<?php
$id=(int)($_GET['id'] ?? 0);
$project_id=(int)($_GET['project_id'] ?? 0);
if ($id<=0 || $project_id<=0) { http_response_code(400); echo "Missing id/project_id"; exit; }
require_project_caps($project_id, ['module:photos','view_projects']);
$p=$pdo->prepare("SELECT * FROM photo WHERE id=? AND project_id=?"); $p->execute([$id,$project_id]); $p=$p->fetch();
$tags=$pdo->prepare("SELECT tag FROM photo_tag WHERE photo_id=? ORDER BY tag ASC"); $tags->execute([$id]); $tags=$tags->fetchAll(PDO::FETCH_COLUMN);
$page_title="Photo #".$id;
ob_start();
?>
<div class="flex items-center justify-between mb-4">
  <h1 class="text-2xl font-semibold">Photo</h1>
  <div class="flex items-center gap-2">
    <a href="/modules/photos/ui/index.php?project_id=<?= $project_id ?>" class="px-3 py-2 rounded border">Back</a>
    <a href="/modules_open.php?slug=photos" class="px-3 py-2 rounded border">Install / Repair</a>
  </div>
</div>
<?php if ($__note): ?><div class="mb-3 p-3 bg-amber-50 text-amber-800 border border-amber-200 rounded"><?= htmlspecialchars($__note) ?></div><?php endif; ?>
<div class="grid md:grid-cols-2 gap-4">
  <div class="bg-white border rounded-xl overflow-hidden">
    <img src="<?= htmlspecialchars($p['file_path']) ?>" style="width:100%;max-height:70vh;object-fit:contain;background:#000;">
  </div>
  <div class="bg-white border rounded-xl p-4 text-sm">
    <div class="mb-2"><strong>Caption:</strong> <?= htmlspecialchars($p['caption'] ?: '-') ?></div>
    <div class="mb-2"><strong>Taken on:</strong> <?= htmlspecialchars($p['taken_on'] ?: '-') ?></div>
    <div class="mb-2"><strong>Uploaded at (IST):</strong> <?= htmlspecialchars($p['uploaded_at'] ?: '-') ?></div>
    <div class="mb-2"><strong>Location (manual):</strong> <?= htmlspecialchars($p['location'] ?: '-') ?></div>
    <div class="mb-2"><strong>Upload Location (coords):</strong> <?= htmlspecialchars($p['upload_location'] ?: '-') ?></div>
    <div class="mb-2"><strong>Upload Location (name):</strong> <?= htmlspecialchars($p['upload_location_name'] ?: '-') ?></div>
    <div class="mb-2"><strong>GPS:</strong> <?= ($p['gps_lat'] && $p['gps_lng']) ? htmlspecialchars($p['gps_lat'].', '.$p['gps_lng']) : '-' ?></div>
    <?php if ($p['gps_lat'] && $p['gps_lng']): ?>
      <div class="mt-2"><a class="text-indigo-700 hover:underline" target="_blank" href="https://maps.google.com/?q=<?= urlencode($p['gps_lat'].','.$p['gps_lng']) ?>">Open in Maps</a></div>
    <?php endif; ?>
    <div class="mb-2"><strong>Tags:</strong> <?= $tags ? htmlspecialchars(implode(', ', $tags)) : '-' ?></div>
    <div class="text-xs text-gray-500">Uploaded <?= htmlspecialchars($p['created_at']) ?></div>
  </div>
</div>
<?php
$content = ob_get_clean();
include $root . '/../templates/layout.php';
