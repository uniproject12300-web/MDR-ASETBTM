<?php
// Fail backend ni proses arahan tandakan notifikasi sebagai dibaca, kemudian hantar admin balik ke halaman.
// Sambung database dan pastikan pengguna yang buat tindakan ialah admin yang dah login.
include("INCLUDES/DB.PHP");
login_admin();

// Jalankan perubahan hanya kalau borang dihantar guna POST.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Sahkan token supaya permintaan ubah data memang datang daripada borang laman ini.
    csrf_check();
    // Tandakan semua notifikasi untuk ID admin yang sedang login, kemudian sediakan mesej sementara.
    tanda_semua_dibaca($conn, (int)($_SESSION['member_id'] ?? 0));
    flash_set('ok', 'Semua aduan ditanda sebagai sudah dibaca.');
}

// Gunakan halaman notifikasi sebagai destinasi jika halaman asal tiada atau tidak selamat.
$balik  = 'NOTIFICATION.php';
// $rujuk URL halaman sebelumnya; bandingkan hosnya dengan laman semasa sebelum guna sebagai destinasi.
$rujuk  = (string)($_SERVER['HTTP_REFERER'] ?? '');
$hostRj = $rujuk !== '' ? parse_url($rujuk, PHP_URL_HOST) : null;
$hostIni = parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
// Terima URL asal hanya kalau kedua-dua host wujud dan sama; buang aksara newline daripada URL.
if ($hostRj && $hostIni && strcasecmp($hostRj, $hostIni) === 0) {
    $balik = str_replace(["\r", "\n"], '', $rujuk);
}
// Redirect ke destinasi yang dibenarkan dan hentikan skrip selepas itu.
header("Location: " . $balik);
exit();
