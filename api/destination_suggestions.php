<?php
// ============================================================
// api/destination_suggestions.php  -  place suggestions for the Destination field (staff/request_vehicle.php)
//   GET ?q=<text>  ->  {"ok":true,"items":[{"name":"...","address":"...","lat":3.1,"lon":101.6}]}
//                      {"ok":false,"error":"..."} on failure
// Multi-tier search:
//   1. OpenStreetMap Nominatim with original query
//   2. Nominatim with Malaysian institutional alias (e.g. "Universiti Teknologi Mara" -> "UiTM")
//   3. Photon (Elasticsearch OSM fuzzy engine) with original query
//   4. Photon with institutional alias
// Results are limited to Malaysia and cached in session for fast typing.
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

// Handle reverse geocoding when dragging map pin
if (isset($_GET['lat'], $_GET['lon'])) {
    $lat = (float)$_GET['lat'];
    $lon = (float)$_GET['lon'];
    if ($lat >= -90 && $lat <= 90 && $lon >= -180 && $lon <= 180) {
        $rKey = 'rev_' . round($lat, 5) . '_' . round($lon, 5);
        if (isset($_SESSION['dest_suggest_v3'][$rKey])) {
            suggestOut(200, $_SESSION['dest_suggest_v3'][$rKey]);
        }
        $url = 'https://nominatim.openstreetmap.org/reverse?' . http_build_query([
            'format'          => 'jsonv2',
            'lat'             => $lat,
            'lon'             => $lon,
            'accept-language' => 'en,ms',
        ]);
        $raw = fetchHttp($url);
        $data = $raw ? json_decode($raw, true) : null;
        if (is_array($data) && !empty($data['display_name'])) {
            $full = (string)$data['display_name'];
            $name = trim((string)($data['name'] ?? '')) ?: trim(explode(',', $full)[0]);
            $res = [
                'ok'      => true,
                'reverse' => true,
                'name'    => mb_substr($name, 0, 150),
                'address' => mb_substr($full, 0, 255),
                'lat'     => $lat,
                'lon'     => $lon,
            ];
            $_SESSION['dest_suggest_v3'][$rKey] = $res;
            suggestOut(200, $res);
        }
    }
    suggestOut(200, ['ok' => true, 'reverse' => false, 'lat' => $lat, 'lon' => $lon]);
}

$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q) < 3) {
    suggestOut(200, ['ok' => true, 'items' => []]);
}
$q = mb_substr($q, 0, 150);

$key = mb_strtolower($q);
$_SESSION['dest_suggest_v3'] ??= [];
if (isset($_SESSION['dest_suggest_v3'][$key])) {
    suggestOut(200, ['ok' => true, 'items' => $_SESSION['dest_suggest_v3'][$key]]);
}

function fetchHttp(string $url): ?string
{
    $agent = 'UIS-DSMS/1.0 (Universiti Islam Selangor driver scheduling)';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT      => $agent,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT        => 5,
        ]);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($code === 200 && $res !== false) ? (string)$res : null;
    }
    $ctx = stream_context_create(['http' => ['header' => 'User-Agent: ' . $agent, 'timeout' => 5]]);
    $res = @file_get_contents($url, false, $ctx);
    return $res !== false ? (string)$res : null;
}

function searchNominatim(string $query): array
{
    $url = 'https://nominatim.openstreetmap.org/search?' . http_build_query([
        'format'          => 'jsonv2',
        'q'               => $query,
        'countrycodes'    => 'my',
        'limit'           => 6,
        'accept-language' => 'en,ms',
    ]);
    $raw = fetchHttp($url);
    if (!$raw) { return []; }
    $data = json_decode($raw, true);
    if (!is_array($data)) { return []; }
    $items = [];
    foreach ($data as $row) {
        if (!is_array($row) || empty($row['display_name'])) { continue; }
        $full = (string)$row['display_name'];
        $name = trim((string)($row['name'] ?? '')) ?: trim(explode(',', $full)[0]);
        $items[] = [
            'name'    => mb_substr($name, 0, 150),
            'address' => mb_substr($full, 0, 255),
            'lat'     => isset($row['lat']) ? (float)$row['lat'] : null,
            'lon'     => isset($row['lon']) ? (float)$row['lon'] : null,
        ];
    }
    return $items;
}

