<?php
// Connect to the database and load helper functions for mapping complaint fields
include("INCLUDES/DB.PHP");
include("INCLUDES/ADUANMAP.PHP");

// Check if the staff member is logged in; if not, kick them back to the login page
if (empty($_SESSION['staff_id'])) {
    header("Location: LOGIN.PHP");
    exit();
}

// Get the logged-in staff's ID and name from the session
$staff_id  = (int)$_SESSION['staff_id'];
$namaStaff = $_SESSION['nama'] ?? 'Staff';

// Get the complaint ID from the URL (?id=...) and find the primary ID column name in the database
$id    = $_GET['id'] ?? '';
$idcol = lajur_id($conn, 'aduan');

// Check if the 'aduan' table has a 'staff_id' column so we can link staff details
$adaStaf = ada_lajur($conn, 'aduan', 'staff_id');

// Build the SQL query to fetch the complaint details (and join staff info if available)
$sql = "SELECT a.*" . ($adaStaf ? ", s.name AS nama_staf, s.department_name AS bahagian_staf, s.jawatan AS jawatan_staf, s.phone_ext AS sambungan_staf" : "")
     . " FROM aduan a "
     . ($adaStaf ? "LEFT JOIN staff s ON s.staff_id = a.staff_id " : "")
     . "WHERE a.`$idcol` = ? LIMIT 1";

// Prepare, bind the ID safely, run the query, and store the result in $a
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "s", $id);
mysqli_stmt_execute($stmt);
$a = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

// If no complaint record is found, show an error message and stop loading the page
if (!$a) {
    echo '<p style="font-family:Poppins,Arial,sans-serif;padding:24px;">Aduan tidak dijumpai. <a href="CLIENT.php">Kembali ke Home</a></p>';
    exit();
}

// Map database columns and create a shortcut function $n() to easily get values from $a
$P = peta_lajur($conn);
$n = function ($k) use ($a, $P) { return nilai_aduan($a, $P, $k); };

// Set the reporter's details (use database info if available, otherwise fallback to session/blank)
$nama     = $a['nama_staf'] ?? $namaStaff;
$bahagian = $a['bahagian_staf'] ?? '';
$jawatan  = $a['jawatan_staf'] ?? '';
$telefon  = $n('telefon') !== '' ? $n('telefon') : ($a['sambungan_staf'] ?? '');

// Organize the reporter's details into rows for the left side of the form table
$kiri = [
    ['Nama :', $nama],
    ['Bahagian / unit:', $bahagian],
    ['Jawatan :', $jawatan],
    ['No.Tel :', $telefon],
    ['Tarikh Aduan :', tarikh_papar($n('tarikh_aduan'))],
];

// Convert the complaint type to lowercase and define keywords for each checkbox category
$jenisAduan = strtolower($n('jenis_aduan'));
$kataJenis = [
    'hardware'  => ['hardware', 'perkakasan'],
    'software'  => ['software', 'perisian'],
    'network'   => ['network', 'rangkaian'],
    'sistem'    => ['sistem', 'system'],
    'lain_lain' => ['lain', 'other'],
];

// Build the list of checkboxes to display on the right side of the form
$jenisKotak = [];
foreach (jenis_aduan_options() as $kunci => $labelJenis) {
    $jenisKotak[] = [$labelJenis, array_merge([$kunci], $kataJenis[$kunci] ?? [])];
}

// Helper function to check if a checkbox should be ticked (✔) based on keywords
$tanda = function ($kata) use ($jenisAduan) {
    foreach ($kata as $w) if ($jenisAduan !== '' && strpos($jenisAduan, $w) !== false) return true;
    return false;
};

// Prepare the hardware equipment table rows (Equipment Name, Model, Serial Number)
$barisAlat = [];
foreach (lajur_peralatan($conn) as $k => $x) {
    $barisAlat[$k] = [$x[0], $x[1] ? (string)($a[$x[1]] ?? '') : '', $x[2] ? (string)($a[$x[2]] ?? '') : ''];
}

