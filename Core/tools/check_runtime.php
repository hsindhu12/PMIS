<?php
header('Content-Type: text/plain; charset=utf-8');
$path = __DIR__.'/../includes/modules_runtime.php';
echo "Loading: $path\n";
if (!file_exists($path)) { echo "MISSING\n"; exit; }
try { require $path; echo "OK\n"; }
catch (Throwable $e) { echo "ERROR: ".$e->getMessage()."\n"; }
