<?php
header('Content-Type: text/plain');
$paths = [
  __DIR__.'/../modules',
  __DIR__.'/../storage/uploads/modules',
];
foreach ($paths as $p) {
  echo $p, "\n";
  echo "  exists: ", file_exists($p)?'yes':'no', "\n";
  echo "  writable: ", is_writable($p)?'yes':'no', "\n";
  if (is_writable($p)) {
    $test = $p.'/.__write_test_'.time();
    $ok = @file_put_contents($test, 'ok');
    echo "  write_test: ", ($ok!==false?'ok':'failed'), "\n";
    if ($ok!==false) { @unlink($test); }
  }
  echo "\n";
}
