<?php
// Sambung database dan pastikan halaman carian ni hanya boleh dibuka oleh admin.
include("INCLUDES/DB.PHP");
login_admin();

// Tetapkan tajuk/header dan ambil teks carian daripada URL.
$tajuk = "Carian";
$aktif = "";

// $q ialah teks yang ditaip; $aset dan $staf simpan hasil, $ralat pula simpan mesej masalah.
$q = trim((string)($_GET['q'] ?? ''));
$q = mb_substr($q, 0, 100);
$aset = []; $staf = []; $ralat = '';

// Buat carian database hanya kalau pengguna memang masukkan teks.
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    try {
        // $like tambah wildcard supaya teks boleh dipadankan walaupun cuma sebahagian daripada nilai.
        // Cari aset berdasarkan No. Siri, butiran, lokasi atau staf yang menjaganya.
        $st = mysqli_prepare($conn, "SELECT a.*, s.name AS nama_staf
            FROM assets a LEFT JOIN staff s ON s.staff_id = a.custodian_staff_id
            WHERE a.asset_id LIKE ? OR a.brand LIKE ? OR a.model LIKE ? OR a.sub_category LIKE ?
               OR a.location LIKE ? OR s.name LIKE ? OR CAST(a.custodian_staff_id AS CHAR) LIKE ?
            ORDER BY a.asset_id LIMIT 100");
        mysqli_stmt_bind_param($st, "sssssss", $like, $like, $like, $like, $like, $like, $like);
        mysqli_stmt_execute($st);
        $aset = mysqli_fetch_all(mysqli_stmt_get_result($st), MYSQLI_ASSOC);

        // Cari staf berasingan berdasarkan nama atau nombor pekerja.
        $st2 = mysqli_prepare($conn, "SELECT staff_id, name, department_name, jawatan FROM staff
            WHERE name LIKE ? OR CAST(staff_id AS CHAR) LIKE ? ORDER BY name LIMIT 50");
        mysqli_stmt_bind_param($st2, "ss", $like, $like);
        mysqli_stmt_execute($st2);
        $staf = mysqli_fetch_all(mysqli_stmt_get_result($st2), MYSQLI_ASSOC);
    // Kalau pertanyaan gagal, simpan sebabnya dalam $ralat untuk dipaparkan pada halaman.
    } catch (Throwable $e) {
        $ralat = "Carian gagal: " . $e->getMessage();
    }
}

// $jabatan peta ID jabatan kepada nama supaya hasil aset boleh tunjuk nama dan pautan jabatan.
$jabatan = senarai_jabatan($conn);

// Masukkan header laman admin sebelum paparkan hasil carian.
include("INCLUDES/HEADER.php");
?>
<?php // Gaya lencana status dan tajuk seksyen pada halaman hasil carian. ?>
<style>
  .st { display: inline-block; padding: 3px 14px; border-radius: 999px; font-size: 12px; font-weight: 600; text-transform: capitalize; }
  .st-hijau { background: #dff5e3; color: #1f7a2c; border: 1px solid #2e9a3d; }
  .st-merah { background: #fde3e3; color: #b3261e; border: 1px solid #d33; }
  .cari-tajuk { font-size: 15px; margin: 24px 0 10px; }
</style>

<?php // Tajuk dan arahan berubah ikut sama ada pengguna dah masukkan teks carian atau belum. ?>
<h1 class="tajuk">Carian</h1>
<p class="subtajuk"><?= $q === '' ? 'Taip No. Siri atau nama / No. Pekerja di bar atas' : 'Hasil untuk: ' . h($q) ?></p>

<?php // Paparkan mesej kalau carian tak dapat dijalankan. ?>
<?php if ($ralat): ?><div class="mesej err"><?= h($ralat) ?></div><?php endif; ?>

<?php // Tunjuk hasil hanya bila ada kata carian dan tiada ralat database. ?>
<?php if ($q !== '' && !$ralat): ?>

  <?php // Seksyen aset tunjuk jumlah padanan dan jadual ringkasan aset. // ?>
  <h2 class="cari-tajuk">Aset (<?= count($aset) ?>)</h2>
  <?php if (!$aset): ?>
    <div class="senarai"><div class="kosong">Tiada aset dijumpai.</div></div>
  <?php else: ?>
    <div class="jadual-bungkus">
      <table class="jadual">
        <tr><th>No. Siri</th><th>Sub Kategori</th><th>Jenama</th><th>Model</th><th>Lokasi</th><th>Pegawai</th><th>Jabatan</th><th>Status</th></tr>
        <?php // $r satu rekod aset, $did ID jabatan, $aktifSt semak sama ada statusnya Aktif.
        foreach ($aset as $r):
            $did = $r['department_id'] ?? '';
            $aktifSt = strtolower(trim((string)($r['status'] ?? ''))) === 'active'; ?>
          <tr>
            <td><?= h($r['asset_id'] ?? '') ?></td>
            <td><?= h($r['sub_category'] ?? '') ?></td>
            <td><?= h($r['brand'] ?? '') ?></td>
            <td><?= h($r['model'] ?? '') ?></td>
            <td><?= h($r['location'] ?? '') ?></td>
            <td><?= h($r['nama_staf'] ?? '') ?></td>
            <td><?php if ($did !== '' && isset($jabatan[$did])): ?>
                  <a href="JABATAN.php?id=<?= urlencode($did) ?>"><?= h($jabatan[$did]) ?></a>
                <?php endif; ?></td>
            <td><?= ($r['status'] ?? '') !== '' ? badge_aset($r['status']) : '' ?></td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
  <?php endif; ?>

  <?php // Seksyen staf tunjuk padanan dan pautan untuk cari aset di bawah jagaan staf tersebut. ?>
  <h2 class="cari-tajuk">Staf (<?= count($staf) ?>)</h2>
  <?php if (!$staf): ?>
    <div class="senarai"><div class="kosong">Tiada staf dijumpai.</div></div>
  <?php else: ?>
    <div class="jadual-bungkus">
      <table class="jadual">
        <tr><th>No. Pekerja</th><th>Nama</th><th>Jabatan / Bahagian</th><th>Jawatan</th><th>Aset</th></tr>
        <?php // $s satu rekod staf yang sepadan dengan teks carian.
        foreach ($staf as $s): ?>
          <tr>
            <td><?= h($s['staff_id']) ?></td>
            <td><?= h($s['name']) ?></td>
            <td><?= h($s['department_name'] ?? '') ?></td>
            <td><?= h($s['jawatan'] ?? '') ?></td>
            <td><a href="CARI.php?q=<?= urlencode($s['staff_id']) ?>">Lihat aset</a></td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
  <?php endif; ?>

<?php endif; ?>
<?php // Tutup halaman dengan footer bersama.
include("INCLUDES/FOOTER.php"); ?>
