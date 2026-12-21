<?php
header('Content-Type: text/plain; charset=utf-8');

$exportPath = __DIR__ . DIRECTORY_SEPARATOR . 'firebase-import.json';
if (!is_file($exportPath)) {
    http_response_code(400);
    echo "Fail firebase-import.json belum wujud. Jalankan export_firebase_json.php dahulu.\n";
    exit;
}

$payload = json_decode(file_get_contents($exportPath), true);
if (!is_array($payload)) {
    http_response_code(500);
    echo "firebase-import.json tidak sah.\n";
    exit;
}

$payload['_migration'] = [
    'source' => 'MySQL mdrict_assets',
    'migrated_at' => date('c'),
];

$url = 'https://mdrict-assets-default-rtdb.asia-southeast1.firebasedatabase.app/.json';
$json = json_encode($payload, JSON_UNESCAPED_UNICODE);

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 60);
$response = curl_exec($ch);
$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

if ($httpCode < 200 || $httpCode >= 300) {
    http_response_code(502);
    echo "Firebase migration gagal.\nHTTP: $httpCode\n";
    if ($curlError !== '') echo "cURL: $curlError\n";
    if ($response !== false && trim($response) !== '') echo "Firebase: " . $response . "\n";
    exit;
}

echo "Berjaya migrate " . count($payload) . " root ke Firebase.\n";
foreach (array_keys($payload) as $table) {
    echo "- $table\n";
}
