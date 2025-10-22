<?php
session_start();
require_once __DIR__.'/config/db.php';

$sql = file_get_contents(__DIR__.'/migrations/core.sql');
$pdo->exec($sql);

// seed default company if none
$c = $pdo->query("SELECT COUNT(*) c FROM companies")->fetch();
if ((int)($c['c'] ?? 0) === 0) {
    $pdo->exec("INSERT INTO companies(name, gst, cin, address, created_at) VALUES ('Default Company','', '', '', NOW())");
}

// seed roles
$defaults = [
  ['super_admin','Super Admin', json_encode(['manage_companies'=>true,'manage_users'=>true,'manage_modules'=>true,'manage_project_members'=>true,'edit_projects'=>true,'view_projects'=>true,'uninstall_modules'=>true])],
  ['company_admin','Company Admin', json_encode(['manage_companies'=>false,'manage_users'=>true,'manage_modules'=>true,'manage_project_members'=>true,'edit_projects'=>true,'view_projects'=>true,'uninstall_modules'=>false])],
  ['member','Member', json_encode(['view_projects'=>true,'edit_projects'=>false])],
  ['govt_rep','Govt Rep', json_encode(['view_projects'=>true])]
];
foreach ($defaults as $d) {
  $stmt=$pdo->prepare("INSERT IGNORE INTO roles(role_key,label,capabilities,created_at) VALUES(?,?,?,NOW())");
  $stmt->execute([$d[0],$d[1],$d[2]]);
}

// ensure users.role is VARCHAR(50)
try { $pdo->exec("ALTER TABLE users MODIFY role VARCHAR(50) NOT NULL DEFAULT 'member'"); } catch (Throwable $e) {}

$exists = $pdo->query("SELECT COUNT(*) c FROM users")->fetch()['c'] ?? 0;
if (!$exists) {
    $name = 'Super Admin';
    $email = 'admin@example.com';
    $pass = 'admin@123';
    $hash = password_hash($pass, PASSWORD_DEFAULT);
    $pdo->prepare("INSERT INTO users(name,email,password_hash,role,company_id,created_at) VALUES(?,?,?,?,?,NOW())")
        ->execute([$name,$email,$hash,'super_admin',1]);
    echo "<pre>Install complete. Admin login:\nEmail: {$email}\nPassword: {$pass}</pre>";
} else {
    echo "<pre>Schema ensured. Users present: {$exists}</pre>";
}
