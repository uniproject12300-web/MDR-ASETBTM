<?php
header('Content-Type: text/plain; charset=utf-8');

$conn = mysqli_connect('localhost', 'root', '', 'mdrict_assets');
if (!$conn) {
    http_response_code(500);
    echo 'Sambungan MySQL gagal: ' . mysqli_connect_error();
    exit;
}
mysqli_set_charset($conn, 'utf8mb4');

$tablesResult = mysqli_query($conn, 'SHOW TABLES');
if (!$tablesResult) {
    http_response_code(500);
    echo 'Gagal membaca jadual MySQL.';
    exit;
}

$export = [];
$requiredTables = [
    'assets',
    'aduan',
    'aduan_dibaca',
    'asset_categories',
    'department',
    'ict_members',
    'ict_admin_profiles',
    'notification',
    'staff',
    'penyelenggaraan',
    'penyelenggaraan_items',
    'rekod_selenggara',
    'jadual_selenggara_status',
];
while ($tableRow = mysqli_fetch_row($tablesResult)) {
    $table = $tableRow[0];
    if (in_array($table, ['pindahan_aset', 'pindahan_aset_items', 'status_history'], true)) {
        continue;
    }
    $escapedTable = '`' . str_replace('`', '``', $table) . '`';

    $primaryKey = null;
    $keyResult = mysqli_query($conn, 'SHOW KEYS FROM ' . $escapedTable . " WHERE Key_name = 'PRIMARY'");
    if ($keyResult) {
        $keyRow = mysqli_fetch_assoc($keyResult);
        if ($keyRow) {
            $primaryKey = $keyRow['Column_name'];
        }
    }

    $rowsResult = mysqli_query($conn, 'SELECT * FROM ' . $escapedTable);
    if (!$rowsResult) {
        continue;
    }

    $recordCollection = [];
    $counter = 1;
    while ($row = mysqli_fetch_assoc($rowsResult)) {
        $cleanRow = [];
        foreach ($row as $column => $value) {
            if (is_string($value)) {
                $cleanRow[$column] = mb_check_encoding($value, 'UTF-8') ? $value : base64_encode($value);
            } else {
                $cleanRow[$column] = $value;
            }
        }

        if ($primaryKey && array_key_exists($primaryKey, $row) && $row[$primaryKey] !== null) {
            $recordKey = (string) $row[$primaryKey];
            $recordKey = str_replace(
                ['.', '$', '#', '[', ']', '/'],
                ['_', '_', '_', '_', '_', '_'],
                $recordKey
            );
            $recordCollection[$recordKey] = $cleanRow;
        } else {
            $recordCollection[str_pad((string) $counter, 6, '0', STR_PAD_LEFT)] = $cleanRow;
            $counter++;
        }
    }

    $export[$table] = $recordCollection;
}

$json = json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
$outputPath = __DIR__ . DIRECTORY_SEPARATOR . 'firebase-import.json';

if ($json === false || file_put_contents($outputPath, $json) === false) {
    http_response_code(500);
    echo 'Gagal menulis firebase-import.json';
    exit;
}

echo 'Berjaya eksport ' . count($export) . " jadual ke:\n";
echo $outputPath . "\n";
echo 'Saiz: ' . filesize($outputPath) . " bait\n";
