<?php
// IMBAS.php = halaman yg terbuka bila QR aset discan guna kamera telefon.
// QR setiap aset cuma bawa link IMBAS.php?t=<token>. Maklumat aset diambil dari database guna token tu,
// so maklumat sentiasa terkini (walaupun aset diedit lepas label dicetak) & isi QR tak boleh dipalsukan.
include("INCLUDES/DB.PHP");

$token = trim((string)($_GET['t'] ?? ''));
$aset  = null;
if ($token !== '' && preg_match('/^[A-Za-z0-9]{6,64}$/', $token)) {
    try {
        $res  = q($conn, "SELECT asset_id FROM assets WHERE qr_token = ? LIMIT 1", 's', [$token]);
        $aset = $res ? mysqli_fetch_assoc($res) : null;
    } catch (Throwable $e) {}
}

if ($aset) {
    $idAset = (string)$aset['asset_id'];
    // Admin yg dah login terus ke maklumat penuh aset.
    if (!empty($_SESSION['is_admin'])) {
        header("Location: ASETLIHAT.php?id=" . urlencode($idAset));
        exit();
    }
    // Simpan aset dlm sesi. Lepas login (atau terus, kalau dah login), CLIENT.PHP isi borang aduan guna aset ni.
    $_SESSION['scanned_asset_id'] = $idAset;
    header("Location: " . (!empty($_SESSION['staff_id']) ? "CLIENT.PHP" : "LOGIN.PHP"));
    exit();
}

// Token salah / dah dijana semula: tunjuk mesej, jangan dedahkan apa-apa maklumat.
http_response_code(404);
?>
<!DOCTYPE html>
<html lang="ms">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?= meta_app() ?>
  <title>Kod QR Tidak Sah | MDR</title>
  <link rel="stylesheet" href="CSS/STYLE.CSS">
</head>
<body class="login">
  <div class="gelombang"><span></span><span></span><span></span><span></span><span></span></div>
  <div class="login-card">
    <img src="ASSETS/MDRLOGO.png" alt="Logo MDR">
    <h1>MAJLIS DAERAH ROMPIN</h1>
    <p class="login-sub">SISTEM PENGURUSAN ASET BTM</p>
    <p class="login-head">KOD QR TIDAK SAH</p>
    <p class="login-error">Aset untuk kod QR ini tidak dijumpai. Label mungkin sudah lama atau telah diganti.</p>
    <p style="font-size:12px;margin:10px 0 18px">Sila hubungi Bahagian Teknologi Maklumat (BTM), atau log masuk dan isi borang aduan secara manual.</p>
    <a href="LOGIN.PHP" class="login-btn" style="display:block;box-sizing:border-box;text-decoration:none">Ke Halaman Log Masuk</a>
  </div>
</body>
</html>
