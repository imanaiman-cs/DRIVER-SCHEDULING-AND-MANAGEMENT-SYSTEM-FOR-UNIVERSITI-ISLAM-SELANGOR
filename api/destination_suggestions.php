<?php
// Destination suggestions API using OpenStreetMap Nominatim
// Returns a JSON array of suggestion strings based on query parameter 'q'.
// No authentication required; respects Nominatim usage policy (max 5 results, user-agent).

header('Content-Type: application/json; charset=utf-8');

$query = trim($_GET['q'] ?? '');
if ($query === '') {
    echo json_encode([]);
    exit;
}

$limit = 5;
$encoded = urlencode($query);
$url = "https://nominatim.openstreetmap.org/search?format=json&q={$encoded}&addressdetails=0&limit={$limit}";

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_USERAGENT, 'UIS-DriverScheduler/1.0 (https://github.com/imanaiman-cs/DRIVER-SCHEDULING-AND-MANAGEMENT-SYSTEM-FOR-UNIVERSITI-ISLAM-SELANGOR)');
$response = curl_exec($ch);
if (curl_errno($ch)) {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to fetch suggestions']);
    exit;
}
curl_close($ch);

$data = json_decode($response, true);
if (!is_array($data)) {
    echo json_encode([]);
    exit;
}

$suggestions = [];
foreach ($data as $item) {
    if (isset($item['display_name'])) {
        $suggestions[] = $item['display_name'];
    }
}

echo json_encode($suggestions);
?>
