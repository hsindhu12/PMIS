<?php
session_start();
require_once __DIR__.'/config/db.php';
require_once __DIR__.'/includes/utils.php';
require_once __DIR__.'/includes/auth.php';

if (!empty($_SESSION['user'])) { header('Location: /dashboard.php'); exit; }

$err = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    $pass  = trim($_POST['password'] ?? '');
    $u = user_by_email($email);
    if ($u && password_verify($pass, $u['password_hash'])) {
        $_SESSION['user'] = ['id'=>$u['id'],'name'=>$u['name'],'email'=>$u['email'],'role'=>$u['role'],'company_id'=>$u['company_id']];
        header('Location: /dashboard.php'); exit;
    } else { $err = "Invalid credentials"; }
}
$page_title = "Login";
ob_start();
?>
<div class="max-w-md mx-auto mt-16 bg-white p-6 rounded-xl shadow">
  <h1 class="text-xl font-semibold mb-4">Login</h1>
  <?php if ($err): ?><div class="mb-3 p-3 bg-red-50 text-red-700 border border-red-200 rounded"><?= htmlspecialchars($err) ?></div><?php endif; ?>
  <form method="post" class="space-y-4">
    <?php csrf_field(); ?>
    <div><label class="block text-sm mb-1">Email</label><input type="email" name="email" class="w-full border rounded px-3 py-2" required></div>
    <div><label class="block text-sm mb-1">Password</label><input type="password" name="password" class="w-full border rounded px-3 py-2" required></div>
    <button class="px-4 py-2 rounded bg-gray-900 text-white">Sign in</button>
  </form>
  <p class="mt-3 text-xs text-gray-500">Default admin after install: admin@example.com / admin@123</p>
</div>
<?php
$content = ob_get_clean();
$flash = flash_get();
include __DIR__.'/templates/layout.php';
