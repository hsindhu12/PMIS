<?php
session_start();
require_once __DIR__.'/includes/utils.php';
require_once __DIR__.'/config/db.php';
require_once __DIR__.'/includes/auth.php';
require_login();
require_caps('manage_companies'); // super_admin by default

$err = null; $ok = null;

// Capability schema
$cap_schema = cap_schema_all(); /* dynamic: core + modules */
/* static fallback left for reference: [
  'manage_companies' => 'Manage companies',
  'manage_users' => 'Manage users',
  'manage_modules' => 'Manage modules (upload/enable)',
  'uninstall_modules' => 'Uninstall modules',
  'manage_project_members' => 'Manage project members',
  'edit_projects' => 'Edit projects',
  'view_projects' => 'View projects',
]; */

if (($_GET['action'] ?? '') === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
  try { csrf_check();
    $role_key = trim($_POST['role_key'] ?? ''); $label = trim($_POST['label'] ?? '');
    if (!$role_key || !$label) throw new Exception('Role key and label are required');
    if (!preg_match('~^[a-zA-Z0-9_\-]{2,50}$~', $role_key)) throw new Exception('Invalid role key');
    $stmt=$pdo->prepare("INSERT INTO roles(role_key,label,capabilities,created_at) VALUES(?,?,?,NOW())");
    $stmt->execute([$role_key,$label,json_encode(['view_projects'=>true])]);
    $ok = "Role '$role_key' created.";
  } catch (Throwable $e) { $err = $e->getMessage(); }
}
if (($_GET['action'] ?? '') === 'delete' && isset($_GET['role_key'])) {
  try { $rk = $_GET['role_key']; if ($rk==='super_admin') throw new Exception('Cannot delete super_admin');
    $c=$pdo->prepare("SELECT COUNT(*) c FROM users WHERE role=?"); $c->execute([$rk]); $n=$c->fetch()['c'] ?? 0;
    if ($n>0) throw new Exception('Cannot delete: users are assigned to this role');
    $pdo->prepare("DELETE FROM roles WHERE role_key=?")->execute([$rk]); $ok = "Role '$rk' deleted.";
  } catch (Throwable $e) { $err = $e->getMessage(); }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_GET['action'])) {
  try { csrf_check();
    $role_key = $_POST['role_key'] ?? ''; $label = trim($_POST['label'] ?? '');
    $caps = []; foreach ($cap_schema as $k=>$v) { if (!empty($_POST['cap_'.$k])) $caps[$k]=true; }
    $json = json_encode($caps);
    $stmt = $pdo->prepare("UPDATE roles SET label=?, capabilities=?, updated_at=NOW() WHERE role_key=?");
    $stmt->execute([$label, $json, $role_key]);
    $ok = "Role '{$role_key}' updated.";
  } catch (Throwable $e) { $err = $e->getMessage(); }
}

$roles = $pdo->query("SELECT * FROM roles ORDER BY FIELD(role_key,'super_admin','company_admin','member','govt_rep'), role_key")->fetchAll();
$page_title = "Role Editor";
ob_start();
?>
<h1 class="text-2xl font-semibold mb-4">Role Editor</h1>

<div class="bg-white border rounded-xl p-4 mb-6">
  <form method="post" action="/roles.php?action=create" class="flex flex-wrap items-end gap-3">
    <?php csrf_field(); ?>
    <div><label class="text-sm">Role Key</label><input name="role_key" class="border rounded px-2 py-1" placeholder="e.g. site_supervisor"></div>
    <div><label class="text-sm">Label</label><input name="label" class="border rounded px-2 py-1" placeholder="e.g. Site Supervisor"></div>
    <button class="px-3 py-2 rounded bg-gray-900 text-white">Create Role</button>
  </form>
</div>

<?php if ($err): ?><div class="mb-3 p-3 bg-red-50 text-red-700 border border-red-200 rounded"><?= htmlspecialchars($err) ?></div><?php endif; ?>
<?php if ($ok): ?><div class="mb-3 p-3 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded"><?= htmlspecialchars($ok) ?></div><?php endif; ?>

<div class="space-y-6">
<?php foreach ($roles as $r):
  $caps = $r['capabilities'] ? json_decode($r['capabilities'], true) : [];
?>
  <form method="post" class="bg-white border rounded-xl p-4">
    <?php csrf_field(); ?>
    <input type="hidden" name="role_key" value="<?= htmlspecialchars($r['role_key']) ?>">
    <div class="flex items-center justify-between mb-3">
      <div class="font-semibold"><?= htmlspecialchars($r['role_key']) ?></div>
      <div class="flex items-center gap-2">
        <label class="text-sm text-gray-600">Label</label>
        <input name="label" value="<?= htmlspecialchars($r['label']) ?>" class="border rounded px-2 py-1">
        <button class="px-3 py-2 rounded bg-gray-900 text-white">Save</button>
        <?php if ($r['role_key'] !== 'super_admin'): ?>
          <a class="px-2 py-1 rounded border text-red-700" href="/roles.php?action=delete&role_key=<?= urlencode($r['role_key']) ?>" onclick="return confirm('Delete role?')">Delete</a>
        <?php endif; ?>
      </div>
    </div>
    <div class="grid md:grid-cols-3 gap-3">
      <?php foreach ($cap_schema as $ck=>$clabel): ?>
        <label class="inline-flex items-center gap-2 bg-gray-50 p-2 rounded border">
          <input type="checkbox" name="cap_<?= $ck ?>" value="1" <?= !empty($caps[$ck]) ? 'checked' : '' ?>>
          <span class="text-sm"><?= htmlspecialchars($clabel) ?></span>
        </label>
      <?php endforeach; ?>
    </div>
  </form>
<?php endforeach; ?>
</div>
<?php
$content = ob_get_clean();
include __DIR__.'/templates/layout.php';
