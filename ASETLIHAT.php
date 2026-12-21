<?php
// Sambung ke database dan pastikan yang buka halaman ni admin yang dah login.
include("INCLUDES/DB.PHP");
// Label QR versi lama bawa link ASETLIHAT.php?t=... Kalau staf (bukan admin) scan, hantar ke IMBAS.php
// supaya dia terus ke borang aduan, bukan tersekat kat page login admin.
if (empty($_SESSION['is_admin']) && trim((string)($_GET['t'] ?? '')) !== '') {
    header("Location: IMBAS.php?t=" . urlencode(trim((string)$_GET['t'])));
    exit();
}
login_admin();

// Nilai ni beritahu header tajuk halaman dan menu mana yang sedang aktif.
$tajuk = "Maklumat Aset";
$aktif = "";

// $id datang daripada No. Siri dalam URL, manakala $token datang daripada QR yang discan.
$id    = trim((string)($_GET['id'] ?? ''));
$token = trim((string)($_GET['t'] ?? ''));

// $aset akan simpan rekod aset bersama nama penjaga; cari ikut No. Siri atau token QR.
$aset = null;
try {
    $sqlAset = "SELECT a.*, s.name AS nama_penjaga FROM assets a LEFT JOIN staff s ON s.staff_id = a.custodian_staff_id WHERE ";
    if ($id !== '')         $res = q($conn, $sqlAset . "a.asset_id = ? LIMIT 1", 's', [$id]);
    elseif ($token !== '')  $res = q($conn, $sqlAset . "a.qr_token = ? LIMIT 1", 's', [$token]);
    else                    $res = false;
    $aset = $res ? mysqli_fetch_assoc($res) : null;
} catch (Throwable $e) {}

// Kalau rekod belum ada token QR, cipta dan simpan satu supaya pautan QR boleh digunakan.
if ($aset && ada_lajur($conn, 'assets', 'qr_token') && trim((string)($aset['qr_token'] ?? '')) === '') {
    $tokenBaru = token_qr_baru($conn); // Token baru ni jadi alamat unik untuk QR aset.
    try {
        $up = mysqli_prepare($conn, "UPDATE assets SET qr_token = ? WHERE asset_id = ?");
        $aid0 = (string)$aset['asset_id'];
        mysqli_stmt_bind_param($up, "ss", $tokenBaru, $aid0);
        mysqli_stmt_execute($up);
        $aset['qr_token'] = $tokenBaru;
        firebase_sync_record('assets', $aid0, $aset);
    } catch (Throwable $e) {}
}

// imej_qr_aset() cari fail QR yang admin dah muat naik untuk aset ini.
// $aid ialah No. Siri; fungsi pulangkan lokasi fail dan pautan paparan, atau null kalau fail tak ada.
function imej_qr_aset($aid) {
    $asas = __DIR__ . '/UPLOADS/QR/' . sha1($aid);
    foreach (['png', 'jpg', 'webp'] as $e) {
        if (is_file("$asas.$e")) return ['path' => "$asas.$e", 'url' => 'UPLOADS/QR/' . sha1($aid) . ".$e?v=" . filemtime("$asas.$e")];
    }
    return null;
}

