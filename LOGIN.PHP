<?php
// Sambung database dan muat fungsi helper untuk semak kata laluan serta paparkan teks dengan selamat.
include("INCLUDES/DB.PHP");

// Jika sesi menunjukkan pengguna sudah login, bawa terus ke halaman utama peranan tersebut.
if (!empty($_SESSION['is_admin'])) { header("Location: DASHBOARD.php"); exit(); }
if (!empty($_SESSION['staff_id']))  { header("Location: CLIENT.php"); exit(); }

// $error simpan mesej ralat untuk paparan; $show_admin tentukan borang login mana yang dibuka.
$error = "";
$show_admin = false;

// Proses login staf guna No. Pekerja; $staff_id input asal, $id nombor untuk query, $row rekod yang dijumpai.
if (isset($_POST['login_staff'])) {
    $staff_id = trim($_POST['staff_id'] ?? '');
    if ($staff_id === '' || !ctype_digit($staff_id)) {
        $error = "Sila masukkan No. Pekerja yang betul.";
    } else {
        $id = (int)$staff_id;
        // Cari staf aktif sahaja menggunakan query parameter supaya input tak jadi sebahagian arahan SQL.
        $stmt = mysqli_prepare($conn, "SELECT staff_id, name FROM staff WHERE staff_id = ? AND is_active = 1");
        mysqli_stmt_bind_param($stmt, "i", $id);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if (!$row) {
            $error = "No. Pekerja tidak dijumpai.";
        } else {
            // Bila berjaya, jana ID sesi baru dan simpan identiti staf sebelum buka halaman staf.
            session_regenerate_id(true);
            $_SESSION['staff_id'] = (int)$row['staff_id'];
            $_SESSION['nama'] = $row['name'];
            $_SESSION['is_admin'] = false;
            // Lepas login staff, buka portal staff yang menyemak sesi ini.
            header("Location: CLIENT.php");
            exit();
        }
    }
}

