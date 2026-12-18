<?php
// Sambung ke database; fail ni jadi endpoint kecil untuk dropdown carian.
include("INCLUDES/DB.PHP");
// Beritahu pelayar bahawa jawapan yang dihantar ialah data JSON beraksara UTF-8.
header('Content-Type: application/json; charset=UTF-8');

// Endpoint ni khas untuk admin; kalau bukan admin, balas JSON kosong dengan kod akses ditolak.
if (!is_admin()) {
    http_response_code(401);
    echo json_encode([]);
    exit();
}
// Lepaskan kunci sesi awal-awal supaya permintaan lain tak perlu tunggu carian ni habis.
session_write_close();

// $kata ialah teks carian daripada URL; hadkan kepada 100 aksara sebelum digunakan.
$kata = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);
// Kalau kotak carian kosong, tak perlu tanya database—terus balas dengan senarai kosong.
if ($kata === '') { echo json_encode([]); exit(); }

// $like tambah wildcard untuk cari padanan sebahagian; $hasil kumpulkan aset dan staf yang dijumpai.
$like  = '%' . addcslashes($kata, '%_\\') . '%';
$hasil = [];

try {
    // Cari sehingga 8 aset melalui No. Siri, butiran, lokasi atau nama/ID penjaganya.
    $resAset = q($conn,
        "SELECT a.asset_id, a.department_id, a.sub_category, a.brand, a.model, a.location,
                s.name AS custodian_name, s.staff_id AS custodian_id
         FROM assets a
         LEFT JOIN staff s ON s.staff_id = a.custodian_staff_id
         WHERE a.asset_id LIKE ? OR a.brand LIKE ? OR a.model LIKE ? OR a.sub_category LIKE ?
            OR a.location LIKE ? OR s.name LIKE ? OR CAST(a.custodian_staff_id AS CHAR) LIKE ?
         ORDER BY a.asset_id ASC
         LIMIT 8",
        'sssssss', [$like, $like, $like, $like, $like, $like, $like]);

    // $r ialah satu aset padanan; sediakan ringkasan butiran, penjaga dan pautan ke rekodnya.
    while ($r = mysqli_fetch_assoc($resAset)) {
        $butiran = trim(($r['sub_category'] ?? '') . ' ' . ($r['brand'] ?? '') . ' ' . ($r['model'] ?? ''));
        $penjaga = !empty($r['custodian_name'])
            ? $r['custodian_name'] . ' (ID: ' . $r['custodian_id'] . ')'
            : (($r['location'] ?? '') !== '' ? $r['location'] : 'Tiada Penjaga');

        // Hantar ke senarai jabatan aset kalau ada ID jabatan, kalau tak buka halaman hasil carian.
        $url = !empty($r['department_id'])
            ? 'JABATAN.php?id=' . urlencode((string)$r['department_id']) . '&cari=' . urlencode((string)$r['asset_id'])
            : 'CARI.php?q=' . urlencode((string)$r['asset_id']);

        $hasil[] = [
            'jenis' => 'ASET',
            'tajuk' => $r['asset_id'] . ($butiran !== '' ? ' (' . $butiran . ')' : ''),
            'sub'   => $penjaga,
            'url'   => $url,
        ];
    }

    // Cari sehingga 5 staf ikut No. Pekerja/nama, dan ambil ID jabatan serta satu aset jagaan jika ada.
    $resStaf = q($conn,
        "SELECT st.staff_id, st.name,
                (SELECT a.department_id FROM assets a WHERE a.custodian_staff_id = st.staff_id LIMIT 1) AS dept_id,
                (SELECT a.asset_id FROM assets a WHERE a.custodian_staff_id = st.staff_id LIMIT 1) AS aset_id
         FROM staff st
         WHERE CAST(st.staff_id AS CHAR) LIKE ? OR st.name LIKE ?
         ORDER BY st.name ASC
         LIMIT 5",
        'ss', [$like, $like]);

    // $r ialah satu staf yang dijumpai; bina pautan untuk lihat rekod aset bawah jagaannya.
    while ($r = mysqli_fetch_assoc($resStaf)) {
        $url = !empty($r['dept_id'])
            ? 'JABATAN.php?id=' . urlencode((string)$r['dept_id']) . '&cari=' . urlencode((string)$r['staff_id'])
            : 'CARI.php?q=' . urlencode((string)$r['staff_id']);

        // Masukkan maklumat staf dalam format yang dropdown carian faham.
        $hasil[] = [
            'jenis' => 'STAF',
            'tajuk' => $r['staff_id'] . ' — ' . $r['name'],
            'sub'   => !empty($r['aset_id']) ? 'Aset Utama: ' . $r['aset_id'] : 'Tiada aset berdaftar',
            'url'   => $url,
        ];
    }
// Kalau mana-mana query gagal, pulangkan senarai kosong supaya dropdown tak terhenti.
} catch (Throwable $e) {
    $hasil = [];
}

// Tukar semua padanan dalam $hasil kepada JSON dan kekalkan aksara Melayu dengan betul.
echo json_encode($hasil, JSON_UNESCAPED_UNICODE);
