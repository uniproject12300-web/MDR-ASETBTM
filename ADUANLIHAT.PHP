<?php
include("INCLUDES/DB.PHP");
include("INCLUDES/ADUANMAP.PHP");
login_admin();

$tajuk = "Lihat Aduan";
$aktif = "aduan";

$id    = $_GET['id'] ?? '';
$idcol = lajur_id($conn, 'aduan');

// Ambil butiran aduan sekali dgn nama staf yg hantar, untuk dipaparkan kat page ni.
$adaStaf = ada_lajur($conn, 'aduan', 'staff_id');
$sql = "SELECT a.*" . ($adaStaf ? ", s.name AS nama_staf, s.department_name AS bahagian_staf, s.jawatan AS jawatan_staf, s.phone_ext AS sambungan_staf" : "")
     . " FROM aduan a "
     . ($adaStaf ? "LEFT JOIN staff s ON s.staff_id = a.staff_id " : "")
     . "WHERE a.`$idcol` = ?";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "s", $id);
mysqli_stmt_execute($stmt);
$a = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

// Rekod yg admin ni dah buka aduan ni, so notifikasi jadi "dah baca".
if ($a) {
    tanda_dibaca($conn, (int)($_SESSION['member_id'] ?? 0), $id);
}

// Bahagian ni handle bila admin tekan butang sahkan status penyelenggaraan (selesai / lupus / belum).
$P = peta_lajur($conn);
$mesejSah = '';
if ($a && isset($_POST['sahkan'])) {
    csrf_check();
    $pilih = in_array($_POST['sahkan'], ['selesai', 'lupus'], true) ? $_POST['sahkan'] : 'belum';
    $colStatus = $P['status'] ?? lajur_pertama($conn, 'aduan', ['status', 'status_aduan']);
    if (!$colStatus) {
        $mesejSah = "Lajur status tidak dijumpai dalam jadual aduan. Lajur yang ada: " . implode(', ', array_map(function ($c) { return $c['Field']; }, lajur_aduan_info($conn))) . ".";
    } else {
        $infoA = lajur_aduan_info($conn);
        $cs = $infoA[strtolower($colStatus)];
        $nilaiSt = ($pilih === 'selesai') ? 'selesai' : (($pilih === 'lupus') ? 'lupus' : 'dalam_proses');
        if (!isset(status_aduan_options()[$nilaiSt])) $nilaiSt = 'dalam_proses';
        if (stripos($cs['Type'], 'enum') === 0) {
            preg_match_all("/'((?:[^']|'')*)'/", $cs['Type'], $mm);
            $opsiSt = array_map(function ($x) { return str_replace("''", "'", $x); }, $mm[1]);
            if ($pilih === 'selesai')   $calon = ['selesai', 'diselenggara', 'telah diselenggara', 'completed', 'done', 'resolved', 'closed'];
            elseif ($pilih === 'lupus') $calon = ['lupus', 'cadangan lupus', 'cadangan_lupus', 'dilupuskan'];
            else                        $calon = ['dalam_proses', 'dalam proses', 'proses', 'baru', 'pending'];
            $nilaiSt = null;
            foreach ($calon as $cn) {
                foreach ($opsiSt as $o) if (strtolower($o) === $cn) { $nilaiSt = $o; break 2; }
            }
            if ($nilaiSt === null) $mesejSah = "Nilai status tidak dijumpai. Pilihan dalam database: " . implode(', ', $opsiSt);
        }
        if ($nilaiSt !== null) {
            try {
                $sqlSt = "UPDATE aduan SET `$colStatus` = ?"
                       . (isset($infoA['updated_at']) ? ", `" . $infoA['updated_at']['Field'] . "` = NOW()" : "")
                       . " WHERE `$idcol` = ?";
                $us = mysqli_prepare($conn, $sqlSt);
                mysqli_stmt_bind_param($us, "ss", $nilaiSt, $id);
                mysqli_stmt_execute($us);
                $firebaseAduan = $a;
                $firebaseAduan[$colStatus] = $nilaiSt;
                firebase_sync_record('aduan', (string)$id, $firebaseAduan);
                header("Location: ADUANLIHAT.php?id=" . urlencode($id) . "&sah=1");
                exit();
            } catch (Throwable $e) {
                $mesejSah = "Gagal kemas kini status: " . $e->getMessage();
            }
        }
    }
}

include("INCLUDES/HEADER.php");

