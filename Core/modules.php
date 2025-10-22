<?php
session_start();
require_once __DIR__.'/includes/utils.php';
require_once __DIR__.'/config/db.php';
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/includes_fs.php';
require_login();
require_caps('manage_modules');

$upload_dir = __DIR__ . '/storage/uploads/modules';
$modules_dir = __DIR__ . '/modules';
$err = null; $ok = flash_get();

if (!is_dir($upload_dir)) @mkdir($upload_dir, 0775, true);
if (!is_dir($modules_dir)) @mkdir($modules_dir, 0775, true);

function path_status($p){ return (file_exists($p)?'exists':'missing') . ' / ' . (is_writable($p)?'writable':'not-writable'); }

// Util: ensure mapping tables
$pdo->exec("CREATE TABLE IF NOT EXISTS project_modules (id BIGINT AUTO_INCREMENT PRIMARY KEY, project_id INT NOT NULL, module_id INT NOT NULL, enabled TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL, UNIQUE KEY uq_proj_module (project_id, module_id))");
$pdo->exec("CREATE TABLE IF NOT EXISTS user_modules (id BIGINT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, module_id INT NOT NULL, granted TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_user_module (user_id, module_id))");

// ---- Actions ---------------------------------------------------------------
// Upload/install (DIRECT EXTRACT)
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action'] ?? '') === 'upload') {
  try {
    csrf_check();
    if (empty($_FILES['zip']['tmp_name'])) throw new Exception('No zip selected.');
    if (!is_writable($upload_dir)) throw new Exception('Upload dir not writable: '.$upload_dir);
    if (!is_writable($modules_dir)) throw new Exception('Modules dir not writable: '.$modules_dir);

    $tmp = $_FILES['zip']['tmp_name']; $name = basename($_FILES['zip']['name']);
    $dest = $upload_dir . '/' . $name; if (!move_uploaded_file($tmp, $dest)) throw new Exception('Upload failed.');
    if (!class_exists('ZipArchive')) throw new Exception('PHP ZipArchive not enabled.');
    $zip = new ZipArchive(); if ($zip->open($dest)!==TRUE) throw new Exception('Cannot open zip.');

    // Read manifest directly
    $manifest_index = $zip->locateName('module.json', ZipArchive::FL_NOCASE|ZipArchive::FL_NODIR);
    if ($manifest_index === false) { $zip->close(); throw new Exception('module.json missing in zip.'); }
    $manifest = json_decode($zip->getFromIndex($manifest_index), true);
    if (!$manifest || empty($manifest['slug']) || empty($manifest['version'])) { $zip->close(); throw new Exception('Invalid module.json.'); }
    $slug = preg_replace('~[^a-z0-9_\-]~i','', $manifest['slug']);
    $target = $modules_dir . '/' . $slug;

    if (!is_dir($target)) { if (!mkdir($target, 0775, true)) { $zip->close(); throw new Exception('Failed to create target dir: '.$target); } }
    if (!is_writable($target)) { $zip->close(); throw new Exception('Target not writable: '.$target); }

    if (!$zip->extractTo($target)) { $zip->close(); throw new Exception('extractTo failed (check permissions).'); }
    $zip->close();

    if (!file_exists($target.'/module.json')) throw new Exception('Post-extract validation failed: module.json not found in '.$target);

    if (!empty($manifest['migrations']) && is_array($manifest['migrations'])) {
      foreach ($manifest['migrations'] as $rel) {
        $path = $target . '/' . $rel;
        if (file_exists($path)) { $sql = file_get_contents($path); if (trim($sql) !== '') { $pdo->exec($sql); } }
      }
    }

    $stmt = $pdo->prepare("INSERT INTO modules(slug,name,version,description,enabled_global,created_at) VALUES(?,?,?,?,0,NOW())
      ON DUPLICATE KEY UPDATE name=VALUES(name), version=VALUES(version), description=VALUES(description)");
    $stmt->execute([$slug, $manifest['name'] ?? $slug, $manifest['version'], $manifest['description'] ?? null]);

    flash_set("Module '".$slug."' installed to ".$target." (direct extract).");
    header('Location: /modules.php'); exit;
  } catch (Throwable $e) { $err = $e->getMessage(); }
}

