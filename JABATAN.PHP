<?php
// Sambung ke database dan pastikan halaman jabatan hanya boleh dibuka oleh admin.
include("INCLUDES/DB.PHP");
login_admin();

// $id datang daripada URL: kosong maksudnya senarai semua jabatan, ada nilai maksudnya satu jabatan dipilih.
$id = $_GET['id'] ?? '';
$tajuk = "Jabatan";
$aktif = $id === '' ? 'jabatan' : 'd' . $id;

// $senaraiJabatan peta ID kepada nama; $namaJabatan ialah nama jabatan yang sedang dibuka.
$senaraiJabatan = senarai_jabatan($conn, true);
$namaJabatan = $senaraiJabatan[$id] ?? '';

// Tunjukkan butang tambah hanya apabila halaman memaparkan jabatan yang sah.
if ($id !== '' && $namaJabatan !== '') { $tunjukFab = true; $fabDept = $id; }

// Kalau admin hantar borang padam, sahkan token dulu dan padam aset dalam jabatan yang dipilih sahaja.
if (isset($_POST['padam_aset'])) {
    csrf_check();
    $padam = (string)$_POST['padam_aset']; // $padam ialah No. Siri aset yang diminta untuk dipadam.
    try {
        // Padam ikut No. Siri dan ID jabatan sekali supaya aset jabatan lain tak tersentuh.
        $sp = mysqli_prepare($conn, "DELETE FROM assets WHERE asset_id = ? AND department_id = ?");
        mysqli_stmt_bind_param($sp, "ss", $padam, $id);
        mysqli_stmt_execute($sp);
        if (mysqli_stmt_affected_rows($sp) > 0) flash_set('ok', 'Aset ' . $padam . ' telah dipadam.');
        else flash_set('err', 'Aset tidak dijumpai.');
    } catch (Throwable $e) {
        flash_set('err', 'Aset tidak boleh dipadam (mungkin masih dirujuk oleh rekod lain): ' . $e->getMessage());
    }
    header("Location: JABATAN.php?id=" . urlencode($id));
    exit();
}
// Ambil mesej sementara untuk dipaparkan selepas proses padam atau tindakan lain.
$flash = flash_get();

// $aset akan menyimpan semua rekod aset bagi jabatan yang dipilih.
$aset = [];
// $adaLajur/$adaStatus semak struktur jadual supaya halaman tak guna medan yang tak wujud.
$adaLajur = ada_lajur($conn, 'assets', 'department_id');
// $cari ialah nombor siri atau nombor pekerja daripada carian untuk menyerlahkan baris yang berkaitan.
$cari = trim((string)($_GET['cari'] ?? ''));

// $susun menentukan sama ada aset Aktif atau Tidak Aktif dipaparkan dahulu.
$susun = $_GET['susun'] ?? '';
$adaStatus = ada_lajur($conn, 'assets', 'status');
// Bina aturan susunan ikut pilihan dropdown, atau guna susunan asal kalau tiada pilihan.
$orderBy = '';
if ($adaStatus && $susun === 'aktif') $orderBy = " ORDER BY (LOWER(TRIM(`status`)) = 'active') DESC, 1 ASC";
if ($adaStatus && $susun === 'tidak') $orderBy = " ORDER BY (LOWER(TRIM(`status`)) = 'active') ASC, 1 ASC";

// Ambil aset untuk satu jabatan sahaja bila ID jabatan sah dan jadual ada lajur department_id.
if ($id !== '' && $adaLajur) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM assets WHERE department_id = ?" . $orderBy);
    mysqli_stmt_bind_param($stmt, "s", $id);
    mysqli_stmt_execute($stmt);
    $aset = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

// $bilAset memetakan setiap ID jabatan kepada jumlah aset untuk dipaparkan pada senarai jabatan.
$bilAset = [];
// Kalau paparkan semua jabatan, kira aset bagi setiap jabatan untuk tunjuk jumlah di sebelah nama.
if ($id === '' && $adaLajur) {
    $rb = mysqli_query($conn, "SELECT department_id, COUNT(*) AS n FROM assets GROUP BY department_id");
    while ($rb && ($b = mysqli_fetch_assoc($rb))) $bilAset[(string)$b['department_id']] = (int)$b['n'];
}

