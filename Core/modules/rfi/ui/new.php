<?php
$root = dirname(dirname(dirname(__FILE__)));

require_once $root.'/../includes/utils.php';
require_once $root.'/../config/db.php';
require_once $root.'/../includes/auth.php';
require_once $root.'/../includes/modules_runtime.php';
require_login();

// Ensure DB tables exist (idempotent)
$__health = ensure_module_ready($pdo, 'rfi', ['rfi','rfi_message','rfi_attachment','rfi_approver','rfi_audit','rfi_watcher']);
$__note = '';
if (!$__health['ok']) { $__note = 'Module not fully installed. Missing: '.implode(', ', $__health['missing']).'. Use Install / Repair.'; }

$project_id = (int)($_GET['project_id'] ?? 0);
if ($project_id <= 0) { http_response_code(400); echo "Missing project_id"; exit; }
require_project_caps($project_id, ['module:rfi','edit_projects']);

$users = $pdo->query("SELECT id,name FROM users ORDER BY name ASC")->fetchAll();
$err = null; $ok = null;

function next_rfi_number($pdo, $project_id) {
  try {
    $stmt = $pdo->prepare("SELECT number FROM rfi WHERE project_id=? ORDER BY CAST(number AS UNSIGNED) DESC, created_at DESC LIMIT 1");
    $stmt->execute([$project_id]);
    $last = $stmt->fetchColumn();
    if ($last !== false && ctype_digit($last)) return (string)((int)$last + 1);
  } catch (Throwable $e) {}
  return "1";
}
$suggest = next_rfi_number($pdo, $project_id);

if ($_SERVER['REQUEST_METHOD']==='POST') {
  try {
    csrf_check();
    // Basic fields
    $number = trim($_POST['number'] ?? '');
    if ($number === '') $number = $suggest;
    $title  = trim($_POST['title'] ?? '');
    $spec   = trim($_POST['spec_section'] ?? '');
    $priority = $_POST['priority'] ?? 'medium';
    $assigned_to = strlen($_POST['assigned_to'] ?? '') ? (int)$_POST['assigned_to'] : null;
    $due_date = ($_POST['due_date'] ?? null) ?: null;
    $question = trim($_POST['question'] ?? '');
    if ($title === '' || $question === '') throw new Exception('Title and Question are required.');

    // Create RFI
    $stmt=$pdo->prepare("INSERT INTO rfi(project_id,number,title,spec_section,status,priority,asked_by,assigned_to,due_date,question,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,NOW())");
    $stmt->execute([$project_id,$number,$title,$spec,'open',$priority,$_SESSION['user']['id'],$assigned_to,$due_date,$question]);
    $rfi_id = (int)$pdo->lastInsertId();

    // Approvers (ordered)
    $approvers = $_POST['approver_ids'] ?? [];
    $seq = 1;
    foreach ($approvers as $aid) {
      $aid = (int)$aid; if ($aid>0) {
        $pdo->prepare("INSERT INTO rfi_approver(rfi_id,user_id,sequence,required) VALUES(?,?,?,1)")->execute([$rfi_id,$aid,$seq++]);
      }
    }
    // Watchers
    $watchers = $_POST['watcher_ids'] ?? [];
    foreach ($watchers as $wid) { $wid=(int)$wid; if ($wid>0) { $pdo->prepare("INSERT IGNORE INTO rfi_watcher(rfi_id,user_id) VALUES(?,?)")->execute([$rfi_id,$wid]); } }

    // Initial attachments (optional multi-file upload)
    if (!empty($_FILES['files']) && !empty($_FILES['files']['name']) && is_array($_FILES['files']['name'])) {
      $category = $_POST['file_category'] ?: null;
      $baseDir = $root . '/../storage/uploads/rfi/' . $rfi_id;
      if (!is_dir($baseDir)) { mkdir($baseDir, 0775, true); }
      $cnt = count($_FILES['files']['name']);
      for ($i=0; $i<$cnt; $i++) {
        if (!$_FILES['files']['tmp_name'][$i]) continue;
        $name = basename($_FILES['files']['name'][$i]);
        $tmp  = $_FILES['files']['tmp_name'][$i];
        $mime = $_FILES['files']['type'][$i] ?? null;
        $size = (int)($_FILES['files']['size'][$i] ?? 0);
        $target = $baseDir . '/' . $name;
        if (!move_uploaded_file($tmp, $target)) throw new Exception('Failed to move file: ' . $name);
        $rel = '/storage/uploads/rfi/'.$rfi_id.'/'.$name;
        $stmt=$pdo->prepare("INSERT INTO rfi_attachment (rfi_id,file_name,file_path,mime_type,file_size,category,uploaded_by,created_at) VALUES (?,?,?,?,?,?,?,NOW())");
        $stmt->execute([$rfi_id,$name,$rel,$mime,$size,$category,$_SESSION['user']['id'] ?? null]);
      }
    }

    // Audit
    $pdo->prepare("INSERT INTO rfi_audit(rfi_id,user_id,event,meta) VALUES(?,?,?,JSON_OBJECT('number',?))")->execute([$rfi_id,$_SESSION['user']['id'],'created',$number]);

    // Done
    header("Location: /modules/rfi/ui/view.php?id={$rfi_id}&project_id={$project_id}"); exit;
  } catch (Throwable $e) { $err=$e->getMessage(); }
}

