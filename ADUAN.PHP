<?php
include("INCLUDES/DB.PHP");
login_admin();

$tajuk = "Aduan";
$aktif = "aduan";

// Cari nama column sebenar dlm table aduan, sebab nama dia kadang² lain-lain dlm database.
$idcol  = lajur_id($conn, 'aduan');
$colSt  = lajur_pertama($conn, 'aduan', ['status', 'status_aduan']);
$colTrk = lajur_pertama($conn, 'aduan', ['created_at', 'tarikh_aduan', 'tarikh']);
$colRuj = lajur_pertama($conn, 'aduan', ['no_rujukan', 'no_laporan']);
$colJns = lajur_pertama($conn, 'aduan', ['jenis_aduan']);
$adaStaf = ada_lajur($conn, 'aduan', 'staff_id');

// Ambil input carian & tapis status dari URL. Carian dihadkan 100 huruf je.
$cari = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);
$ftStatus = (string)($_GET['status'] ?? '');
$opsiStatus = status_aduan_options();
// Seragamkan status (huruf kecil, buang space, tukar space jadi _) supaya senang banding.
$normSt = $colSt ? "REPLACE(LOWER(TRIM(COALESCE(a.`$colSt`,''))),' ','_')" : "''";

// Bina query asas. Kalau ada column staff_id, join dgn table staff untuk dapat nama staf.
$sql = "SELECT a.*, " . ($adaStaf ? "s.name AS nama_staf" : "NULL AS nama_staf") . " FROM aduan a "
     . ($adaStaf ? "LEFT JOIN staff s ON s.staff_id = a.staff_id " : "");
$where = []; $param = [];
// Kalau user ada taip carian, cari dlm nama staf, no. pekerja & no. rujukan.
if ($cari !== '') {
    $like = '%' . addcslashes($cari, '%_\\') . '%';
    $kond = [];
    if ($adaStaf) { $kond[] = "s.name LIKE ?"; $kond[] = "CAST(a.staff_id AS CHAR) LIKE ?"; $param[] = $like; $param[] = $like; }
    if ($colRuj)  { $kond[] = "a.`$colRuj` LIKE ?"; $param[] = $like; }
    if ($kond) $where[] = '(' . implode(' OR ', $kond) . ')';
}
// Tapis ikut status. "belum" maksudnya semua yg bukan selesai.
if ($colSt && $ftStatus !== '') {
    if ($ftStatus === 'belum') {
        $where[] = "$normSt NOT LIKE '%selesai%'";
    } elseif (isset($opsiStatus[$ftStatus])) {
        $where[] = "$normSt LIKE ?";
        $param[] = '%' . $ftStatus . '%';
    }
}
// Gabung semua syarat, susun dari yg terbaru, & hadkan 200 rekod je.
$sql .= ($where ? "WHERE " . implode(' AND ', $where) . " " : "") . "ORDER BY a.`" . ($colTrk ?: $idcol) . "` DESC LIMIT 200";

// Jalankan query. Kalau gagal, simpan mesej error untuk dipaparkan kat bawah.
$senarai = []; $ralat = '';
try {
    $res = q($conn, $sql, str_repeat('s', count($param)), $param);
    $senarai = $res ? mysqli_fetch_all($res, MYSQLI_ASSOC) : [];
} catch (Throwable $e) { $ralat = "Senarai aduan tidak dapat dimuatkan: " . $e->getMessage(); }

