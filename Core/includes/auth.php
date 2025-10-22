<?php
require_once __DIR__ . '/../config/db.php';

function user_by_email($email) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
function user_create($name, $email, $password, $company_id = null, $role='member') {
    global $pdo;
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("INSERT INTO users(name,email,password_hash,company_id,role,created_at) VALUES(?,?,?,?,?,NOW())");
    $stmt->execute([$name,$email,$hash,$company_id,$role]);
    return $pdo->lastInsertId();
}