// Repair: re-extract from uploaded zips if folder missing
if (($_POST['action'] ?? '') === 'repair' && $_SERVER['REQUEST_METHOD']==='POST') {
  try { csrf_check();
    if (!class_exists('ZipArchive')) throw new Exception('PHP ZipArchive not enabled.');
    $fixed = 0;
    foreach (glob($upload_dir.'/*.zip') as $zipfile) {
      $zip = new ZipArchive(); if ($zip->open($zipfile)!==TRUE) continue;
      $manifest_index = $zip->locateName('module.json', ZipArchive::FL_NOCASE|ZipArchive::FL_NODIR);
      if ($manifest_index === false) { $zip->close(); continue; }
      $manifest = json_decode($zip->getFromIndex($manifest_index), true);
      $slug = preg_replace('~[^a-z0-9_\-]~i','', $manifest['slug'] ?? '');
      if (!$slug) { $zip->close(); continue; }
      $target = $modules_dir . '/' . $slug;
      if (!is_dir($target) || !file_exists($target.'/module.json')) {
        if (!is_dir($target)) @mkdir($target, 0775, true);
        $zip->extractTo($target); $fixed++;
      }
      $zip->close();
    }
    flash_set("Repair complete. Re-extracted {$fixed} module(s).");
    header('Location: /modules.php'); exit;
  } catch (Throwable $e) { $err = $e->getMessage(); }
}

// CRUD: update module meta
if (($_POST['action'] ?? '') === 'update_meta' && $_SERVER['REQUEST_METHOD']==='POST') {
  try {
    csrf_check();
    $id=(int)($_POST['id'] ?? 0);
    $name=trim($_POST['name'] ?? '');
    $description=trim($_POST['description'] ?? '');
    $version=trim($_POST['version'] ?? '');
    if (!$id || $name==='') throw new Exception('Invalid input');
    $pdo->prepare("UPDATE modules SET name=?, description=?, version=? WHERE id=?")->execute([$name,$description,$version,$id]);
    flash_set('Module updated.'); header('Location: /modules.php'); exit;
  } catch (Throwable $e) { $err=$e->getMessage(); }
}

// Uninstall (with confirm)
if (($_POST['action'] ?? '') === 'uninstall' && $_SERVER['REQUEST_METHOD']==='POST') {
  try {
    csrf_check(); if (!can('uninstall_modules')) throw new Exception('No permission to uninstall');
    $module_id=(int)($_POST['module_id'] ?? 0);
    $stmt=$pdo->prepare("SELECT id,slug FROM modules WHERE id=?"); $stmt->execute([$module_id]); $mod=$stmt->fetch();
    if ($mod) {
      $slug=$mod['slug']; $dir=__DIR__.'/modules/'.$slug;
      $uninstall=$dir.'/uninstall.php'; if (file_exists($uninstall)) { include $uninstall; }
      $pdo->prepare("DELETE FROM user_modules WHERE module_id=?")->execute([$module_id]);
      $pdo->prepare("DELETE FROM project_modules WHERE module_id=?")->execute([$module_id]);
      $pdo->prepare("DELETE FROM modules WHERE id=?")->execute([$module_id]);
      if (is_dir($dir)) { rrmdir($dir); }
      flash_set('Module uninstalled.');
    }
    header('Location: /modules.php'); exit;
  } catch (Throwable $e) { $err=$e->getMessage(); }
}

// Enable/disable per project
if (($_POST['action'] ?? '') === 'toggle_project' && $_SERVER['REQUEST_METHOD']==='POST') {
  try {
    csrf_check();
    $project_id=(int)($_POST['project_id'] ?? 0);
    $module_id=(int)($_POST['module_id'] ?? 0);
    $enabled=isset($_POST['enabled'])?1:0;
    $exists=$pdo->prepare("SELECT id FROM project_modules WHERE project_id=? AND module_id=?");
    $exists->execute([$project_id,$module_id]);
    if ($exists->fetch()) {
      $pdo->prepare("UPDATE project_modules SET enabled=?, updated_at=NOW() WHERE project_id=? AND module_id=?")->execute([$enabled,$project_id,$module_id]);
    } else {
      $pdo->prepare("INSERT INTO project_modules(project_id,module_id,enabled,created_at) VALUES(?,?,?,NOW())")->execute([$project_id,$module_id,$enabled]);
    }
    flash_set('Saved project-module setting.'); header('Location: /modules.php'); exit;
  } catch (Throwable $e) { $err=$e->getMessage(); }
}

