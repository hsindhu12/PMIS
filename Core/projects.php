<?php
session_start();
ini_set('display_errors', 0);
ini_set('log_errors', 1);
require_once __DIR__.'/includes/utils.php';
require_once __DIR__.'/config/db.php';
require_once __DIR__.'/includes/auth.php';
require_login();

function ensure_companies_table(PDO $pdo) {
  $pdo->exec("CREATE TABLE IF NOT EXISTS companies (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(190) NOT NULL,
    gst VARCHAR(20), cin VARCHAR(30), address TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL
  )");
  $c = $pdo->query("SELECT COUNT(*) AS c FROM companies")->fetch();
  if ((int)($c['c'] ?? 0) === 0) {
    $stmt = $pdo->prepare("INSERT INTO companies(name,gst,cin,address,created_at) VALUES(?,?,?,?,NOW())");
    $stmt->execute(['Default Company','','','']);
  }
}
function ensure_projects_table(PDO $pdo) {
  $pdo->exec("CREATE TABLE IF NOT EXISTS projects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    company_id INT NOT NULL,
    code VARCHAR(50) UNIQUE,
    name VARCHAR(190) NOT NULL,
    location VARCHAR(190),
    start_date DATE NULL,
    end_date DATE NULL,
    status ENUM('planning','active','on_hold','closed') DEFAULT 'planning',
    budget DECIMAL(18,2) DEFAULT 0,
    govt_view TINYINT(1) DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL
  )");
}
try { ensure_companies_table($pdo); ensure_projects_table($pdo); } catch (Throwable $e) { $bootstrap_err = $e->getMessage(); }

$action = $_GET['action'] ?? 'list';
$err = null;
$flash = flash_get();

if ($action === 'create' && $_SERVER['REQUEST_METHOD']==='POST') {
  try {
    csrf_check();
    $company_id = $_SESSION['user']['company_id'] ?? null;
    if (($_SESSION['user']['role'] ?? '') === 'super_admin') { $company_id = (int)($_POST['company_id'] ?? 1); }
    elseif (!$company_id) { $company_id = 1; }
    $stmt=$pdo->prepare("INSERT INTO projects(company_id,code,name,location,start_date,end_date,status,budget,govt_view,created_at) VALUES(?,?,?,?,?,?,?,?,?,NOW())");
    $stmt->execute([$company_id, trim($_POST['code'] ?? ''), trim($_POST['name'] ?? ''), trim($_POST['location'] ?? ''), ($_POST['start_date'] ?? null) ?: null, ($_POST['end_date'] ?? null) ?: null, $_POST['status'] ?? 'planning', (float)($_POST['budget'] ?? 0), isset($_POST['govt_view'])?1:0 ]);
    flash_set("Project created."); header("Location: /projects.php"); exit;
  } catch (Throwable $e) { $err = "Create failed: ".$e->getMessage(); }
}
if ($action === 'update' && $_SERVER['REQUEST_METHOD']==='POST') {
  try {
    csrf_check();
    $stmt=$pdo->prepare("UPDATE projects SET company_id=?, code=?, name=?, location=?, start_date=?, end_date=?, status=?, budget=?, govt_view=?, updated_at=NOW() WHERE id=?");
    $stmt->execute([(int)($_POST['company_id'] ?? 1), trim($_POST['code'] ?? ''), trim($_POST['name'] ?? ''), trim($_POST['location'] ?? ''), ($_POST['start_date'] ?? null) ?: null, ($_POST['end_date'] ?? null) ?: null, $_POST['status'] ?? 'planning', (float)($_POST['budget'] ?? 0), isset($_POST['govt_view'])?1:0, (int)($_POST['id'] ?? 0)]);
    flash_set('Project updated.'); header('Location: /projects.php'); exit;
  } catch (Throwable $e) { $err = "Update failed: ".$e->getMessage(); }
}
if ($action === 'delete' && isset($_GET['id'])) {
  try { $id=(int)$_GET['id']; $pdo->prepare("DELETE FROM projects WHERE id=?")->execute([$id]); flash_set('Project deleted.'); header('Location: /projects.php'); exit; } catch (Throwable $e) { $err=$e->getMessage(); }
}