// Masukkan header bersama menu dan notifikasi admin.
include("INCLUDES/HEADER.php");
?>
<?php // CSS untuk susunan jadual, dropdown status dan sorotan baris daripada carian. ?>
<style>
  .susun-bar { display: flex; justify-content: flex-end; margin-bottom: 12px; }
  .susun-kotak { background: #fff; border-radius: 6px; padding: 8px 14px; display: flex; align-items: center; gap: 10px; }
  .susun-kotak label { font-size: 11px; font-weight: 600; color: #777; letter-spacing: .3px; }
  .susun-kotak select { border: 1px solid #ccc; border-radius: 4px; padding: 6px 8px; font: inherit; font-size: 13px; background: #fff; cursor: pointer; }
  .st { display: inline-block; padding: 3px 14px; border-radius: 999px; font-size: 12px; font-weight: 600; text-transform: capitalize; }
  .st-hijau { background: #dff5e3; color: #1f7a2c; border: 1px solid #2e9a3d; }
  .st-merah { background: #fde3e3; color: #b3261e; border: 1px solid #d33; }
  /* Serlahkan seketika aset yang baru dibuka daripada carian atau selesai diedit, kemudian pudarkan warna. */
  @keyframes pudarSorot { 0%, 55% { background: #fff3b0; } 100% { background: rgba(255,243,176,0); } }
  .jadual tr.sorot td { animation: pudarSorot 5s ease forwards; }
  .tindakan-sel { white-space: nowrap; }
  .tindakan-sel a, .pautan-padam { color: #650015; font-weight: 600; text-decoration: none; font-size: 13px; }
  .pautan-padam { background: none; border: 0; padding: 0; cursor: pointer; font-family: inherit; color: #b3261e; }
  .tindakan-sel a:hover, .pautan-padam:hover { text-decoration: underline; }
  .tindakan-sel form { display: inline; margin: 0; }
</style>

<?php // Tunjuk mesej berjaya/ralat yang disimpan sementara selepas tindakan. ?>
<?php if ($flash): ?><div class="mesej <?= h($flash['type']) ?>"><?= h($flash['msg']) ?></div><?php endif; ?>

<?php // Paparan pertama: senarai semua jabatan dan jumlah aset setiap satu. ?>
<?php if ($id === ''): ?>
  <h1 class="tajuk">Jabatan</h1>
  <p class="subtajuk">Pilih jabatan / unit untuk lihat dan tambah aset</p>
  <div class="senarai">
    <?php if (!$senaraiJabatan): ?>
      <div class="kosong">Tiada jabatan.</div>
    <?php else: foreach ($senaraiJabatan as $jid => $jnama): ?>
      <?php // $jid ialah ID jabatan, $jnama nama yang dipaparkan sebagai pautan ke aset jabatan itu. // ?>
      <a class="senarai-row pautan" href="JABATAN.php?id=<?= urlencode($jid) ?>"><?= h($jnama) ?>
        <small style="color:#777;margin-left:8px">(<?= (int)($bilAset[(string)$jid] ?? 0) ?> aset)</small></a>
    <?php endforeach; endif; ?>
  </div>

<?php else: ?>
  <?php // Paparan jabatan terpilih: nama jabatan dan jadual aset akan muncul di bawah. - ?>
  <h1 class="tajuk"><?= h($namaJabatan ?: 'Jabatan tidak dijumpai') ?></h1>
  <p class="subtajuk">Aset yang didaftarkan</p>

  <?php // Beritahu sebab aset tak boleh dipaparkan jika struktur database tak menyokong jabatan. ?>
  <?php if (!$adaLajur): ?>
    <div class="mesej err">Jadual assets tiada lajur department_id, jadi aset belum boleh dipaparkan mengikut jabatan.</div>
  <?php elseif (!$aset): ?>
    <div class="senarai"><div class="kosong">Tiada aset didaftarkan. Tekan butang <strong>+</strong> untuk tambah aset pertama.</div></div>
  <?php else: ?>
    <?php // Dropdown ni tukar susunan aset jika jadual memang ada medan status. ?>
    <?php if ($adaStatus): ?>
      <form method="get" class="susun-bar">
        <input type="hidden" name="id" value="<?= h($id) ?>">
        <div class="susun-kotak">
          <label for="susun">SORTED TABLE BY:</label>
          <select name="susun" id="susun" onchange="this.form.submit()">
            <option value="">Lalai</option>
            <option value="aktif" <?= $susun === 'aktif' ? 'selected' : '' ?>>Status: Aktif dahulu</option>
            <option value="tidak" <?= $susun === 'tidak' ? 'selected' : '' ?>>Status: Lupus dahulu</option>
          </select>
        </div>
      </form>
    <?php endif; ?>
    <?php // Jadual ni tunjuk semua butiran aset dan pautan tindakan untuk setiap rekod. ?>
    <div class="jadual-bungkus">
      <table class="jadual">
        <tr>
          <?php // $lajur ialah nama kolum; token QR disorok sebab ia data dalaman, bukan maklumat paparan.
          foreach (array_keys($aset[0]) as $lajur): if ($lajur === 'qr_token') continue; ?>
            <th><?= h(ucwords(str_replace('_', ' ', $lajur))) ?></th>
          <?php endforeach; ?>
          <th>Tindakan</th>
        </tr>
        <?php // $a satu rekod aset; $sorot tanda padanan carian dan $aid simpan No. Siri untuk pautan tindakan.
        foreach ($aset as $a):
            $sorot = $cari !== '' && ((string)($a['asset_id'] ?? '') === $cari || (string)($a['custodian_staff_id'] ?? '') === $cari);
            $aid = (string)($a['asset_id'] ?? ''); ?>
          <tr class="<?= $sorot ? 'sorot' : '' ?>">
            <?php // Papar setiap nilai aset; status jadi lencana, nilai lain dipaparkan sebagai teks selamat.
            foreach ($a as $lajur => $v): if ($lajur === 'qr_token') continue; ?>
              <?php if ($lajur === 'status'): ?>
                <td><?= badge_aset($v) ?></td>
              <?php else: ?><td><?= h($v) ?></td><?php endif; ?>
            <?php endforeach; ?>
            <?php // Pautan untuk lihat, edit atau padam aset ini. // ?>
            <td class="tindakan-sel">
              <a href="ASETLIHAT.php?id=<?= urlencode($aid) ?>" title="Maklumat, kod QR dan sejarah penyelenggaraan">Lihat</a> ·
              <a href="ASETEDIT.php?id=<?= urlencode($aid) ?>">Edit</a> ·
              <form method="post" onsubmit="return confirm('Padam aset <?= h(addslashes($aid)) ?>? Tindakan ini tidak boleh dibatalkan.')">
                <?= csrf_field() ?>
                <button type="submit" name="padam_aset" value="<?= h($aid) ?>" class="pautan-padam">Padam</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
    <?php // Jika datang daripada carian, skrol terus ke baris aset yang disorot. ?>
    <script>
      var sorot = document.querySelector('tr.sorot');
      if (sorot) sorot.scrollIntoView({ block: 'center' });
    </script>
  <?php endif; ?>
<?php endif; ?>
<?php include("INCLUDES/FOOTER.php"); ?>
