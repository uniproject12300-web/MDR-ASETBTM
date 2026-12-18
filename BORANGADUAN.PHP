<?php
// Sambung database dan hadkan halaman ni kepada admin yang dah login.
include("INCLUDES/DB.PHP");
login_admin();

// Tetapkan tajuk halaman dan item menu yang patut nampak aktif.
$tajuk = "Borang Aduan ICT";
$aktif = "borangaduan";

// $folder ialah lokasi simpanan fail, $asas pula nama fail tanpa sambungan.
$folder = __DIR__ . "/UPLOADS";
$asas   = "BORANG_ADUAN_ICT";

// Cari fail borang yang dah dimuat naik; $e ialah sambungan fail yang sedang diperiksa.
clearstatcache();
$fail = null; $ext = '';
foreach (['pdf', 'jpg', 'jpeg', 'png', 'webp'] as $e) {
    if (is_file("$folder/$asas.$e")) { $fail = "$folder/$asas.$e"; $ext = $e; break; }
}
// $ada beritahu sama ada fail dijumpai; $url jadi pautan paparan dan $versi elak cache tunjuk fail lama.
$ada   = $fail !== null;
$url   = $ada ? "UPLOADS/$asas.$ext" : '';
$versi = $ada ? filemtime($fail) : 0;
$flash = flash_get();   // Ambil mesej berjaya atau ralat daripada BORANGADUAN_PROSES.php.

// Paparkan header yang ada menu dan notifikasi admin.
include("INCLUDES/HEADER.php");
?>
<?php // Bar ni ada butang untuk pilih borang ganti dan muat turun borang yang sedang digunakan. ?>
<div class="bar-alat">
  <button type="button" class="bar-btn" id="btnEdit" title="Edit" aria-label="Edit">
    <img src="ASSETS/ICONS/EDIT.svg" alt=""><span class="bar-teks">Edit</span>
  </button>
  <?php if ($ada && $ext === 'pdf'): ?>
    <a class="bar-btn" href="<?= h($url) ?>" download="Borang_Aduan_ICT.pdf" title="Muat Turun" aria-label="Muat Turun">
      <img src="ASSETS/ICONS/DOWNLOAD.svg" alt=""><span class="bar-teks">Muat Turun</span>
    </a>
  <?php elseif ($ada): ?>
    <button type="button" class="bar-btn" id="btnPdf" title="Muat Turun (PDF)" aria-label="Muat Turun">
      <img src="ASSETS/ICONS/DOWNLOAD.svg" alt=""><span class="bar-teks">Muat Turun</span>
    </button>
  <?php endif; ?>
</div>

<?php // Tunjuk mesej sementara kalau proses muat naik berjaya atau ada masalah. ?>
<?php if ($flash): ?><div class="mesej <?= h($flash['type']) ?>"><?= h($flash['msg']) ?></div><?php endif; ?>

<?php // Kalau fail PDF, tunjuk dalam bingkai; kalau gambar, tunjuk imej; kalau tiada, tunjuk arahan muat naik. ?>
<?php if ($ada && $ext === 'pdf'): ?>
  <iframe class="pdf-bingkai" src="<?= h($url) ?>?v=<?= $versi ?>" title="Borang Aduan ICT"></iframe>
<?php elseif ($ada): ?>
  <div style="text-align:center"><img id="gambarFail" src="<?= h($url) ?>?v=<?= $versi ?>" alt="Borang Aduan ICT" style="max-width:100%;height:auto;background:#fff;box-shadow:0 2px 10px rgba(0,0,0,.12)"></div>
<?php else: ?>
  <div class="senarai"><div class="kosong">Belum ada Borang Aduan ICT. Klik ikon <strong>Edit</strong> untuk muat naik PDF atau gambar.</div></div>
<?php endif; ?>

<?php // Borang tersembunyi ni hantar fail yang dipilih ke BORANGADUAN_PROSES.php untuk disimpan. ?>
<form method="post" action="BORANGADUAN_PROSES.php" enctype="multipart/form-data" id="borangPdf" class="noprint">
  <?= csrf_field() ?>
  <input type="file" name="fail_borang" id="failPdf" accept="application/pdf,image/jpeg,image/png,image/webp,.pdf" hidden>
</form>

<?wphp // Popup ni minta admin sahkan nama fail sebelum borang lama diganti. ?>
<div class="modal-latar" id="modal">
  <div class="modal">
    <p>ADAKAH ANDA PASTI MENGGANTI BORANG ADUAN ICT?</p>
    <p id="namaFail" style="font-weight:400"></p>
    <div class="modal-aksi">
      <button type="button" class="btn" id="btnYa">YA</button>
      <button type="button" class="btn btn-abu" id="btnBatal">BATAL</button>
    </div>
  </div>
</div>

<script>
  // $input ialah pemilih fail, $modal ialah popup pengesahan yang dibuka selepas fail dipilih.
  const input = document.getElementById('failPdf');
  const modal = document.getElementById('modal');

  // Bila butang Edit ditekan, buka tetingkap pilih fail.
  document.getElementById('btnEdit').onclick = () => input.click();

  // Lepas fail dipilih, tunjuk nama fail dalam popup supaya admin boleh semak sebelum teruskan.
  input.onchange = () => {
    if (!input.files.length) return;
    document.getElementById('namaFail').textContent = input.files[0].name;
    modal.classList.add('buka');
  };

  // Butang YA hantar borang; butang BATAL kosongkan pilihan dan tutup popup.
  document.getElementById('btnYa').onclick = () => document.getElementById('borangPdf').submit();
  document.getElementById('btnBatal').onclick = () => {
    input.value = '';
    modal.classList.remove('buka');
  };
</script>
<?php if ($ada && $ext !== 'pdf'): ?>
<?php // Muatkan fungsi PDF hanya bila fail sedia ada ialah gambar. ?>
<?= skrip_pdf() ?>
<script>
  // $g ialah imej borang; tukar ke PDF dan pilih orientasi ikut sama ada imej melintang atau menegak.
  document.getElementById('btnPdf').onclick = () => {
    const g = document.getElementById('gambarFail');
    muatTurunPdf(g, 'Borang_Aduan_ICT', 900, g.naturalWidth > g.naturalHeight ? 'landscape' : 'portrait');
  };
</script>
<?php endif; ?>
<?php // Tutup halaman dengan footer bersama.
include("INCLUDES/FOOTER.php"); ?>
