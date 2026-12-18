<?php
// Sambung database dan pastikan admin dah login sebelum proses fail borang.
include __DIR__ . '/INCLUDES/DB.PHP';
login_admin();

// Fail ni cuma terima borang yang dihantar dengan POST; kalau bukan, balik ke halaman borang.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: BORANGADUAN.PHP');
    exit();
}

// Sahkan token keselamatan, kemudian ambil fail yang dihantar dalam medan 'fail_borang'.
csrf_check();
$fail = $_FILES['fail_borang'] ?? null;

// Semak fail satu demi satu supaya hanya muat naik yang sah diteruskan.
try {
    // Pastikan fail memang dipilih dan pelayar berjaya menghantarnya.
    if (!$fail || !isset($fail['error']) || $fail['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Fail borang aduan tidak diterima. Sila pilih fail dan cuba lagi.');
    }
    // Pastikan fail sementara ni betul-betul datang daripada proses upload PHP.
    if (!is_uploaded_file($fail['tmp_name'])) {
        throw new RuntimeException('Muat naik fail tidak sah. Sila cuba lagi.');
    }
    // $fail['size'] ialah saiz fail dalam bait; had maksimum yang dibenarkan ialah 20 MB.
    if ($fail['size'] <= 0 || $fail['size'] > 20 * 1024 * 1024) {
        throw new RuntimeException('Saiz fail mesti antara 1 bait hingga 20 MB.');
    }

    // Baca jenis sebenar fail, kemudian tentukan sambungan yang patut digunakan.
    $jenis = (new finfo(FILEINFO_MIME_TYPE))->file($fail['tmp_name']);
    $sambungan = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ][$jenis] ?? null;
    if (!$sambungan) {
        throw new RuntimeException('Jenis fail tidak disokong. Gunakan PDF, JPG, PNG atau WEBP.');
    }

    // $folder lokasi simpanan, $asas nama asas fail, dan $sementara nama sementara semasa fail disimpan.
    $folder = __DIR__ . '/UPLOADS';
    if (!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)) {
        throw new RuntimeException('Folder UPLOADS tidak dapat disediakan.');
    }
    $asas = $folder . '/BORANG_ADUAN_ICT';
    $sementara = $asas . '.upload-' . bin2hex(random_bytes(6));
    if (!move_uploaded_file($fail['tmp_name'], $sementara)) {
        throw new RuntimeException('Fail gagal disimpan. Semak kebenaran folder UPLOADS.');
    }
    // Tukar nama fail sementara kepada nama tetap supaya fail baru muncul sepenuhnya sebelum digunakan.
    $sasaran = $asas . '.' . $sambungan;
    if (!rename($sementara, $sasaran)) {
        @unlink($sementara);
        throw new RuntimeException('Fail gagal disimpan. Semak kebenaran folder UPLOADS.');
    }
    // Padam format lama supaya folder cuma simpan satu versi borang pada satu masa.
    foreach (['pdf', 'jpg', 'jpeg', 'png', 'webp'] as $ext) {
        if ($ext !== $sambungan && is_file($asas . '.' . $ext)) @unlink($asas . '.' . $ext);
    }
    flash_set('ok', 'Borang aduan ICT berjaya dimuat naik.');
// Kalau mana-mana semakan atau simpanan gagal, simpan mesej ralat untuk dipaparkan selepas balik.
} catch (Throwable $e) {
    flash_set('err', $e->getMessage());
}

// Lepas berjaya atau gagal, kembali ke halaman borang untuk tunjuk mesej hasil proses.
header('Location: BORANGADUAN.PHP');
exit();
