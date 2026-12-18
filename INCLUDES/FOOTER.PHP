</main>
<?php /* Butang + terapung, keluar bila halaman tu set $tunjukFab & ada jabatan ($fabDept) yg dipilih */ ?>
<?php if (!empty($tunjukFab) && isset($fabDept) && $fabDept !== ''): ?>
<?php /* Klik butang ni terus pergi ke borang tambah aset, bawa ID jabatan sekali */ ?>
<a class="fab" href="TAMBAH.php?dept=<?= urlencode($fabDept) ?>" title="Tambah Aset" aria-label="Tambah Aset">
  <img src="ASSETS/ICONS/TAMBAH.svg" alt="">
</a>
<?php endif; ?> 
</body>
</html>