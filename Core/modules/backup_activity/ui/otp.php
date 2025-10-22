
<?php
$root = dirname(dirname(dirname(__FILE__)));
require_once $root.'/../includes/utils.php';
require_once $root.'/../config/db.php';
require_once $root.'/../includes/auth.php';
require_once $root.'/../includes/modules_runtime.php';
require_login();

if (!can('manage_modules')) { http_response_code(403); echo "Forbidden"; exit; }
$run_id = (int)($_GET['run_id'] ?? 0);
$action = $_GET['action'] ?? 'download';
if (!in_array($action, ['download','restore'])) $action = 'download';

$run = $pdo->prepare("SELECT * FROM backup_run WHERE id=?"); $run->execute([$run_id]); $run = $run->fetch();
if (!$run) { http_response_code(404); echo "Run not found"; exit; }
$job = $pdo->prepare("SELECT * FROM backup_job WHERE id=?"); $job->execute([$run['job_id']]); $job = $job->fetch();
if (!$job || !$run['archive_path']) { http_response_code(404); echo "Archive not found"; exit; }

$err=null; $ok=null;
function get_admin_email(PDO $pdo, $job) {
  if (!empty($job['notify_email'])) return $job['notify_email'];
  try {
    $q = $pdo->query("SELECT email FROM users WHERE role IN ('superadmin','admin') ORDER BY FIELD(role,'superadmin','admin') ASC LIMIT 1");
    $email = $q->fetchColumn();
    if ($email) return $email;
  } catch (Throwable $e) { /* ignore */ }
  return null;
}
function send_otp_email($to, $code, $purpose, $run_id) {
  $subj = "PMIS OTP for " . strtoupper($purpose) . " (Run #".$run_id.")";
  $body = "Your OTP is: ".$code."\nThis code expires in 10 minutes.\n";
  if (function_exists('send_email')) { @send_email($to, $subj, $body); } else { @mail($to, $subj, $body); }
}

if ($_SERVER['REQUEST_METHOD']==='POST') {
  try { csrf_check();
    if (isset($_POST['send'])) {
      $email = get_admin_email($pdo, $job);
      if (!$email) throw new Exception('No admin email configured.');
      $code = strval(random_int(100000,999999));
      $hash = password_hash($code, PASSWORD_DEFAULT);
      $expires = (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->add(new DateInterval('PT10M'))->format('Y-m-d H:i:s');
      $pdo->prepare("INSERT INTO backup_otp(run_id,purpose,email,code_hash,expires_at) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE email=VALUES(email), code_hash=VALUES(code_hash), expires_at=VALUES(expires_at), verified_at=NULL")
          ->execute([$run_id,$action,$email,$hash,$expires]);
      send_otp_email($email, $code, $action, $run_id);
      $ok = 'OTP sent to '.$email;
    } elseif (isset($_POST['verify'])) {
      $code = trim($_POST['code'] ?? '');
      $row = $pdo->prepare("SELECT * FROM backup_otp WHERE run_id=? AND purpose=?"); $row->execute([$run_id,$action]); $row=$row->fetch();
      if (!$row) throw new Exception('No OTP issued. Click "Send OTP" first.');
      if (new DateTime($row['expires_at']) < new DateTime()) throw new Exception('OTP expired.');
      if (!password_verify($code, $row['code_hash'])) throw new Exception('Invalid OTP.');
      $pdo->prepare("UPDATE backup_otp SET verified_at=NOW() WHERE id=?")->execute([$row['id']]);
      $_SESSION['backup_otp_ok'][$action][$run_id] = time() + 600; // 10 minutes
      if ($action==='download') { header("Location: /modules/backup_activity/ui/download.php?run_id=".$run_id); } else { header("Location: /modules/backup_activity/ui/restore.php?run_id=".$run_id); }
      exit;
    }
  } catch (Throwable $e) { $err=$e->getMessage(); }
}

$page_title = "OTP for ".ucfirst($action)." — Run #".$run_id;
ob_start();
?>
<h1 class="text-2xl font-semibold mb-4"><?= htmlspecialchars($page_title) ?></h1>
<?php if ($err): ?><div class="mb-3 p-3 bg-red-50 text-red-700 border border-red-200 rounded"><?= htmlspecialchars($err) ?></div><?php endif; ?>
<?php if ($ok): ?><div class="mb-3 p-3 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded"><?= htmlspecialchars($ok) ?></div><?php endif; ?>

<form method="post" class="bg-white border rounded-xl p-4 mb-4">
  <?php csrf_field(); ?>
  <button name="send" class="px-3 py-2 rounded border">Send OTP to Superadmin</button>
</form>
<form method="post" class="bg-white border rounded-xl p-4">
  <?php csrf_field(); ?>
  <div class="mb-2"><label class="text-sm">Enter OTP</label><input name="code" class="w-full border rounded px-3 py-2" placeholder="6-digit code" required></div>
  <button name="verify" class="px-3 py-2 rounded bg-gray-900 text-white">Verify & Continue</button>
</form>
<?php
$content = ob_get_clean();
include $root . '/../templates/layout.php';
