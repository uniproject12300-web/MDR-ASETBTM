<?php
// Sambung database dan pastikan dashboard ni hanya boleh dibuka oleh admin.
include("INCLUDES/DB.PHP");
login_admin();

// Maklumat ni digunakan header untuk tajuk tab dan menu yang aktif.
$tajuk = "Dashboard";
$aktif = "";

// $bulan menentukan tempoh laporan; format YYYY-MM dan kembali ke bulan semasa jika input tidak sah.
$bulan = $_GET['bulan'] ?? date('Y-m');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan)) $bulan = date('Y-m');

// Kumpulkan nombor untuk kad atas: jumlah aset, aduan dalam bulan pilihan dan aktiviti terbaru.
$total_aset = jumlah($conn, 'assets');
$diterima   = aduan_bulan($conn, $bulan, false);
$selesai    = aduan_bulan($conn, $bulan, true);

$aktiviti = aktiviti_terkini($conn, 5);

// $sa simpan statistik aset daripada DB; pemboleh ubah bawah ambil nilai untuk kad dan carta.
$sa = statistik_aset($conn);                       // umur, layak lupus, aset aktif
$layakLupus = $sa['layak_lupus'];
$belumLayak = $sa['belum_layak'];
$asetLama   = $sa['senarai_lama'];

// $spj menyimpan kemajuan penyelenggaraan setiap jabatan bagi tahun ini; $peratusJabatan ialah peratus jabatan siap.
$tahunIni = (int)date('Y');
$spj = status_jadual_jabatan($conn, $tahunIni);          // ikut tanda siap pada Jadual Selenggara
// Kira peratus jabatan yang dah siap; elak bahagi kosong kalau belum ada rekod jabatan.
$peratusJabatan = $spj['jumlah'] > 0 ? (int)round($spj['sudah'] / $spj['jumlah'] * 100) : 0;

// $aduanBelum ialah jumlah aduan yang belum selesai dan dipaparkan sebagai peringatan.
$aduanBelum = bilangan_aduan_belum_selesai($conn);

// carta_donat() bina carta bulat guna SVG; setiap item $segmen ada label, jumlah dan warna.
function carta_donat($segmen) {
    $jumlah = 0;
    foreach ($segmen as $g) $jumlah += $g[1];
    $r = 52; $lilit = 2 * M_PI * $r;
    $svg  = '<svg viewBox="0 0 140 140" width="150" height="150" role="img">';
    $svg .= '<circle cx="70" cy="70" r="' . $r . '" fill="none" stroke="#e9e1de" stroke-width="22"/>';
    $mula = 0;
    if ($jumlah > 0) {
        foreach ($segmen as $g) {
            if ($g[1] <= 0) continue;
            $panjang = $g[1] / $jumlah * $lilit;
            $svg .= '<circle cx="70" cy="70" r="' . $r . '" fill="none" stroke="' . $g[2] . '" stroke-width="22"'
                  . ' stroke-dasharray="' . round($panjang, 2) . ' ' . round($lilit - $panjang, 2) . '"'
                  . ' stroke-dashoffset="' . round(-$mula, 2) . '" transform="rotate(-90 70 70)"/>';
            $mula += $panjang;
        }
    }
    $svg .= '<text x="70" y="70" text-anchor="middle" font-size="24" font-weight="700" fill="#650015">' . (int)$jumlah . '</text>';
    $svg .= '<text x="70" y="88" text-anchor="middle" font-size="10" fill="#777">aset</text></svg>';
    return $svg;
}
// legenda_carta() bina label, jumlah dan peratus yang sepadan dengan warna carta donat.
function legenda_carta($segmen) {
    $jumlah = 0;
    foreach ($segmen as $g) $jumlah += $g[1];
    $o = '<div class="legenda">';
    foreach ($segmen as $g) {
        $p = $jumlah > 0 ? round($g[1] / $jumlah * 100) : 0;
        $o .= '<div><i class="titik" style="background:' . $g[2] . '"></i><span>' . htmlspecialchars($g[0]) . '</span><b>' . (int)$g[1] . '</b><em>' . $p . '%</em></div>';
    }
    return $o . '</div>';
}
// carta_bar() bina bar melintang; lebar bar dibandingkan dengan nilai paling besar dalam $segmen.
function carta_bar($segmen) {
    $maks = 1;
    foreach ($segmen as $g) $maks = max($maks, $g[1]);
    $o = '<div class="bar-carta">';
    foreach ($segmen as $g) {
        $w = round($g[1] / $maks * 100);
        $o .= '<div class="bar-baris"><span class="bar-label">' . htmlspecialchars($g[0]) . '</span>'
            . '<div class="bar-trek"><i style="width:' . $w . '%;background:' . $g[2] . '"></i></div><b>' . (int)$g[1] . '</b></div>';
    }
    return $o . '</div>';
}