// Proses pilihan QR yang dihantar oleh admin: jana token baru, buang imej, atau muat naik imej QR lain.
if ($aset && isset($_POST['qr_tindakan'])) {
    csrf_check();
    $aid1 = (string)$aset['asset_id']; // $aid1 ialah No. Siri aset yang tindakannya sedang diproses.
    $folderQr = __DIR__ . '/UPLOADS/QR';
    // $buangImej padam imej QR lama dalam format PNG, JPG atau WEBP untuk aset ini.
    $buangImej = function () use ($aid1) {
        foreach (['png', 'jpg', 'webp'] as $e) { $f = __DIR__ . '/UPLOADS/QR/' . sha1($aid1) . ".$e"; if (is_file($f)) @unlink($f); }
    };
    // $tin pegang arahan yang admin pilih dalam borang QR.
    $tin = (string)$_POST['qr_tindakan'];
    try {
        // Jana token lain; QR lama yang dah dicetak takkan lagi buka rekod ini.
        if ($tin === 'baru') {
            $tk = token_qr_baru($conn);
            $up = mysqli_prepare($conn, "UPDATE assets SET qr_token = ? WHERE asset_id = ?");
            mysqli_stmt_bind_param($up, "ss", $tk, $aid1);
            mysqli_stmt_execute($up);
            $aset['qr_token'] = $tk;
            firebase_sync_record('assets', $aid1, $aset);
            $buangImej();
            flash_set('ok', 'Kod QR baharu dijana. QR lama yang telah dicetak tidak lagi berfungsi.');
        // Buang imej custom supaya halaman kembali guna QR yang sistem jana.
        } elseif ($tin === 'buang_imej') {
            $buangImej();
            flash_set('ok', 'Imej QR dibuang. Kod QR sistem digunakan semula.');
        // Semak format dan saiz fail sebelum simpan imej QR baru.
        } elseif ($tin === 'muat_naik') {
            $f = $_FILES['fail_qr'] ?? null;
            if (!$f || $f['error'] !== UPLOAD_ERR_OK) throw new Exception('Muat naik gagal. Sila pilih imej QR (PNG, JPG atau WEBP).');
            if ($f['size'] > 2 * 1024 * 1024) throw new Exception('Imej terlalu besar (maksimum 2 MB).');
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
            $dib  = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
            if (!isset($dib[$mime]) || !@getimagesize($f['tmp_name'])) throw new Exception('Format tidak disokong. Gunakan PNG, JPG atau WEBP.');
            if (!is_dir($folderQr)) mkdir($folderQr, 0755, true);
            $buangImej();
            if (!move_uploaded_file($f['tmp_name'], $folderQr . '/' . sha1($aid1) . '.' . $dib[$mime])) throw new Exception('Gagal menyimpan imej. Semak kebenaran folder UPLOADS.');
            flash_set('ok', 'Imej QR berjaya dimuat naik.');
        }
    } catch (Throwable $e) { flash_set('err', $e->getMessage()); }
    // Lepas simpan, buka semula halaman aset supaya paparan tunjuk data terkini.
    header("Location: ASETLIHAT.php?id=" . urlencode($aid1));
    exit();
}
// Ambil mesej sementara dan cari imej QR yang sudah dimuat naik, jika ada.
$flash  = flash_get();
$imejQr = $aset ? imej_qr_aset((string)$aset['asset_id']) : null;

// Masukkan header dengan menu dan notifikasi admin.
include("INCLUDES/HEADER.php");

// Kalau aset tak dijumpai, tunjuk mesej dan berhenti sebelum bina butiran lain.
if (!$aset) {
    echo '<p class="kosong">Aset tidak dijumpai.</p><p class="noprint" style="text-align:center"><a class="btn-kecil" href="JABATAN.php">← Kembali</a></p>';
    include("INCLUDES/FOOTER.php");
    exit();
}

// Sediakan ID aset, nama jabatan dan nama kategori untuk paparan yang senang dibaca.
$aid      = (string)$aset['asset_id'];
$jabatan  = senarai_jabatan($conn, true);
$namaJab  = $jabatan[(string)($aset['department_id'] ?? '')] ?? '';
$kategori = [];
$idKat = lajur_id($conn, 'asset_categories');
if ($idKat) foreach (semua($conn, 'asset_categories', 500) as $k) $kategori[(string)$k[$idKat]] = nama_baris($k);

$LABEL = ['asset_id' => 'No. Siri', 'category_id' => 'Kategori', 'sub_category' => 'Sub Kategori', 'department_id' => 'Jabatan',
          'location' => 'Lokasi', 'custodian_staff_id' => 'Pegawai Bertanggungjawab', 'purchase_date' => 'Tarikh Pembelian',
          'status' => 'Status', 'created_at' => 'Didaftarkan Pada', 'brand' => 'Jenama', 'model' => 'Model', 'years' => 'Tahun Aset'];