$page_title = "New RFI";
ob_start();
?>
<h1 class="text-2xl font-semibold mb-4">New RFI</h1>
<?php if ($__note): ?><div class="mb-3 p-3 bg-amber-50 text-amber-800 border border-amber-200 rounded"><?= htmlspecialchars($__note) ?></div><?php endif; ?>
<?php if ($err): ?><div class="mb-3 p-3 bg-red-50 text-red-700 border border-red-200 rounded"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<form method="post" enctype="multipart/form-data" class="bg-white border rounded-xl p-4 grid md:grid-cols-2 gap-4">
  <?php csrf_field(); ?>
  <div>
    <label class="text-sm">RFI Number</label>
    <input name="number" class="w-full border rounded px-3 py-2" placeholder="<?= htmlspecialchars($suggest) ?>">
    <div class="text-xs text-gray-500 mt-1">Leave blank to auto-use <?= htmlspecialchars($suggest) ?></div>
  </div>
  <div>
    <label class="text-sm">Title</label>
    <input name="title" class="w-full border rounded px-3 py-2" required>
  </div>
  <div>
    <label class="text-sm">Spec Section</label>
    <input name="spec_section" class="w-full border rounded px-3 py-2">
  </div>
  <div>
    <label class="text-sm">Priority</label>
    <select name="priority" class="w-full border rounded px-3 py-2">
      <?php foreach (['low','medium','high','urgent'] as $p): ?>
        <option value="<?= $p ?>"><?= $p ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div>
    <label class="text-sm">Assigned To</label>
    <select name="assigned_to" class="w-full border rounded px-3 py-2">
      <option value="">(Unassigned)</option>
      <?php foreach ($users as $u): ?>
        <option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars($u['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div>
    <label class="text-sm">Due Date</label>
    <input type="date" name="due_date" class="w-full border rounded px-3 py-2">
  </div>
  <div class="md:col-span-2">
    <label class="text-sm">Question</label>
    <textarea name="question" rows="6" class="w-full border rounded px-3 py-2" required></textarea>
  </div>

  <div>
    <label class="text-sm">Approvers (in order)</label>
    <select name="approver_ids[]" class="w-full border rounded px-3 py-2" multiple size="6">
      <?php foreach ($users as $u): ?>
        <option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars($u['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <p class="text-xs text-gray-500 mt-1">Hold Ctrl/Cmd to select multiple. Order is preserved top-to-bottom.</p>
  </div>
  <div>
    <label class="text-sm">Watchers (CC)</label>
    <select name="watcher_ids[]" class="w-full border rounded px-3 py-2" multiple size="6">
      <?php foreach ($users as $u): ?>
        <option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars($u['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="md:col-span-2">
    <label class="text-sm">Initial Attachments (optional)</label>
    <div class="flex items-center gap-2">
      <input type="file" name="files[]" class="border rounded px-2 py-1" multiple>
      <select name="file_category" class="border rounded px-2 py-1">
        <option value="">(Category)</option>
        <option value="question">Question</option>
        <option value="answer">Answer</option>
        <option value="drawing">Drawing</option>
        <option value="reference">Reference</option>
        <option value="govt_note">Govt Note</option>
      </select>
    </div>
    <p class="text-xs text-gray-500 mt-1">You can add or replace files later from the RFI view.</p>
  </div>

  <div class="md:col-span-2 flex justify-end gap-2">
    <a href="/modules/rfi/ui/index.php?project_id=<?= $project_id ?>" class="px-3 py-2 rounded border">Cancel</a>
    <button class="px-3 py-2 rounded bg-gray-900 text-white">Create RFI</button>
  </div>
</form>

<?php
$content = ob_get_clean();
include $root . '/../templates/layout.php';