if (!$a) {
    echo '<p class="kosong">Aduan tidak dijumpai.</p>';
    include("INCLUDES/FOOTER.php");
    exit();
}

$P = peta_lajur($conn);
$n = function ($k) use ($a, $P) { return nilai_aduan($a, $P, $k); };

// $ictDiisi = true kalau Unit ICT dah isi mana-mana medan tindakan. Ni yg tentukan butang tambah (+) keluar ke tak.
$ictDiisi = false;
foreach (['tindakan_oleh', 'tarikh_tindakan', 'tarikh_siap', 'tindakan_lanjut'] as $kk) {
    if ($n($kk) !== '') { $ictDiisi = true; break; }
}
$colStatusLihat = $P['status'] ?? lajur_pertama($conn, 'aduan', ['status', 'status_aduan']);
$statusSemasa = ($colStatusLihat && isset($a[$colStatusLihat])) ? (string)$a[$colStatusLihat] : '';

// Bahagian ni paparkan siapa yg buat aduan & butiran yg dia isi.
$nama      = $a['nama_staf'] ?? '';
$bahagian  = $a['bahagian_staf'] ?? '';
$jawatan   = $a['jawatan_staf'] ?? '';
$telefon   = $n('telefon') !== '' ? $n('telefon') : ($a['sambungan_staf'] ?? '');
$kiri = [
    ['Nama :', $nama],
    ['Bahagian / unit:', $bahagian],
    ['Jawatan :', $jawatan],
    ['No.Tel (samb):', $telefon],
    ['Tarikh Aduan :', tarikh_papar($n('tarikh_aduan'))],
];

// Bahagian ni tunjuk jenis masalah yg dipilih (yg kena tick kat kotak semak).
$jenisAduan = strtolower($n('jenis_aduan'));
$kataJenis = [
    'hardware'  => ['hardware', 'perkakasan'],
    'software'  => ['software', 'perisian'],
    'network'   => ['network', 'rangkaian'],
    'sistem'    => ['sistem', 'system'],
    'lain_lain' => ['lain', 'other'],
];
$jenisKotak = [];   // label ambil dari jenis_aduan_options() kat FUNCTIONS.PHP
foreach (jenis_aduan_options() as $kunci => $labelJenis) {
    $jenisKotak[] = [$labelJenis, array_merge([$kunci], $kataJenis[$kunci] ?? [])];
}
$tanda = function ($kata) use ($jenisAduan) {
    foreach ($kata as $w) if ($jenisAduan !== '' && strpos($jenisAduan, $w) !== false) return true;
    return false;
};

// Bahagian ni tunjuk peralatan yg rosak + model & no. siri dia.
$barisAlat = [];
$adaAlat = false;
foreach (lajur_peralatan($conn) as $k => $x) {
    if ($x[1] || $x[2]) $adaAlat = true;
    $barisAlat[$k] = [$x[0], $x[1] ? (string)($a[$x[1]] ?? '') : '', $x[2] ? (string)($a[$x[2]] ?? '') : ''];
}
if (!$adaAlat) {
    $u = lajur_peralatan_umum($conn);
    if ($u['model'] || $u['siri']) {
        $jenisAlat = $u['jenis'] ? strtolower((string)($a[$u['jenis']] ?? '')) : '';
        $sasaran = 'others';
        $kataKunci = ['cpu' => ['cpu'], 'monitor' => ['monitor'], 'printer' => ['printer', 'pencetak'],
                      'keyboard' => ['keyboard', 'kekunci'], 'mouse' => ['mouse', 'tetikus']];
        foreach ($kataKunci as $kk => $kata)
            foreach ($kata as $w) if ($jenisAlat !== '' && strpos($jenisAlat, $w) !== false) $sasaran = $kk;
        $barisAlat[$sasaran][1] = $u['model'] ? (string)($a[$u['model']] ?? '') : '';
        $barisAlat[$sasaran][2] = $u['siri']  ? (string)($a[$u['siri']] ?? '')  : '';
    }
}