// Grant/revoke per user
if (($_POST['action'] ?? '') === 'toggle_user' && $_SERVER['REQUEST_METHOD']==='POST') {
  try {
    csrf_check();
    $user_id=(int)($_POST['user_id'] ?? 0);
    $module_id=(int)($_POST['module_id'] ?? 0);
    $granted=isset($_POST['granted'])?1:0;
    $exists=$pdo->prepare("SELECT id FROM user_modules WHERE user_id=? AND module_id=?");
    $exists->execute([$user_id,$module_id]);
    if ($exists->fetch()) {
      $pdo->prepare("UPDATE user_modules SET granted=? WHERE user_id=? AND module_id=?")->execute([$granted,$user_id,$module_id]);
    } else {
      $pdo->prepare("INSERT INTO user_modules(user_id,module_id,granted,created_at) VALUES(?,?,?,NOW())")->execute([$user_id,$module_id,$granted]);
    }
    flash_set('Saved user-module grant.'); header('Location: /modules.php'); exit;
  } catch (Throwable $e) { $err=$e->getMessage(); }
}

// Data
$mods = $pdo->query("SELECT * FROM modules ORDER BY created_at DESC")->fetchAll();
$projects = $pdo->query("SELECT id, code, name FROM projects ORDER BY id DESC")->fetchAll();
$users = $pdo->query("SELECT id, name, email FROM users ORDER BY name ASC")->fetchAll();

// Render
$page_title = "Modules Manager (Full)";
ob_start();
?>
<div class="flex items-center justify-between mb-4">
  <h1 class="text-2xl font-semibold">Modules Manager</h1>
  <form method="post" enctype="multipart/form-data" class="flex items-center gap-2">
    <?php csrf_field(); ?><input type="hidden" name="action" value="upload">
    <input type="file" name="zip" accept=".zip" class="border rounded px-3 py-2" required>
    <button class="px-3 py-2 rounded bg-gray-900 text-white">Upload module.zip</button>
  </form>
</div>

<?php if ($err): ?><div class="mb-3 p-3 bg-red-50 text-red-700 border border-red-200 rounded"><?= htmlspecialchars($err) ?></div><?php endif; ?>
<?php if ($ok): ?><div class="mb-3 p-3 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded"><?= htmlspecialchars($ok) ?></div><?php endif; ?>

<div class="bg-white border rounded-xl p-4 mb-4">
  <div class="grid md:grid-cols-4 gap-3 text-sm">
    <div><div class="text-gray-600">Upload dir</div><div class="font-mono"><?= htmlspecialchars($upload_dir) ?></div><div class="text-xs"><?= path_status($upload_dir) ?></div></div>
    <div><div class="text-gray-600">Modules dir</div><div class="font-mono"><?= htmlspecialchars($modules_dir) ?></div><div class="text-xs"><?= path_status($modules_dir) ?></div></div>
    <div><div class="text-gray-600">ZipArchive</div><div class="font-mono"><?= class_exists('ZipArchive')?'OK':'MISSING' ?></div></div>
    <div class="flex items-end justify-end">
      <form method="post" onsubmit="return confirm('Re-extract module files from uploaded zips into the /modules folder?')">
        <?php csrf_field(); ?><input type="hidden" name="action" value="repair">
        <button class="px-3 py-2 rounded border">Repair from uploaded zips</button>
      </form>
    </div>
  </div>
</div>

