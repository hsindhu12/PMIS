<?php
session_start();
require_once __DIR__.'/includes/utils.php';
require_once __DIR__.'/config/db.php';
require_once __DIR__.'/includes/auth.php';
require_login();

$slug = preg_replace('~[^a-z0-9_\-]~i','', $_GET['slug'] ?? '');
if (!$slug) { http_response_code(400); echo "Missing slug"; exit; }
if (!can('module:'.$slug) && !can('manage_modules')) { http_response_code(403); echo "Access denied"; exit; }

$project_id = (int)($_GET['project_id'] ?? 0);
if ($project_id > 0) {
  $_SESSION['current_project_id'] = $project_id;
  $_SESSION['last_project_id'] = $project_id;
  header("Location: /modules/{$slug}/ui/index.php?project_id={$project_id}");
  exit;
}

if (!empty($_SESSION['current_project_id'])) {
  $pid = (int)$_SESSION['current_project_id'];
  header("Location: /modules/{$slug}/ui/index.php?project_id={$pid}");
  exit;
}

if (!empty($_SESSION['last_project_id'])) {
  $pid = (int)$_SESSION['last_project_id'];
  header("Location: /modules/{$slug}/ui/index.php?project_id={$pid}");
  exit;
}

$projects = $pdo->query("SELECT id, code, name FROM projects ORDER BY created_at DESC LIMIT 500")->fetchAll();
$page_title = "Open Module";
ob_start();
?>
<h1 class="text-2xl font-semibold mb-4">Open Module — <?= htmlspecialchars($slug) ?></h1>
<form method="get" action="/module_open.php" class="bg-white border rounded-xl p-4 grid md:grid-cols-3 gap-3">
  <input type="hidden" name="slug" value="<?= htmlspecialchars($slug) ?>">
  <div>
    <label class="text-sm">Project</label>
    <select name="project_id" class="w-full border rounded px-3 py-2" required>
      <option value="">Select project…</option>
      <?php foreach ($projects as $p): ?>
        <option value="<?= (int)$p['id'] ?>"><?= htmlspecialchars($p['code'].' — '.$p['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="md:col-span-3 flex justify-end gap-2">
    <a class="px-3 py-2 rounded border" href="/dashboard.php">Cancel</a>
    <button class="px-3 py-2 rounded bg-gray-900 text-white">Open</button>
  </div>
</form>
<?php
$content = ob_get_clean();
$flash = flash_get();
include __DIR__.'/templates/layout.php';