// Bahagian ni paparkan tindakan baiki, pembekal & catatan dari Unit ICT.
$lanjut = strtolower($n('tindakan_lanjut'));
$lanjutICT    = $lanjut !== '' && strpos($lanjut, 'ict') !== false;
$lanjutLuar   = $lanjut !== '' && (strpos($lanjut, 'pembekal') !== false || strpos($lanjut, 'luar') !== false || strpos($lanjut, 'vendor') !== false);
?>
<style>
  .ba-kertas { background: #fff; color: #000; font-family: Calibri, Carlito, Arial, sans-serif; font-size: 11.5px;
    max-width: 780px; margin: 0 auto; padding: 14px 18px 10px; box-shadow: 0 2px 10px rgba(0,0,0,.12); page: borang; }
  .ba-kod { text-align: right; font-size: 18px; font-weight: 700; margin-bottom: 6px; }
  .ba-kotak { border: 2px solid #000; padding-bottom: 8px; }
  .ba-kepala { display: flex; align-items: center; gap: 14px; padding: 12px 14px 12px; }
  .ba-kepala img { width: 62px; height: auto; }
  .ba-tajuk { flex: 1; }
  .ba-tajuk h2 { margin: 0 0 6px; font-size: 20px; font-weight: 700; border-bottom: 1px solid #000; padding-bottom: 4px; }
  .ba-tajuk p { margin: 0; font-size: 8.5px; font-weight: 700; line-height: 1.35; }
  .ba-rujukan { width: 190px; border: 1.5px solid #000; text-align: center; padding: 8px 6px; font-weight: 700; }
  .ba-rujukan small { display: block; font-size: 11px; margin-bottom: 4px; }
  .ba-isi { margin: 0 10px; }
  .ba-bar { background: #222; color: #fff; font-weight: 700; padding: 2px 8px; font-size: 12px;
    -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  .ba-t { width: 100%; border-collapse: collapse; table-layout: fixed; }
  .ba-t th, .ba-t td { border: 1px solid #000; padding: 2px 6px; height: 21px; vertical-align: middle; }
  .ba-t th { font-weight: 700; text-align: center; }
  .ba-t td.lbl { font-weight: 700; }
  .isi { font-weight: 600; }
  .kotak { display: inline-block; width: 14px; height: 14px; border: 1.5px solid #000; vertical-align: middle;
    margin-right: 8px; text-align: center; line-height: 12px; font-size: 12px; font-weight: 700; }
  .kotak.on::after { content: "\2714"; }
  .ba-blok { border: 1px solid #000; border-top: 0; padding: 4px 6px; }
  .ba-blok .isi { white-space: pre-wrap; }
  .ba-sah { display: flex; flex-direction: column; min-height: 78px; }
  .ba-sah-baris { display: flex; justify-content: space-between; gap: 40px; margin-top: auto; }
  .ba-sah-baris > div { flex: 1; }
  .ba-garis { border-top: 1px solid #000; padding-top: 2px; margin-top: 4px; }
  .ba-dua { display: grid; grid-template-columns: 1fr 1fr; margin-top: -1px; }
  .ba-kol { border: 1px solid #000; display: flex; flex-direction: column; }
  .ba-kol + .ba-kol { margin-left: -1px; }
  .ba-kh { font-weight: 700; text-align: center; border-bottom: 1px solid #000; padding: 2px; }
  .ba-baris { border-bottom: 1px solid #000; padding: 2px 6px; min-height: 21px; }
  .ba-pecah { display: grid; grid-template-columns: 1fr 1fr; border-bottom: 1px solid #000; }
  .ba-pecah > div { padding: 2px 6px; min-height: 21px; }
  .ba-pecah > div + div { border-left: 1px solid #000; }
  .ba-tumbuh { flex: 1; border-bottom: 1px solid #000; padding: 2px 6px; white-space: pre-wrap; }
  .ba-akhir { border-bottom: 0; }
  .ba-tt { display: flex; justify-content: space-between; gap: 40px; padding: 0 10px; margin-top: 8px; }
  .ba-tt > div { flex: 1; }
  .ba-ruang { height: 46px; }
  .ba-kaki { text-align: right; font-size: 8px; font-style: italic; margin-top: 6px; }
  .ba-semak { background: #fff8d6; border: 1px solid #d9c200; padding: 10px 14px; margin: 0 auto 14px; max-width: 780px; font-size: 12px; }
  .ba-status .lencana { font-size: 12px; padding: 3px 12px; }
  .ba-digital { text-align: center; font-style: italic; font-size: 12px; padding: 14px 10px 4px; }
  /* Style tambahan untuk cantikkan rupa borang (override style kat atas), supaya senang baca & kemas bila print. */
  .ba-kertas { font-size: 12px; padding: 18px 22px 12px; border-radius: 4px;
    -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  .ba-kod { font-size: 17px; letter-spacing: .4px; }
  .ba-kepala { padding: 14px 16px; gap: 16px; }
  .ba-kepala img { width: 72px; }
  .ba-tajuk h2 { font-size: 22px; letter-spacing: .5px; padding-bottom: 6px; border-bottom-width: 1.5px; }
  .ba-tajuk p { font-size: 9px; line-height: 1.45; }
  .ba-rujukan { background: #f4f4f4; border-radius: 3px; padding: 10px 8px; }
  .ba-bar { background: #650015; letter-spacing: .6px; padding: 4px 10px; font-size: 12.5px; }
  .ba-t th { background: #eeeeee; }
  .ba-t th, .ba-t td { padding: 3px 8px; height: 23px; }
  .ba-t td.lbl { background: #fafafa; }
  .ba-kh { background: #eeeeee; }
  .isi { color: #111; }
  .kotak { border-radius: 3px; }
  .kotak.on::after { color: #650015; }
  .ba-blok { padding: 6px 8px; }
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
    .main .ba-sah-baris, .main .ba-tt { gap: 14px; }
  }
  @page borang { size: A4 portrait; margin: 8mm; }
  @media print {
    html, body.app { height: auto !important; overflow: visible !important; background: #fff !important; }
    .ba-kertas { box-shadow: none; padding: 0; max-width: none; }
    .ba-t th, .ba-t td { height: 21px; }
  }
</style>

<div class="bar-alat">
  <a class="bar-btn" href="ADUANEDIT.php?id=<?= urlencode($id) ?>" title="Edit" aria-label="Edit">
    <img src="ASSETS/ICONS/EDIT.svg" alt=""><span class="bar-teks">Edit</span>
  </a>
  <button type="button" class="bar-btn" id="btnMuat" title="Muat Turun" aria-label="Muat Turun">
    <img src="ASSETS/ICONS/DOWNLOAD.svg" alt=""><span class="bar-teks">Muat Turun</span>
  </button>
</div>

<?php if ($mesejSah): ?><div class="mesej err noprint"><?= h($mesejSah) ?></div><?php endif; ?>
<?php if (isset($_GET['sah'])): ?><div class="mesej ok noprint">Status penyelenggaraan berjaya dikemas kini.</div><?php endif; ?>
<?php if ($ictDiisi || $statusSemasa !== ''): ?>
  <p class="noprint ba-status" style="text-align:center;margin:0 0 12px;font-size:13px">Status penyelenggaraan:
    <?= $statusSemasa === '' ? '<span class="lencana lencana-kelabu">Belum disahkan</span>' : badge($statusSemasa) ?>
  </p>
<?php endif; ?>

<?php if (isset($_GET['semak'])):
    $takPeta = array_keys(array_filter($P, function ($c) { return $c === null; })); ?>
  <div class="ba-semak noprint">
    <b>Semakan lajur</b><br>
    Lajur dalam jadual aduan: <?= h(implode(', ', array_map(function ($c) { return $c['Field']; }, lajur_aduan_info($conn)))) ?><br>
    Medan borang yang tiada lajur: <?= h($takPeta ? implode(', ', $takPeta) : '(semua dijumpai)') ?><br>
    Peralatan (model/no siri): <?= $adaAlat ? 'dijumpai' : 'tiada lajur khas' ?>
  </div>
<?php endif; ?>

<div class="ba-kertas">
  <div class="ba-kod">MDR/PKP-BTM-01-R3</div>
  <div class="ba-kotak">

    <div class="ba-kepala">
      <img src="ASSETS/MDRLOGO.png" alt="">
      <div class="ba-tajuk">
        <h2>BORANG ADUAN KEROSAKAN ICT</h2>
        <p>BAHAGIAN TEKNOLOGI MAKLUMAT , BAHAGIAN KHIDMAT PENGURUSAN ,<br>MAJLIS DAERAH ROMPIN<br>26800 KUALA ROMPIN,<br>PAHANG DARUL MAKMUR</p>
      </div>
      <div class="ba-rujukan"><small>NO LAPORAN/RUJUKAN</small><div class="isi"><?= h($n('no_rujukan')) ?></div></div>
    </div>

    <?php // Bahagian ni data dia datang dari pengadu / pengguna aset. ?>
    <div class="ba-isi">
      <div class="ba-bar">DIISI OLEH PENGADU / PENGGUNA</div>

      <table class="ba-t">
        <colgroup><col style="width:68%"><col style="width:32%"></colgroup>
        <tr><th>MAKLUMAT PENGADU</th><th>JENIS ADUAN</th></tr>
        <?php foreach ($kiri as $i => $baris): ?>
          <tr>
            <td><b><?= h($baris[0]) ?></b> <span class="isi"><?= h($baris[1]) ?></span></td>
            <td><span class="kotak <?= $tanda($jenisKotak[$i][1]) ? 'on' : '' ?>"></span><?= h($jenisKotak[$i][0]) ?></td>
          </tr>
        <?php endforeach; ?>
      </table>

      <table class="ba-t" style="margin-top:-1px">
        <colgroup><col style="width:30%"><col style="width:32%"><col style="width:38%"></colgroup>
        <tr><th colspan="3">MASALAH KEROSAKAN</th></tr>
        <tr><th>Perkakasan Peralatan</th><th>Model</th><th>No.Siri</th></tr>
        <?php foreach ($barisAlat as $b): ?>
          <tr><td class="lbl"><?= h($b[0]) ?></td><td class="isi"><?= h($b[1]) ?></td><td class="isi"><?= h($b[2]) ?></td></tr>
        <?php endforeach; ?>
        <tr><td></td><td></td><td></td></tr>
      </table>

      <div class="ba-blok" style="min-height:70px">
        <i>Catatan Kerosakan :</i>
        <div class="isi"><?= h($n('catatan_kerosakan')) ?></div>
      </div>

      <div class="ba-blok"><b>Pengesahan Pengadu :</b> &nbsp; Tarikh : <span class="isi"><?= h(tarikh_papar($n('pengadu_signed'))) ?></span></div>
    </div>

    <?php // Bahagian ni untuk Unit ICT isi maklumat tindakan & pembaikan. ?>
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

    <?php // Bahagian ni tunjuk tarikh pengesahan + ayat yg ganti tandatangan manual. ?>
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

<p class="noprint" style="text-align:center"><a class="btn-kecil" href="ADUAN.php">← Kembali</a></p>

<?= skrip_pdf() ?>
<script>
  // Save borang aduan terus jadi PDF, so user tak payah buka dialog print.
  document.getElementById('btnMuat').onclick = () => muatTurunPdf(document.querySelector('.ba-kertas'),
    'Aduan_<?= h(preg_replace('/[^A-Za-z0-9_-]/', '', (string)$id)) ?>', 780, 'portrait');
</script>
<?php if ($ictDiisi): ?>
  <a class="fab noprint" href="#" id="btnSahkan" title="Sahkan Penyelenggaraan" aria-label="Sahkan Penyelenggaraan">
    <img src="ASSETS/ICONS/TAMBAH.svg" alt="">
  </a>

  <div class="modal-latar noprint" id="modalSah">
    <div class="modal">
      <p>ADAKAH ADUAN INI TELAH DISELENGGARA?</p>
      <form method="post" class="modal-aksi" style="flex-wrap:wrap">
        <?= csrf_field() ?>
        <button type="submit" name="sahkan" value="selesai" class="btn">SUDAH DISELENGGARA</button>
        <button type="submit" name="sahkan" value="belum" class="btn btn-abu">BELUM DISELENGGARA</button>
        <button type="submit" name="sahkan" value="lupus" class="btn btn-abu">CADANGAN LUPUS</button>
      </form>
      <p style="margin:14px 0 0;font-weight:400"><a href="#" id="btnBatalSah">Batal</a></p>
    </div>
  </div>

  <script>
    (function () {
      var modalSah = document.getElementById('modalSah');
      document.getElementById('btnSahkan').addEventListener('click', function (e) { e.preventDefault(); modalSah.classList.add('buka'); });
      document.getElementById('btnBatalSah').addEventListener('click', function (e) { e.preventDefault(); modalSah.classList.remove('buka'); });
      modalSah.addEventListener('click', function (e) { if (e.target === modalSah) modalSah.classList.remove('buka'); });
      <?php if (isset($_GET['tanya'])): ?>modalSah.classList.add('buka');   // popup terus keluar lepas simpan edit<?php endif; ?>
    })();
  </script>
<?php endif; ?>
<?php include("INCLUDES/FOOTER.php"); ?>