// $segLupus senarai bilangan aset ikut status pelupusan, siap dengan warna carta.
$segLupus = [
    ['Layak dilupus (' . UMUR_LUPUS . ' tahun ke atas)', $layakLupus, '#e08a00'],
    ['Belum layak dilupus',                              $belumLayak, '#2e9a3d'],
];
if ($sa['dilupuskan'] > 0) $segLupus[] = ['Sudah dilupuskan', $sa['dilupuskan'], '#650015'];
if ($sa['tiada_tarikh'] > 0) $segLupus[] = ['Tiada maklumat tahun', $sa['tiada_tarikh'], '#bdbdbd'];

// $segUmur kumpulkan aset ikut julat umur untuk carta bar.
$segUmur = [
    ['Kurang 5 tahun',   $sa['kumpulan']['u0'],  '#2e9a3d'],
    ['5-9 tahun',         $sa['kumpulan']['u5'],  '#9ccc65'],
    ['10-14 tahun',       $sa['kumpulan']['u10'], '#e08a00'],
    ['15 tahun ke atas', $sa['kumpulan']['u15'], '#c0243b'],
];
if ($sa['tiada_tarikh'] > 0) $segUmur[] = ['Tiada maklumat tahun', $sa['tiada_tarikh'], '#bdbdbd'];

// Masukkan header bersama menu dan notifikasi admin.
include("INCLUDES/HEADER.php");
?>
<?php // Tajuk dashboard dan penapis bulan; bila bulan ditukar, borang terus hantar nilai baru. ?>
<h1 class="tajuk">Selamat Datang,</h1>
<p class="subtajuk">Sistem Pengurusan Aset BTM</p>

<form method="get" class="bulan-bar">
  <label for="bulan">Ringkasan bulan</label>
  <input type="month" id="bulan" name="bulan" value="<?= h($bulan) ?>" onchange="this.form.submit()">
</form>

<?php // Kad atas tunjuk jumlah aset dan bilangan aduan bagi bulan yang dipilih. ?>
<div class="kad-senarai">
  <div class="kad">
    <strong><?= $total_aset ?></strong>
    <span>Total Aset</span>
  </div>
  <div class="kad">
    <strong><?= $diterima === null ? '-' : $diterima ?></strong>
    <span>Aduan Yang Diterima</span>
    <small><?= h(nama_bulan($bulan)) ?></small>
  </div>
  <div class="kad">
    <strong><?= $selesai === null ? '-' : $selesai ?></strong>
    <span>Aduan Yang Telah Diselenggara</span>
    <small><?= h(nama_bulan($bulan)) ?></small>
  </div>
</div>

 <?php // Gaya khas untuk carta, panel nota dan baris aktiviti pada dashboard. ?>
