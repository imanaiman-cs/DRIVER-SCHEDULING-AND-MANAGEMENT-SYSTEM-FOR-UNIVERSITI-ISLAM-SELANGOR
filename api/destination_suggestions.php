<?php
// ============================================================
// api/destination_suggestions.php  -  place suggestions for the Destination field (staff/request_vehicle.php)
//   GET ?q=<text>  ->  {"ok":true,"items":[{"name":"...","address":"...","lat":3.1,"lon":101.6}]}
//                      {"ok":false,"error":"..."} on failure
// Uses OpenStreetMap Nominatim (free, no key). Results are limited to Malaysia and cached in the
// session so repeated typing does not hit Nominatim again (its usage policy allows 1 request/second).
// ============================================================
require_once '../config/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function suggestOut(int $code, array $body): void
{
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isLoggedIn()) {
    suggestOut(401, ['ok' => false, 'error' => 'Please log in again.']);
}

$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q) < 3) {
    suggestOut(200, ['ok' => true, 'items' => []]);
}
$q = mb_substr($q, 0, 150);

$key = mb_strtolower($q);
$_SESSION['dest_suggest_v2'] ??= [];
if (isset($_SESSION['dest_suggest_v2'][$key])) {
    suggestOut(200, ['ok' => true, 'items' => $_SESSION['dest_suggest_v2'][$key]]);
}

$url = 'https://nominatim.openstreetmap.org/search?' . http_build_query([
    'format'          => 'jsonv2',
    'q'               => $q,
    'countrycodes'    => 'my',
    'limit'           => 6,
    'accept-language' => 'en,ms',
]);
$agent = 'UIS-DSMS/1.0 (Universiti Islam Selangor driver scheduling)';

$raw = false;
$err = '';
if (function_exists('curl_init')) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERAGENT      => $agent,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT        => 8,
    ]);
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($raw === false) { $err = curl_error($ch); }
    elseif ($status !== 200) { $err = 'HTTP ' . $status; $raw = false; }
    curl_close($ch);
} else {
    // Fallback when the PHP curl extension is not enabled (e.g. a default XAMPP php.ini)
    $ctx = stream_context_create(['http' => ['header' => 'User-Agent: ' . $agent, 'timeout' => 8]]);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) { $err = 'request failed'; }
}

if ($raw === false) {
    error_log('destination_suggestions: ' . $err);
    suggestOut(502, ['ok' => false, 'error' => 'Suggestions are not available right now. Type the destination manually.']);
}

$items = [];
foreach ((array)json_decode($raw, true) as $row) {
    if (!is_array($row) || empty($row['display_name'])) { continue; }
    $full = (string)$row['display_name'];
    $name = trim((string)($row['name'] ?? '')) ?: trim(explode(',', $full)[0]);
    $lat = isset($row['lat']) ? (float)$row['lat'] : null;
    $lon = isset($row['lon']) ? (float)$row['lon'] : null;
    $items[] = ['name' => mb_substr($name, 0, 150), 'address' => mb_substr($full, 0, 255), 'lat' => $lat, 'lon' => $lon];
}

if (count($_SESSION['dest_suggest_v2']) > 50) { $_SESSION['dest_suggest_v2'] = []; }
$_SESSION['dest_suggest_v2'][$key] = $items;

suggestOut(200, ['ok' => true, 'items' => $items]);
