<?php
// Sambung database dan pastikan jadual penyelenggaraan hanya boleh diurus admin.
include("INCLUDES/DB.PHP");
login_admin();

// Ambil status setiap pusingan penyelenggaraan supaya titik hijau tunjuk jabatan yang dah siap.
$tahunSemasa = (int)date('Y');
// $tahunPilih ialah tahun yang dipilih; hadkan pilihan kepada 3 tahun lepas hingga 1 tahun akan datang.
$tahunPilih  = (int)($_GET['tahun'] ?? $tahunSemasa);
if ($tahunPilih < $tahunSemasa - 3 || $tahunPilih > $tahunSemasa + 1) $tahunPilih = $tahunSemasa;
// $jabatanJadual senarai jabatan beraset; $bilPusingan ialah jumlah tanda siap yang perlu dibuat.
$jabatanJadual = senarai_jabatan($conn);
$bilPusingan   = bil_pusingan_selenggara();

// Bila Simpan ditekan, sahkan borang dan simpan tanda siap untuk tahun yang dipilih.
if (isset($_POST['simpan_jadual'])) {
    csrf_check();
    $thn = (int)($_POST['tahun'] ?? 0);
    if ($thn < $tahunSemasa - 3 || $thn > $tahunSemasa + 1) $thn = $tahunSemasa;
    // $thn tahun untuk disimpan; $tanda peta jabatan/pusingan yang admin tandakan siap.
    $tanda = (isset($_POST['siap']) && is_array($_POST['siap'])) ? $_POST['siap'] : [];
    if (simpan_jadual_status($conn, $thn, $tanda, $jabatanJadual, (int)($_SESSION['member_id'] ?? 0))) {
        flash_set('ok', 'Status penyelenggaraan tahun ' . $thn . ' berjaya disimpan.');
    } else {
        flash_set('err', 'Status penyelenggaraan tidak dapat disimpan. Cuba sekali lagi.');
    }
    // Balik ke jadual bagi tahun sama supaya hasil simpanan terus nampak.
    header("Location: JADUALSEL.php?tahun=" . $thn);
    exit();
}
// Ambil status setiap tanda untuk tahun ini dan kira jabatan yang dah lengkap semua pusingan.
$statusJadual = jadual_status_tahun($conn, $tahunPilih);
$siapSemua = 0;
foreach ($jabatanJadual as $jid => $_) {
    if (isset($statusJadual[(string)$jid]) && count($statusJadual[(string)$jid]) >= $bilPusingan) $siapSemua++;
}

// Tetapkan tajuk halaman dan menu sidebar yang aktif.
$tajuk = "Jadual Selenggara";
$aktif = "jadualsel";

// $folder lokasi lampiran; $asas nama tetap fail jadual tanpa sambungan.
$folder = __DIR__ . "/UPLOADS";
$asas   = "JADUAL_SELENGGARA";

// Cari lampiran yang wujud sebagai PDF atau imej; $e ialah sambungan yang sedang diperiksa.
clearstatcache();
$fail = null; $ext = '';
foreach (['pdf', 'jpg', 'jpeg', 'png', 'webp'] as $e) {
    if (is_file("$folder/$asas.$e")) { $fail = "$folder/$asas.$e"; $ext = $e; break; }
}
// $ada beritahu fail dijumpai, $url pautan paparan, $versi elak pelayar guna fail cache lama.
$ada   = $fail !== null;
$url   = $ada ? "UPLOADS/$asas.$ext" : '';
$versi = $ada ? filemtime($fail) : 0;
$flash = flash_get();   // Ambil mesej berjaya/ralat daripada JADUALSEL_PROSES.php.