<div class="grid lg:grid-cols-3 gap-6">
  <div class="bg-white border rounded-xl p-4 lg:col-span-1">
    <h2 class="font-semibold mb-2">Installed Modules</h2>
    <div class="divide-y">
      <?php foreach ($mods as $m): $slug=$m['slug']; $fs = is_dir($modules_dir.'/'.$slug) ? 'present' : 'missing'; ?>
        <div class="py-3">
          <div class="flex items-start justify-between">
            <div>
              <div class="font-semibold"><?= htmlspecialchars($m['name']) ?> <span class="text-xs text-gray-500">v<?= htmlspecialchars($m['version']) ?></span></div>
              <div class="text-sm text-gray-600"><?= htmlspecialchars($m['slug']) ?> <span class="ml-2 text-xs px-2 py-0.5 rounded border <?= $fs==='present'?'text-emerald-700 border-emerald-300 bg-emerald-50':'text-red-700 border-red-300 bg-red-50' ?>"><?= $fs ?></span></div>
              <?php if (!empty($m['description'])): ?><div class="text-xs text-gray-500 mt-1"><?= htmlspecialchars($m['description']) ?></div><?php endif; ?>
            </div>
            <form method="post" onsubmit="return confirm('This will permanently uninstall the module, remove its files, and detach it from projects & users. Continue?')">
              <?php csrf_field(); ?><input type="hidden" name="action" value="uninstall"><input type="hidden" name="module_id" value="<?= (int)$m['id'] ?>">
              <button class="px-3 py-1 rounded border text-red-700" <?= can('uninstall_modules')?'':'disabled' ?>>Uninstall</button>
            </form>
          </div>
          <details class="mt-2">
            <summary class="text-sm cursor-pointer text-gray-700">Edit metadata</summary>
            <form method="post" class="grid gap-2 mt-2">
              <?php csrf_field(); ?><input type="hidden" name="action" value="update_meta"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
              <label class="text-xs">Name <input name="name" class="w-full border rounded px-2 py-1" value="<?= htmlspecialchars($m['name']) ?>"></label>
              <label class="text-xs">Description <input name="description" class="w-full border rounded px-2 py-1" value="<?= htmlspecialchars($m['description']) ?>"></label>
              <label class="text-xs">Version <input name="version" class="w-full border rounded px-2 py-1" value="<?= htmlspecialchars($m['version']) ?>"></label>
              <div class="flex justify-end"><button class="px-3 py-1 rounded border">Save</button></div>
            </form>
          </details>
        </div>
      <?php endforeach; ?>
      <?php if (!$mods): ?><div class="py-3 text-sm text-gray-500">No modules installed yet.</div><?php endif; ?>
    </div>
  </div>

  <div class="bg-white border rounded-xl p-4 lg:col-span-1">
    <h2 class="font-semibold mb-2">Enable per Project</h2>
    <?php if (!$mods || !$projects): ?><div class="text-sm text-gray-500">Create a project and upload a module to configure.</div>
    <?php else: ?>
    <form method="post" class="grid gap-3">
      <?php csrf_field(); ?><input type="hidden" name="action" value="toggle_project">
      <label class="text-sm">Project
        <select name="project_id" class="border rounded px-3 py-2"><?php foreach ($projects as $p): ?><option value="<?= (int)$p['id'] ?>"><?= htmlspecialchars($p['code'].' — '.$p['name']) ?></option><?php endforeach; ?></select>
      </label>
      <label class="text-sm">Module
        <select name="module_id" class="border rounded px-3 py-2"><?php foreach ($mods as $m): ?><option value="<?= (int)$m['id'] ?>"><?= htmlspecialchars($m['name']) ?></option><?php endforeach; ?></select>
      </label>
      <label class="inline-flex items-center gap-2"><input type="checkbox" name="enabled" value="1" checked> Enabled</label>
      <div><button class="px-3 py-2 rounded bg-gray-900 text-white">Save</button></div>
    </form>
    <?php endif; ?>
  </div>

  <div class="bg-white border rounded-xl p-4 lg:col-span-1">
    <h2 class="font-semibold mb-2">Grant per User</h2>
    <?php if (!$mods || !$users): ?><div class="text-sm text-gray-500">No users or modules found.</div>
    <?php else: ?>
    <form method="post" class="grid gap-3">
      <?php csrf_field(); ?><input type="hidden" name="action" value="toggle_user">
      <label class="text-sm">User
        <select name="user_id" class="border rounded px-3 py-2"><?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars($u['name'].' — '.$u['email']) ?></option><?php endforeach; ?></select>
      </label>
      <label class="text-sm">Module
        <select name="module_id" class="border rounded px-3 py-2"><?php foreach ($mods as $m): ?><option value="<?= (int)$m['id'] ?>"><?= htmlspecialchars($m['name']) ?></option><?php endforeach; ?></select>
      </label>
      <label class="inline-flex items-center gap-2"><input type="checkbox" name="granted" value="1" checked> Granted</label>
      <div><button class="px-3 py-2 rounded bg-gray-900 text-white">Save</button></div>
    </form>
    <p class="text-xs text-gray-500 mt-2">Per-user grant is additive to role caps (e.g., <code>module:slug</code>).</p>
    <?php endif; ?>
  </div>
</div>

<?php
$content = ob_get_clean();
$flash = null;
include __DIR__.'/templates/layout.php';