<style>
  .carta-isi { display: flex; align-items: center; gap: 24px; padding: 18px 20px; flex-wrap: wrap; }
  .legenda { flex: 1; min-width: 170px; }
  .legenda div { display: flex; align-items: center; gap: 8px; font-size: 12px; margin: 8px 0; }
  .legenda .titik { width: 10px; height: 10px; border-radius: 50%; flex: none; }
  .legenda span { flex: 1; }
  .legenda em { color: #777; font-style: normal; width: 36px; text-align: right; }
  .bar-carta { padding: 14px 20px 6px; }
  .bar-baris { display: flex; align-items: center; gap: 10px; margin: 12px 0; font-size: 12px; }
  .bar-label { width: 120px; flex: none; }
  .bar-trek { flex: 1; height: 14px; background: #e9e1de; border-radius: 999px; overflow: hidden; }
  .bar-trek i { display: block; height: 100%; border-radius: 999px; }
  .bar-baris b { width: 34px; text-align: right; }
  .panel-row a { color: inherit; text-decoration: none; font-weight: 600; }
  .panel-row a:hover { text-decoration: underline; }
  .panel-row small { color: #777; font-weight: 400; display: block; }
  .panel-nota a { color: #650015; font-weight: 600; text-decoration: none; }
</style>

<?php // Panel ni senaraikan sehingga lima aset paling lama yang layak dilupuskan. ?>
<div class="panel-dua">
  <section class="panel">
    <div class="panel-kepala"><h2>Aset Layak Dilupus</h2><span>10 tahun ke atas: <?= $layakLupus ?> aset</span></div>
    <?php if (!$asetLama): ?>
      <div class="panel-nota">Tiada aset yang mencapai 10 tahun.</div>
    <?php else: foreach ($asetLama as $al):
        // $al satu rekod aset; $butiran ringkaskan maklumatnya, $umur dan $url untuk label/pautan.
        $butiran = trim(($al['sub_category'] ?? '') . ' ' . ($al['brand'] ?? '') . ' ' . ($al['model'] ?? ''));
        $umur = (int)$al['umur'];
        $url = !empty($al['department_id'])
            ? 'JABATAN.php?id=' . urlencode((string)$al['department_id']) . '&cari=' . urlencode((string)$al['asset_id'])
            : 'CARI.php?q=' . urlencode((string)$al['asset_id']);
    ?>
      <div class="panel-row">
        <div><a href="<?= h($url) ?>"><?= h($al['asset_id']) ?></a><small><?= h($butiran) ?></small></div>
        <span class="lencana <?= $umur >= 15 ? 'lencana-merah' : 'lencana-oren' ?>"><?= $umur ?> tahun</span>
      </div>
    <?php endforeach;
        if ($layakLupus > count($asetLama)): ?>
      <div class="panel-nota">Dan <?= $layakLupus - count($asetLama) ?> aset lagi. <a href="CARI.php">Buka halaman Carian</a> dan cari ikut No. Siri.</div>
    <?php endif; endif; ?>
  </section>
</div>

<?php // Dua carta bawah ringkaskan status pelupusan dan taburan umur aset. ?>
<div class="panel-dua">
  <section class="panel">
    <div class="panel-kepala"><h2>Status Pelupusan Aset</h2></div>
    <div class="carta-isi"><?= carta_donat($segLupus) ?><?= legenda_carta($segLupus) ?></div>
  </section>
  <section class="panel">
    <div class="panel-kepala"><h2>Umur Aset</h2><span>Ikut tahun aset</span></div>
    <?= carta_bar($segUmur) ?>
    <div class="panel-nota">Hijau: kurang 10 tahun. Oren dan merah: 10 tahun ke atas (layak dilupus).</div>
  </section>
</div>

<?php // Senarai aktiviti terbaru; setiap baris boleh ditekan untuk buka aduan penuh. ?>
<section class="aktiviti-kad">
  <div class="aktiviti-kepala">
    <h2>Aktiviti Terkini</h2>
    <a href="ADUAN.php">Lihat semua</a>
  </div>

  <?php if (!$aktiviti): ?>
    <div class="kosong">Tiada aktiviti terkini.</div>
  <?php else: foreach ($aktiviti as $a):
      // $a satu aduan; ambil ID, nama staf, ringkasan, status dan masa untuk bina baris aktiviti.
      $idAduan = $a[array_key_first($a)];
      $nama    = $a['nama_staf'] ?: 'Staf';
      $butiran = ambil($a, ['tajuk', 'title', 'jenis_kerosakan', 'kerosakan', 'keterangan'], 'Aduan baru diterima');
      $status  = ambil($a, ['status', 'status_aduan'], '');
      $masa    = recent_activity(ambil($a, ['created_at', 'tarikh']));
  ?>
    <a class="aktiviti-row" href="ADUANLIHAT.php?id=<?= urlencode($idAduan) ?>">
      <span class="aktiviti-avatar"><?= h(inisial($nama)) ?></span>
      <span class="aktiviti-teks">
        <strong><?= h($nama) ?></strong>
        <small><?= h($butiran) ?></small>
      </span>
      <span class="aktiviti-kanan">
        <?php if ($status): ?><span class="lencana <?= kelas_status($status) ?>"><?= h($status) ?></span><?php endif; ?>
        <span class="aktiviti-masa"><?= h($masa) ?></span>
      </span>
    </a>
  <?php endforeach; endif; ?>
</section>
<?php include("INCLUDES/FOOTER.php"); ?>