// Masukkan header bersama menu dan notifikasi admin.
include("INCLUDES/HEADER.php");
?>
<?php // Bar tindakan untuk muat naik jadual baru atau muat turun fail sedia ada. ?>
<div class="bar-alat">
  <button type="button" class="bar-btn" id="btnEdit" title="Edit" aria-label="Edit">
    <img src="ASSETS/ICONS/EDIT.svg" alt=""><span class="bar-teks">Edit</span>
  </button>
  <?php if ($ada && $ext === 'pdf'): ?>
    <a class="bar-btn" href="<?= h($url) ?>" download="Jadual_Selenggara.pdf" title="Muat Turun" aria-label="Muat Turun">
      <img src="ASSETS/ICONS/DOWNLOAD.svg" alt=""><span class="bar-teks">Muat Turun</span>
    </a>
  <?php elseif ($ada): ?>
    <button type="button" class="bar-btn" id="btnPdf" title="Muat Turun (PDF)" aria-label="Muat Turun">
      <img src="ASSETS/ICONS/DOWNLOAD.svg" alt=""><span class="bar-teks">Muat Turun</span>
    </button>
  <?php endif; ?>
</div>

<?php // Paparkan mesej selepas fail atau status jadual diproses. ?>
<?php if ($flash): ?><div class="mesej <?= h($flash['type']) ?>"><?= h($flash['msg']) ?></div><?php endif; ?>

<?php // Jika lampiran PDF, buka dalam bingkai; jika imej, tunjuk terus; jika tiada, papar arahan muat naik. ?>
<?php if ($ada && $ext === 'pdf'): ?>
  <iframe class="pdf-bingkai" src="<?= h($url) ?>?v=<?= $versi ?>" title="Jadual Selenggara"></iframe>
<?php elseif ($ada): ?>
  <div style="text-align:center"><img id="gambarFail" src="<?= h($url) ?>?v=<?= $versi ?>" alt="Jadual Selenggara" style="max-width:100%;height:auto;background:#fff;box-shadow:0 2px 10px rgba(0,0,0,.12)"></div>
<?php else: ?>
  <div class="senarai"><div class="kosong">Belum ada jadual selenggara. Klik <strong>Edit</strong> untuk muat naik PDF atau gambar.</div></div>
<?php endif; ?>

