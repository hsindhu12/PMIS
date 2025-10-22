<?php
session_start();
require_once __DIR__.'/includes/utils.php';
require_once __DIR__.'/config/db.php';
require_once __DIR__.'/includes/auth.php';
require_login();

$projects = $pdo->query("SELECT COUNT(*) c FROM projects")->fetch()['c'] ?? 0;
$modules  = $pdo->query("SELECT COUNT(*) c FROM modules")->fetch()['c'] ?? 0;
$users    = $pdo->query("SELECT COUNT(*) c FROM users")->fetch()['c'] ?? 0;

$page_title = "Dashboard";
ob_start();
?>
<?php if (!can('view_dashboard')) { http_response_code(403); echo '<div class=\'p-4 bg-red-50 border text-red-700 rounded\'>Access denied to Dashboard</div>'; include __DIR__.'/templates/layout.php'; exit; } ?>
<h1 class="text-2xl font-semibold mb-4">Dashboard</h1>
<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
  <div class="bg-white p-4 rounded-xl border"><div class="text-sm text-gray-500">Projects</div><div class="text-3xl font-bold"><?= (int)$projects ?></div></div>
  <div class="bg-white p-4 rounded-xl border"><div class="text-sm text-gray-500">Modules</div><div class="text-3xl font-bold"><?= (int)$modules ?></div></div>
  <div class="bg-white p-4 rounded-xl border"><div class="text-sm text-gray-500">Users</div><div class="text-3xl font-bold"><?= (int)$users ?></div></div>
</div>
<div class="mt-6 bg-white p-4 rounded-xl border">
  <h2 class="font-semibold mb-2">Quick Links</h2>
  <div class="space-x-3">
    <a class="px-3 py-2 rounded bg-gray-900 text-white" href="/projects.php">Manage Projects</a>
    <?php if (can('manage_modules') || can('manage_users')): ?>
      <a class="px-3 py-2 rounded bg-gray-900 text-white" href="/modules.php">Modules Manager</a>
      <a class="px-3 py-2 rounded bg-gray-900 text-white" href="/users.php">Users</a>
    <?php endif; ?>
  </div>
</div>
<?php
$content = ob_get_clean();
$flash = flash_get();
include __DIR__.'/templates/layout.php';
