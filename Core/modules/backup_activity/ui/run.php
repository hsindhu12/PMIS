<?php
$root = dirname(dirname(dirname(__FILE__)));
require_once $root.'/../includes/utils.php';
require_once $root.'/../config/db.php';
require_once $root.'/../includes/auth.php';
require_once $root.'/../includes/modules_runtime.php';
require_login();

if (!can('manage_modules')) { http_response_code(403); echo "Forbidden"; exit; }
$id = (int)($_GET['id'] ?? 0);
if ($id<=0) { http_response_code(400); echo "Missing id"; exit; }
$jobStmt = $pdo->prepare("SELECT * FROM backup_job WHERE id=?"); $jobStmt->execute([$id]); $job=$jobStmt->fetch(PDO::FETCH_ASSOC);
if (!$job) { http_response_code(404); echo "Not found"; exit; }

date_default_timezone_set('Asia/Kolkata');
$start = (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');
$pdo->prepare("INSERT INTO backup_run(job_id, started_at, status, notes) VALUES (?,?, 'running', 'Starting…')")->execute([$id,$start]);
$run_id = (int)$pdo->lastInsertId();

$notes = []; $total_bytes = 0; $archive_rel = null; $sql_rel = null;
function add_note(&$notes, $txt){ $notes[] = '['.date('H:i:s').'] '.$txt; }
function normpath($p) { $rp = @realpath($p); return $rp ? $rp : $p; }
$projectRoot = normpath($root . '/..');

function rel_from_root($abs, $projectRoot) {
  $absN = normpath($abs); $rootN = normpath($projectRoot);
  if (strpos($absN, $rootN) === 0) {
    $rel = ltrim(substr($absN, strlen($rootN)), '/');
    return $rel === '' ? basename($absN) : $rel;
  }
  return basename($absN);
}

function dump_db_streamed(PDO $dbh, $tmpPath, &$notes) {
  $fh = fopen($tmpPath, 'wb'); if (!$fh) throw new Exception('Unable to open temp dump file');
  $dbName = $dbh->query('SELECT DATABASE()')->fetchColumn();
  fwrite($fh, "-- PMIS SQL Dump\n-- DB: `{$dbName}`\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");

  $tables = [];
  try { $stmt = $dbh->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"); $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_NUM) : []; foreach ($rows as $r) { if (!empty($r[0])) $tables[] = $r[0]; } }
  catch (Throwable $e) { $rows = $dbh->query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM); foreach ($rows as $r) { if (!empty($r[0])) $tables[] = $r[0]; } }

  foreach ($tables as $table) {
    $creStmt = $dbh->query('SHOW CREATE TABLE `'.$table.'`'); $cre = $creStmt ? $creStmt->fetch(PDO::FETCH_NUM) : null;
    $create = $cre[1] ?? ''; if (!$create) { add_note($notes, 'Skipping table (no CREATE): '.$table); continue; }
    fwrite($fh, "\n-- Table: `{$table}`\nDROP TABLE IF EXISTS `{$table}`;\n{$create};\n");

    $colsMeta = [];
    try { $s = $dbh->prepare("SELECT COLUMN_NAME, DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?"); $s->execute([$table]); while ($c = $s->fetch(PDO::FETCH_ASSOC)) $colsMeta[$c['COLUMN_NAME']] = strtolower($c['DATA_TYPE']); }
    catch (Throwable $e) { $desc = $dbh->query('DESCRIBE `'.$table.'`')->fetchAll(PDO::FETCH_ASSOC); foreach ($desc as $d) $colsMeta[$d['Field']] = strtolower($d['Type']); }

    $colNames = array_keys($colsMeta);
    if (!$colNames) { $desc = $dbh->query('DESCRIBE `'.$table.'`')->fetchAll(PDO::FETCH_ASSOC); $colNames = array_map(function($d){ return $d['Field']; }, $desc); }
    if (!$colNames) continue;
    $colsList = '`'.implode('`,`', $colNames).'`';

    $batch = 1000; $offset = 0; $rows_written = 0;
    do {
      $ds = $dbh->query('SELECT * FROM `'.$table.'` LIMIT '.$batch.' OFFSET '.$offset);
      if (!$ds) break;
      $count = 0;
      while ($row = $ds->fetch(PDO::FETCH_ASSOC)) {
        $vals = [];
        foreach ($colNames as $cn) {
          $v = array_key_exists($cn, $row) ? $row[$cn] : null;
          if ($v === null) { $vals[] = 'NULL'; continue; }
          $type = $colsMeta[$cn] ?? '';
          if (strpos($type,'blob') !== false || strpos($type,'binary') !== false || strpos($type,'varbinary') !== false || strpos($type,'bit') !== false) {
            $vals[] = '0x'.bin2hex((string)$v);
          } else if (is_numeric($v) && !preg_match('/^0[0-9]/', (string)$v)) {
            $vals[] = (string)$v;
          } else {
            $vals[] = $dbh->quote((string)$v);
          }
        }
        fwrite($fh, 'INSERT INTO `'.$table.'` ('.$colsList.') VALUES ('.implode(',', $vals).");\n");
        $count++; $rows_written++;
      }
      if ($count < $batch) break;
      $offset += $batch;
    } while (true);
    add_note($notes, 'Dumped '.$rows_written.' rows from '.$table);
  }

  fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n"); fclose($fh);
}

try {
  $storage = $job['storage_path'] ?: '/storage/backups';
  $jobDirAbs = normpath($projectRoot . $storage . '/' . $id);
  if (!is_dir($jobDirAbs)) mkdir($jobDirAbs, 0775, true);
  $runDirAbs = $jobDirAbs . '/' . $run_id;
  if (!is_dir($runDirAbs)) mkdir($runDirAbs, 0775, true);

  $stamp = date('Ymd_His');
  $zipAbs = $runDirAbs . '/backup_' . $stamp . '.zip';
  $zipRel = $storage . '/' . $id . '/' . $run_id . '/backup_' . $stamp . '.zip';
  $sqlAbs = $runDirAbs . '/database_' . $stamp . '.sql';
  $sqlRel = $storage . '/' . $id . '/' . $run_id . '/database_' . $stamp . '.sql';
  $tmpZip = sys_get_temp_dir() . '/pmis_zip_' . $stamp . '.zip';

  $entries = 0; $files_added = 0; $files_bytes = 0;

  $zipOk = false; $zip = null;
  if (class_exists('ZipArchive')) {
    $zip = new ZipArchive();
    $open = $zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    if ($open === TRUE) {
      $zip->addFromString('MANIFEST.txt', "PMIS Backup\nJob #".$id."\nRun #".$run_id."\nTime: ".date('c')." IST\n");
      $entries = 1; $zipOk = true;
    } else {
      add_note($notes, 'ZipArchive temp open failed (code '.$open.'). Will fallback to TAR.GZ');
    }
  } else {
    add_note($notes, 'ZipArchive class missing. Will fallback to TAR.GZ');
  }

  $add_to_zip = function($absPath, $localPath) use (&$zipOk, &$zip, &$entries, &$files_added, &$files_bytes) {
    if ($zipOk && $zip) { $zip->addFile($absPath, $localPath); $entries++; }
    $files_added++; $files_bytes += (filesize($absPath) ?: 0);
  };

  if (in_array($job['scope'], ['db','db_files'])) {
    add_note($notes, 'Dumping database (streamed)…');
    $tmpSql = sys_get_temp_dir().'/pmis_dump_'.$stamp.'.sql';
    try {
      dump_db_streamed($pdo, $tmpSql, $notes);
      if ($zipOk) { $zip->addFile($tmpSql, 'database.sql'); $entries++; }
      if (!@copy($tmpSql, $sqlAbs)) { add_note($notes, 'Warning: could not persist standalone SQL file.'); $sqlRel = null; }
      $total_bytes += filesize($tmpSql) ?: 0;
    } catch (Throwable $e) {
      add_note($notes, 'DB dump failed: '.$e->getMessage());
      $sqlRel = null;
    }
    @unlink($tmpSql);
  }

  if (in_array($job['scope'], ['files','db_files'])) {
    add_note($notes, 'Adding files…');
    $include = !empty($job['full_site']) ? [$projectRoot] : array_filter(array_map('trim', preg_split('/\r?\n/', trim((string)($job['include_paths'] ?? '')))));
    if (!$include) $include = [$projectRoot];

    $exc = array_filter(array_map('trim', preg_split('/\r?\n/', (string)($job['exclude_paths'] ?? ''))));
    $exc[] = $jobDirAbs; $exc[] = $projectRoot . $storage; $exc = array_unique($exc);
    $abs_ex = array_map(function($p) use($projectRoot){ $abs = (strpos($p, '/')===0) ? $p : ($projectRoot . '/' . ltrim($p, '/')); return normpath($abs); }, $exc);
    $is_excluded = function($path) use($abs_ex){ $np = normpath($path); foreach ($abs_ex as $ex) { if ($ex && strpos($np, $ex) === 0) return true; } return false; };

    foreach ($include as $inc) {
      $abs = (strpos($inc, '/')===0) ? $inc : ($projectRoot . '/' . ltrim($inc, '/'));
      $abs = normpath($abs);
      if (!file_exists($abs)) continue;
      if (is_file($abs)) {
        if (!$is_excluded($abs)) { $local = rel_from_root($abs, $projectRoot); $add_to_zip($abs, $local); $total_bytes += filesize($abs) ?: 0; }
      } elseif (is_dir($abs)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($abs, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
          $p = normpath($file->getPathname()); if ($is_excluded($p)) continue;
          $local = rel_from_root($p, $projectRoot); $add_to_zip($p, $local); $total_bytes += filesize($p) ?: 0;
        }
      }
    }
    add_note($notes, 'Files added: '.$files_added.' ('.number_format($files_bytes).' bytes)');
  }

  $didArchive = false;
  if ($zipOk && $zip) {
    $zip->close();
    if (is_file($tmpZip)) {
      if (@rename($tmpZip, $zipAbs) || @copy($tmpZip, $zipAbs)) { $archive_rel = $zipRel; $didArchive = true; }
      else { add_note($notes, 'Zip created in temp but move to run folder failed. Fallback to TAR.GZ.'); @unlink($tmpZip); }
    } else {
      add_note($notes, 'Zip close OK but temp zip missing. Fallback to TAR.GZ.');
    }
  }

  if (!$didArchive) {
    try {
      $tarAbs = $runDirAbs . '/backup_' . $stamp . '.tar';
      $tgzAbs = $tarAbs . '.gz';
      $tar = new PharData($tarAbs);
      $manifestTmp = sys_get_temp_dir().'/pmis_manifest_'.$stamp.'.txt';
      file_put_contents($manifestTmp, "PMIS Backup\nJob #".$id."\nRun #".$run_id."\nTime: ".date('c')." IST\n");
      $tar->addFile($manifestTmp, 'MANIFEST.txt'); @unlink($manifestTmp);
      if ($sqlRel) { $tar->addFile($sqlAbs, 'database.sql'); }

      $include = !empty($job['full_site']) ? [$projectRoot] : array_filter(array_map('trim', preg_split('/\r?\n/', trim((string)($job['include_paths'] ?? '')))));
      if (!$include) $include = [$projectRoot];
      $exc = array_filter(array_map('trim', preg_split('/\r?\n/', (string)($job['exclude_paths'] ?? ''))));
      $exc[] = $jobDirAbs; $exc[] = $projectRoot . $storage; $exc = array_unique($exc);
      $abs_ex = array_map(function($p) use($projectRoot){ $abs = (strpos($p, '/')===0) ? $p : ($projectRoot . '/' . ltrim($p, '/')); return normpath($abs); }, $exc);
      $is_excluded = function($path) use($abs_ex){ $np = normpath($path); foreach ($abs_ex as $ex) { if ($ex && strpos($np, $ex) === 0) return true; } return false; };

      foreach ($include as $inc) {
        $abs = (strpos($inc, '/')===0) ? $inc : ($projectRoot . '/' . ltrim($inc, '/'));
        $abs = normpath($abs);
        if (!file_exists($abs)) continue;
        if (is_file($abs)) { if (!$is_excluded($abs)) $tar->addFile($abs, rel_from_root($abs, $projectRoot)); }
        elseif (is_dir($abs)) {
          $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($abs, FilesystemIterator::SKIP_DOTS));
          foreach ($it as $file) {
            $p = normpath($file->getPathname()); if ($is_excluded($p)) continue;
            $tar->addFile($p, rel_from_root($p, $projectRoot));
          }
        }
      }
      $tar->compress(Phar::GZ); @unlink($tarAbs);
      if (is_file($tgzAbs)) { $archive_rel = $storage . '/' . $id . '/' . $run_id . '/' . basename($tgzAbs); add_note($notes, 'Used TAR.GZ fallback'); }
      else { add_note($notes, 'TAR.GZ fallback failed.'); }
    } catch (Throwable $e) {
      add_note($notes, 'TAR.GZ finalize failed: '.$e->getMessage());
    }
  }

  add_note($notes, 'Archive path set: '.($archive_rel ?: 'NONE'));
  $status = 'success';
} catch (Throwable $e) {
  $status = 'failed'; add_note($notes, 'ERROR: '.$e->getMessage());
}

$end = date('Y-m-d H:i:s');
$pdo->prepare("UPDATE backup_run SET finished_at=?, status=?, bytes=?, notes=?, archive_path=?, sql_path=? WHERE id=?")
    ->execute([$end, $status, $total_bytes, implode("\n", $notes), $archive_rel, $sql_rel, $run_id]);
$pdo->prepare("UPDATE backup_job SET last_run=? WHERE id=?")->execute([$end, $id]);
header("Location: /modules/backup_activity/ui/view.php?id={$id}"); exit;