// If an Asset ID is linked, fetch its brand/model from the 'assets' table to auto-fill empty slots
if (!empty($a['asset_id'])) {
    $qAs = q($conn, "SELECT sub_category, brand, model FROM assets WHERE asset_id = ? LIMIT 1", "s", [$a['asset_id']]);
    if ($qAs && ($rAs = mysqli_fetch_assoc($qAs))) {
        $sub = strtolower((string)($rAs['sub_category'] ?? ''));
        $sasaran = 'others'; // Default category if it doesn't match specific hardware below
        
        // Match the asset's subcategory to the right row in the table
        if (strpos($sub, 'cpu') !== false || strpos($sub, 'komputer') !== false) $sasaran = 'cpu';
        elseif (strpos($sub, 'monitor') !== false) $sasaran = 'monitor';
        elseif (strpos($sub, 'printer') !== false || strpos($sub, 'pencetak') !== false) $sasaran = 'printer';
        elseif (strpos($sub, 'keyboard') !== false) $sasaran = 'keyboard';
        elseif (strpos($sub, 'mouse') !== false) $sasaran = 'mouse';

        // Fill in the brand/model and Asset ID if they are currently blank
        if ($barisAlat[$sasaran][1] === '') $barisAlat[$sasaran][1] = trim(($rAs['brand'] ?? '') . ' ' . ($rAs['model'] ?? ''));
        if ($barisAlat[$sasaran][2] === '') $barisAlat[$sasaran][2] = $a['asset_id'];
    }
}

