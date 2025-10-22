<?php
// includes/modules_runtime.php
// Generic helpers to make modules self-healing (auto-migrations / health checks).

if (!function_exists('modules_runtime_init')) {
  function modules_runtime_init(PDO $pdo) {
    // Track applied migrations at module+file granularity (idempotent).
    $pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
      id BIGINT AUTO_INCREMENT PRIMARY KEY,
      module_slug VARCHAR(100) NOT NULL,
      filename VARCHAR(255) NOT NULL,
      applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      UNIQUE KEY uq_mig (module_slug, filename)
    )");
  }

  function modules_manifest(string $slug) : array {
    $base = __DIR__ . '/../modules/' . preg_replace('~[^a-z0-9_\-]~i','', $slug);
    $manifest_path = $base . '/module.json';
    if (!file_exists($manifest_path)) return [];
    $m = json_decode(file_get_contents($manifest_path), true);
    if (!is_array($m)) $m = [];
    $m['_base_path'] = $base;
    return $m;
  }

  function modules_run_migrations(PDO $pdo, string $slug) : array {
    modules_runtime_init($pdo);
    $m = modules_manifest($slug);
    $out = ['ok'=>[], 'skip'=>[], 'err'=>[]];
    if (!$m) { $out['err'][] = "module.json not found for slug '{$slug}'"; return $out; }
    $base = $m['_base_path'];
    $list = isset($m['migrations']) && is_array($m['migrations']) ? $m['migrations'] : [];

    foreach ($list as $rel) {
      $path = $base . '/' . $rel;
      if (!file_exists($path)) { $out['skip'][] = "{$rel} (missing)"; continue; }

      // Check if already applied
      $stmt = $pdo->prepare("SELECT 1 FROM schema_migrations WHERE module_slug=? AND filename=?");
      $stmt->execute([$slug, $rel]);
      if ($stmt->fetch()) { $out['skip'][] = "{$rel} (already applied)"; continue; }

      $sql = file_get_contents($path);
      if (trim($sql)==='') { $out['skip'][] = "{$rel} (empty)"; continue; }

      try {
        $pdo->exec($sql);
        $pdo->prepare("INSERT INTO schema_migrations (module_slug, filename, applied_at) VALUES (?,?,NOW())")->execute([$slug,$rel]);
        $out['ok'][] = $rel;
      } catch (Throwable $e) {
        $out['err'][] = $rel . " -> " . $e->getMessage();
      }
    }
    return $out;
  }

  // Checks: verify listed tables exist. If any missing -> not ready.
  function modules_check_tables(PDO $pdo, array $tables) : array {
    $missing = [];
    foreach ($tables as $t) {
      try { $pdo->query("SELECT 1 FROM {$t} LIMIT 1"); } catch (Throwable $e) { $missing[] = $t; }
    }
    return $missing;
  }

  // Ensure module ready: run migrations once per request if needed; returns an array with status.
  function ensure_module_ready(PDO $pdo, string $slug, array $required_tables = []) : array {
    $missing = modules_check_tables($pdo, $required_tables);
    if ($missing) {
      $res = modules_run_migrations($pdo, $slug);
      // Re-check after migrations
      $missing = modules_check_tables($pdo, $required_tables);
      return ['ok'=>empty($res['err']) && empty($missing), 'missing'=>$missing, 'result'=>$res];
    }
    return ['ok'=>true, 'missing'=>[], 'result'=>['ok'=>[], 'skip'=>[], 'err'=>[]]];
  }
}
