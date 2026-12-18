<?php
// Sambung database dan pastikan halaman notifikasi ni hanya boleh dibuka oleh admin.
include("INCLUDES/DB.PHP");
login_admin();

// Maklumat ni digunakan header untuk tajuk tab dan menu aktif.
$tajuk = "Notifikasi";
$aktif = "";

// $memberId kenal pasti admin semasa, $flash simpan mesej sementara selepas sesuatu tindakan.
$memberId = (int)($_SESSION['member_id'] ?? 0);
$flash = flash_get();

// $senarai menyimpan sehingga 50 aduan terbaru bersama status sama ada admin sudah membacanya.
$senaraiPenuh = notif_aduan($conn, $memberId, 50);
// $belumDibaca menyimpan bilangan notifikasi belum dibaca untuk admin yang sedang login.
$jumlahBelum  = notif_belum_baca($conn, $memberId);

// Masukkan header bersama menu dan notifikasi laman admin.
include("INCLUDES/HEADER.php");
?>
<?php // Tajuk dan ringkasan kiraan notifikasi belum dibaca. ?>
<p class="subtajuk"><?= $jumlahBelum > 0 ? $jumlahBelum . ' aduan belum dibaca' : 'Semua aduan telah dibaca' ?></p>

<?php // Tunjuk mesej berjaya/ralat kalau ada tindakan baru dibuat. ?>
<?php if ($flash): ?><div class="mesej <?= h($flash['type']) ?>"><?= h($flash['msg']) ?></div><?php endif; ?>

<?php // Butang ni muncul bila ada aduan belum dibaca dan hantar arahan ke fail pemproses. ?>
<?php if ($jumlahBelum > 0): ?>
  <form method="post" action="TANDABACA.php" style="margin:0 0 14px">
    <?= csrf_field() ?>
    <button type="submit" class="btn-kecil">Tanda semua dibaca</button>
  </form>
<?php endif; ?>
 
<?php // Senarai aduan terbaru; kalau kosong, tunjuk mesej tiada notifikasi. ?>
<div class="senarai">
  <?php if (!$senaraiPenuh): ?>
    <div class="kosong">Tiada notifikasi.</div>

    <?php // Setiap aduan jadi pautan; pemboleh ubah bawah sediakan ID, status baca, nama, ringkasan dan masa. ?>
  <?php else: foreach ($senaraiPenuh as $nt):
      $ntId   = $nt[array_key_first($nt)];
      $ntBaru = empty($nt['sudah_baca']);
      $ntNama = $nt['nama_staf'] ?: 'Staf';
      $ntInfo = trim(str_ireplace('TAK BOLEH TYPE', '', (string)ambil($nt, ['catatan_kerosakan', 'jenis_aduan'], '')));
      $ntMasa = recent_activity(ambil($nt, ['pengadu_signed_at', 'tarikh_aduan', 'created_at']));
      $ntSelesai = kelas_status(ambil($nt, ['status', 'status_aduan'], '')) === 'lencana-hijau';
  ?>
    <a class="notif-item <?= $ntBaru ? 'baru' : 'dibaca' ?><?= $ntSelesai ? ' selesai' : '' ?>" href="ADUANLIHAT.php?id=<?= urlencode((string)$ntId) ?>" style="border-bottom:1px solid #eee">
      <span class="notif-titik"<?= $ntSelesai ? ' title="Aduan selesai"' : '' ?>></span>
      <span class="notif-isi">
        <strong>Aduan daripada <?= h($ntNama) ?></strong>
        <small><?= h(trim($ntInfo . ($ntInfo && $ntMasa ? ' | ' : '') . $ntMasa)) ?></small>
      </span>
    </a>
  <?php endforeach; endif; ?>
</div>
<?php include("INCLUDES/FOOTER.php"); ?>