// Check the follow-up action text to decide whether to tick "Unit ICT" or "External Vendor"
$lanjut = strtolower($n('tindakan_lanjut'));
$lanjutICT  = $lanjut !== '' && strpos($lanjut, 'ict') !== false;
$lanjutLuar = $lanjut !== '' && (strpos($lanjut, 'pembekal') !== false || strpos($lanjut, 'luar') !== false || strpos($lanjut, 'vendor') !== false);
?>
<!DOCTYPE html>
<html lang="ms">
<head>
  <!-- Set character encoding, mobile responsiveness, browser theme color, and page title -->
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?= meta_app() ?>
  <title>Paparan Borang Aduan | Majlis Daerah Rompin</title>
  <style>
    /* Define color variables and reset default browser spacing */
    @import url("https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap");
    :root{--maroon:#650015;--maroon2:#851f27;--gold:#f5c400;--ink:#241819;--muted:#76696a;--paper:#fff;--line:#eadfdb;--bg:#f8efeb}
    *{box-sizing:border-box}
    html,body{margin:0;min-height:100%;font-family:Poppins,Arial,sans-serif;color:var(--ink);background:#f8efeb}
    body{overflow:hidden}
    button,input,select,textarea{font:inherit}
    button{cursor:pointer}
    a{color:inherit}

    /* Grid layout for the dashboard: top bar, left sidebar, and main content area */
    .app{height:100vh;min-height:0;display:grid;grid-template-columns:260px minmax(0,1fr);grid-template-rows:70px minmax(0,1fr)}
    .topbar{grid-column:1/3;grid-row:1;display:flex;align-items:center;justify-content:space-between;gap:20px;background:#650015;color:white;padding:0 26px;box-shadow:none;z-index:2}
    .top-brand{display:flex;align-items:center;gap:11px;font-size:11px;line-height:1.35;font-weight:700}
    .top-brand img{width:42px;height:42px;object-fit:contain}
    .top-right{display:flex;align-items:center;gap:18px;font-size:12px}
    .avatar{width:35px;height:35px;display:grid;place-items:center;border-radius:50%;background:#fff;color:var(--maroon);font-weight:700}
    .avatar svg{width:21px;height:21px;display:block}
    .side{grid-column:1;grid-row:2;background:#650015;color:white;padding:0 0 14px;display:flex;flex-direction:column;min-height:0}
    .nav{display:grid;align-content:start;gap:0;flex:1;min-height:0;overflow-y:auto}
    .nav button,.nav a{border:0;background:transparent;color:#fff;text-align:left;text-decoration:none;border-radius:8px;padding:12px 18px;display:flex;align-items:center;gap:11px;font-size:12px;font-weight:600;font-family:inherit;cursor:pointer}
    .nav button:hover,.nav button.active,.nav a:hover,.nav .side-sub:hover{background:#ffffff20}
    .nav button.active,.nav .side-sub.active{background:#ffee00;color:#000;box-shadow:none}
    .nav-icon{width:19px;text-align:center;font-size:16px;flex:none}
    .side-kumpulan{border-bottom:1px solid #ffffff35}
    .nav .side-main{width:100%;justify-content:space-between;border-radius:0;padding:14px 18px;text-transform:uppercase;font-weight:700}
    .nav .side-dashboard{border-bottom:1px solid #ffffff35}
    .side-panah{width:12px;height:12px;object-fit:contain;filter:brightness(0) invert(1);transform:rotate(-90deg);transition:transform .2s}
    .side-kumpulan.buka .side-panah{transform:rotate(0)}
    .side-senarai{display:none}
    .side-kumpulan.buka .side-senarai{display:block}
    .nav .side-sub{width:100%;padding:11px 18px;border-radius:0;border-top:1px solid #ffffff35;font-size:11px;font-weight:700;text-transform:uppercase}
    .nav .side-sub{width:100%;padding:11px 18px;border-radius:0;border-top:1px solid #ffffff35;font-size:11px;font-weight:700;text-transform:uppercase}
    .nav .side-sub.active{background:#ffee00;color:#000}
    .side-foot{margin-top:auto;border-top:1px solid #ffffff35;padding:14px 18px 4px;font-size:11px;color:#e7c9cc;line-height:1.6}
    .side-logout{display:flex;align-items:center;gap:9px;color:#fff;text-decoration:none;font-size:13px;font-weight:700;margin-bottom:8px}
    .side-logout img{width:20px;height:20px;filter:brightness(0) invert(1)}
    .main{grid-column:2;grid-row:2;min-width:0;min-height:0;padding:clamp(20px,4vw,48px);background:linear-gradient(135deg,#f4d5cc,#fff4e7 60%,#f6e2dc);overflow:auto}
    .mobile-menu{display:none}

    /* Styling for top action buttons (Back, Edit, Download PDF) and success banner */
    .client-bar { max-width: 780px; margin: 0 auto 14px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
    .c-btn { background: #650015; color: #fff; border: 0; padding: 10px 20px; border-radius: 8px; text-decoration: none; font-family: Calibri, Arial, sans-serif; font-weight: 700; font-size: 14px; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 6px; transition: opacity 0.2s; box-shadow: 0 2px 6px rgba(0,0,0,.12); }
    .c-btn:hover { opacity: 0.9; }
    .c-btn-abu { background: #650015; }
    .mesej-ok { max-width: 780px; margin: 0 auto 14px; background: #e6f6ec; border: 1px solid #a7dec0; color: #155724; padding: 12px 16px; border-radius: 8px; font-size: 13px; font-weight: 600; }

    /* Styling for the official A4-like paper form layout, borders, tables, and checkboxes */
    .ba-kertas { background: #fff; color: #000; font-family: Calibri, Arial, sans-serif; font-size: 12px; max-width: 780px; margin: 0 auto; padding: 18px 22px 12px; border-radius: 4px; box-shadow: 0 4px 16px rgba(0,0,0,.12); -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .ba-kod { text-align: right; font-size: 17px; font-weight: 700; letter-spacing: .4px; margin-bottom: 6px; }
    .ba-kotak { border: 2px solid #000; padding-bottom: 8px; }
    .ba-kepala { display: flex; align-items: center; gap: 16px; padding: 14px 16px; }
    .ba-kepala img { width: 72px; height: auto; }
    .ba-tajuk { flex: 1; }
    .ba-tajuk h2 { margin: 0 0 6px; font-size: 22px; font-weight: 700; letter-spacing: .5px; border-bottom: 1.5px solid #000; padding-bottom: 6px; }
    .ba-tajuk p { margin: 0; font-size: 9px; font-weight: 700; line-height: 1.45; }
    .ba-rujukan { width: 190px; border: 1.5px solid #000; border-radius: 3px; text-align: center; padding: 10px 8px; font-weight: 700; background: #f4f4f4; }
    .ba-rujukan small { display: block; font-size: 11px; margin-bottom: 4px; }
    .ba-isi { margin: 0 10px; }
    .ba-bar { background: #650015; color: #fff; font-weight: 700; letter-spacing: .6px; padding: 4px 10px; font-size: 12.5px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .ba-t { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .ba-t th, .ba-t td { border: 1px solid #000; padding: 3px 8px; height: 23px; vertical-align: middle; }
    .ba-t th { font-weight: 700; text-align: center; background: #eeeeee; }
    .ba-t td.lbl { font-weight: 700; background: #fafafa; }
    .isi { font-weight: 600; color: #111; }
    .kotak { display: inline-block; width: 14px; height: 14px; border: 1.5px solid #000; border-radius: 3px; vertical-align: middle; margin-right: 8px; text-align: center; line-height: 12px; font-size: 12px; font-weight: 700; }
    .kotak.on::after { content: "\2714"; color: #650015; } /* Adds a checkmark inside active boxes */
    .ba-blok { border: 1px solid #000; border-top: 0; padding: 6px 8px; }
    .ba-blok .isi { white-space: pre-wrap; }
    .ba-dua { display: grid; grid-template-columns: 1fr 1fr; margin-top: -1px; }
    .ba-kol { border: 1px solid #000; display: flex; flex-direction: column; }
    .ba-kol + .ba-kol { margin-left: -1px; }
    .ba-kh { font-weight: 700; text-align: center; border-bottom: 1px solid #000; padding: 3px; background: #eeeeee; }
    .ba-baris { border-bottom: 1px solid #000; padding: 3px 6px; min-height: 21px; }
    .ba-pecah { display: grid; grid-template-columns: 1fr 1fr; border-bottom: 1px solid #000; }
    .ba-pecah > div { padding: 3px 6px; min-height: 21px; }
    .ba-pecah > div + div { border-left: 1px solid #000; }
    .ba-tumbuh { flex: 1; border-bottom: 1px solid #000; padding: 3px 6px; white-space: pre-wrap; }
    .ba-akhir { border-bottom: 0; }
    .ba-digital { text-align: center; font-style: italic; font-size: 12px; padding: 14px 10px 4px; }
    .ba-kaki { text-align: right; font-size: 8px; font-style: italic; margin-top: 6px; }

    /* Responsive adjustments for tablets, mobile phones, and printing */
    @media(max-width:900px){.app{grid-template-columns:220px minmax(0,1fr)}}
    @media(max-width:650px){
      .app{display:block;padding-top:60px}
      .topbar{position:fixed;top:0;left:0;right:0;height:60px;padding:0 14px}
      .top-brand img{width:36px;height:36px}
      .mobile-menu{display:inline-grid;place-items:center;width:36px;height:36px;border:1px solid #ffffff66;border-radius:7px;background:transparent;color:white;font-size:19px}
      .side{display:none;position:fixed;z-index:4;top:60px;left:0;bottom:0;width:min(290px,85vw)}
      .side.open{display:flex}
      .main{min-height:calc(100vh - 60px);padding:22px 14px 40px}
    }
    /* Phone: kepala borang disusun semula supaya tak terkeluar skrin.
       PDF tak terjejas sebab klon PDF diletak luar .main dengan lebar tetap. */
    @media screen and (max-width: 600px) {
      .main .ba-kertas { padding: 12px 10px 10px; }
      .main .ba-kod { font-size: 14px; }
      .main .ba-kepala { flex-wrap: wrap; padding: 12px 10px; gap: 10px 12px; }
      .main .ba-kepala img { width: 54px; }
      .main .ba-tajuk { flex: 1 1 170px; min-width: 0; }
      .main .ba-tajuk h2 { font-size: 17px; }
      .main .ba-rujukan { width: auto; flex: 1 1 100%; }
      .main .ba-isi { margin: 0 6px; }
    }
    @media print {
      /* Hide navigation bars and buttons when printing */
      .noprint, .topbar, .side { display: none !important; }
      .app, .main { display: block !important; padding: 0 !important; background: #fff !important; }
      .ba-kertas { box-shadow: none; padding: 0; max-width: none; }
    }
  </style>
</head>
<body>
  <div class="app">
    <!-- Top header bar with logo, system title, staff name, and initial avatar -->
    <header class="topbar noprint">
      <div class="top-brand">
        <button class="mobile-menu" id="menuButton" type="button" aria-label="Buka menu">☰</button>
        <img src="ASSETS/MDRLOGO.png" alt="">
        <span>MAJLIS DAERAH ROMPIN<br>MDR</span>
      </div>
      <div class="top-right">
        <span class="staff-name"><?= h($namaStaff) ?></span>
        <span class="avatar" aria-label="Profil staff">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4.5 21a7.5 7.5 0 0 1 15 0"/></svg>
        </span>
      </div>
    </header>

    <!-- Left navigation sidebar -->
    <aside class="side noprint" id="sidebar">
      <nav class="nav">
        <button type="button" class="side-main side-dashboard" onclick="window.location.href='CLIENT.php'"><span>Dashboard</span></button>
        <div class="side-kumpulan buka">
          <button type="button" class="side-main" aria-expanded="true"><span>Aduan</span><img src="ASSETS/ICONS/DROPDOWN.svg" class="side-panah" alt=""></button>
          <div class="side-senarai">
            <a class="side-sub" href="CLIENT.php?tab=complaint">Buat Aduan</a>
            <a class="side-sub active" href="CLIENT.php?tab=history">Sejarah Aduan</a>
          </div>
        </div>
        <div class="side-kumpulan">
          <button type="button" class="side-main" aria-expanded="false"><span>Penyelenggaraan</span><img src="ASSETS/ICONS/DROPDOWN.svg" class="side-panah" alt=""></button>
          <div class="side-senarai">
            <a class="side-sub" href="CLIENT.php?tab=schedule">Jadual Penyelenggaraan</a>
          </div>
        </div>
      </nav>
      <div class="side-foot">
        <a href="LOGOUT.php" class="side-logout"><img src="ASSETS/ICONS/LOGOUT.svg" alt=""><span>Log Keluar</span></a>
        <small>"keselesaan bersama"</small>
      </div>
    </aside>

    <!-- Main content area -->
    <main class="main">
      <!-- Action bar: Back button, Edit button (only shown if complaint belongs to user and status is 'baru'), and Download PDF -->
      <div class="client-bar noprint">
        <a href="CLIENT.php?tab=history" class="c-btn c-btn-abu">← Kembali</a>
        <div style="display:flex; gap:10px; align-items:center;">
          <?php if ((int)($a['staff_id'] ?? 0) === $staff_id && strtolower(trim((string)($a['status'] ?? 'baru'))) === 'baru'): ?>
            <a href="CLIENT.php?edit_id=<?= urlencode((string)$id) ?>" class="c-btn c-btn-abu">Edit</a>
          <?php endif; ?>
          <button type="button" class="c-btn" id="btnMuat">Muat Turun PDF</button>
        </div>
      </div>

      <!-- Show green confirmation banner if ?berjaya is in the URL -->
      <?php if (isset($_GET['berjaya'])): ?>
        <div class="mesej-ok noprint">Aduan berjaya dihantar! Pihak Unit ICT telah dimaklumkan.</div>
      <?php endif; ?>

      <!-- Official Complaint Form Document -->
      <div class="ba-kertas">
        <div class="ba-kod">MDR/PKP-BTM-01-R3</div>
        <div class="ba-kotak">
          <!-- Form Header: Logo, Title/Address, and Reference Number Box -->
          <div class="ba-kepala">
            <img src="ASSETS/MDRLOGO.png" alt="">
            <div class="ba-tajuk">
              <h2>BORANG ADUAN KEROSAKAN ICT</h2>
              <p>BAHAGIAN TEKNOLOGI MAKLUMAT , BAHAGIAN KHIDMAT PENGURUSAN ,<br>MAJLIS DAERAH ROMPIN<br>26800 KUALA ROMPIN,<br>PAHANG DARUL MAKMUR</p>
            </div>
            <div class="ba-rujukan"><small>NO LAPORAN/RUJUKAN</small><div class="isi"><?= h($n('no_rujukan')) ?></div></div>
          </div>

          <!-- Section 1: Filled by Complainant / User -->
          <div class="ba-isi">
            <div class="ba-bar">DIISI OLEH PENGADU / PENGGUNA</div>
            <table class="ba-t">
              <colgroup><col style="width:68%"><col style="width:32%"></colgroup>
              <tr><th>MAKLUMAT PENGADU</th><th>JENIS ADUAN</th></tr>
              <!-- Loop through reporter details on the left and complaint type checkboxes on the right -->
              <?php foreach ($kiri as $i => $baris): ?>
                <tr>
                  <td><b><?= h($baris[0]) ?></b> <span class="isi"><?= h($baris[1]) ?></span></td>
                  <td><span class="kotak <?= $tanda($jenisKotak[$i][1]) ? 'on' : '' ?>"></span><?= h($jenisKotak[$i][0]) ?></td>
                </tr>
              <?php endforeach; ?>
            </table>

            <!-- Hardware Equipment Table -->
            <table class="ba-t" style="margin-top:-1px">
              <colgroup><col style="width:30%"><col style="width:32%"><col style="width:38%"></colgroup>
              <tr><th colspan="3">MASALAH KEROSAKAN</th></tr>
              <tr><th>Perkakasan Peralatan</th><th>Model</th><th>No.Siri</th></tr>
              <!-- Loop through each hardware row -->
              <?php foreach ($barisAlat as $b): ?>
                <tr><td class="lbl"><?= h($b[0]) ?></td><td class="isi"><?= h($b[1]) ?></td><td class="isi"><?= h($b[2]) ?></td></tr>
              <?php endforeach; ?>
              <tr><td></td><td></td><td></td></tr>
            </table>

            <!-- Damage description box and complainant signature date -->
            <div class="ba-blok" style="min-height:70px">
              <i>Catatan Kerosakan :</i>
              <div class="isi"><?= h($n('catatan_kerosakan')) ?></div>
            </div>
            <div class="ba-blok"><b>Pengesahan Pengadu :</b> &nbsp; Tarikh : <span class="isi"><?= h(tarikh_papar($n('pengadu_signed'))) ?></span></div>
          </div>

          <!-- Section 2: For ICT Unit Use Only -->
          <div class="ba-isi" style="margin-top:6px">
            <div class="ba-bar">UNTUK KEGUNAAN UNIT ICT</div>
            <table class="ba-t">
              <colgroup><col style="width:17%"><col style="width:30%"><col style="width:26%"><col style="width:27%"></colgroup>
              <tr>
                <td class="lbl">Tindakan Oleh</td><td class="isi"><?= h(nama_staf_id($conn, $n('tindakan_oleh')) ?: $n('tindakan_oleh')) ?></td>
                <th colspan="2">Tindakan Lanjut</th>
              </tr>
              <tr>
                <td class="lbl">Tarikh Tindakan</td><td class="isi"><?= h(tarikh_papar($n('tarikh_tindakan'))) ?></td>
                <td rowspan="2"><span class="kotak <?= $lanjutICT ? 'on' : '' ?>"></span><b>Tindakan Unit ICT</b></td>
                <td rowspan="2"><span class="kotak <?= $lanjutLuar ? 'on' : '' ?>"></span><b>Tindakan Pembekal Luar</b></td>
              </tr>
              <tr>
                <td class="lbl">Tarikh Siap Dibaiki</td><td class="isi"><?= h(tarikh_papar($n('tarikh_siap'))) ?></td>
              </tr>
            </table>

            <!-- Two-column split for External Vendor Action vs. BTM Unit Action -->
            <div class="ba-dua">
              <div class="ba-kol">
                <div class="ba-kh">Tindakan Pembekal Luar</div>
                <div class="ba-baris"><b>Nama Syarikat :</b> <span class="isi"><?= h($n('vendor_nama')) ?></span></div>
                <div class="ba-baris"><b>No.Tel :</b> <span class="isi"><?= h($n('vendor_telefon')) ?></span></div>
                <div class="ba-pecah"><div><b>Tarikh Diambil</b></div><div><b>Tarikh Dikembalikan</b></div></div>
                <div class="ba-pecah"><div class="isi"><?= h(tarikh_papar($n('vendor_ambil'))) ?></div><div class="isi"><?= h(tarikh_papar($n('vendor_pulang'))) ?></div></div>
                <div class="ba-tumbuh ba-akhir" style="min-height:60px"><b>Catatan :</b> <span class="isi"><?= h($n('vendor_catatan')) ?></span></div>
              </div>
              <div class="ba-kol">
                <div class="ba-kh">Tindakan Unit BTM</div>
                <div class="ba-tumbuh" style="min-height:90px"><b>Catatan :</b> <span class="isi"><?= h($n('btm_catatan')) ?></span></div>
                <div class="ba-baris" style="border-bottom:0"><b>Tarikh :</b> <span class="isi"><?= h(tarikh_papar($n('btm_tarikh'))) ?></span></div>
              </div>
            </div>
          </div>

          <!-- Section 3: Final Sign-off Dates and Electronic Disclaimer -->
          <div class="ba-isi" style="margin-top:6px">
            <table class="ba-t">
              <colgroup><col style="width:50%"><col style="width:50%"></colgroup>
              <tr>
                <td><b>Pengesahan Pengguna — Tarikh :</b> <span class="isi"><?= h(tarikh_papar($n('pengguna_signed'))) ?></span></td>
                <td><b>Pengesahan BTM — Tarikh :</b> <span class="isi"><?= h(tarikh_papar($n('btm_signed'))) ?></span></td>
              </tr>
            </table>
          </div>
          <div class="ba-digital">Dokumen ini dijana secara elektronik dan tidak memerlukan tandatangan.</div>
        </div>
        <div class="ba-kaki">Borang Aduan Kerosakan / Bahagian Teknologi Maklumat</div>
      </div>
    </main>
  </div>

  <!-- Load PDF generation script from helper -->
  <?= skrip_pdf() ?>
  <script>
    // Toggle sidebar visibility on mobile screens when hamburger button is clicked
    document.getElementById('menuButton').addEventListener('click', () => {
      document.getElementById('sidebar').classList.toggle('open');
    });
    document.querySelectorAll('.side-main').forEach(button => {
      button.addEventListener('click', () => {
        const group = button.closest('.side-kumpulan');
        const opened = group.classList.toggle('buka');
        button.setAttribute('aria-expanded', String(opened));
      });
    });

    // Convert the '.ba-kertas' form container into a downloadable portrait PDF file
    document.getElementById('btnMuat').onclick = () => muatTurunPdf(
      document.querySelector('.ba-kertas'),
      'Aduan_<?= h(preg_replace('/[^A-Za-z0-9_-]/', '', (string)$id)) ?>',
      780, 'portrait'
    );
  </script>
</body>
</html>