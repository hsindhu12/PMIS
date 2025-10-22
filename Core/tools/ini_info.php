<?php
header('Content-Type: text/plain; charset=utf-8');
echo "display_errors = ", ini_get('display_errors'), "\n";
echo "error_reporting = ", ini_get('error_reporting'), "\n";
echo "error_log = ", ini_get('error_log') ?: '(default)', "\n";
echo "open_basedir = ", ini_get('open_basedir') ?: '(none)', "\n";
echo "upload_tmp_dir = ", ini_get('upload_tmp_dir') ?: '(none)', "\n";
echo "sys_get_temp_dir = ", sys_get_temp_dir(), "\n";
?>
