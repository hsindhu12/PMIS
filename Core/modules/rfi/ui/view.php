<?php
$root = dirname(dirname(dirname(__FILE__)));

require_once $root.'/../includes/utils.php';
require_once $root.'/../config/db.php';
require_once $root.'/../includes/auth.php';
require_once $root.'/../includes/modules_runtime.php';
require_login();

$__health = ensure_module_ready($pdo, 'rfi', ['rfi','rfi_message','rfi_attachment','rfi_approver','rfi_audit','rfi_watcher']);
$__note = '';
if (!$__health['ok']) { $__note = 'Module not fully installed. Missing: '.implode(', ', $__health['missing']).'. Use Install / Repair.'; }

$rfi_id = (int)($_GET['id'] ?? 0);
$project_id = (int)($_GET['project_id'] ?? 0);
if ($rfi_id<=0 || $project_id<=0) { http_response_code(400); echo "Missing id/project_id"; exit; }
require_project_caps($project_id, ['module:rfi','view_projects']);

$err=null; $ok=null;
$me = current_user();

function audit($pdo,$rfi_id,$user_id,$event,$metaArr=[]) {
  $meta = json_encode($metaArr);
  $stmt=$pdo->prepare("INSERT INTO rfi_audit(rfi_id,user_id,event,meta) VALUES(?,?,?,?)");
  $stmt->execute([$rfi_id,$user_id,$event,$meta]);
}

// Batch upload (multi files + categories)
if (($_GET['action'] ?? '') === 'upload_batch' && $_SERVER['REQUEST_METHOD']==='POST') {
  try { csrf_check();
    if (!can_project($project_id,'edit_projects')) throw new Exception('No permission to edit');
    if (empty($_FILES['files'])) throw new Exception('No files selected');
    $category = $_POST['category'] ?: null;
    $base = $root . '/../storage/uploads/rfi/' . $rfi_id;
    if (!is_dir($base)) { mkdir($base, 0775, true); }
    $count = count($_FILES['files']['name']);
    for ($i=0; $i<$count; $i++) {
      if (!$_FILES['files']['tmp_name'][$i]) continue;
      $name = basename($_FILES['files']['name'][$i]);
      $tmp  = $_FILES['files']['tmp_name'][$i];
      $mime = $_FILES['files']['type'][$i] ?? null;
      $size = (int)($_FILES['files']['size'][$i] ?? 0);
      $target = $base . '/' . $name;
      if (!move_uploaded_file($tmp, $target)) throw new Exception('Failed to move ' . $name);
      $rel = '/storage/uploads/rfi/'.$rfi_id.'/'.$name;
      $stmt=$pdo->prepare("INSERT INTO rfi_attachment (rfi_id,file_name,file_path,mime_type,file_size,category,uploaded_by,created_at) VALUES (?,?,?,?,?,?,?,NOW())");
      $stmt->execute([$rfi_id,$name,$rel,$mime,$size,$category,$_SESSION['user']['id'] ?? null]);
    }
    $ok = 'Files uploaded.'; audit($pdo,$rfi_id,$me['id'],'attach_batch',['count'=>$count]);
  } catch (Throwable $e) { $err=$e->getMessage(); }
}

