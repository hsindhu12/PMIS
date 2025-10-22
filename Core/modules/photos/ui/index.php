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
$project_id = (int)($_GET['project_id'] ?? 0);
if ($project_id<=0) { http_response_code(400); echo "Missing project_id"; exit; }
require_project_caps($project_id, ['module:photos','view_projects']);

$page_title = "Photos — Project #".$project_id;
$q = trim($_GET['q'] ?? '');
$tag = trim($_GET['tag'] ?? '');
$from = $_GET['from'] ?? '';
$to   = $_GET['to'] ?? '';
$has_gps = $_GET['has_gps'] ?? '';

$where = ["project_id=:pid"]; $params=[":pid"=>$project_id];
if ($q!=='') { $where[]="(caption LIKE :q OR location LIKE :q OR upload_location LIKE :q OR upload_location_name LIKE :q OR EXISTS(SELECT 1 FROM photo_tag pt WHERE pt.photo_id=photo.id AND pt.tag LIKE :q))"; $params[":q"]='%'.$q.'%'; }
if ($tag!=='') { $where[]="EXISTS(SELECT 1 FROM photo_tag pt WHERE pt.photo_id=photo.id AND pt.tag = :tag)"; $params[":tag"]=$tag; }
if ($from!=='') { $where[]="DATE(COALESCE(taken_on, uploaded_at, created_at)) >= :f"; $params[":f"]=$from; }
if ($to!=='')   { $where[]="DATE(COALESCE(taken_on, uploaded_at, created_at)) <= :t"; $params[":t"]=$to; }
if ($has_gps==='1') { $where[]="gps_lat IS NOT NULL AND gps_lng IS NOT NULL"; }

$sql = "SELECT *,
        DATE(COALESCE(taken_on, uploaded_at, created_at)) as group_day
        FROM photo WHERE ".implode(" AND ",$where)." 
        ORDER BY COALESCE(taken_on, uploaded_at, created_at) DESC, id DESC
        LIMIT 1000";
$stmt=$pdo->prepare($sql); foreach ($params as $k=>$v) $stmt->bindValue($k,$v); $stmt->execute(); $rows=$stmt->fetchAll();

$groups = [];
foreach ($rows as $r) {
  $d = $r['group_day'] ?: date('Y-m-d');
  if (!isset($groups[$d])) $groups[$d] = [];
  $groups[$d][] = $r;
}

ob_start();
?>
<div class="flex items-center justify-between mb-4">
  <h1 class="text-2xl font-semibold">Progress Photos</h1>
  <div class="flex items-center gap-2">
    <a href="/modules_open.php?slug=photos" class="px-3 py-2 rounded border">Install / Repair</a>
    <?php if (can_project($project_id,'edit_projects')): ?>
    <a href="/modules/photos/ui/new.php?project_id=<?= $project_id ?>" class="px-3 py-2 rounded bg-gray-900 text-white">Upload Photos</a>
    <?php endif; ?>
  </div>
</div>

<?php if ($__note): ?>
  <div class="mb-3 p-3 bg-amber-50 text-amber-800 border border-amber-200 rounded"><?= htmlspecialchars($__note) ?></div>
<?php endif; ?>

<form method="get" class="bg-white border rounded-xl p-3 mb-3 grid md:grid-cols-6 gap-2" onsubmit="return true;">
  <input type="hidden" name="project_id" value="<?= $project_id ?>">
  <input name="q" value="<?= htmlspecialchars($q) ?>" class="border rounded px-2 py-1" placeholder="caption, location, free text">
  <div class="relative">
    <input id="tagInput" name="tag" value="<?= htmlspecialchars($tag) ?>" class="border rounded px-2 py-1 w-full" placeholder="tag">
    <div id="tagSuggest" class="absolute z-10 bg-white border rounded mt-1 w-full hidden max-h-48 overflow-auto text-sm"></div>
  </div>
  <input type="date" name="from" value="<?= htmlspecialchars($from) ?>" class="border rounded px-2 py-1">
  <input type="date" name="to" value="<?= htmlspecialchars($to) ?>" class="border rounded px-2 py-1">
  <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="has_gps" value="1" <?= $has_gps==='1'?'checked':'' ?>> GPS only</label>
  <div class="flex justify-end"><button class="px-3 py-1 rounded bg-gray-900 text-white">Apply</button></div>
</form>

<script>
(function(){
  const input = document.getElementById('tagInput');
  const box = document.getElementById('tagSuggest');
  let timer = null;
  function hide(){ box.classList.add('hidden'); }
  function fetchTags(q){
    const url = '/modules/photos/ui/tags.php?project_id=<?= $project_id ?>&q=' + encodeURIComponent(q||'');
    fetch(url, {credentials:'same-origin'}).then(r=>r.json()).then(list=>{
      if (!Array.isArray(list) || list.length===0){ hide(); return; }
      box.innerHTML = list.map(t=>'<div class="px-2 py-1 hover:bg-gray-100 cursor-pointer">'+t+'</div>').join('');
      box.querySelectorAll('div').forEach(div=>{
        div.addEventListener('click', ()=>{ input.value = div.textContent; hide(); });
      });
      box.classList.remove('hidden');
    }).catch(()=>hide());
  }
  input.addEventListener('input', ()=>{
    clearTimeout(timer);
    timer = setTimeout(()=>fetchTags(input.value.trim()), 200);
  });
  input.addEventListener('focus', ()=>fetchTags(input.value.trim()));
  document.addEventListener('click', (e)=>{ if (!box.contains(e.target) && e.target!==input) hide(); });
})();
</script>

<?php foreach ($groups as $day => $items): ?>
  <h2 class="text-lg font-semibold mt-6 mb-2"><?= htmlspecialchars($day) ?></h2>
  <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
    <?php foreach ($items as $r): ?>
      <a class="block border rounded overflow-hidden" href="/modules/photos/ui/view.php?id=<?= (int)$r['id'] ?>&project_id=<?= $project_id ?>">
        <img src="<?= htmlspecialchars($r['file_path']) ?>" style="width:100%;height:180px;object-fit:cover;">
        <div class="p-2 text-xs">
          <div class="font-medium truncate"><?= htmlspecialchars($r['caption'] ?: basename($r['file_path'])) ?></div>
          <div class="text-gray-500 truncate">
            <?php if ($r['upload_location_name']): ?>
              <?= htmlspecialchars($r['upload_location_name']) ?>
            <?php elseif ($r['upload_location']): ?>
              <?= htmlspecialchars($r['upload_location']) ?>
            <?php elseif ($r['gps_lat'] && $r['gps_lng']): ?>
              <?= htmlspecialchars($r['gps_lat'].' , '.$r['gps_lng']) ?>
            <?php endif; ?>
          </div>
        </div>
      </a>
    <?php endforeach; ?>
  </div>
<?php endforeach; ?>
<?php if (!$rows): ?><div class="text-gray-500">No photos match.</div><?php endif; ?>

<?php
$content = ob_get_clean();
include $root . '/../templates/layout.php';