try {
  $rows = $pdo->query("SELECT p.*, c.name as company_name FROM projects p LEFT JOIN companies c ON p.company_id=c.id ORDER BY p.created_at DESC")->fetchAll();
// Remember last project if coming back from members or edit dialogs
if (!empty($_GET['id'])) { $_SESSION['last_project_id'] = (int)$_GET['id']; }
  $companies = $pdo->query("SELECT id,name FROM companies ORDER BY name ASC")->fetchAll();
} catch (Throwable $e) { $err = $err ?: $e->getMessage(); $rows = $rows ?? []; $companies = $companies ?? []; }

$page_title = "Projects";
ob_start();
?>
<?php if (!empty($bootstrap_err)): ?><div class="mb-3 p-3 bg-red-50 text-red-700 border border-red-200 rounded"><?= htmlspecialchars($bootstrap_err) ?></div><?php endif; ?>
<?php if ($err): ?><div class="mb-3 p-3 bg-red-50 text-red-700 border border-red-200 rounded"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<div class="flex items-center justify-between mb-4">
  <h1 class="text-2xl font-semibold">Projects</h1>
  <button onclick="document.getElementById('createModal').showModal()" class="px-3 py-2 rounded bg-gray-900 text-white">New Project</button>
</div>

<div class="bg-white border rounded-xl overflow-hidden">
  <table class="min-w-full text-sm">
    <thead class="bg-gray-100"><tr>
      <th class="text-left p-3">Code</th><th class="text-left p-3">Name</th><th class="text-left p-3">Company</th><th class="text-left p-3">Status</th><th class="text-left p-3">Govt View</th><th class="text-left p-3">Budget</th><th class="text-left p-3"></th>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr class="border-t">
        <td class="p-3"><?= htmlspecialchars($r['code']) ?></td>
        <td class="p-3"><?= htmlspecialchars($r['name']) ?></td>
        <td class="p-3"><?= htmlspecialchars($r['company_name'] ?: '-') ?></td>
        <td class="p-3"><?= htmlspecialchars($r['status']) ?></td>
        <td class="p-3"><?= !empty($r['govt_view']) ? 'Yes' : 'No' ?></td>
        <td class="p-3">₹<?= number_format((float)$r['budget'],2) ?></td>
        <td class="p-3 text-right">
          <a href="/project_members.php?project_id=<?= (int)$r['id'] ?>" class="text-indigo-700 hover:underline mr-3">Members</a>
          <button onclick="document.getElementById('editP<?= (int)$r['id'] ?>').showModal()" class="text-blue-700 hover:underline mr-3">Edit</button>
          <a class="text-red-600 hover:underline" href="/projects.php?action=delete&id=<?= (int)$r['id'] ?>" onclick="return confirm('Delete project?')">Delete</a>
          <dialog id="editP<?= (int)$r['id'] ?>" class="p-0 rounded-xl backdrop:bg-black/30">
            <form method="post" action="/projects.php?action=update" class="bg-white p-6 rounded-xl w-[640px] max-w-full">
              <?php csrf_field(); ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <h2 class="text-lg font-semibold mb-4">Edit Project</h2>
              <div class="grid grid-cols-2 gap-4">
                <?php if (($_SESSION['user']['role'] ?? '') === 'super_admin'): ?>
                <div><label class="text-sm">Company</label>
                  <select name="company_id" class="w-full border rounded px-3 py-2">
                    <?php foreach ($companies as $c): ?><option value="<?= (int)$c['id'] ?>" <?= ((int)$c['id']===(int)$r['company_id']?'selected':'') ?>><?= htmlspecialchars($c['name']) ?></option><?php endforeach; ?>
                  </select>
                </div>
                <?php endif; ?>
                <div><label class="text-sm">Code</label><input name="code" class="w-full border rounded px-3 py-2" value="<?= htmlspecialchars($r['code']) ?>"></div>
                <div><label class="text-sm">Name</label><input name="name" class="w-full border rounded px-3 py-2" value="<?= htmlspecialchars($r['name']) ?>"></div>
                <div><label class="text-sm">Location</label><input name="location" class="w-full border rounded px-3 py-2" value="<?= htmlspecialchars($r['location']) ?>"></div>
                <div><label class="text-sm">Budget</label><input type="number" step="0.01" name="budget" class="w-full border rounded px-3 py-2" value="<?= htmlspecialchars($r['budget']) ?>"></div>
                <div><label class="text-sm">Start Date</label><input type="date" name="start_date" class="w-full border rounded px-3 py-2" value="<?= htmlspecialchars($r['start_date']) ?>"></div>
                <div><label class="text-sm">End Date</label><input type="date" name="end_date" class="w-full border rounded px-3 py-2" value="<?= htmlspecialchars($r['end_date']) ?>"></div>
                <div><label class="text-sm">Status</label>
                  <select name="status" class="w-full border rounded px-3 py-2">
                    <?php foreach (['planning','active','on_hold','closed'] as $s): ?><option value="<?= $s ?>" <?= ($r['status']===$s?'selected':'') ?>><?= $s ?></option><?php endforeach; ?>
                  </select>
                </div>
                <div class="flex items-end"><label class="inline-flex items-center gap-2"><input type="checkbox" name="govt_view" value="1" <?= !empty($r['govt_view'])?'checked':'' ?>> Govt View</label></div>
              </div>
              <div class="mt-4 flex justify-end gap-2"><button type="button" onclick="this.closest('dialog').close()" class="px-3 py-2 rounded border">Cancel</button><button class="px-3 py-2 rounded bg-gray-900 text-white">Save</button></div>
            </form>
          </dialog>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="p-4 text-center text-gray-500">No projects yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>

