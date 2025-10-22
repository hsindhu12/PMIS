<?php
session_start();
require_once __DIR__.'/includes/utils.php';
require_once __DIR__.'/config/db.php';
require_once __DIR__.'/includes/auth.php';
require_login();
require_caps('manage_users');

$err = null;

if (($_GET['action'] ?? '') === 'update' && $_SERVER['REQUEST_METHOD']==='POST') {
    try { csrf_check();
        $stmt=$pdo->prepare("UPDATE users SET role=?, company_id=? WHERE id=?");
        $stmt->execute([$_POST['role'] ?? 'member', (int)($_POST['company_id'] ?? 1), (int)$_POST['id']]);
        flash_set('User updated.'); header('Location: /users.php'); exit;
    } catch (Throwable $e) { $err=$e->getMessage(); }
}
if (($_GET['action'] ?? '') === 'reset' && $_SERVER['REQUEST_METHOD']==='POST') {
    try { csrf_check();
        $stmt=$pdo->prepare("UPDATE users SET password_hash=? WHERE id=?");
        $stmt->execute([password_hash($_POST['password'] ?? 'Password@123', PASSWORD_DEFAULT), (int)$_POST['id']]);
        flash_set('Password reset.'); header('Location: /users.php'); exit;
    } catch (Throwable $e) { $err=$e->getMessage(); }
}
if (($_GET['action'] ?? '') === 'delete' && isset($_GET['id'])) {
    try { $id=(int)$_GET['id']; $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$id]); flash_set('User deleted.'); header('Location: /users.php'); exit; } catch (Throwable $e) { $err=$e->getMessage(); }
}
if ($_SERVER['REQUEST_METHOD']==='POST' && !isset($_GET['action'])) {
    try { csrf_check();
        $stmt = $pdo->prepare("INSERT INTO users(name,email,password_hash,role,company_id,created_at) VALUES(?,?,?,?,?,NOW())");
        $stmt->execute([trim($_POST['name'] ?? ''), trim($_POST['email'] ?? ''), password_hash($_POST['password'] ?? 'Password@123', PASSWORD_DEFAULT), $_POST['role'] ?? 'member', (int)($_POST['company_id'] ?? 1)]);
        flash_set("User created."); header("Location: /users.php"); exit;
    } catch (Throwable $e) { $err=$e->getMessage(); }
}

$rows = $pdo->query("SELECT u.*, c.name company_name FROM users u LEFT JOIN companies c ON u.company_id=c.id ORDER BY u.created_at DESC")->fetchAll();
$companies = $pdo->query("SELECT id,name FROM companies ORDER BY name ASC")->fetchAll();
$roles = $pdo->query("SELECT role_key,label FROM roles ORDER BY label ASC")->fetchAll();
$page_title = "Users";
ob_start();
?>
<?php if ($err): ?><div class="mb-3 p-3 bg-red-50 text-red-700 border border-red-200 rounded"><?= htmlspecialchars($err) ?></div><?php endif; ?>
<div class="flex items-center justify-between mb-4">
  <h1 class="text-2xl font-semibold">Users</h1>
  <button onclick="document.getElementById('createUser').showModal()" class="px-3 py-2 rounded bg-gray-900 text-white">New User</button>
</div>
<div class="bg-white border rounded-xl overflow-hidden">
  <table class="min-w-full text-sm">
    <thead class="bg-gray-100"><tr><th class="text-left p-3">Name</th><th class="text-left p-3">Email</th><th class="text-left p-3">Role</th><th class="text-left p-3">Company</th><th class="text-left p-3"></th><th class="text-left p-3"></th></tr></thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
      <tr class="border-t">
        <td class="p-3"><?= htmlspecialchars($r['name']) ?></td>
        <td class="p-3"><?= htmlspecialchars($r['email']) ?></td>
        <td class="p-3">
          <form method="post" action="/users.php?action=update" class="flex items-center gap-2">
            <?php csrf_field(); ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <select name="role" class="border rounded px-2 py-1">
              <?php foreach ($roles as $rl): ?>
                <option value="<?= htmlspecialchars($rl['role_key']) ?>" <?= ($r['role']===$rl['role_key']?'selected':'') ?>><?= htmlspecialchars($rl['label']) ?></option>
              <?php endforeach; ?>
            </select>
            <select name="company_id" class="border rounded px-2 py-1">
              <?php foreach ($companies as $c): ?><option value="<?= (int)$c['id'] ?>" <?= ((int)$r['company_id']===(int)$c['id']?'selected':'') ?>><?= htmlspecialchars($c['name']) ?></option><?php endforeach; ?>
            </select>
            <button class="px-2 py-1 rounded border">Save</button>
          </form>
        </td>
        <td class="p-3"><?= htmlspecialchars($r['company_name'] ?: '-') ?></td>
        <td class="p-3">
          <form method="post" action="/users.php?action=reset" class="flex items-center gap-2">
            <?php csrf_field(); ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <input type="text" name="password" class="border rounded px-2 py-1" placeholder="New password" value="Password@123">
            <button class="px-2 py-1 rounded border">Reset</button>
          </form>
        </td>
        <td class="p-3 text-right"><a class="text-red-700 hover:underline" href="/users.php?action=delete&id=<?= (int)$r['id'] ?>" onclick="return confirm('Delete user?')">Delete</a></td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="6" class="p-4 text-center text-gray-500">No users yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<dialog id="createUser" class="p-0 rounded-xl backdrop:bg-black/30">
  <form method="post" class="bg-white p-6 rounded-xl w-[560px] max-w-full">
    <h2 class="text-lg font-semibold mb-4">Create User</h2>
    <?php csrf_field(); ?>
    <div class="grid grid-cols-2 gap-4">
      <div><label class="text-sm">Name</label><input name="name" class="w-full border rounded px-3 py-2" required></div>
      <div><label class="text-sm">Email</label><input type="email" name="email" class="w-full border rounded px-3 py-2" required></div>
      <div><label class="text-sm">Password</label><input type="text" name="password" class="w-full border rounded px-3 py-2" value="Password@123"></div>
      <div><label class="text-sm">Role</label><select name="role" class="w-full border rounded px-3 py-2"><?php foreach ($roles as $rl): ?><option value="<?= htmlspecialchars($rl['role_key']) ?>"><?= htmlspecialchars($rl['label']) ?></option><?php endforeach; ?></select></div>
      <div><label class="text-sm">Company</label><select name="company_id" class="w-full border rounded px-3 py-2"><?php foreach ($companies as $c): ?><option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="mt-4 flex justify-end gap-2"><button type="button" onclick="this.closest('dialog').close()" class="px-3 py-2 rounded border">Cancel</button><button class="px-3 py-2 rounded bg-gray-900 text-white">Create</button></div>
  </form>
</dialog>
<?php
$content = ob_get_clean();
include __DIR__.'/templates/layout.php';