include("INCLUDES/HEADER.php");
?>
<style>
  .aduan-tapis { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin: 4px 0 18px; }
  .aduan-tapis input[type=search], .aduan-tapis select { border: 1px solid #ccc; border-radius: 999px; padding: 9px 16px; font: inherit; font-size: 13px; background: #fff; }
  .aduan-tapis input[type=search] { min-width: 260px; }
  .aduan-meta { color: #666; font-size: 12px; margin: 2px 0 0; }
  .aduan-kanan { display: flex; align-items: center; gap: 16px; }
  .aduan-kanan .lencana { font-size: 12px; padding: 4px 14px; }
</style>

<h1 class="tajuk">Aduan</h1>
<?php /* Tunjuk berapa aduan yg dipaparkan. Tambah "(ditapis)" kalau tengah guna carian/tapis. */ ?>
<p class="subtajuk"><?= count($senarai) ?> aduan<?= ($cari !== '' || $ftStatus !== '') ? ' (ditapis)' : '' ?></p>

<?php /* Borang carian + dropdown tapis status. Dropdown terus submit bila tukar pilihan. */ ?>
<form method="get" class="aduan-tapis">
  <input type="search" name="q" value="<?= h($cari) ?>" placeholder="Cari nama / No. Pekerja / No. Rujukan">
  <?php if ($colSt): ?>
    <select name="status" onchange="this.form.submit()">
      <option value="">Semua status</option>
      <option value="baru" <?= $ftStatus === 'baru' ? 'selected' : '' ?>>Baru</option>
      <option value="belum" <?= $ftStatus === 'belum' ? 'selected' : '' ?>>Belum selesai</option>
      <option value="selesai" <?= $ftStatus === 'selesai' ? 'selected' : '' ?>>Sudah selesai</option>
      <option value="pembekal" <?= $ftStatus === 'pembekal' ? 'selected' : '' ?>>Tindakan Pembekal</option>
    </select>
  <?php endif; ?>
  <button type="submit" class="btn-kecil">Cari</button>
  <?php /* Butang Reset cuma keluar kalau tengah ada carian/tapis. */ ?>
  <?php if ($cari !== '' || $ftStatus !== ''): ?><a class="btn-kecil" href="ADUAN.php">Reset</a><?php endif; ?>
</form>

<?php /* Kalau query tadi gagal, tunjuk mesej error kat sini. */ ?>
<?php if ($ralat): ?><div class="mesej err"><?= h($ralat) ?></div><?php endif; ?>

<?php /* Kalau takde aduan, tunjuk mesej kosong. Kalau ada, loop & paparkan satu-satu. */ ?>
<?php if (!$senarai): ?>
  <div class="kosong"><?= ($cari !== '' || $ftStatus !== '') ? 'Tiada aduan sepadan dengan carian.' : 'Tiada aduan.' ?></div>
<?php else: foreach ($senarai as $a):
    // Sediakan data untuk setiap baris aduan. Kalau column takde, guna string kosong.
    $aid  = $a[$idcol];
    $sid  = $a['staff_id'] ?? null;
    $nama = ($a['nama_staf'] ?? '') !== '' ? $a['nama_staf'] : '-';
    $st   = $colSt ? trim((string)($a[$colSt] ?? '')) : '';
    $ruj  = $colRuj ? (string)($a[$colRuj] ?? '') : '';
    $trk  = $colTrk ? (string)($a[$colTrk] ?? '') : '';
    $jns  = $colJns ? (string)($a[$colJns] ?? '') : '';
    $jnsLabel = jenis_aduan_options()[strtolower($jns)] ?? $jns;
    // Tukar tarikh jadi DD/MM/YYYY. Kalau tak boleh tukar, biar macam asal.
    $trkPapar = ($trk !== '' && strtotime($trk)) ? date('d/m/Y', strtotime($trk)) : $trk;
    // Kumpul no. rujukan, tarikh & jenis aduan jadi satu baris kecil (yg kosong dibuang).
    $meta = array_filter([$ruj, $trkPapar, $jnsLabel], 'strlen');
?>
  <?php /* Satu baris aduan: avatar, maklumat staf, badge status & butang lihat. */ ?>
  <div class="aduan-row">
    <div class="aduan-avatar"><svg class="ikon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="8" r="4.5"/><path d="M3.5 21c0-4.7 3.8-8 8.5-8s8.5 3.3 8.5 8z"/></svg></div>
    <div class="aduan-info">
      <p>Nama: <?= h($nama) ?></p>
      <p>No. Pekerja: <?= h($sid ?? '-') ?></p>
      <?php if ($meta): ?><p class="aduan-meta"><?= h(implode(' | ', $meta)) ?></p><?php endif; ?>
    </div>
    <div class="aduan-kanan">
      <?php /* Kalau status kosong, tunjuk badge kelabu "Belum disahkan". */ ?>
      <?= $st === '' ? '<span class="lencana lencana-kelabu">Belum disahkan</span>' : badge($st) ?>
      <a class="btn-kecil" href="ADUANLIHAT.php?id=<?= urlencode((string)$aid) ?>">Klik untuk Lihat</a>
    </div>
  </div>
<?php endforeach; endif; ?>
<?php include("INCLUDES/FOOTER.php"); ?>