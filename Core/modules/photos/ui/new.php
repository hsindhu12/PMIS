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
$project_id=(int)($_GET['project_id'] ?? 0);
if ($project_id<=0) { http_response_code(400); echo "Missing project_id"; exit; }
require_project_caps($project_id, ['module:photos','edit_projects']);

// ---- Config flag (set false if you want to disable external lookups) ----
$allow_external_geocode = true;
// ------------------------------------------------------------------------

function gps2num($coordPart) {
  $parts = explode('/', $coordPart);
  if (count($parts) == 2 && (float)$parts[1] != 0) return (float)$parts[0] / (float)$parts[1];
  return (float)$coordPart;
}
function exif_gps_to_decimal($exif) {
  if (!isset($exif['GPSLatitude'], $exif['GPSLatitudeRef'], $exif['GPSLongitude'], $exif['GPSLongitudeRef'])) return [null,null];
  $latRef = $exif['GPSLatitudeRef'];
  $lonRef = $exif['GPSLongitudeRef'];
  $lat = $exif['GPSLatitude']; $lon = $exif['GPSLongitude'];
  $latDec = gps2num($lat[0]) + gps2num($lat[1])/60 + gps2num($lat[2])/3600;
  $lonDec = gps2num($lon[0]) + gps2num($lon[1])/60 + gps2num($lon[2])/3600;
  if ($latRef == 'S') $latDec *= -1;
  if ($lonRef == 'W') $lonDec *= -1;
  return [round($latDec,7), round($lonDec,7)];
}

function reverse_geocode_cached(PDO $pdo, $lat, $lng, $allow_external) {
  if (!$lat || !$lng) return [null, null];
  $lat = round((float)$lat, 7);
  $lng = round((float)$lng, 7);
  // cache lookup
  $stmt = $pdo->prepare("SELECT name FROM geo_cache WHERE lat=? AND lng=?");
  $stmt->execute([$lat,$lng]);
  $name = $stmt->fetchColumn();
  if ($name) return [$name, 'cache'];

  if (!$allow_external) return [null, null];

  // external lookup via OpenStreetMap Nominatim
  $url = "https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=".$lat."&lon=".$lng."&zoom=14&addressdetails=0";
  $ch = curl_init($url);
  curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
  curl_setopt($ch, CURLOPT_TIMEOUT, 5);
  curl_setopt($ch, CURLOPT_USERAGENT, 'PMIS-Photos-Module/1.1 (admin@example.com)');
  $resp = curl_exec($ch);
  curl_close($ch);
  if ($resp) {
    $data = json_decode($resp, true);
    if (isset($data['display_name'])) {
      $name = substr($data['display_name'], 0, 255);
      $pdo->prepare("INSERT INTO geo_cache(lat,lng,name) VALUES (?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name), updated_at=CURRENT_TIMESTAMP")->execute([$lat,$lng,$name]);
      return [$name, 'api'];
    }
  }
  return [null, null];
}

