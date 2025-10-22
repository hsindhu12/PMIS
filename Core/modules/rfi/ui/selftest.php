<?php
header('Content-Type: text/plain; charset=utf-8');
function line($k,$v){ echo str_pad($k,32,'.'),' ', $v, "\n"; }
function ok($b){ return $b?'OK':'FAIL'; }
$root = dirname(dirname(dirname(__FILE__))); // /modules/rfi/ui -> up 3 to project root
$checks = [];

$paths = [
  'includes/utils.php' => $root.'../../../includes/utils.php',
  'includes/auth.php' => $root.'/../includes/auth.php',
  'config/db.php' => $root.'/../config/db.php',
  'includes/modules_runtime.php' => $root.'/../includes/modules_runtime.php',
  'templates/layout.php' => $root.'/../templates/layout.php',
];

echo "== PATHS ==\n";
foreach ($paths as $name=>$p) {
  line($name, ok(file_exists($p)).'  ['.$p.']');
}
echo "\n== PHP EXTENSIONS ==\n";
line('ZipArchive', ok(class_exists('ZipArchive')));
line('pdo_mysql', ok(in_array('mysql', PDO::getAvailableDrivers())));
line('mbstring', ok(extension_loaded('mbstring')));
line('file_uploads', ok(ini_get('file_uploads')));

echo "\n== DB CONNECTION ==\n";
try {
  require $paths['config/db.php'];
  line('DB connect', 'OK');
} catch (Throwable $e) { line('DB connect', 'FAIL '.$e->getMessage()); }

echo "\n== RUNTIME LOAD ==\n";
try {
  require $paths['includes/utils.php'];
  require $paths['includes/auth.php'];
  require $paths['includes/modules_runtime.php'];
  line('require runtime', 'OK');
} catch (Throwable $e) { line('require runtime', 'FAIL '.$e->getMessage()); }

echo "\n== TABLES CHECK ==\n";
$tables = ['rfi','rfi_message','rfi_attachment','rfi_approver','rfi_audit','rfi_watcher'];
try {
  $pdo->query('SELECT 1');
  foreach ($tables as $t) {
    try { $pdo->query("SELECT 1 FROM {$t} LIMIT 1"); line($t, 'OK'); }
    catch (Throwable $e) { line($t, 'MISSING ('.$e->getMessage().')'); }
  }
} catch (Throwable $e) { line('pdo', 'FAIL '.$e->getMessage()); }

echo "\n== PERMISSIONS ==\n";
$dirs = [
  'modules' => $root.'/modules',
  'uploads/modules' => $root.'/storage/uploads/modules',
  'uploads/rfi' => $root.'/storage/uploads/rfi',
];
foreach ($dirs as $k=>$d) {
  $w = is_writable($d) ? 'writable' : 'not-writable';
  line($k, (file_exists($d)?'exists':'missing').' / '.$w.' ['.$d.']');
}
echo "\nDone.\n";
