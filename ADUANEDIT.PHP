<?php
include("INCLUDES/DB.PHP");
include("INCLUDES/ADUANMAP.PHP");
login_admin();

$tajuk = "Edit Aduan";
$aktif = "aduan";

$id    = $_GET['id'] ?? '';
$idcol = lajur_id($conn, 'aduan');

$stmt = mysqli_prepare($conn, "SELECT * FROM aduan WHERE `$idcol` = ?");
mysqli_stmt_bind_param($stmt, "s", $id);
mysqli_stmt_execute($stmt);
$a = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

$info   = lajur_aduan_info($conn);
$P      = peta_lajur($conn);
$label  = medan_ict();

// $kumpulan susun nama medan ikut bahagian borang, supaya setiap input masuk seksyen yg betul.
$kumpulan = [
    'TINDAKAN'               => ['tindakan_oleh', 'tarikh_tindakan', 'tarikh_siap', 'tindakan_lanjut'],
    'TINDAKAN PEMBEKAL LUAR' => ['vendor_nama', 'vendor_telefon', 'vendor_ambil', 'vendor_pulang', 'vendor_catatan'],
    'TINDAKAN UNIT BTM'      => ['btm_catatan', 'btm_tarikh', 'btm_signed'],
];

function jenis_input($tipe) {
    $t = strtolower($tipe);
    if (strpos($t, 'enum') === 0) return 'enum';
    if (strpos($t, 'datetime') === 0 || strpos($t, 'timestamp') === 0) return 'datetime';
    if ($t === 'date') return 'date';
    if (strpos($t, 'text') !== false) return 'text';
    return 'teks';
}
function pilihan_enum($tipe) {
    preg_match_all("/'((?:[^']|'')*)'/", $tipe, $m);
    return array_map(function ($x) { return str_replace("''", "'", $x); }, $m[1]);
}

// Pilihan untuk $tindakanLanjut. Nilai yg dipilih disimpan sebagai tindakan susulan aduan.
$opsiLanjut = ['unit_ict', 'pembekal_luar'];
if (!empty($P['tindakan_lanjut'])) {
    $tipeL = $info[strtolower($P['tindakan_lanjut'])]['Type'];
    if (jenis_input($tipeL) === 'enum') $opsiLanjut = pilihan_enum($tipeL);
    $semasa = $a ? (string)($a[$P['tindakan_lanjut']] ?? '') : '';
    if ($semasa !== '' && !in_array($semasa, $opsiLanjut, true)) $opsiLanjut[] = $semasa;
}

// $senaraiStaf jadi pilihan nama staf yg boleh dipilih sebagai orang yg buat tindakan.
$senaraiStaf = senarai_staf($conn, false);

// $nilaiForm simpan data aduan sedia ada, supaya borang edit tunjuk nilai asal sebelum diubah.
$nilaiForm = [];
foreach ($label as $k => $_) {
    $c = $P[$k] ?? null;
    $nilaiForm[$k] = ($a && $c !== null && isset($a[$c])) ? (string)$a[$c] : '';
}

$mesej = "";
if ($a && isset($_POST['simpan'])) {
    csrf_check();
    $set = []; $nilai = []; $ralat = []; $firebaseAduan = $a;
    foreach ($label as $k => $lbl) {
        $col = $P[$k] ?? null;
        if ($col === null || !isset($_POST['f'][$k])) continue;
        $c = $info[strtolower($col)];
        $jenis = jenis_input($c['Type']);
        $v = is_scalar($_POST['f'][$k]) ? mb_substr(trim((string)$_POST['f'][$k]), 0, 2000) : '';
        $nilaiForm[$k] = $v;
        if ($jenis === 'datetime') $v = str_replace('T', ' ', $v);

        if ($v !== '') {
            if ($jenis === 'date' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) { $ralat[] = "$lbl: tarikh tidak sah."; continue; }
            if ($jenis === 'datetime' && !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $v)) { $ralat[] = "$lbl: tarikh/masa tidak sah."; continue; }
            if ($jenis === 'enum' && !in_array($v, pilihan_enum($c['Type']), true)) { $ralat[] = "$lbl: pilihan tidak sah."; continue; }
            if ($k === 'tindakan_lanjut' && !in_array($v, $opsiLanjut, true)) { $ralat[] = "$lbl: pilihan tidak sah."; continue; }
        } else {
            if ($c['Null'] === 'YES') $v = null;
            elseif (in_array($jenis, ['date', 'datetime', 'enum'], true)) continue; // skip, biar nilai lama kekal
        }
        $set[] = "`$col` = ?";
        $nilai[] = $v;
        $firebaseAduan[$col] = $v;
    }

    if ($ralat) {
        $mesej = implode(" ", $ralat);
    } elseif ($set) {
        try {
            $u = mysqli_prepare($conn, "UPDATE aduan SET " . implode(", ", $set) . " WHERE `$idcol` = ?");
            $nilai[] = $id;
            mysqli_stmt_bind_param($u, str_repeat("s", count($nilai)), ...$nilai);
            mysqli_stmt_execute($u);
            firebase_sync_record('aduan', (string)$id, $firebaseAduan);
            header("Location: ADUANLIHAT.php?id=" . urlencode($id) . "&tanya=1");
            exit();
        } catch (Throwable $e) {
            $mesej = "Gagal simpan: " . $e->getMessage();
        }
    }
}

