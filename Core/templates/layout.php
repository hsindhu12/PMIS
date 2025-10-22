<?php
if (!isset($page_title)) { $page_title = "PMIS"; }
require_once __DIR__ . '/../includes/utils.php';
$u = current_user();
$role = user_role();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($page_title) ?></title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body class="bg-gray-50 text-gray-900">
  <div class="min-h-screen flex">
    <aside id="appSidebar" class="w-64 bg-white border-r">
      <div class="p-4 border-b">
        <a href="/dashboard.php" class="font-semibold">PMIS Core</a>
        <div class="text-xs text-gray-500 mt-1"><?= htmlspecialchars($u['name'] ?? '') ?> — <?= htmlspecialchars($role ?? '') ?></div>
      </div>
      <nav class="p-2 space-y-1">
        <?php $flash = $flash ?? null; ?>
        <a class="block px-3 py-2 rounded hover:bg-gray-100" href="/dashboard.php">Dashboard</a>
        <a class="block px-3 py-2 rounded hover:bg-gray-100" href="/projects.php">Projects</a>
        <?php if (can('manage_modules') || can('manage_users')): ?>
          <a class="block px-3 py-2 rounded hover:bg-gray-100" href="/modules.php">Modules</a>
          <a class="block px-3 py-2 rounded hover:bg-gray-100" href="/users.php">Users</a>
        <?php endif; ?>
        <?php if (can('manage_companies')): ?>
          <a class="block px-3 py-2 rounded hover:bg-gray-100" href="/companies.php">Companies</a>
          <a class="block px-3 py-2 rounded hover:bg-gray-100" href="/roles.php">Role Editor</a>
        <?php endif; ?>

        <?php
          // Current Project selector
          try {
            require __DIR__ . '/../config/db.php';
            $me = current_user(); $uid = $me['id'] ?? 0; $role = user_role();
            if ($role === 'super_admin') {
              $proj_stmt = $pdo->query("SELECT id, code, name FROM projects ORDER BY created_at DESC LIMIT 500");
            } else {
              $proj_stmt = $pdo->prepare("SELECT p.id, p.code, p.name FROM projects p JOIN project_user pu ON pu.project_id=p.id WHERE pu.user_id=? ORDER BY p.created_at DESC LIMIT 500");
              $proj_stmt->execute([$uid]);
            }
            $side_projects = $proj_stmt->fetchAll();
          } catch (Throwable $e) { $side_projects = []; }
          $current_pid = $_SESSION['current_project_id'] ?? null;
        ?>
        <?php if ($side_projects): ?>
          <div class="px-3 pt-2 text-xs uppercase text-gray-400">Current Project</div>
          <form method="post" action="/set_project.php" class="px-3 pb-2 flex items-center gap-2">
            <input type="hidden" name="back" value="<?= htmlspecialchars($_SERVER['REQUEST_URI'] ?? '/dashboard.php') ?>">
            <select name="project_id" class="w-full border rounded px-2 py-1" onchange="this.form.submit()">
              <option value="">Select…</option>
              <?php foreach ($side_projects as $sp): ?>
                <option value="<?= (int)$sp['id'] ?>" <?= ((int)$current_pid === (int)$sp['id']?'selected':'') ?>><?= htmlspecialchars($sp['code'] . ' — ' . $sp['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </form>
          <form method="post" action="/set_project.php" class="px-3 pb-2">
            <input type="hidden" name="project_id" value="">
            <input type="hidden" name="back" value="<?= htmlspecialchars($_SERVER['REQUEST_URI'] ?? '/dashboard.php') ?>">
            <button class="text-xs text-gray-600 hover:underline">Clear selection</button>
          </form>
        <?php endif; ?>

        <!-- MODULE LIST -->
        <?php
          // Fetch modules; filter by current project if selected
          try { require __DIR__ . '/../config/db.php'; } catch (Throwable $e) {}
          $mods = [];
          try {
            if (!empty($current_pid)) {
              $q = $pdo->prepare("SELECT m.slug, m.name FROM modules m JOIN project_modules pm ON pm.module_id=m.id WHERE pm.project_id=? AND pm.enabled=1 ORDER BY m.name ASC");
              $q->execute([$current_pid]);
              $mods = $q->fetchAll();
            } else {
              $mods = $pdo->query("SELECT slug, name FROM modules ORDER BY name ASC")->fetchAll();
            }
          } catch (Throwable $e) { $mods = []; }
        ?>
        <?php if ($mods): ?>
          <div class="px-3 pt-2 text-xs uppercase text-gray-400">Modules</div>
          <?php foreach ($mods as $m):
            $visible = !empty($current_pid) ? (can_project($current_pid, "module:".$m["slug"]) || can("manage_modules")) : (can("module:".$m["slug"]) || can("manage_modules"));
            if (!$visible) continue;
            $href = "/module_open.php?slug=".urlencode($m["slug"]).(!empty($current_pid) ? "&project_id=".$current_pid : "");
          ?>
            <a class="block px-3 py-2 rounded hover:bg-gray-100 flex items-center justify-between" href="<?= htmlspecialchars($href) ?>">
              <span><?= htmlspecialchars($m["name"]) ?></span>
              <?php if (empty($current_pid)): ?>
                <?php $enabled = (can("module:".$m["slug"]) || can("manage_modules")); ?>
                <span class="text-[10px] px-2 py-0.5 rounded border <?= $enabled ? 'text-emerald-700 border-emerald-300 bg-emerald-50' : 'text-gray-600 border-gray-300 bg-gray-50' ?>"><?= $enabled ? 'Enabled' : 'Disabled' ?></span>
              <?php endif; ?>
            </a>
          <?php endforeach; ?>
        <?php endif; ?>

        <a class="block px-3 py-2 rounded hover:bg-gray-100 text-red-700" href="/logout.php">Logout</a>
      </nav>
    </aside>
    <div class="flex-1 flex flex-col">
      <header class="bg-white border-b">
        <div class="px-4 py-3 flex items-center justify-between">
          <div class="flex items-center gap-2">
            <button id="mobileMenuBtn" class="md:hidden px-3 py-2 border rounded">Menu</button>
            <a href="/dashboard.php" class="font-semibold">PMIS Core</a>
          </div>
          <div class="hidden md:flex items-center gap-2">
            <?php if (!empty($side_projects)): ?>
            <form id="headerProjectForm" method="post" action="/set_project.php" class="hidden md:flex items-center gap-2">
              <input type="hidden" name="back" value="<?= htmlspecialchars($_SERVER['REQUEST_URI'] ?? '/dashboard.php') ?>">
              <select name="project_id" class="border rounded px-2 py-1" onchange="this.form.submit()">
                <option value="">Project…</option>
                <?php foreach ($side_projects as $sp): ?>
                  <option value="<?= (int)$sp['id'] ?>" <?= ((int)$current_pid === (int)$sp['id']?'selected':'') ?>><?= htmlspecialchars($sp['code']." — ".$sp['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </form>
            <?php endif; ?>
            <div class="text-sm text-gray-500"><?= htmlspecialchars($u['name'] ?? '') ?></div>
          </div>
        </div>
      </header>
      <main class="flex-1">
        <div class="max-w-5xl mx-auto px-4 py-6">
          <?php if (isset($flash) && $flash): ?>
            <div class="mb-4 p-3 rounded bg-emerald-50 text-emerald-800 border border-emerald-200"><?= htmlspecialchars($flash) ?></div>
          <?php endif; ?>
          <?= $content ?>
        </div>
      </main>
      <footer class="bg-white border-t">
        <div class="max-w-5xl mx-auto px-4 py-4 text-sm text-gray-500">
          © <?= date('Y') ?> PMIS Core
        </div>
      </footer>
    </div>
  </div>
  <script>
  (function(){
    var btn=document.getElementById('mobileMenuBtn'); var sb=document.getElementById('appSidebar');
    if(btn && sb){ btn.addEventListener('click', function(){ sb.classList.toggle('hidden'); }); }
  })();
  </script>
</body>
</html>