<dialog id="createModal" class="p-0 rounded-xl backdrop:bg-black/30">
  <form method="post" action="/projects.php?action=create" class="bg-white p-6 rounded-xl w-[640px] max-w-full">
    <h2 class="text-lg font-semibold mb-4">Create Project</h2>
    <?php csrf_field(); ?>
    <div class="grid grid-cols-2 gap-4">
      <?php if (($_SESSION['user']['role'] ?? '') === 'super_admin'): ?>
      <div>
        <label class="text-sm">Company</label>
        <select name="company_id" class="w-full border rounded px-3 py-2">
          <?php foreach ($companies as $c): ?><option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>
      <div><label class="text-sm">Code</label><input name="code" class="w-full border rounded px-3 py-2" required></div>
      <div><label class="text-sm">Name</label><input name="name" class="w-full border rounded px-3 py-2" required></div>
      <div><label class="text-sm">Location</label><input name="location" class="w-full border rounded px-3 py-2"></div>
      <div><label class="text-sm">Budget</label><input type="number" step="0.01" name="budget" class="w-full border rounded px-3 py-2"></div>
      <div><label class="text-sm">Start Date</label><input type="date" name="start_date" class="w-full border rounded px-3 py-2"></div>
      <div><label class="text-sm">End Date</label><input type="date" name="end_date" class="w-full border rounded px-3 py-2"></div>
      <div><label class="text-sm">Status</label><select name="status" class="w-full border rounded px-3 py-2"><option value="planning">Planning</option><option value="active">Active</option><option value="on_hold">On hold</option><option value="closed">Closed</option></select></div>
      <div class="flex items-end"><label class="inline-flex items-center gap-2"><input type="checkbox" name="govt_view" value="1"> Govt View</label></div>
    </div>
    <div class="mt-4 flex justify-end gap-2"><button type="button" onclick="this.closest('dialog').close()" class="px-3 py-2 rounded border">Cancel</button><button class="px-3 py-2 rounded bg-gray-900 text-white">Create</button></div>
  </form>
</dialog>
<?php
$content = ob_get_clean();
$flash = $flash ?? null;
include __DIR__.'/templates/layout.php';
