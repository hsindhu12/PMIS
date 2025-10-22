<?php
header('Content-Type: text/plain');
echo "Module Path Check\n=================\n\n";

$paths = [
  __DIR__ . '/../modules/rfi',
  __DIR__ . '/../modules/rfi/ui',
  __DIR__ . '/../modules/rfi/ui/index.php',
  __DIR__ . '/../module_open.php',
  __DIR__ . '/../templates/layout.php',
];
foreach ($paths as $p) {
  $exists = file_exists($p) ? 'exists' : 'missing';
  $perms = file_exists($p) ? substr(sprintf('%o', fileperms($p)), -4) : '----';
  echo $p . " => " . $exists . " (" . $perms . ")\n";
}

echo "\nModules table (DB):\n";
try {
  require __DIR__ . '/../config/db.php';
  $mods = $pdo->query("SELECT id, slug, name, version FROM modules ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
  foreach ($mods as $m) {
    echo "- {$m['id']} {$m['slug']} {$m['name']} v{$m['version']}\n";
  }
} catch (Throwable $e) {
  echo "DB ERROR: " . $e->getMessage() . "\n";
}
