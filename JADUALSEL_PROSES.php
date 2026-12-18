<?php
// Sambung database dan pastikan yang muat naik jadual ialah admin.
include __DIR__ . '/INCLUDES/DB.PHP';
login_admin();

// Endpoint ni cuma proses borang POST; kalau dibuka terus, hantar balik ke halaman jadual.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: JADUALSEL.PHP');
    exit();
}

// Sahkan token borang; $fail simpan maklumat fail upload dan $destinasi halaman untuk redirect nanti.
csrf_check();
$fail = $_FILES['fail_jadual'] ?? null;
$destinasi = 'JADUALSEL.PHP';

// Semak fail dan simpan jadual baru dalam folder UPLOADS.
try {
    // Pastikan fail dipilih dan proses penghantaran fail tak ada ralat.
    if (!$fail || !isset($fail['error']) || $fail['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Fail jadual tidak diterima. Sila pilih fail dan cuba lagi.');
    }
    // Pastikan fail sementara ni memang datang daripada borang upload, bukan fail tempatan lain.
    if (!is_uploaded_file($fail['tmp_name'])) {
        throw new RuntimeException('Muat naik fail tidak sah. Sila cuba lagi.');
    }
    // $fail['size'] saiz dalam bait; fail mesti lebih daripada 0 dan tak boleh lebih 20 MB.
    if ($fail['size'] <= 0 || $fail['size'] > 20 * 1024 * 1024) {
        throw new RuntimeException('Saiz fail mesti antara 1 bait hingga 20 MB.');
    }

    // Baca jenis sebenar fail dan padankan dengan sambungan yang dibenarkan.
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

    // $folder lokasi fail, $asas nama fail tetap, $sementara nama sementara sebelum jadi fail rasmi.
    $folder = __DIR__ . '/UPLOADS';
    if (!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)) {
        throw new RuntimeException('Folder UPLOADS tidak dapat disediakan.');
    }
    $asas = $folder . '/JADUAL_SELENGGARA';
    $sementara = $asas . '.upload-' . bin2hex(random_bytes(6));
    if (!move_uploaded_file($fail['tmp_name'], $sementara)) {
        throw new RuntimeException('Fail gagal disimpan. Semak kebenaran folder UPLOADS.');
    }
    // Tukar nama sementara kepada nama rasmi ikut jenis fail, supaya fail tak dipaparkan separuh siap.
    $sasaran = $asas . '.' . $sambungan;
    if (!rename($sementara, $sasaran)) {
        @unlink($sementara);
        throw new RuntimeException('Fail gagal disimpan. Semak kebenaran folder UPLOADS.');
    }
    // Padam fail jadual versi lama dalam format lain supaya cuma satu lampiran aktif tinggal.
    foreach (['pdf', 'jpg', 'jpeg', 'png', 'webp'] as $ext) {
        if ($ext !== $sambungan && is_file($asas . '.' . $ext)) @unlink($asas . '.' . $ext);
    }
    flash_set('ok', 'Jadual penyelenggaraan berjaya dimuat naik.');
// Kalau semakan atau simpanan gagal, simpan mesej ralat untuk ditunjuk selepas redirect.
} catch (Throwable $e) {
    flash_set('err', $e->getMessage());
}

// Balik ke halaman jadual supaya mesej berjaya atau ralat boleh dilihat.
header('Location: ' . $destinasi);
exit();
