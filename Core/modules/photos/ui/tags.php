<?php
$root = dirname(dirname(dirname(__FILE__)));

require_once $root.'/../includes/utils.php';
require_once $root.'/../config/db.php';
require_once $root.'/../includes/auth.php';
require_once $root.'/../includes/modules_runtime.php';
require_login();
?><?php
$__health = ensure_module_ready($pdo, 'photos', ['photo','photo_tag','geo_cache']);
$__note = '';
if (!$__health['ok']) { $__note = 'Module not fully installed. Missing: '.implode(', ', $__health['missing']).'. Use Install / Repair.'; }
?>
<?php
header('Content-Type: application/json; charset=utf-8');
$project_id = (int)($_GET['project_id'] ?? 0);
$q = trim($_GET['q'] ?? '');
if ($project_id<=0) { echo json_encode([]); exit; }
require_project_caps($project_id, ['module:photos','view_projects']);

$sql = "SELECT DISTINCT pt.tag
        FROM photo_tag pt
        JOIN photo p ON p.id = pt.photo_id
        WHERE p.project_id = :pid" . ($q!=='' ? " AND pt.tag LIKE :q" : "") . "
        ORDER BY pt.tag ASC LIMIT 20";
$stmt=$pdo->prepare($sql);
$stmt->bindValue(':pid',$project_id, PDO::PARAM_INT);
if ($q!=='') $stmt->bindValue(':q','%'.$q.'%');
$stmt->execute();
$tags = $stmt->fetchAll(PDO::FETCH_COLUMN);
echo json_encode($tags);
