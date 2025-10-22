<?php
// modules_open.php - Generic open/repair view for a module (by slug)
session_start();
require_once __DIR__.'/includes/utils.php';
require_once __DIR__.'/config/db.php';
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/includes/modules_runtime.php';
require_login();
require_caps('manage_modules');

$slug = preg_replace('~[^a-z0-9_\-]~i','', $_GET['slug'] ?? '');
if ($slug==='') { http_response_code(400); echo "Missing ?slug="; exit; }

$manifest = modules_manifest($slug);
$page_title = "Module: " . ($manifest['name'] ?? $slug);
$err = null; $ok = flash_get();
$res = null;

if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action'] ?? '')==='repair') {
  try { csrf_check();
    $res = modules_run_migrations($pdo, $slug);
    flash_set("Install/Repair finished. OK=".count($res['ok']).", SKIP=".count($res['skip']).", ERR=".count($res['err']));
    header("Location: /modules_open.php?slug=".$slug); exit;
  } catch (Throwable $e) { $err = $e->getMessage(); }
}

ob_start();
?>
<div class="flex items-center justify-between mb-4">
  <h1 class="text-2xl font-semibold"><?= htmlspecialchars($page_title) ?></h1>
  <form method="post">
    <?php csrf_field(); ?>
    <input type="hidden" name="action" value="repair">
    <button class="px-3 py-2 rounded border">Install / Repair</button>
  </form>
</div>
<?php if ($err): ?><div class="mb-3 p-3 bg-red-50 text-red-700 border border-red-200 rounded"><?= htmlspecialchars($err) ?></div><?php endif; ?>
<?php if ($ok): ?><div class="mb-3 p-3 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded"><?= htmlspecialchars($ok) ?></div><?php endif; ?>

<div class="bg-white border rounded-xl p-4">
  <h2 class="font-semibold mb-2">Manifest</h2>
  <pre class="text-xs bg-gray-50 p-3 rounded border overflow-auto"><?php echo htmlspecialchars(json_encode($manifest, JSON_PRETTY_PRINT)); ?></pre>
</div>
<?php
$content = ob_get_clean();
$flash = null;
include __DIR__.'/templates/layout.php';
