<?php
header('Content-Type: text/plain');
echo "PMIS Health Check\n===================\n\n";
echo "PHP: " . PHP_VERSION . "\n";
echo "Server Software: " . ($_SERVER['SERVER_SOFTWARE'] ?? 'n/a') . "\n\n";

$exts = ['pdo', 'pdo_mysql', 'mysqli', 'json', 'mbstring', 'zip'];
foreach ($exts as $ex) {
  echo str_pad($ex, 12) . ': ' . (extension_loaded($ex) ? 'OK' : 'MISSING') . "\n";
}
echo "\nPaths:\n";
$paths = [__DIR__ . '/config/db.php', __DIR__ . '/templates/layout.php', __DIR__ . '/modules'];
foreach ($paths as $p) echo $p . ' : ' . (file_exists($p) ? 'exists' : 'missing') . "\n";

try {
  require __DIR__.'/config/db.php';
  $pdo->query('SELECT 1');
  echo "\nDB: OK\n";
} catch (Throwable $e) {
  echo "\nDB ERROR: " . $e->getMessage() . "\n";
}