function searchPhoton(string $query): array
{
    $url = 'https://photon.komoot.io/api/?' . http_build_query([
        'limit' => 6,
        'bbox'  => '99.6,0.8,119.3,7.4',
        'lang'  => 'en',
        'q'     => $query,
    ]);
    $raw = fetchHttp($url);
    if (!$raw) { return []; }
    $data = json_decode($raw, true);
    if (!is_array($data) || empty($data['features'])) { return []; }
    $items = [];
    foreach ($data['features'] as $f) {
        $p = $f['properties'] ?? [];
        $parts = array_filter([
            $p['name'] ?? null,
            $p['street'] ?? null,
            $p['housenumber'] ?? null,
            $p['district'] ?? null,
            $p['city'] ?? $p['town'] ?? null,
            $p['postcode'] ?? null,
            $p['state'] ?? null,
            'Malaysia'
        ]);
        $full = implode(', ', $parts);
        $name = trim((string)($p['name'] ?? '')) ?: trim(explode(',', $full)[0]);
        $coords = $f['geometry']['coordinates'] ?? [null, null];
        $items[] = [
            'name'    => mb_substr($name, 0, 150),
            'address' => mb_substr($full, 0, 255),
            'lat'     => isset($coords[1]) ? (float)$coords[1] : null,
            'lon'     => isset($coords[0]) ? (float)$coords[0] : null,
        ];
    }
    return $items;
}

// Map common full Malaysian institution names to the acronyms used in OSM tags and vice-versa
$aliases = [
    ['/\buniversiti\s+teknologi\s+mara\b/iu', 'UiTM'],
    ['/\buitm\b/iu', 'Universiti Teknologi MARA'],
    ['/\buniversiti\s+kebangsaan\s+malaysia\b/iu', 'UKM'],
    ['/\bukm\b/iu', 'Universiti Kebangsaan Malaysia'],
    ['/\buniversiti\s+putra\s+malaysia\b/iu', 'UPM'],
    ['/\buniversiti\s+sains\s+malaysia\b/iu', 'USM'],
    ['/\buniversiti\s+utara\s+malaysia\b/iu', 'UUM'],
    ['/\buniversiti\s+malaya\b/iu', 'UM'],
    ['/\buniversiti\s+islam\s+antarabangsa(\s+malaysia)?\b/iu', 'UIAM'],
    ['/\buniversiti\s+islam\s+selangor\b/iu', 'UIS'],
    ['/\buniversiti\s+teknikal\s+malaysia\s+melaka\b/iu', 'UTeM'],
    ['/\buniversiti\s+tun\s+hussein\s+onn(\s+malaysia)?\b/iu', 'UTHM'],
    ['/\buniversiti\s+pendidikan\s+sultan\s+idris\b/iu', 'UPSI'],
    ['/\buniversiti\s+malaysia\s+pahang(\s+al-sultan\s+abdullah)?\b/iu', 'UMPSA'],
    ['/\buniversiti\s+malaysia\s+perlis\b/iu', 'UniMAP'],
    ['/\buniversiti\s+malaysia\s+terengganu\b/iu', 'UMT'],
    ['/\buniversiti\s+malaysia\s+sabah\b/iu', 'UMS'],
    ['/\buniversiti\s+malaysia\s+sarawak\b/iu', 'UNIMAS'],
    ['/\buniversiti\s+sultan\s+zainal\s+abidin\b/iu', 'UniSZA'],
    ['/\buniversiti\s+pertahanan\s+nasional\s+malaysia\b/iu', 'UPNM'],
    ['/\buniversiti\s+tenaga\s+nasional\b/iu', 'UNITEN'],
    ['/\buniversiti\s+multimedia\b/iu', 'MMU'],
    ['/\buniversiti\s+kuala\s+lumpur\b/iu', 'UniKL'],
];

$altQ = $q;
foreach ($aliases as [$pat, $rep]) {
    if (preg_match($pat, $altQ)) {
        $altQ = preg_replace($pat, $rep, $altQ);
        break;
    }
}

// 1. Nominatim original
$items = searchNominatim($q);

// 2. Nominatim alias
if (empty($items) && $altQ !== $q) {
    $items = searchNominatim($altQ);
}

// 3. Photon fuzzy original
if (empty($items)) {
    $items = searchPhoton($q);
}

// 4. Photon fuzzy alias
if (empty($items) && $altQ !== $q) {
    $items = searchPhoton($altQ);
}

if (count($_SESSION['dest_suggest_v3']) > 60) {
    $_SESSION['dest_suggest_v3'] = [];
}
$_SESSION['dest_suggest_v3'][$key] = $items;

suggestOut(200, ['ok' => true, 'items' => $items]);
