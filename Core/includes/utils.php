<?php
function env($key, $default = null) {
    return $_ENV[$key] ?? getenv($key) ?: $default;
}
function csrf_token_make() {
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
    return $_SESSION['csrf'];
}
function csrf_field() { $t = csrf_token_make(); echo '<input type="hidden" name="csrf" value="'.htmlspecialchars($t).'">'; }
function csrf_check() {
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    if (($_POST['csrf'] ?? '') !== ($_SESSION['csrf'] ?? '')) { http_response_code(400); die('Invalid CSRF'); }
}
function json_response($arr, $code=200) { http_response_code($code); header('Content-Type: application/json'); echo json_encode($arr); exit; }
function flash_set($msg) { if (session_status() !== PHP_SESSION_ACTIVE) session_start(); $_SESSION['flash']=$msg; }
function flash_get() { if (session_status() !== PHP_SESSION_ACTIVE) session_start(); $m=$_SESSION['flash']??null; unset($_SESSION['flash']); return $m; }
function require_login() { if (session_status() !== PHP_SESSION_ACTIVE) session_start(); if (empty($_SESSION['user'])) { header("Location: /login.php"); exit; } }
function current_user() { if (session_status() !== PHP_SESSION_ACTIVE) session_start(); return $_SESSION['user'] ?? null; }
function user_role() { $u=current_user(); return $u['role'] ?? null; }
function role_in($roles) { $r=user_role(); if (!$r) return false; if (is_string($roles)) $roles=[$roles]; return in_array($r, $roles, true); }

// Capability helpers (Role Editor)
function role_caps($role_key) {
    static $cache = [];
    if (isset($cache[$role_key])) return $cache[$role_key];
    require __DIR__ . '/../config/db.php';
    try {
        $stmt=$pdo->prepare("SELECT capabilities FROM roles WHERE role_key=? LIMIT 1");
        $stmt->execute([$role_key]);
        $row=$stmt->fetch(PDO::FETCH_ASSOC);
        $caps=[]; if ($row && !empty($row['capabilities'])) { $caps = json_decode($row['capabilities'], true) ?: []; }
        $cache[$role_key]=$caps; return $caps;
    } catch (Throwable $e) { return []; }
}
function can($cap) { $role=user_role(); if ($role==='super_admin') return true; $caps=role_caps($role); return !empty($caps[$cap]); }
function require_caps($caps) { if (is_string($caps)) $caps=[$caps]; foreach ($caps as $c){ if (can($c)) return true; } http_response_code(403); echo "<div style='margin:2rem;font-family:system-ui'>Access denied.</div>"; exit; }


/**
 * Dynamic capability schema: core + modules
 * Returns array('cap_key' => 'Human Label')
 */
function cap_schema_all() {
    $core = [
        'view_dashboard' => 'View Dashboard',
        'view_projects' => 'View Projects',
        'edit_projects' => 'Edit Projects',
        'manage_project_members' => 'Manage Project Members',
        'manage_modules' => 'Manage Modules (upload/enable)',
        'uninstall_modules' => 'Uninstall Modules',
        'manage_users' => 'Manage Users',
        'manage_companies' => 'Manage Companies',
        'manage_roles' => 'Manage Roles/Capabilities'
    ];
    // Pull modules and auto-add "module:<slug>" capability
    try {
        require __DIR__ . '/../config/db.php';
        $mods = $pdo->query("SELECT slug, name FROM modules ORDER BY slug ASC")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($mods as $m) {
            $core['module:'.$m['slug']] = 'Access Module — '.$m['name'].' ('.$m['slug'].')';
        }
    } catch (Throwable $e) { /* ignore */ }
    return $core;
}

/**
 * Per-project capability check: project override wins.
 * feature_mask JSON on project_user stores {cap_key: true/false}
 */
function can_project($project_id, $cap) {
    $role = user_role();
    if ($role === 'super_admin') return true;
    $uid = current_user()['id'] ?? null;
    if (!$uid) return false;
    require __DIR__ . '/../config/db.php';
    // read overrides
    try {
        $stmt = $pdo->prepare("SELECT feature_mask FROM project_user WHERE project_id=? AND user_id=? LIMIT 1");
        $stmt->execute([$project_id, $uid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row && !empty($row['feature_mask'])) {
            $fm = json_decode($row['feature_mask'], true) ?: [];
            if (array_key_exists($cap, $fm)) {
                return (bool)$fm[$cap];
            }
        }
    } catch (Throwable $e) { /* ignore */ }
    // fallback to global role caps
    return can($cap);
}

function require_project_caps($project_id, $caps) {
    if (is_string($caps)) $caps = [$caps];
    foreach ($caps as $c) {
        if (can_project($project_id, $c)) return true;
    }
    http_response_code(403);
    echo "<div style='margin:2rem;font-family:system-ui'>Access denied for project.</div>";
    exit;
}