<?php // Gaya untuk kad status, pilihan tahun dan titik bulat pusingan penyelenggaraan. // ?>
<style>
  .jss-kad { background: #fff; border-radius: 6px; padding: 22px 26px; margin: 22px auto 10px; max-width: 1100px; box-shadow: 0 2px 10px rgba(0,0,0,.08); }
  .jss-kepala { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 4px; }
  .jss-kepala h2 { margin: 0; font-size: 16px; }
  .jss-tahun { display: flex; align-items: center; gap: 8px; margin: 0; font-size: 12px; color: #666; }
  .jss-tahun select { border: 1px solid #ccc; border-radius: 6px; padding: 6px 10px; font: inherit; font-size: 13px; background: #fff; }
  .jss-ringkas { font-size: 12px; color: #777; margin: 0 0 14px; }
  .jss-grid { display: flex; flex-wrap: wrap; gap: 6px 4px; align-items: flex-start; }
  .jss-lajur { width: 96px; text-align: center; }
  .jss-nama { font-size: 10.5px; font-weight: 700; line-height: 1.25; min-height: 40px; display: flex; align-items: flex-end; justify-content: center; padding: 0 3px 6px; word-break: break-word; }
  .jss-legend { width: 86px; }
  .jss-legend .jss-nama { visibility: hidden; }
  .jss-legend .jss-baris { height: 44px; display: flex; align-items: center; font-size: 11px; color: #666; }
  .jss-titik { display: block; position: relative; width: 30px; height: 30px; margin: 7px auto; cursor: pointer; }
  .jss-titik input { position: absolute; inset: 0; width: 100%; height: 100%; margin: 0; opacity: 0; cursor: pointer; }
  .jss-titik span { display: block; width: 100%; height: 100%; border-radius: 50%; background: #d9d9d9; transition: background .15s, box-shadow .15s; }
  .jss-titik:hover span { background: #c4c4c4; }
  .jss-titik input:checked + span { background: #12a912; box-shadow: 0 0 0 3px rgba(18,169,18,.2); }
  .jss-titik input:checked + span::after { content: "\2714"; color: #fff; font-size: 15px; font-weight: 700; display: flex; align-items: center; justify-content: center; height: 100%; }
  .jss-titik input:focus-visible + span { outline: 2px solid #650015; outline-offset: 2px; }
  .jss-bawah { display: flex; justify-content: space-between; align-items: center; margin-top: 16px; flex-wrap: wrap; gap: 10px; }
  .jss-kunci { font-size: 11px; color: #777; display: flex; gap: 14px; align-items: center; }
  .jss-kunci i { display: inline-block; width: 11px; height: 11px; border-radius: 50%; margin-right: 5px; vertical-align: middle; }
</style>

<?php // Kad ini tunjuk status siap setiap jabatan untuk tahun yang dipilih. ?>
<section class="jss-kad">
  <div class="jss-kepala">
    <h2>Status Penyelenggaraan Jabatan</h2>
    <?php // Dropdown tukar tahun dan hantar semula halaman untuk muat status tahun tersebut. // ?>
    <form method="get" class="jss-tahun">
      <label for="tahunJadual">Tahun</label>
      <select name="tahun" id="tahunJadual" onchange="this.form.submit()">
        <?php for ($t = $tahunSemasa - 3; $t <= $tahunSemasa + 1; $t++): ?>
          <option value="<?= $t ?>" <?= $t === $tahunPilih ? 'selected' : '' ?>><?= $t ?></option>
        <?php endfor; ?>
      </select>
    </form>
  </div>
  <p class="jss-ringkas"><?= $siapSemua ?> daripada <?= count($jabatanJadual) ?> jabatan telah siap semua pusingan pada tahun <?= $tahunPilih ?>. Tekan bulatan untuk tanda siap, kemudian tekan Simpan.</p>

  <?php // Kalau belum ada jabatan dengan aset, tiada titik status untuk ditunjukkan. ?>
  <?php if (!$jabatanJadual): ?>
    <div class="kosong">Belum ada jabatan yang mempunyai aset berdaftar.</div>
  <?php else: ?>
    <?php // Borang ni hantar semua checkbox status jabatan/pusingan untuk disimpan. ?>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="tahun" value="<?= $tahunPilih ?>">
      <div class="jss-grid">

        <?php // $jid ID jabatan, $jnama nama penuhnya, $kj ID dalam bentuk teks untuk nama medan borang.
        foreach ($jabatanJadual as $jid => $jnama): $kj = (string)$jid; ?>
          <div class="jss-lajur">
            <?php // Singkatan dipakai supaya nama jabatan panjang muat di bawah setiap titik.
    $singkatan = [
        'JABATAN KHIDMAT PENGURUSAN' => 'JKP',
        'JABATAN KEJURUTERAAN' => 'JK',
        'JABATAN PERBENDAHARAAN' => 'JPER',
        'JABATAN PERANCANG BANDAR' => 'JPB',
        'JABATAN PENILAIAN' => 'JPN',
        'JABATAN KESIHATAN AWAM DAN PERKHIDMATAN PERBANDARAN' => 'JKAPP',
        'JABATAN PENGUATKUASAAN' => 'JPK',
        'JABATAN LANDSKAP' => 'JL',
        'UNIT PUSAT SETEMPAT' => 'OSC',
        'UNIT UNDANG UNDANG' => 'UUU',
        'UNIT AUDIT DALAMAN DAN PERANCANGAN' => 'UAD/P',
        'UNIT AUDIT DALAM DAN PERANCANGAN' => 'UAD/P',
        'UNIT AUDIT DALAM' => 'UAD',
        'UNIT PERHUBUNGAN AWAM DAN KORPORAT' => 'UPAK',
        'UNIT PELANCONGAN' => 'UP',
        'UNIT TEMPAT LETAK KERETA' => 'UTLK',
        'BAHAGIAN TEKNOLOGI MAKLUMAT' => 'BTM',
        'BILIK REKOD' => 'BR',
        'BILIK YDP' => 'BYDP',
        'BILIK MESYUARAT CEMPAKA' => 'BILIK MESY CEMP',
        'KAUNTER' => 'KAUNTER',
    ];

$namaKunci = strtoupper(str_replace('&', ' DAN ', trim($jnama)));
$namaKunci = trim(preg_replace('/[^A-Z0-9]+/', ' ', $namaKunci));
$singkatanNormal = [];
foreach ($singkatan as $namaPenuh => $namaRingkas) {
    $kunci = strtoupper(str_replace('&', ' DAN ', trim($namaPenuh)));
    $kunci = trim(preg_replace('/[^A-Z0-9]+/', ' ', $kunci));
    $singkatanNormal[$kunci] = $namaRingkas;
}
$namaPaparan = $singkatanNormal[$namaKunci] ?? $jnama;
if (strpos($namaKunci, 'UNIT AUDIT DALAMAN') === 0) $namaPaparan = 'UAD/P';
?>
<div class="jss-nama"><?= h($namaPaparan) ?></div>
            <?php // $p nombor pusingan; $siap semak tanda dalam database dan $ts formatkan tarikh siap.
            for ($p = 1; $p <= $bilPusingan; $p++):
                $siap = isset($statusJadual[$kj][$p]);
                $ts   = $siap ? strtotime($statusJadual[$kj][$p]) : false; ?>
              <label class="jss-titik" title="<?= h($namaPaparan) ?> - Pusingan <?= $p ?><?= $siap && $ts ? ' (siap ' . date('d/m/Y', $ts) . ')' : '' ?>">
                <input type="checkbox" name="siap[<?= h($kj) ?>][<?= $p ?>]" value="1" <?= $siap ? 'checked' : '' ?>>
                <span></span>
              </label>
            <?php endfor; ?>
          </div>
        <?php endforeach; ?>
      </div>
      <?php // Petunjuk warna untuk status dan butang hantar perubahan. ?>
      <div class="jss-bawah">
        <div class="jss-kunci"><span><i style="background:#12a912"></i>Siap</span><span><i style="background:#d9d9d9"></i>Belum</span></div>
        <button type="submit" name="simpan_jadual" class="btn">Simpan</button>
      </div>
    </form>
  <?php endif; ?>
</section>

<?php // Borang tersembunyi ni hantar fail jadual ke JADUALSEL_PROSES.php untuk disimpan. ?>
<form method="post" action="JADUALSEL_PROSES.php" enctype="multipart/form-data" id="borangPdf" class="noprint">
  <?= csrf_field() ?>
  <input type="file" name="fail_jadual" id="failPdf" accept="application/pdf,image/jpeg,image/png,image/webp,.pdf" hidden>
</form>

<?php // Popup ni tunjuk nama fail dan minta admin sahkan sebelum jadual lama diganti. ?>
<div class="modal-latar" id="modal">
  <div class="modal">
    <p>ADAKAH ANDA PASTI MENGGANTI JADUAL SELENGGARA?</p>
    <p id="namaFail" style="font-weight:400"></p>
    <div class="modal-aksi">
      <button type="button" class="btn" id="btnYa">YA</button>
      <button type="button" class="btn btn-abu" id="btnBatal">BATAL</button>
    </div>
  </div>
</div>

<script>
  // $input ialah pemilih fail, $modal popup pengesahan yang keluar selepas fail dipilih.
  const input = document.getElementById('failPdf');
  const modal = document.getElementById('modal');

  // Butang Edit buka pemilih fail untuk pilih jadual baru.
  document.getElementById('btnEdit').onclick = () => input.click();

  // Bila fail dipilih, tunjuk nama fail dan buka popup untuk pengesahan.
  input.onchange = () => {
    if (!input.files.length) return;
    document.getElementById('namaFail').textContent = input.files[0].name;
    modal.classList.add('buka');
  };

  // YA hantar fail untuk disimpan; BATAL kosongkan pilihan dan tutup popup.
  document.getElementById('btnYa').onclick = () => document.getElementById('borangPdf').submit();
  document.getElementById('btnBatal').onclick = () => {
    input.value = '';
    modal.classList.remove('buka');
  };
</script>
<?php if ($ada && $ext !== 'pdf'): ?>
<?php // Fungsi PDF diperlukan hanya bila fail yang dipaparkan ialah imej. ?>
<?= skrip_pdf() ?>
<script>
  // $g ialah imej jadual; tukar kepada PDF dan pilih orientasi ikut bentuk imej.
  document.getElementById('btnPdf').onclick = () => {
    const g = document.getElementById('gambarFail');
    muatTurunPdf(g, 'Jadual_Selenggara', 900, g.naturalWidth > g.naturalHeight ? 'landscape' : 'portrait');
  };
</script>
<?php endif; ?>
<?php // Tutup halaman dengan footer bersama.
include("INCLUDES/FOOTER.php"); ?>