$err=null;
if ($_SERVER['REQUEST_METHOD']==='POST') {
  try { csrf_check();
    if (empty($_FILES['files'])) throw new Exception('Select files');
    $base = $root . '/../storage/uploads/photos/'.$project_id;
    if (!is_dir($base)) mkdir($base,0775,true);
    date_default_timezone_set('Asia/Kolkata');
    $uploaded_at = (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');

    $browser_lat = isset($_POST['browser_lat']) && $_POST['browser_lat'] !== '' ? (float)$_POST['browser_lat'] : null;
    $browser_lng = isset($_POST['browser_lng']) && $_POST['browser_lng'] !== '' ? (float)$_POST['browser_lng'] : null;
    $browser_loc = ($browser_lat && $browser_lng) ? (string)$browser_lat.', '.(string)$browser_lng : null;

    $cnt = count($_FILES['files']['name']);
    for ($i=0; $i<$cnt; $i++) {
      if (!$_FILES['files']['tmp_name'][$i]) continue;
      $name=basename($_FILES['files']['name'][$i]);
      $tmp=$_FILES['files']['tmp_name'][$i];
      $mime=$_FILES['files']['type'][$i] ?? null;
      $size=(int)($_FILES['files']['size'][$i] ?? 0);

      $lat = null; $lng=null; $exif_loc=null; $exif=null;
      if (function_exists('exif_read_data')) {
        @ $exif = @exif_read_data($tmp, 0, true);
        if ($exif && isset($exif['GPS'])) {
          list($lat,$lng) = exif_gps_to_decimal($exif['GPS']);
          if ($lat && $lng) $exif_loc = $lat.', '.$lng;
        }
      }
      if (!$lat || !$lng) { $lat=$browser_lat; $lng=$browser_lng; }

      $target=$base.'/'.$name;
      if (!move_uploaded_file($tmp,$target)) throw new Exception('Upload failed for '.$name);
      $rel='/storage/uploads/photos/'.$project_id.'/'.$name;

      $taken_on = ($_POST['taken_on']??null) ?: null;
      if (!$taken_on && $exif && isset($exif['EXIF']['DateTimeOriginal'])) {
        $dto = $exif['EXIF']['DateTimeOriginal'];
        $dto_date = str_replace(':','-',substr($dto,0,10));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/',$dto_date)) $taken_on = $dto_date;
      }

      $upload_location = $exif_loc ?: $browser_loc;
      $upload_location_name = null;
      if ($lat && $lng) {
        list($resolved, $source) = reverse_geocode_cached($pdo, $lat, $lng, $allow_external_geocode);
        if ($resolved) $upload_location_name = $resolved;
      }

      $stmt=$pdo->prepare("INSERT INTO photo(project_id,caption,taken_on,location,upload_location,upload_location_name,file_path,mime_type,file_size,created_by,uploaded_at,gps_lat,gps_lng) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
      $stmt->execute([
        $project_id,
        trim($_POST['caption']??''),
        $taken_on,
        trim($_POST['location']??''),
        $upload_location,
        $upload_location_name,
        $rel,$mime,$size,$_SESSION['user']['id'] ?? null,
        $uploaded_at,
        $lat,$lng
      ]);
      $pid=(int)$pdo->lastInsertId();
      $tags=array_filter(array_map('trim', explode(',', $_POST['tags'] ?? '')));
      foreach ($tags as $t) { $pdo->prepare("INSERT INTO photo_tag(photo_id,tag) VALUES (?,?)")->execute([$pid,$t]); }
    }
    header("Location: /modules/photos/ui/index.php?project_id={$project_id}"); exit;
  } catch (Throwable $e) { $err=$e->getMessage(); }
}
$page_title="Upload Photos";
ob_start();
?>
<h1 class="text-2xl font-semibold mb-4">Upload Photos</h1>

<?php if ($__note): ?>
  <div class="mb-3 p-3 bg-amber-50 text-amber-800 border border-amber-200 rounded"><?= htmlspecialchars($__note) ?></div>
<?php endif; ?>

<?php if ($err): ?><div class="mb-3 p-3 bg-red-50 text-red-700 border border-red-200 rounded"><?= htmlspecialchars($err) ?></div><?php endif; ?>
<form id="photoUploadForm" method="post" enctype="multipart/form-data" class="bg-white border rounded-xl p-4 grid md:grid-cols-2 gap-4">
  <?php csrf_field(); ?>
  <input type="hidden" name="browser_lat" id="browser_lat">
  <input type="hidden" name="browser_lng" id="browser_lng">

  <div class="md:col-span-2"><label class="text-sm">Files</label><input type="file" name="files[]" class="w-full border rounded px-3 py-2" multiple required></div>
  <div><label class="text-sm">Caption (applies to all)</label><input name="caption" class="w-full border rounded px-3 py-2"></div>
  <div><label class="text-sm">Taken On (optional)</label><input type="date" name="taken_on" class="w-full border rounded px-3 py-2"></div>
  <div><label class="text-sm">Manual Location (optional)</label><input name="location" class="w-full border rounded px-3 py-2" placeholder="optional override"></div>
  <div><label class="text-sm">Tags (comma)</label><input name="tags" class="w-full border rounded px-3 py-2" placeholder="foundation, slab"></div>
  <div class="md:col-span-2 text-xs text-gray-500" id="geoStatus">Detecting GPS from browser…</div>
  <div class="md:col-span-2 flex justify-end gap-2">
    <a href="/modules/photos/ui/index.php?project_id=<?= $project_id ?>" class="px-3 py-2 rounded border">Cancel</a>
    <button class="px-3 py-2 rounded bg-gray-900 text-white">Upload</button>
  </div>
</form>
<script>
(function(){
  if (!navigator.geolocation) {
    document.getElementById('geoStatus').innerText = 'Browser geolocation not available; will rely on EXIF GPS if present.';
    return;
  }
  navigator.geolocation.getCurrentPosition(function(pos){
    document.getElementById('browser_lat').value = pos.coords.latitude.toFixed(7);
    document.getElementById('browser_lng').value = pos.coords.longitude.toFixed(7);
    document.getElementById('geoStatus').innerText = 'GPS captured from browser.';
  }, function(){
    document.getElementById('geoStatus').innerText = 'GPS permission denied; will rely on EXIF GPS if present.';
  }, {enableHighAccuracy:true, timeout:6000, maximumAge:300000});
})();
</script>
<?php
$content = ob_get_clean();
include $root . '/../templates/layout.php';
