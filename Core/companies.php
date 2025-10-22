<?php
session_start();
require_once __DIR__.'/includes/utils.php';
require_once __DIR__.'/config/db.php';
require_once __DIR__.'/includes/auth.php';
require_login();
require_caps('manage_companies');

$err = null;
if (($_GET['action'] ?? '') === 'update' && $_SERVER['REQUEST_METHOD']==='POST') {
  try { csrf_check();
    $stmt=$pdo->prepare("UPDATE companies SET name=?, gst=?, cin=?, address=?, updated_at=NOW() WHERE id=?");
    $stmt->execute([trim($_POST['name'] ?? ''), trim($_POST['gst'] ?? ''), trim($_POST['cin'] ?? ''), trim($_POST['address'] ?? ''), (int)$_POST['id']]);
    flash_set('Company updated.'); header('Location: /companies.php'); exit;
  } catch (Throwable $e) { $err=$e->getMessage(); }
}
if (($_GET['action'] ?? '') === 'delete' && isset($_GET['id'])) {
  try { $id=(int)$_GET['id']; $pdo->prepare("DELETE FROM companies WHERE id=?")->execute([$id]); flash_set('Company deleted.'); header('Location: /companies.php'); exit; } catch (Throwable $e) { $err=$e->getMessage(); }
}
if ($_SERVER['REQUEST_METHOD']==='POST' && !isset($_GET['action'])) {
  try { csrf_check();
    $stmt=$pdo->prepare("INSERT INTO companies(name,gst,cin,address,created_at) VALUES(?,?,?,?,NOW())");
    $stmt->execute([trim($_POST['name'] ?? ''), trim($_POST['gst'] ?? ''), trim($_POST['cin'] ?? ''), trim($_POST['address'] ?? '')]);
    flash_set('Company created.'); header('Location: /companies.php'); exit;
  } catch (Throwable $e) { $err=$e->getMessage(); }
}

$rows = $pdo->query("SELECT * FROM companies ORDER BY id DESC")->fetchAll();
$page_title = "Companies";
ob_start();
?>
<?php if ($err): ?><div class="mb-3 p-3 bg-red-50 text-red-700 border border-red-200 rounded"><?= htmlspecialchars($err) ?></div><?php endif; ?>
<div class="flex items-center justify-between mb-4">
  <h1 class="text-2xl font-semibold">Companies</h1>
  <button onclick="document.getElementById('createCompany').showModal()" class="px-3 py-2 rounded bg-gray-900 text-white">New Company</button>
</div>
<div class="bg-white border rounded-xl overflow-hidden">
  <table class="min-w-full text-sm">
    <thead class="bg-gray-100"><tr>
      <th class="text-left p-3">ID</th><th class="text-left p-3">Name</th><th class="text-left p-3">GST</th><th class="text-left p-3">CIN</th><th class="text-left p-3">Address</th><th class="text-left p-3"></th>
    </tr></thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
      <tr class="border-t">
        <td class="p-3"><?= (int)$r['id'] ?></td>
        <td class="p-3"><?= htmlspecialchars($r['name']) ?></td>
        <td class="p-3"><?= htmlspecialchars($r['gst'] ?: '-') ?></td>
        <td class="p-3"><?= htmlspecialchars($r['cin'] ?: '-') ?></td>
        <td class="p-3"><?= nl2br(htmlspecialchars($r['address'] ?: '-')) ?></td>
        <td class="p-3 text-right">
          <button onclick="document.getElementById('edit<?= (int)$r['id'] ?>').showModal()" class="text-blue-700 hover:underline mr-3">Edit</button>
          <a class="text-red-700 hover:underline" href="/companies.php?action=delete&id=<?= (int)$r['id'] ?>" onclick="return confirm('Delete company?')">Delete</a>
          <dialog id="edit<?= (int)$r['id'] ?>" class="p-0 rounded-xl backdrop:bg-black/30">
            <form method="post" action="/companies.php?action=update" class="bg-white p-6 rounded-xl w-[560px] max-w-full">
              <?php csrf_field(); ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <h2 class="text-lg font-semibold mb-4">Edit Company</h2>
              <div class="grid grid-cols-2 gap-4">
                <div><label class="text-sm">Name</label><input name="name" class="w-full border rounded px-3 py-2" value="<?= htmlspecialchars($r['name']) ?>"></div>
                <div><label class="text-sm">GST</label><input name="gst" class="w-full border rounded px-3 py-2" value="<?= htmlspecialchars($r['gst']) ?>"></div>
                <div><label class="text-sm">CIN</label><input name="cin" class="w-full border rounded px-3 py-2" value="<?= htmlspecialchars($r['cin']) ?>"></div>
                <div class="col-span-2"><label class="text-sm">Address</label><textarea name="address" class="w-full border rounded px-3 py-2" rows="3"><?= htmlspecialchars($r['address']) ?></textarea></div>
              </div>
              <div class="mt-4 flex justify-end gap-2"><button type="button" onclick="this.closest('dialog').close()" class="px-3 py-2 rounded border">Cancel</button><button class="px-3 py-2 rounded bg-gray-900 text-white">Save</button></div>
            </form>
          </dialog>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="6" class="p-4 text-center text-gray-500">No companies yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<dialog id="createCompany" class="p-0 rounded-xl backdrop:bg-black/30">
  <form method="post" class="bg-white p-6 rounded-xl w-[560px] max-w-full">
    <h2 class="text-lg font-semibold mb-4">Create Company</h2>
    <?php csrf_field(); ?>
    <div class="grid grid-cols-2 gap-4">
      <div><label class="text-sm">Name</label><input name="name" class="w-full border rounded px-3 py-2" required></div>
      <div><label class="text-sm">GST</label><input name="gst" class="w-full border rounded px-3 py-2"></div>
      <div><label class="text-sm">CIN</label><input name="cin" class="w-full border rounded px-3 py-2"></div>
      <div class="col-span-2"><label class="text-sm">Address</label><textarea name="address" class="w-full border rounded px-3 py-2" rows="3"></textarea></div>
    </div>
    <div class="mt-4 flex justify-end gap-2"><button type="button" onclick="this.closest('dialog').close()" class="px-3 py-2 rounded border">Cancel</button><button class="px-3 py-2 rounded bg-gray-900 text-white">Create</button></div>
  </form>
</dialog>
<?php
$content = ob_get_clean();
$flash = flash_get();
include __DIR__.'/templates/layout.php';