// $urlQr ialah pautan dalam QR, $sejarah simpan rekod servis, $butiran ringkaskan aset,
// dan $tahun simpan tahun perolehan yang dikesan.
$urlQr    = url_qr_aset((string)($aset['qr_token'] ?? ''));
$sejarah  = sejarah_penyelenggaraan($conn, $aid);
$butiran  = trim(($aset['sub_category'] ?? '') . ' ' . ($aset['brand'] ?? '') . ' ' . ($aset['model'] ?? ''));
$tahun    = tahun_aset($aset);
?>
<?php // CSS ini susun kad maklumat, label QR dan tajuk sejarah servis. ?>
<style>
  .al-grid { display: flex; gap: 24px; flex-wrap: wrap; align-items: flex-start; }
  .al-kad { background: rgba(255,255,255,.85); border-radius: 18px; padding: 18px 22px; box-shadow: 0 4px 16px rgba(0,0,0,.08); }
  .al-butir { flex: 1; min-width: 320px; }
  .al-butir table { width: 100%; border-collapse: collapse; }
  .al-butir td { padding: 7px 4px; border-bottom: 1px solid #eee; font-size: 13px; vertical-align: top; }
  .al-butir td:first-child { width: 190px; color: #777; }
  .label-qr { width: 300px; background: #fff; border: 2px solid #000; padding: 16px; text-align: center; color: #000; font-family: Arial, sans-serif; }
  .label-qr .lq-atas { font-weight: 700; font-size: 13px; letter-spacing: .4px; }
  .label-qr .lq-atas small { display: block; font-weight: 400; font-size: 10px; }
  .label-qr .lq-qr { display: flex; justify-content: center; margin: 14px 0 10px; min-height: 200px; align-items: center; font-size: 11px; }
  .label-qr .lq-id { font-weight: 700; font-size: 14px; word-break: break-all; }
  .label-qr .lq-kecil { font-size: 11px; color: #333; margin-top: 3px; }
  .sej-tajuk { font-size: 15px; margin: 26px 0 10px; }
</style>

<?php // Bar tindakan untuk edit aset atau muat turun label QR. ?>
<div class="bar-alat">
  <a class="bar-btn" href="ASETEDIT.php?id=<?= urlencode($aid) ?>" title="Edit" aria-label="Edit">
    <img src="ASSETS/ICONS/EDIT.svg" alt=""><span class="bar-teks">Edit</span>
  </a>
  <button type="button" class="bar-btn" id="btnLabel" title="Muat Turun Label QR (PDF)" aria-label="Muat Turun Label">
    <img src="ASSETS/ICONS/DOWNLOAD.svg" alt=""><span class="bar-teks">Label QR</span>
  </button>
</div>

<?php // Tunjuk mesej berjaya/ralat kalau ada, kemudian paparkan ID dan ringkasan aset. ?>
<?php if ($flash): ?><div class="mesej <?= h($flash['type']) ?> noprint"><?= h($flash['msg']) ?></div><?php endif; ?>
<h1 class="tajuk"><?= h($aid) ?></h1>
<p class="subtajuk"><?= h($butiran) ?><?= $namaJab !== '' ? ' — ' . h($namaJab) : '' ?></p>

<?php // Kad kiri paparkan maklumat aset; setiap lajur ditukar kepada label yang mudah dibaca. ?>
<div class="al-grid">
  <div class="al-kad al-butir">
    <table>
      <?php // $lajur ialah nama medan database, $v nilainya; $papar tukar ID kepada nama yang mudah faham.
      foreach ($aset as $lajur => $v):
          if (in_array($lajur, ['qr_token', 'nama_penjaga'], true)) continue;
          $nama = $LABEL[$lajur] ?? ucwords(str_replace('_', ' ', $lajur));
          if ($lajur === 'department_id')            $papar = $namaJab !== '' ? $namaJab : $v;
          elseif ($lajur === 'category_id')          $papar = $kategori[(string)$v] ?? $v;
          elseif ($lajur === 'custodian_staff_id')   $papar = ($aset['nama_penjaga'] ?? '') !== '' ? $aset['nama_penjaga'] . ' (' . $v . ')' : $v;
          else                                        $papar = $v;
      ?>
        <tr><td><?= h($nama) ?></td><td>
          <?php if ($lajur === 'status'): ?>
            <?= badge_aset($v) ?>
          <?php else: ?><?= h($papar !== null && $papar !== '' ? $papar : '-') ?><?php endif; ?>
        </td></tr>
      <?php endforeach; ?>
      <?php // Kalau jadual tak ada medan years, tunjuk tahun yang berjaya dikesan daripada data aset.
      if ($tahun !== null && !isset($aset['years'])): ?>
        <tr><td>Tahun Aset (dikesan)</td><td><?= (int)$tahun ?> (umur <?= (int)date('Y') - (int)$tahun ?> tahun<?= semak_lupus($tahun) ? ', layak dilupus' : '' ?>)</td></tr>
      <?php endif; ?>
    </table>
  </div>

  <?php // Kad kanan paparkan QR dan pilihan untuk tukar atau muat naik imej QR. ?>
  <div>
    <div id="labelQr" class="label-qr">
      <div class="lq-atas">MAJLIS DAERAH ROMPIN<small>Sistem Pengurusan Aset BTM</small></div>
      <?php if ($imejQr): ?>
        <div class="lq-qr"><img src="<?= h($imejQr['url']) ?>" alt="QR" style="width:200px;height:200px;object-fit:contain"></div>
      <?php else: ?>
        <div class="lq-qr" id="qrKotak">Menjana kod QR...</div>
      <?php endif; ?>
      <div class="lq-id"><?= h($aid) ?></div>
      <div class="lq-kecil"><?= h($butiran) ?></div>
    </div>
    <div class="noprint" style="max-width:300px;margin-top:10px">
      <p style="font-size:11px;color:#777;margin:0 0 8px"><?= $imejQr ? 'Imej QR sendiri sedang digunakan pada label.' : 'Staf yang mengimbas QR ini akan dibawa terus ke borang aduan dengan maklumat aset ini diisi. Admin akan dibawa ke halaman ini.' ?></p>
      <?php if (!$imejQr && qr_alamat_tempatan()): ?>
        <?php // Amaran: link dlm QR guna localhost/.test, telefon staf takkan dapat buka. ?>
        <p style="font-size:11px;margin:0 0 8px;padding:8px 10px;border-radius:8px;background:#fde8e8;color:#8a1f1f">
          <strong>Jangan cetak dulu:</strong> pautan QR ini menggunakan <code><?= h(url_qr_asas()) ?></code> yang tidak boleh dibuka dari telefon.
          Tetapkan <code>MDR_BASE_URL</code> dalam fail .htaccess kepada alamat server sebenar.
        </p>
      <?php endif; ?>
      <?php // Setiap borang hantar satu arahan QR; token CSRF sahkan permintaan sebelum data diubah. ?>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <form method="post" style="margin:0" onsubmit="return confirm('Jana kod QR baharu? QR lama yang sudah dicetak tidak lagi berfungsi.')">
          <?= csrf_field() ?><input type="hidden" name="qr_tindakan" value="baru">
          <button type="submit" class="btn-kecil">Jana QR baharu</button>
        </form>
        <form method="post" enctype="multipart/form-data" id="borangQr" style="margin:0">
          <?= csrf_field() ?><input type="hidden" name="qr_tindakan" value="muat_naik">
          <input type="file" name="fail_qr" id="failQr" accept="image/png,image/jpeg,image/webp" hidden>
          <button type="button" class="btn-kecil" id="btnQr">Muat naik imej QR</button>
        </form>
        <?php if ($imejQr): ?>
          <form method="post" style="margin:0">
            <?= csrf_field() ?><input type="hidden" name="qr_tindakan" value="buang_imej">
            <button type="submit" class="btn-kecil">Guna QR sistem</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php // Senarai rekod kerja servis aset, termasuk tarikh, butiran, pelaksana dan kos. ?>
<h2 class="sej-tajuk">Sejarah Penyelenggaraan</h2>
<div class="jadual-bungkus">
  <?php if (!$sejarah): ?>
    <div class="kosong">Belum ada rekod penyelenggaraan untuk aset ini.</div>
  <?php else: ?>
    <table class="jadual">
      <tr><th>Tarikh</th><th>Sumber</th><th>Jenis</th><th>Butiran Kerja</th><th>Dilaksanakan Oleh</th><th>Kos (RM)</th><th></th></tr>
      <?php // $sj ialah satu rekod servis; $ts digunakan untuk formatkan tarikh rekod.
      foreach ($sejarah as $sj): $ts = strtotime((string)$sj['tarikh']); ?>
        <tr>
          <td><?= $ts ? h(date('d/m/Y', $ts)) : h($sj['tarikh']) ?></td>
          <td><?= h($sj['sumber']) ?></td>
          <td><?= h($sj['jenis']) ?></td>
          <td><?= h($sj['butiran']) ?></td>
          <td><?= h($sj['oleh']) ?></td>
          <td><?= ($sj['kos'] !== null && $sj['kos'] !== '') ? h(number_format((float)$sj['kos'], 2)) : '' ?></td>
          <td><?php if ($sj['url'] !== ''): ?><a href="<?= h($sj['url']) ?>">Lihat surat</a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>
</div>

<p class="noprint" style="text-align:center;margin-top:18px"><a class="btn-kecil" href="JABATAN.php?id=<?= urlencode((string)($aset['department_id'] ?? '')) ?>&cari=<?= urlencode($aid) ?>">← Kembali ke senarai aset</a></p>

<?php // Masukkan skrip untuk jana QR dan muat turun label sebagai PDF. ?>
<?= skrip_pdf() ?>
<?= skrip_qr() ?>
<script>
  // Jana kod QR daripada pautan aset kalau imej QR custom tak digunakan.
  <?php if (!$imejQr): ?>window.addEventListener('load', function () { binaQr('qrKotak', <?= json_encode($urlQr) ?>, 200); });<?php endif; ?>
  // Butang muat naik buka pemilih fail; bila fail dipilih, borang terus dihantar.
  (function () {
    var btn = document.getElementById('btnQr'), fail = document.getElementById('failQr');
    if (!btn || !fail) return;
    btn.onclick = function () { fail.click(); };
    fail.onchange = function () { if (fail.files.length) document.getElementById('borangQr').submit(); };
  })();
  // Simpan label QR yang sedang dipaparkan sebagai fail PDF.
  document.getElementById('btnLabel').onclick = function () {
    muatTurunPdf(document.getElementById('labelQr'), 'Label_<?= h(preg_replace('/[^A-Za-z0-9_-]/', '_', $aid)) ?>', 360, 'portrait');
  };
</script>
<?php // Tutup rangka halaman dengan footer bersama.
include("INCLUDES/FOOTER.php"); ?>
