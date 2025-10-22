<?php
header('Content-Type: text/plain');
echo "open_basedir = ", ini_get('open_basedir') ?: '(none)', "\n";
echo "upload_tmp_dir = ", ini_get('upload_tmp_dir') ?: '(none)', "\n";
echo "sys_get_temp_dir = ", sys_get_temp_dir(), "\n";
echo "disable_functions = ", ini_get('disable_functions') ?: '(none)', "\n";
