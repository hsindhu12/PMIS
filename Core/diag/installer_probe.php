<?php
header('Content-Type: text/plain; charset=UTF-8');
echo "PMIS Installer Probe\n=====================\n\n";
$base = dirname(__DIR__);
$modules_dir_guess = $base . '/modules';
$public_dir = $_SERVER['DOCUMENT_ROOT'] ?? '(unknown)';
$php_user = get_current_user();
echo "DocumentRoot: {$public_dir}\n";
echo "Base dir    : {$base}\n";
echo "Modules dir : {$modules_dir_guess}\n";
echo "PHP user    : {$php_user}\n\n";
function line($k,$v){ echo str_pad($k,22) . ": " . $v . "\n"; }
line('PHP_VERSION', PHP_VERSION);
line('sys_get_temp_dir()', sys_get_temp_dir());
line('upload_max_filesize', ini_get('upload_max_filesize'));
line('post_max_size', ini_get('post_max_size'));
line('open_basedir', ini_get('open_basedir') ?: '(none)');
line('file_uploads', ini_get('file_uploads'));
line('ZipArchive', class_exists('ZipArchive') ? 'ENABLED' : 'MISSING');
echo "\n";
echo "[Modules directory]\n";
echo "exists: " . (is_dir($modules_dir_guess) ? 'yes' : 'no') . "\n";
echo "writable: " . (is_writable($modules_dir_guess) ? 'yes' : 'no') . "\n";
if (!is_dir($modules_dir_guess)) {
  echo "Attempt mkdir... ";
  @mkdir($modules_dir_guess, 0755, true);
  echo (is_dir($modules_dir_guess) ? "OK\n" : "FAILED\n");
}
if (is_dir($modules_dir_guess)) {
  $test = $modules_dir_guess . '/_probe_' . uniqid() . '.txt';
  echo "Write test file: ";
  $ok = @file_put_contents($test, "probe ok at ".date('c'));
  echo ($ok !== false ? "OK\n" : "FAILED\n");
  if ($ok !== false) @unlink($test);
  echo "List modules/:\n";
  foreach (glob($modules_dir_guess+'/*') as $p) { echo " - " . basename($p) . (is_dir($p)?'/':'') . "\n"; }
}
echo "\n";
echo "[DB modules table]\n";
try {
  require_once $base . '/config/db.php';
  $rows = $pdo->query("SELECT id, slug, name, version, enabled_global FROM modules ORDER BY id DESC LIMIT 20")
      ->fetchAll(PDO::FETCH_ASSOC);
  foreach ($rows as $r) {
    echo sprintf("- #%d slug=%s name=%s v%s enabled=%s\n", $r['id'], $r['slug'], $r['name'], $r['version'], $r['enabled_global']);
  }
} catch (Throwable $e) {
  echo "DB ERROR: " . $e->getMessage() . "\n";
}
echo "\nDone.\n";
