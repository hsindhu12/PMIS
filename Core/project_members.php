<?php
session_start();
require_once __DIR__.'/includes/utils.php';
require_once __DIR__.'/config/db.php';
require_once __DIR__.'/includes/auth.php';
require_login();
require_caps('manage_project_members');
$cap_schema = cap_schema_all();

$err = null;
$project_id = (int)($_GET['project_id'] ?? 0);
if ($project_id <= 0) { $err = "Missing project_id."; }

if (($_GET['action'] ?? '') === 'add' && $_SERVER['REQUEST_METHOD']==='POST') {
  try { csrf_check();
    $stmt=$pdo->prepare("INSERT INTO project_user(project_id,user_id,role,created_at) VALUES(?,?,?,NOW()) ON DUPLICATE KEY UPDATE role=VALUES(role), updated_at=NOW()");
    $stmt->execute([$project_id, (int)$_POST['user_id'], $_POST['role'] ?? 'member']);
    flash_set('Member added/updated.'); header("Location: /project_members.php?project_id={$project_id}"); exit;
  } catch (Throwable $e) { $err=$e->getMessage(); }
}
if (($_GET['action'] ?? '') === 'edit' && isset($_GET['pu_id'])) {
  try {
    $pu_id=(int)$_GET['pu_id'];
    $stmt=$pdo->prepare("SELECT pu.*, u.name,u.email FROM project_user pu JOIN users u ON u.id=pu.user_id WHERE pu.id=? AND pu.project_id=?");
    $stmt->execute([$pu_id,$project_id]); $edit_user=$stmt->fetch();
    if ($edit_user && !empty($edit_user['feature_mask'])) { $tmp=json_decode($edit_user['feature_mask'],true); if (is_array($tmp)) $edit_mask=$tmp; }
  } catch (Throwable $e) { $err=$e->getMessage(); }
}

if (($_GET['action'] ?? '') === 'save_mask' && $_SERVER['REQUEST_METHOD']==='POST') {
  try { csrf_check(); $pu_id=(int)$_POST['pu_id']; $mask=[]; foreach($cap_schema as $k=>$v){ if(isset($_POST['cap_'.$k])) $mask[$k]=true; }
    $stmt=$pdo->prepare("UPDATE project_user SET feature_mask=?, updated_at=NOW() WHERE id=? AND project_id=?");
    $stmt->execute([json_encode($mask), $pu_id, $project_id]);
    flash_set('Project permissions saved.'); header("Location: /project_members.php?project_id={$project_id}"); exit;
  } catch (Throwable $e) { $err=$e->getMessage(); }
}

if (($_GET['action'] ?? '') === 'remove' && isset($_GET['id'])) {
  try { $id=(int)$_GET['id']; $pdo->prepare("DELETE FROM project_user WHERE id=?")->execute([$id]); flash_set('Member removed.'); header("Location: /project_members.php?project_id={$project_id}"); exit; } catch (Throwable $e) { $err=$e->getMessage(); }
}

$project=null; $members=[]; $users=[];
try {
  $stmt=$pdo->prepare("SELECT * FROM projects WHERE id=?"); $stmt->execute([$project_id]); $project=$stmt->fetch();
  $members = $pdo->prepare("SELECT pu.*, u.name, u.email FROM project_user pu JOIN users u ON pu.user_id=u.id WHERE pu.project_id=? ORDER BY pu.created_at DESC");
  $members->execute([$project_id]); $members=$members->fetchAll();
  $users = $pdo->query("SELECT id,name,email FROM users ORDER BY name ASC")->fetchAll();
} catch (Throwable $e) { $err = $err ?: $e->getMessage(); }

$page_title = "Project Members";
ob_start();
?>
<?php if ($err): ?><div class="mb-3 p-3 bg-red-50 text-red-700 border border-red-200 rounded"><?= htmlspecialchars($err) ?></div><?php endif; ?>
<h1 class="text-2xl font-semibold mb-4">Project Members — <?= htmlspecialchars($project['name'] ?? '') ?></h1>

<div class="bg-white border rounded-xl p-4 mb-6">
  <form method="post" action="/project_members.php?action=add&project_id=<?= (int)$project_id ?>" class="grid md:grid-cols-4 gap-4 items-end">
    <?php csrf_field(); ?>
    <div><label class="text-sm">User</label><select name="user_id" class="w-full border rounded px-3 py-2"><?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars($u['name']) ?> (<?= htmlspecialchars($u['email']) ?>)</option><?php endforeach; ?></select></div>
    <div><label class="text-sm">Role in Project</label><select name="role" class="w-full border rounded px-3 py-2"><?php foreach (['member','engineer','qa_qc','pm','approver'] as $r): ?><option value="<?= $r ?>"><?= $r ?></option><?php endforeach; ?></select></div>
    <div class="md:col-span-1"><button class="mt-1 px-3 py-2 rounded bg-gray-900 text-white">Add / Update</button></div>
    <div><a class="inline-block mt-1 px-3 py-2 rounded border" href="/projects.php">Back to Projects</a></div>
  </form>
</div>

<div class="bg-white border rounded-xl overflow-hidden">
  <table class="min-w-full text-sm">
    <thead class="bg-gray-100"><tr><th class="text-left p-3">Name</th><th class="text-left p-3">Email</th><th class="text-left p-3">Project Role</th><th class="text-left p-3"></th><th class="text-left p-3"></th></tr></thead>
    <tbody>
      <?php foreach ($members as $m): ?>
      <tr class="border-t">
        <td class="p-3"><?= htmlspecialchars($m['name']) ?></td>
        <td class="p-3"><?= htmlspecialchars($m['email']) ?></td>
        <td class="p-3"><?= htmlspecialchars($m['role']) ?></td>
        <td class="p-3"><a class="text-indigo-700 hover:underline" href="/project_members.php?action=edit&project_id=<?= (int)$project_id ?>&pu_id=<?= (int)$m['id'] ?>">Permissions</a></td>
<td class="p-3 text-right"><a class="text-red-700 hover:underline" href="/project_members.php?action=remove&project_id=<?= (int)$project_id ?>&id=<?= (int)$m['id'] ?>" onclick="return confirm('Remove member?')">Remove</a></td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$members): ?><tr><td colspan="4" class="p-4 text-center text-gray-500">No members yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php
$content = ob_get_clean();
include __DIR__.'/templates/layout.php';
