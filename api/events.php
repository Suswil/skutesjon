<?php
/**
 * Skutesjön – hämtar sidans kommande evenemang från Facebook och lämnar dem som JSON till kalendern på hemsidan.
 * Körs på one.com (PHP). Svaret sparas i 15 minuter så att Facebook inte anropas vid varje sidvisning.
 * Fyll i api/config.php (se config.example.php). Den filen ska INTE läggas i GitHub.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=300');

$cfgFile = __DIR__ . '/config.php';
if (!is_file($cfgFile)) { http_response_code(503); echo json_encode(['error' => 'not_configured']); exit; }
$cfg = require $cfgFile;
$pageId = $cfg['FB_PAGE_ID'] ?? ''; $token = $cfg['FB_PAGE_TOKEN'] ?? ''; $ver = $cfg['FB_GRAPH_VERSION'] ?? 'v23.0';
if (!$pageId || !$token) { http_response_code(503); echo json_encode(['error' => 'not_configured']); exit; }

$cache = sys_get_temp_dir() . '/skutesjon-fb-events.json';
if (is_file($cache) && time() - filemtime($cache) < 900) { readfile($cache); exit; }

$fields = 'id,name,description,start_time,end_time,is_canceled,place{name},event_times';
$url = "https://graph.facebook.com/$ver/" . rawurlencode($pageId) . '/events?time_filter=upcoming&limit=50&fields=' . rawurlencode($fields) . '&access_token=' . rawurlencode($token);

$ch = curl_init($url);
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
$body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
$json = $body ? json_decode($body, true) : null;

if ($code !== 200 || !isset($json['data'])) {
  if (is_file($cache)) { readfile($cache); exit; }          // visa senaste fungerande svar hellre än inget
  http_response_code(502); echo json_encode(['error' => 'graph_error']); exit;
}

$events = [];
foreach ($json['data'] as $e) {
  if (!empty($e['is_canceled'])) continue;
  // återkommande evenemang: ett tillfälle per rad
  if (!empty($e['event_times'])) {
    foreach ($e['event_times'] as $t) {
      $events[] = ['id' => $t['id'] ?? $e['id'], 'name' => $e['name'] ?? '', 'description' => $e['description'] ?? '',
                   'start_time' => $t['start_time'] ?? '', 'end_time' => $t['end_time'] ?? '', 'place' => $e['place'] ?? null];
    }
  } else {
    $events[] = ['id' => $e['id'], 'name' => $e['name'] ?? '', 'description' => $e['description'] ?? '',
                 'start_time' => $e['start_time'] ?? '', 'end_time' => $e['end_time'] ?? '', 'place' => $e['place'] ?? null];
  }
}
usort($events, fn($a, $b) => strcmp($a['start_time'], $b['start_time']));
$out = json_encode(['source' => 'facebook', 'updated' => gmdate('c'), 'events' => $events], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
@file_put_contents($cache, $out);
echo $out;