// Replace file (versioning)
if (($_GET['action'] ?? '') === 'replace_file' && $_SERVER['REQUEST_METHOD']==='POST') {
  try { csrf_check();
    if (!can_project($project_id,'edit_projects')) throw new Exception('No permission');
    $aid = (int)($_GET['aid'] ?? 0);
    $old = $pdo->prepare("SELECT * FROM rfi_attachment WHERE id=? AND rfi_id=?");
    $old->execute([$aid,$rfi_id]); $prev = $old->fetch();
    if (!$prev) throw new Exception('Attachment not found');
    if (empty($_FILES['file']['tmp_name'])) throw new Exception('No file selected');

    $base = $root . '/../storage/uploads/rfi/' . $rfi_id;
    if (!is_dir($base)) mkdir($base, 0775, true);
    $name = basename($_FILES['file']['name']);
    $tmp  = $_FILES['file']['tmp_name'];
    $mime = $_FILES['file']['type'] ?? null;
    $size = (int)($_FILES['file']['size'] ?? 0);

    $target = $base . '/' . $name;
    if (!move_uploaded_file($tmp, $target)) throw new Exception('Move failed');

    $rel = '/storage/uploads/rfi/'.$rfi_id.'/'.$name;
    $ver = ((int)$prev['version'] ?: 1) + 1;
    $stmt=$pdo->prepare("INSERT INTO rfi_attachment (rfi_id, file_name, file_path, mime_type, file_size, category, uploaded_by, version, replaces_attachment_id, created_at)
                         VALUES (?,?,?,?,?,?,?,?,?,NOW())");
    $stmt->execute([$rfi_id,$name,$rel,$mime,$size,$prev['category'],$_SESSION['user']['id'] ?? null,$ver,$prev['id']]);
    $ok = 'New version uploaded.'; audit($pdo,$rfi_id,$me['id'],'replace',['aid'=>$aid]);
  } catch (Throwable $e) { $err=$e->getMessage(); }
}

// Submit, quick status, decision with reason
if (($_GET['action'] ?? '') === 'submit' && $_SERVER['REQUEST_METHOD']==='POST') {
  try { csrf_check();
    if (!can_project($project_id,'edit_projects')) throw new Exception('No permission to submit');
    $pdo->prepare("UPDATE rfi SET status='submitted', updated_at=NOW() WHERE id=?")->execute([$rfi_id]);
    audit($pdo,$rfi_id,$me['id'],'submitted');
    $ok='Submitted for approval.';
  } catch (Throwable $e) { $err=$e->getMessage(); }
}
if (($_GET['action'] ?? '') === 'quick' && $_SERVER['REQUEST_METHOD']==='POST') {
  try { csrf_check();
    if (!can_project($project_id,'edit_projects')) throw new Exception('No permission to edit');
    $op = $_POST['op'] ?? '';
    if ($op === 'answered') { $pdo->prepare("UPDATE rfi SET status='answered', updated_at=NOW() WHERE id=?")->execute([$rfi_id]); audit($pdo,$rfi_id,$me['id'],'answered'); }
    if ($op === 'closed')   { $pdo->prepare("UPDATE rfi SET status='closed', closed_at=NOW(), updated_at=NOW() WHERE id=?")->execute([$rfi_id]); audit($pdo,$rfi_id,$me['id'],'closed'); }
    if ($op === 'reopen')   { $pdo->prepare("UPDATE rfi SET status='open', updated_at=NOW() WHERE id=?")->execute([$rfi_id]); audit($pdo,$rfi_id,$me['id'],'reopen'); }
    $ok = 'Status updated.';
  } catch (Throwable $e) { $err=$e->getMessage(); }
}
if (($_GET['action'] ?? '') === 'decision' && $_SERVER['REQUEST_METHOD']==='POST') {
  try { csrf_check();
    $decision = $_POST['decision'] ?? ''; $comment = trim($_POST['comment'] ?? ''); $reason = $_POST['reason_code'] ?? null;
    $stmt=$pdo->prepare("SELECT * FROM rfi_approver WHERE rfi_id=? AND user_id=? AND decision='pending' ORDER BY sequence ASC LIMIT 1");
    $stmt->execute([$rfi_id, $me['id']]); $ap = $stmt->fetch();
    if (!$ap) throw new Exception('No pending approval assigned to you.');
    $pdo->prepare("UPDATE rfi_approver SET decision=?, decided_at=NOW(), comment=?, reason_code=? WHERE id=?")->execute([$decision,$comment,$reason,$ap['id']]);
    audit($pdo,$rfi_id,$me['id'],$decision, ['comment'=>$comment,'reason'=>$reason,'sequence'=>$ap['sequence']]);
    if ($decision==='rejected') {
      $pdo->prepare("UPDATE rfi SET status='rejected', updated_at=NOW() WHERE id=?")->execute([$rfi_id]);
    } else {
      $chk=$pdo->prepare("SELECT SUM(decision='approved' AND required=1) a, SUM(required=1) r FROM rfi_approver WHERE rfi_id=?");
      $chk->execute([$rfi_id]); $row=$chk->fetch();
      if ((int)$row['a'] >= (int)$row['r']) { $pdo->prepare("UPDATE rfi SET status='approved', updated_at=NOW() WHERE id=?")->execute([$rfi_id]); }
    }
    $ok = 'Decision recorded.';
  } catch (Throwable $e) { $err=$e->getMessage(); }
}

// Query data
$stmt=$pdo->prepare("SELECT r.*, u1.name asked_by_name, u2.name assigned_to_name FROM rfi r LEFT JOIN users u1 ON u1.id=r.asked_by LEFT JOIN users u2 ON u2.id=r.assigned_to WHERE r.id=? AND r.project_id=?");
$stmt->execute([$rfi_id,$project_id]);
$r = $stmt->fetch();

$messages = $pdo->prepare("SELECT m.*, u.name FROM rfi_message m JOIN users u ON u.id=m.user_id WHERE rfi_id=? ORDER BY created_at ASC");
$messages->execute([$rfi_id]);
$messages = $messages->fetchAll();

$users = $pdo->query("SELECT id,name FROM users ORDER BY name ASC")->fetchAll();
$files = $pdo->prepare("SELECT * FROM rfi_attachment WHERE rfi_id=? ORDER BY created_at DESC");
$files->execute([$rfi_id]); $files = $files->fetchAll();
$approvers = $pdo->prepare("SELECT ra.*, u.name FROM rfi_approver ra JOIN users u ON u.id=ra.user_id WHERE ra.rfi_id=? ORDER BY sequence ASC");
$approvers->execute([$rfi_id]); $approvers = $approvers->fetchAll();
$audit = $pdo->prepare("SELECT a.*, u.name FROM rfi_audit a LEFT JOIN users u ON u.id=a.user_id WHERE a.rfi_id=? ORDER BY a.created_at DESC");
$audit->execute([$rfi_id]); $audit = $audit->fetchAll();

$page_title = "RFI #".$r['number'];
$print = isset($_GET['print']);
ob_start();
?>
<div class="<?= $print ? '' : 'flex items-center justify-between mb-4' ?>">
  <h1 class="text-2xl font-semibold">RFI #<?= htmlspecialchars($r['number']) ?></h1>
  <?php if (!$print): ?>
  <div class="flex items-center gap-2">
    <a href="/modules/rfi/ui/index.php?project_id=<?= $project_id ?>" class="px-3 py-2 rounded border">Back</a>
    <a href="/modules/rfi/ui/view.php?id=<?= $rfi_id ?>&project_id=<?= $project_id ?>&print=1" class="px-3 py-2 rounded border" target="_blank">Print</a>
    <a href="/modules_open.php?slug=rfi" class="px-3 py-2 rounded border">Install / Repair</a>
  </div>
  <?php endif; ?>
</div>
<?php if ($__note): ?><div class="mb-3 p-3 bg-amber-50 text-amber-800 border border-amber-200 rounded"><?= htmlspecialchars($__note) ?></div><?php endif; ?>
<?php if ($err): ?><div class="mb-3 p-3 bg-red-50 text-red-700 border border-red-200 rounded"><?= htmlspecialchars($err) ?></div><?php endif; ?>
<?php if ($ok): ?><div class="mb-3 p-3 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded"><?= htmlspecialchars($ok) ?></div><?php endif; ?>

<div class="grid md:grid-cols-3 gap-4">
  <div class="md:col-span-2 bg-white border rounded-xl p-4">
    <h2 class="font-semibold mb-2"><?= htmlspecialchars($r['title']) ?> <span class="text-xs text-gray-500">[<?= htmlspecialchars($r['status']) ?>]</span></h2>
    <div class="text-sm text-gray-600 mb-4">Asked by <?= htmlspecialchars($r['asked_by_name']) ?> • Assigned to <?= htmlspecialchars($r['assigned_to_name'] ?: '—') ?> • Priority <?= htmlspecialchars($r['priority']) ?> • Due <?= htmlspecialchars($r['due_date'] ?: '—') ?> • Created <?= htmlspecialchars($r['created_at']) ?></div>
    <div class="prose max-w-none">
      <h3 class="font-semibold mb-1">Question</h3>
      <div class="whitespace-pre-wrap text-sm"><?= nl2br(htmlspecialchars($r['question'])) ?></div>
      <?php if ($r['answer']): ?>
      <h3 class="font-semibold mt-4 mb-1">Answer</h3>
      <div class="whitespace-pre-wrap text-sm"><?= nl2br(htmlspecialchars($r['answer'] ?? '')) ?></div>
      <?php endif; ?>
    </div>
    <hr class="my-4">
    <h3 class="font-semibold mb-2">Thread</h3>
    <div class="space-y-3">
      <?php foreach ($messages as $m): ?>
        <div class="bg-gray-50 border rounded p-3">
          <div class="text-xs text-gray-500 mb-1"><?= htmlspecialchars($m['name']) ?> • <?= htmlspecialchars($m['created_at']) ?></div>
          <div class="whitespace-pre-wrap text-sm"><?= nl2br(htmlspecialchars($m['body'])) ?></div>
        </div>
      <?php endforeach; ?>
      <?php if (!$messages): ?><div class="text-sm text-gray-500">No messages yet.</div><?php endif; ?>
      <?php if (!$print): ?>
      <form method="post" action="/modules/rfi/ui/view.php?id=<?= $rfi_id ?>&project_id=<?= $project_id ?>&action=comment" class="mt-3">
        <?php csrf_field(); ?>
        <textarea name="body" rows="3" class="w-full border rounded px-3 py-2" placeholder="Write a comment..."></textarea>
        <div class="mt-2 flex justify-end"><button class="px-3 py-2 rounded bg-gray-900 text-white">Post</button></div>
      </form>
      <?php endif; ?>
    </div>
  </div>
  <div class="<?= $print ? 'hidden' : 'bg-white border rounded-xl p-4' ?>">
    <h3 class="font-semibold mt-2 mb-2">Attachments</h3>
    <form method="post" enctype="multipart/form-data" action="/modules/rfi/ui/view.php?id=<?= $rfi_id ?>&project_id=<?= $project_id ?>&action=upload_batch" class="flex items-center gap-2 mb-3">
      <?php csrf_field(); ?>
      <input type="file" name="files[]" class="border rounded px-2 py-1" multiple required>
      <select name="category" class="border rounded px-2 py-1">
        <option value="">(Category)</option>
        <option value="question">Question</option>
        <option value="answer">Answer</option>
        <option value="drawing">Drawing</option>
        <option value="reference">Reference</option>
        <option value="govt_note">Govt Note</option>
      </select>
      <button class="px-3 py-1 rounded border">Upload</button>
    </form>
    <ul class="text-sm">
      <?php foreach ($files as $f): $is_img = !empty($f['mime_type']) && preg_match('~^image/~', $f['mime_type']); ?>
        <li class="flex items-center justify-between border-b py-2">
          <div class="flex items-center gap-3">
            <?php if ($is_img): ?>
              <img src="<?= htmlspecialchars($f['file_path']) ?>" alt="" style="width:48px;height:48px;object-fit:cover;border-radius:6px;border:1px solid #eee;">
            <?php endif; ?>
            <div>
              <a class="text-indigo-700 hover:underline" href="<?= htmlspecialchars($f['file_path']) ?>" target="_blank">
                <?= htmlspecialchars(($f['file_name'] ?: basename($f['file_path'])) . ' · v' . (($f['version'] ?: 1))) ?>
              </a>
              <?php if (!empty($f['category'])): ?><span class="ml-2 text-xs px-2 py-0.5 rounded border"><?= htmlspecialchars($f['category']) ?></span><?php endif; ?>
              <div class="text-xs text-gray-500">
                <?= htmlspecialchars($f['mime_type'] ?: 'file') ?> · <?= number_format((int)$f['file_size']/1024, 0) ?> KB
              </div>
            </div>
          </div>
          <div class="flex items-center gap-2">
            <form method="post" enctype="multipart/form-data" action="/modules/rfi/ui/view.php?id=<?= $rfi_id ?>&project_id=<?= $project_id ?>&action=replace_file&aid=<?= (int)$f['id'] ?>">
              <?php csrf_field(); ?>
              <input type="file" name="file" class="border rounded px-2 py-1" required>
              <button class="px-2 py-1 rounded border text-xs">Replace</button>
            </form>
            <span class="text-xs text-gray-500"><?= htmlspecialchars($f['created_at']) ?></span>
          </div>
        </li>
      <?php endforeach; ?>
      <?php if (!$files): ?><li class="text-gray-500">No attachments.</li><?php endif; ?>
    </ul>

    <h3 class="font-semibold mt-6 mb-2">Approvals</h3>
    <ol class="text-sm space-y-1">
      <?php foreach ($approvers as $ap): ?>
        <li class="flex items-center justify-between border-b py-1">
          <span>#<?= (int)$ap['sequence'] ?> — <?= htmlspecialchars($ap['name']) ?> <?= $ap['required']?'(required)':'(optional)' ?></span>
          <span class="text-xs"><?= htmlspecialchars($ap['decision']) ?> <?= $ap['reason_code'] ? '— '.htmlspecialchars($ap['reason_code']) : '' ?> <?= $ap['decided_at'] ? ' • '.htmlspecialchars($ap['decided_at']) : '' ?></span>
        </li>
      <?php endforeach; ?>
      <?php if (!$approvers): ?><li class="text-gray-500">No approvers configured.</li><?php endif; ?>
    </ol>

    <?php
      $pending_for_me = false;
      foreach ($approvers as $ap) { if ($ap['user_id']===$me['id'] && $ap['decision']==='pending') { $pending_for_me=true; break; } }
      if ($pending_for_me):
    ?>
    <div class="mb-4">
      <h4 class="font-semibold mb-1">My Approval</h4>
      <form method="post" action="/modules/rfi/ui/view.php?id=<?= $rfi_id ?>&project_id=<?= $project_id ?>&action=decision" class="grid gap-2">
        <?php csrf_field(); ?>
        <select name="decision" id="rfi_decision" class="border rounded px-2 py-1">
          <option value="approved">Approve</option>
          <option value="rejected">Reject</option>
        </select>
        <select name="reason_code" id="rfi_reason" class="border rounded px-2 py-1" style="display:none">
          <option value="">(Reason)</option>
          <option value="insufficient_detail">Insufficient detail</option>
          <option value="out_of_scope">Out of scope</option>
          <option value="non_conformance">Non-conformance</option>
          <option value="other">Other</option>
        </select>
        <textarea name="comment" rows="3" class="border rounded px-2 py-1" placeholder="Comment (optional)"></textarea>
        <button class="px-3 py-1 rounded border">Submit decision</button>
      </form>
      <script>
        document.getElementById('rfi_decision').addEventListener('change', e=>{
          document.getElementById('rfi_reason').style.display = (e.target.value==='rejected')?'inline-block':'none';
        });
      </script>
    </div>
    <?php endif; ?>

    <h3 class="font-semibold mt-6 mb-2">Audit Log</h3>
    <ul class="text-xs">
      <?php foreach ($audit as $a): ?>
        <li class="border-b py-1"><?= htmlspecialchars($a['created_at']) ?> — <strong><?= htmlspecialchars($a['event']) ?></strong> — <?= htmlspecialchars($a['name'] ?? 'system') ?></li>
      <?php endforeach; ?>
      <?php if (!$audit): ?><li class="text-gray-500">No audit entries.</li><?php endif; ?>
    </ul>
  </div>
</div>
<?php
$content = ob_get_clean();
include $root . '/../templates/layout.php';
