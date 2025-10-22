<?php
function rrmdir($dir){
  if (!is_dir($dir)) return;
  $it = new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS);
  $files = new RecursiveIteratorIterator($it, RecursiveIteratorIterator::CHILD_FIRST);
  foreach ($files as $file) { $file->isDir()? rmdir($file->getRealPath()) : unlink($file->getRealPath()); }
  rmdir($dir);
}