include("INCLUDES/HEADER.php");

if (!$a) {
    echo '<p class="kosong">Aduan tidak dijumpai.</p>';
    include("INCLUDES/FOOTER.php");
    exit();
}

$adaMedan = false;
foreach ($label as $k => $_) if (!empty($P[$k])) { $adaMedan = true; break; }
?>
<h1 class="tajuk">Borang Aduan Kerosakan ICT</h1>
<p class="subtajuk">Untuk Kegunaan Unit ICT<?= nilai_aduan($a, $P, 'no_rujukan') !== '' ? ' — ' . h(nilai_aduan($a, $P, 'no_rujukan')) : '' ?></p>

<?php if ($mesej): ?><div class="mesej err"><?= h($mesej) ?></div><?php endif; ?>

<?php if (!$adaMedan): ?>
  <div class="mesej err">Tiada lajur untuk bahagian Unit ICT dijumpai dalam jadual aduan. Buka ADUANLIHAT.php?id=...&amp;semak=1 untuk semak nama lajur.</div>
<?php else: ?>
<form method="post" id="borangEdit">
  <?= csrf_field() ?>
  <?php foreach ($kumpulan as $namaKumpulan => $kunci):
      $ada = array_filter($kunci, function ($k) use ($P) { return !empty($P[$k]); });
      if (!$ada) continue; ?>
    <div class="borang-kotak" style="margin-bottom:18px">
      <div class="borang-kepala"><?= h($namaKumpulan) ?></div>
      <div class="borang-isi">
        <?php foreach ($ada as $k):
            $col = $P[$k]; $c = $info[strtolower($col)]; $jenis = jenis_input($c['Type']); $val = $nilaiForm[$k];
            $nm = 'f[' . $k . ']'; ?>
          <label class="<?= $jenis === 'text' ? 'penuh' : '' ?>"><?= h($label[$k]) ?>
            <?php if ($k === 'tindakan_oleh'): ?>
              <select name="<?= h($nm) ?>">
                <option value="">-- Pilih pegawai --</option>
                <?php if ($val !== '' && !isset($senaraiStaf[$val])): ?><option value="<?= h($val) ?>" selected><?= h($val) ?></option><?php endif; ?>
                <?php foreach ($senaraiStaf as $sid => $snama): ?>
                  <option value="<?= h($sid) ?>" <?= (string)$val === (string)$sid ? 'selected' : '' ?>><?= h($snama) ?> (<?= h($sid) ?>)</option>
                <?php endforeach; ?>
              </select>
            <?php elseif ($k === 'tindakan_lanjut'): ?>
              <select name="<?= h($nm) ?>">
                <option value="">-- Pilih --</option>
                <?php foreach ($opsiLanjut as $op): ?>
                  <option value="<?= h($op) ?>" <?= $val === $op ? 'selected' : '' ?>><?= h(ucwords(str_replace('_', ' ', $op))) ?></option>
                <?php endforeach; ?>
              </select>
            <?php elseif ($jenis === 'enum'): ?>
              <select name="<?= h($nm) ?>">
                <option value="">-- Pilih --</option>
                <?php foreach (pilihan_enum($c['Type']) as $op): ?>
                  <option value="<?= h($op) ?>" <?= $val === $op ? 'selected' : '' ?>><?= h($op) ?></option>
                <?php endforeach; ?>
              </select>
            <?php elseif ($jenis === 'date'): ?>
              <input type="date" name="<?= h($nm) ?>" value="<?= h(substr($val, 0, 10)) ?>">
            <?php elseif ($jenis === 'datetime'): ?>
              <input type="datetime-local" name="<?= h($nm) ?>" value="<?= h(substr(str_replace(' ', 'T', $val), 0, 16)) ?>">
            <?php elseif ($jenis === 'text'): ?>
              <textarea name="<?= h($nm) ?>" rows="3"><?= h($val) ?></textarea>
            <?php else: ?>
              <input type="text" name="<?= h($nm) ?>" value="<?= h($val) ?>">
            <?php endif; ?>
          </label>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endforeach; ?>

  <input type="hidden" name="simpan" value="1">
  <div class="borang-aksi">
    <button type="button" class="btn" id="btnSimpan">Simpan</button>
    <a class="btn btn-abu" href="ADUANLIHAT.php?id=<?= urlencode($id) ?>">Batal</a>
  </div>
</form>

<?php // Popup ni tanya admin confirm dulu sebelum perubahan borang diteruskan. ?>
<div class="modal-latar" id="modal">
  <div class="modal">
    <p>ADAKAH ANDA PASTI MENGEMASKINI DATA?</p>
    <div class="modal-aksi">
      <button type="button" class="btn" id="btnYa">YA</button>
      <button type="button" class="btn btn-abu" id="btnEdit">EDIT</button>
    </div>
  </div>
</div>

<script>
  const modal = document.getElementById('modal');
  document.getElementById('btnSimpan').onclick = () => modal.classList.add('buka');
  document.getElementById('btnEdit').onclick   = () => modal.classList.remove('buka');
  document.getElementById('btnYa').onclick     = () => document.getElementById('borangEdit').submit();
</script>
<?php endif; ?>
<?php include("INCLUDES/FOOTER.php"); ?>