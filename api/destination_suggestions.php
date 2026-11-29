<?php
// ============================================================
// api/destination_suggestions.php  -  place suggestions for the Destination field (staff/request_vehicle.php)
//   GET ?q=<text>                  ->  {"ok":true,"items":[{"name":"...","address":"...","lat":3.1,"lon":101.6,"magicKey":"..."}]}
//   GET ?magicKey=<key>&text=<txt> ->  {"ok":true,"name":"...","address":"...","lat":3.1,"lon":101.6}
//   GET ?lat=<lat>&lon=<lon>       ->  {"ok":true,"reverse":true,"name":"...","address":"...","lat":...,"lon":...}
// Primary: ArcGIS World Geocoding Service (great Malaysian POI coverage: schools, colleges, gov offices, no key).
// Fallback: OpenStreetMap Nominatim (with Malaysian acronym aliases) + Photon.
// Results are limited to Malaysia and cached in session.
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

$_SESSION['dest_suggest_v4'] ??= [];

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

// 1. Handle reverse geocoding when dragging map pin
if (isset($_GET['lat'], $_GET['lon'])) {
    $lat = (float)$_GET['lat'];
    $lon = (float)$_GET['lon'];
    if ($lat >= -90 && $lat <= 90 && $lon >= -180 && $lon <= 180) {
        $rKey = 'rev_' . round($lat, 5) . '_' . round($lon, 5);
        if (isset($_SESSION['dest_suggest_v4'][$rKey])) {
            suggestOut(200, $_SESSION['dest_suggest_v4'][$rKey]);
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
            $_SESSION['dest_suggest_v4'][$rKey] = $res;
            suggestOut(200, $res);
        }
    }
    suggestOut(200, ['ok' => true, 'reverse' => false, 'lat' => $lat, 'lon' => $lon]);
}

// 2. Handle resolving an ArcGIS magicKey to exact lat/lon & clean address
if (!empty($_GET['magicKey'])) {
    $mk = (string)$_GET['magicKey'];
    $txt = trim((string)($_GET['text'] ?? ''));
    $mKey = 'mk_' . md5($mk);
    if (isset($_SESSION['dest_suggest_v4'][$mKey])) {
        suggestOut(200, $_SESSION['dest_suggest_v4'][$mKey]);
    }
    $url = 'https://geocode.arcgis.com/arcgis/rest/services/World/GeocodeServer/findAddressCandidates?' . http_build_query([
        'SingleLine' => $txt,
        'magicKey'   => $mk,
        'outFields'  => 'PlaceName,Place_addr',
        'f'          => 'json',
    ]);
    $raw = fetchHttp($url);
    $data = $raw ? json_decode($raw, true) : null;
    $cand = $data['candidates'][0] ?? null;
    if (is_array($cand) && isset($cand['location']['y'], $cand['location']['x'])) {
        $attr = $cand['attributes'] ?? [];
        $placeName = trim((string)($attr['PlaceName'] ?? '')) ?: trim((string)($cand['address'] ?? ''));
        $placeAddr = trim((string)($attr['Place_addr'] ?? ''));
        $fullAddr = $placeName . ($placeAddr !== '' ? ', ' . $placeAddr : '');
        $res = [
            'ok'      => true,
            'name'    => mb_substr($placeName ?: trim(explode(',', $txt)[0]), 0, 150),
            'address' => mb_substr($fullAddr ?: $txt, 0, 255),
            'lat'     => (float)$cand['location']['y'],
            'lon'     => (float)$cand['location']['x'],
        ];
        $_SESSION['dest_suggest_v4'][$mKey] = $res;
        suggestOut(200, $res);
    }
    suggestOut(404, ['ok' => false, 'error' => 'Could not resolve coordinates for this place.']);
}

// 3. Handle autocomplete query (?q=...)
$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q) < 3) {
    suggestOut(200, ['ok' => true, 'items' => []]);
}
$q = mb_substr($q, 0, 150);

$key = 'q_' . mb_strtolower($q);
if (isset($_SESSION['dest_suggest_v4'][$key])) {
    suggestOut(200, ['ok' => true, 'items' => $_SESSION['dest_suggest_v4'][$key]]);
}

function searchArcGisSuggest(string $query): array
{
    $url = 'https://geocode.arcgis.com/arcgis/rest/services/World/GeocodeServer/suggest?' . http_build_query([
        'text'           => $query,
        'countryCode'    => 'MYS',
        'maxSuggestions' => 6,
        'f'              => 'json',
    ]);
    $raw = fetchHttp($url);
    if (!$raw) { return []; }
    $data = json_decode($raw, true);
    if (!is_array($data) || empty($data['suggestions'])) { return []; }
    $items = [];
    foreach ($data['suggestions'] as $s) {
        if (empty($s['text']) || empty($s['magicKey'])) { continue; }
        $rawText = (string)$s['text'];
        $cleanAddr = preg_replace('/,\s*MYS$/i', ', Malaysia', $rawText);
        $name = trim(explode(',', $cleanAddr)[0]);
        $items[] = [
            'name'     => mb_substr($name, 0, 150),
            'address'  => mb_substr($cleanAddr, 0, 255),
            'lat'      => null,
            'lon'      => null,
            'magicKey' => (string)$s['magicKey'],
            'rawText'  => $rawText,
        ];
    }
    return $items;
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

// 1. ArcGIS World Geocoder (best Malaysian POI coverage)
$items = searchArcGisSuggest($q);

// 2. Fallback to Nominatim + Malaysian acronym aliases + Photon
if (empty($items)) {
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
    $items = searchNominatim($q);
    if (empty($items) && $altQ !== $q) { $items = searchNominatim($altQ); }
    if (empty($items)) { $items = searchPhoton($q); }
    if (empty($items) && $altQ !== $q) { $items = searchPhoton($altQ); }
}

if (count($_SESSION['dest_suggest_v4']) > 80) {
    $_SESSION['dest_suggest_v4'] = [];
}
$_SESSION['dest_suggest_v4'][$key] = $items;

suggestOut(200, ['ok' => true, 'items' => $items]);
