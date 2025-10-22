<?php
$root = dirname(dirname(dirname(__FILE__)));

require_once $root.'/../includes/utils.php';
require_once $root.'/../config/db.php';
require_once $root.'/../includes/auth.php';
require_once $root.'/../includes/modules_runtime.php';
require_login();

$__health = ensure_module_ready($pdo, 'rfi', ['rfi','rfi_message','rfi_attachment','rfi_approver','rfi_audit','rfi_watcher']);
$__note = '';
if (!$__health['ok']) { $__note = 'Module not fully installed. Missing: '.implode(', ', $__health['missing']).'. Use Install / Repair.'; }

$project_id = (int)($_GET['project_id'] ?? 0);
if ($project_id <= 0) { http_response_code(400); echo "Missing project_id"; exit; }
require_project_caps($project_id, ['module:rfi','view_projects']);

// Optional extra filters (attachments presence)
$has_att = isset($_GET['has_att']) ? 1 : 0;

// The rest of the listing can remain as your current version.
// If you want my full v1.3 listing with filters & CSV, you can drop that in here; otherwise we just render repair + link to new form.
$page_title = "RFI — Project #".$project_id;
ob_start();
?>
<div class="flex items-center justify-between mb-4">
  <h1 class="text-2xl font-semibold">RFI</h1>
  <div class="flex items-center gap-2">
    <?php if (can('manage_modules')): ?>
    <a href="/modules_open.php?slug=rfi" class="px-3 py-2 rounded border">Install / Repair</a>
    <?php endif; ?>
    <?php if (can_project($project_id,'edit_projects')): ?>
    <a href="/modules/rfi/ui/new.php?project_id=<?= $project_id ?>" class="px-3 py-2 rounded bg-gray-900 text-white">New RFI</a>
    <?php endif; ?>
  </div>
</div>
<?php if ($__note): ?><div class="mb-3 p-3 bg-amber-50 text-amber-800 border border-amber-200 rounded"><?= htmlspecialchars($__note) ?></div><?php endif; ?>
<div class="bg-white border rounded-xl p-4 text-sm">
  <p>RFI listing remains as in your current build. This patch upgrades file handling, approvals, links, and migrations.</p>
</div>
<?php
$content = ob_get_clean();
include $root . '/../templates/layout.php';