// Proses login admin; $username/$password input borang dan $row butiran admin untuk semakan kata laluan.
if (isset($_POST['login_admin'])) {
    $show_admin = true;
    $username = trim($_POST['admin_username'] ?? '');
    $password = $_POST['admin_password'] ?? '';

    if ($username === '' || $password === '') {
        $error = "Sila isi username dan kata laluan.";
    } else {
        // Cari rekod admin ikut username; kata laluan akan disemak selepas rekod dijumpai.
        $stmt = mysqli_prepare($conn, "SELECT member_id, username, pass_username FROM ict_members WHERE username = ?");
        mysqli_stmt_bind_param($stmt, "s", $username);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if ($row && semak_kata_laluan($row['pass_username'], $password)) {
            // Jika kata laluan lama masih teks biasa dan lajur database muat, simpan semula dalam bentuk hash.
            if (!kata_laluan_ialah_hash($row['pass_username']) && kata_laluan_boleh_hash($conn)) {
                try {
                    // $hashBaru versi kata laluan yang lebih selamat untuk disimpan dalam database.
                    $hashBaru = password_hash($password, PASSWORD_DEFAULT);
                    $mid = (int)$row['member_id'];
                    $up = mysqli_prepare($conn, "UPDATE ict_members SET pass_username = ? WHERE member_id = ?");
                    mysqli_stmt_bind_param($up, "si", $hashBaru, $mid);
                    mysqli_stmt_execute($up);
                } catch (Throwable $e) {}
            }
            // Login berjaya: segarkan ID sesi, simpan identiti admin dan pergi ke dashboard.
            session_regenerate_id(true);
            $_SESSION['member_id'] = (int)$row['member_id'];
            $_SESSION['username'] = $row['username'];
            $_SESSION['is_admin'] = true;
            // Kalau admin login lepas scan QR aset, terus buka maklumat aset tu.
            if (!empty($_SESSION['scanned_asset_id'])) {
                $idImbas = (string)$_SESSION['scanned_asset_id'];
                unset($_SESSION['scanned_asset_id']);
                header("Location: ASETLIHAT.php?id=" . urlencode($idImbas));
                exit();
            }
            header("Location: DASHBOARD.php");
            exit();
        }
        // Mesej umum ni tak dedahkan sama ada username atau kata laluan yang salah.
        $error = "Username atau kata laluan salah.";
    }
}
?>
<!DOCTYPE html>
<html lang="ms">
<head>
  <?php // Tetapan asas paparan, tajuk tab dan stylesheet untuk skrin login. ?>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?= meta_app() ?>
  <title>Log Masuk | MDR</title>
  <link rel="stylesheet" href="CSS/STYLE.css">
  <style>
    .pasang-app { display: block; margin-top: 18px; padding: 11px 14px; border-radius: 18px; background: #f6ece8; color: #650015; text-decoration: none; text-align: left; }
    .pasang-app[hidden] { display: none; }
    .pasang-app strong { display: block; font-size: 13px; }
    .pasang-app small { display: block; margin-top: 3px; font-size: 11px; color: #5b4a4b; line-height: 1.5; }
  </style>
</head>
<?php // Kandungan kad login dengan logo, nama sistem dan dua pilihan login. ?>
<body class="login">
  <div class="gelombang"><span></span><span></span><span></span><span></span><span></span></div>
  <div class="login-card">
    <img src="ASSETS/MDRLOGO.png" alt="Logo MDR">
    <h1>MAJLIS DAERAH ROMPIN</h1>
    <p class="login-sub">SISTEM PENGURUSAN ASET BTM</p>
    <p class="login-head">LOG MASUK</p>

    <?php // Tunjuk mesej ralat di atas borang kalau input/login tadi tak berjaya. // ?>
    <?php if ($error): ?><p class="login-error"><?= h($error) ?></p><?php endif; ?>

    <?php // Bila staf datang dari QR aset (IMBAS.php), beritahu aset mana yg akan diisi dlm borang aduan. // ?>
    <?php if (!empty($_SESSION['scanned_asset_id'])): ?>
      <p style="margin:0 0 12px;padding:9px 12px;border-radius:14px;background:#e9f7ee;color:#1d5b32;font-size:12px">
        Aset <strong><?= h($_SESSION['scanned_asset_id']) ?></strong> telah diimbas. Log masuk untuk membuat aduan.
      </p>
    <?php endif; ?>

    <?php // Borang staf hantar No. Pekerja untuk disemak di bahagian PHP atas. // ?>
    <form method="post" id="staffForm" class="<?= $show_admin ? 'hidden' : '' ?>">
      <label class="login-box">
        <span>NO. PEKERJA:</span>
        <input type="text" name="staff_id" inputmode="numeric" autofocus>
      </label>
      <button type="submit" name="login_staff" class="login-btn">Log Masuk</button>
      <p class="login-toggle"><a href="#" id="keAdmin">👤 | ADMIN</a></p>
    </form>

    <?php // Borang admin minta username dan kata laluan; class hidden ikut nilai $show_admin. // ?>
    <form method="post" id="adminForm" class="<?= $show_admin ? '' : 'hidden' ?>">
      <label class="login-box">
        <span>USERNAME:</span>
        <input type="text" name="admin_username" autocomplete="username">
      </label>
      <label class="login-box">
        <span>KATA LALUAN:</span>
        <input type="password" name="admin_password" autocomplete="current-password">
      </label>
      <button type="submit" name="login_admin" class="login-btn">Log Masuk Admin</button>
      <p class="login-toggle"><a href="#" id="keStaf">Kembali ke log masuk staf</a></p>
    </form>

    <?php // Panduan pasang app: Android dapat fail APK, iPhone dapat cara "Tambah ke Skrin Utama".
          // JS kat bawah tunjuk yg sesuai ikut jenis phone, & sorok kalau dah buka dlm app. ?>
    <?php if (is_file(__DIR__ . '/APP/MDR-Aset-BTM.apk')): ?>
      <a class="pasang-app" id="pasangAndroid" href="APP/MDR-Aset-BTM.apk" hidden>
        <strong>📱 Muat turun app Android</strong>
        <small>Pasang sekali, lepas tu buka terus dari skrin utama.</small>
      </a>
    <?php endif; ?>
    <div class="pasang-app" id="pasangIphone" hidden>
      <strong>📱 Pasang di iPhone</strong>
      <small>Dalam Safari, tekan ikon <b>Kongsi</b>
        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-label="Kongsi" style="vertical-align:-2px"><path d="M12 3v12M7 8l5-5 5 5M5 12v8h14v-8"/></svg>
        kemudian pilih <b>Tambah ke Skrin Utama</b>.</small>
    </div>
  </div>

  <script>
    // $staf dan $admin pegang elemen borang; pautan bawah tukar borang yang sedang nampak.
    const staf = document.getElementById('staffForm');
    const admin = document.getElementById('adminForm');
    document.getElementById('keAdmin').onclick = (e) => {
      e.preventDefault(); staf.classList.add('hidden'); admin.classList.remove('hidden');
    };
    document.getElementById('keStaf').onclick = (e) => {
      e.preventDefault(); admin.classList.add('hidden'); staf.classList.remove('hidden');
    };

    // Tunjuk panduan pasang app ikut jenis phone. Tak tunjuk kalau dah buka dlm app Android / app skrin utama.
    (function () {
      var ua = navigator.userAgent;
      var dlmApp = /MDRAsetApp/.test(ua) || navigator.standalone === true
                || (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches);
      if (dlmApp) return;
      var iphone = /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
      var el = /Android/i.test(ua) ? document.getElementById('pasangAndroid') : (iphone ? document.getElementById('pasangIphone') : null);
      if (el) el.hidden = false;
    })();
  </script>
</body>
</html>
