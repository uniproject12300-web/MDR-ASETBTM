<?php
// Sambung ke database dan pastikan pengguna admin sebelum buka borang tambah aset.
include("INCLUDES/DB.PHP");
login_admin();

// Tajuk header dan nama menu untuk halaman tambah aset.
$tajuk = "Tambah Aset";
$aktif = "";

// $department_id mesti ada supaya aset baru terus dikaitkan dengan jabatan yang dipilih.
$dept = $_GET['dept'] ?? ($_POST['dept'] ?? '');
// Cari nama lajur ID jabatan dan ambil rekod jabatan yang dipilih dalam $dept.
$idDept = lajur_id($conn, 'department');
$stmt = mysqli_prepare($conn, "SELECT * FROM department WHERE `$idDept` = ?");
mysqli_stmt_bind_param($stmt, "s", $dept);
mysqli_stmt_execute($stmt);
$jabatan = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
if ($dept === '' || !$jabatan) { header("Location: JABATAN.php"); exit(); }
$namaJabatan = nama_baris($jabatan);

// Baca struktur jadual assets untuk tahu medan apa yang database sediakan.
$lajurAset = mysqli_fetch_all(mysqli_query($conn, "SHOW COLUMNS FROM `assets`"), MYSQLI_ASSOC);
$namaLajur = array_column($lajurAset, 'Field');

// $labelPapar simpan nama mesra pengguna untuk medan; medan lain guna nama lajur sebagai label.
$LABEL = [
    'asset_id'           => 'No. Siri / ID Aset',
    'category_id'        => 'Kategori',
    'sub_category'       => 'Sub Kategori',
    'location'           => 'Lokasi',
    'custodian_staff_id' => 'Pegawai Bertanggungjawab',
    'purchase_date'      => 'Tarikh Pembelian',
    'status'             => 'Status',
    'brand'              => 'Jenama',
    'model'              => 'Model',
    'years'              => 'Tahun Aset (cth 2023)',
];

// diabaikan() tapis medan yang sistem isi sendiri atau dah ditentukan oleh jabatan.
// $c ialah struktur satu lajur daripada database.
function diabaikan($c) {
    return stripos($c['Extra'], 'auto_increment') !== false
        || substr($c['Field'], -3) === '_at'
        || in_array($c['Field'], ['department_id', 'qr_token'], true);
}

// jana_token() cipta token QR rawak; $tipe beritahu had panjang token dalam struktur database.
function jana_token($tipe) {
    $t = bin2hex(random_bytes(16));
    if (preg_match('/\((\d+)\)/', $tipe, $m) && (int)$m[1] > 0) $t = substr($t, 0, min(32, (int)$m[1]));
    return $t;
}

// $pilihanKategori peta ID kategori kepada nama untuk dropdown borang.
$pilihanKategori = [];
$idKat = lajur_id($conn, 'asset_categories');
if ($idKat) {
    foreach (semua($conn, 'asset_categories', 500) as $k) $pilihanKategori[$k[$idKat]] = nama_baris($k);
}

// $pilihanStaf peta No. Pekerja kepada nama staf supaya pengguna boleh pilih penjaga aset.
$pilihanStaf = [];
try {
    $rs = mysqli_query($conn, "SELECT staff_id, name FROM staff WHERE is_active = 1 ORDER BY name");
} catch (Throwable $e) {
    $rs = mysqli_query($conn, "SELECT staff_id, name FROM staff ORDER BY name");
}
if ($rs) foreach (mysqli_fetch_all($rs, MYSQLI_ASSOC) as $s) $pilihanStaf[$s['staff_id']] = $s['name'];

// cadangan() kumpul nilai sedia ada untuk cadangan input; $conn sambungan DB, $lajur medan yang dicari.
// $namaLajur senarai medan yang wujud supaya query tak guna lajur yang tiada.
function cadangan($conn, $lajur, $namaLajur) {
    if (!in_array($lajur, $namaLajur, true)) return [];
    $r = mysqli_query($conn, "SELECT DISTINCT `$lajur` AS v FROM assets WHERE `$lajur` IS NOT NULL AND `$lajur` <> '' ORDER BY 1 LIMIT 100");
    return $r ? array_column(mysqli_fetch_all($r, MYSQLI_ASSOC), 'v') : [];
}
$cadSub    = cadangan($conn, 'sub_category', $namaLajur);
$cadStatus = cadangan($conn, 'status', $namaLajur);

// $mesej simpan ralat untuk paparan dan $lama simpan input supaya tak hilang bila semakan gagal.
$mesej = "";
$lama = [];

// Bila borang dihantar, semak keselamatan, bersihkan semua input dan sediakan nilai untuk database.
if (isset($_POST['simpan'])) {
    csrf_check();
    // Jika tahun tak diisi, cuba ambil tahun perolehan daripada No. Siri aset.
    if (in_array('years', $namaLajur, true) && trim((string)($_POST['f']['years'] ?? '')) === '') {
        $tAuto = tahun_aset(['asset_id' => $_POST['f']['asset_id'] ?? '']);
        if ($tAuto) $_POST['f']['years'] = (string)$tAuto;
    }
    // $lajur dan $nilai dibina sepasang untuk query INSERT; $ralat kumpul masalah input.
    $lajur = []; $nilai = []; $ralat = [];
    foreach ($lajurAset as $c) {
        $f = $c['Field'];
        if (diabaikan($c)) continue;
        $v = $_POST['f'][$f] ?? '';
        $v = is_scalar($v) ? mb_substr(trim((string)$v), 0, 1000) : '';
        $lama[$f] = $v;
        $nama = $LABEL[$f] ?? ucwords(str_replace('_', ' ', $f));

        // Tukar format tarikh/waktu dan pastikan pilihan staf, kategori serta status memang sah.
        if (stripos($c['Type'], 'datetime') === 0) $v = str_replace('T', ' ', $v);
        if ($f === 'custodian_staff_id' && $v !== '' && !isset($pilihanStaf[$v])) { $ralat[] = "$nama tidak sah."; continue; }
        if ($f === 'category_id' && $v !== '' && $pilihanKategori && !isset($pilihanKategori[$v])) { $ralat[] = "$nama tidak sah."; continue; }
        if ($f === 'status' && $v !== '' && !isset(status_aset_pilihan()[$v])) { $ralat[] = "$nama tidak sah (pilih Aktif atau Lupus)."; continue; }

        // Kalau input kosong, simpan null jika dibenarkan, biar default database jalan, atau lapor wajib isi.
        if ($v === '') {
            if ($c['Null'] === 'YES') $v = null;
            elseif ($c['Default'] !== null) continue;          // Kalau database ada default, biar dia isi nilai ni sendiri.
            else { $ralat[] = "$nama wajib diisi."; continue; }
        }
        $lajur[] = "`$f`"; $nilai[] = $v;
    }

    // No. Siri ditaip sendiri, jadi semak dulu supaya tak bertembung dengan aset lain.
    if (in_array('asset_id', $namaLajur, true) && isset($lama['asset_id']) && $lama['asset_id'] !== '') {
        $cek = mysqli_prepare($conn, "SELECT 1 FROM assets WHERE asset_id = ?");
        mysqli_stmt_bind_param($cek, "s", $lama['asset_id']);
        mysqli_stmt_execute($cek);
        if (mysqli_fetch_row(mysqli_stmt_get_result($cek))) $ralat[] = "No. Siri / ID Aset ini sudah didaftarkan.";
    }

    // Kalau input semua okay, tambah jabatan dan token QR ke senarai lajur/nilai untuk disimpan.
    if (!$ralat) {
        $lajur[] = "`department_id`"; $nilai[] = $dept;
        foreach ($lajurAset as $c) {
            if ($c['Field'] === 'qr_token') { $lajur[] = "`qr_token`"; $nilai[] = jana_token($c['Type']); }
        }
        // Bina query INSERT guna placeholder supaya nilai pengguna dihantar dengan selamat.
        try {
            $sql = "INSERT INTO assets (" . implode(", ", $lajur) . ") VALUES (" . implode(", ", array_fill(0, count($nilai), "?")) . ")";
            $st = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($st, str_repeat("s", count($nilai)), ...$nilai);
            mysqli_stmt_execute($st);
            $firebaseAsset = ['department_id' => $dept];
            foreach ($lajurAset as $c) {
                $f = $c['Field'];
                if (array_key_exists($f, $lama)) $firebaseAsset[$f] = $lama[$f];
            }
            foreach ($lajurAset as $c) {
                if ($c['Field'] === 'qr_token') {
                    $qrToken = $nilai[count($nilai) - 1];
                    $firebaseAsset['qr_token'] = $qrToken;
                    break;
                }
            }
            if (isset($firebaseAsset['asset_id'])) {
                firebase_sync_record('assets', (string)$firebaseAsset['asset_id'], $firebaseAsset);
            }
            // Lepas aset berjaya dibuat, kembali ke senarai aset jabatan tersebut.
            header("Location: JABATAN.php?id=" . urlencode($dept));
            exit();
        } catch (Throwable $e) {
            $mesej = "Gagal simpan: " . $e->getMessage();
        }
    } else {
        $mesej = implode(" ", $ralat);
    }
}

// Sembunyikan butang terapung pada halaman ini dan muatkan header admin.
$tunjukFab = false;
include("INCLUDES/HEADER.PHP");
?>
<?php // Tajuk borang dan jabatan tempat aset baru akan didaftarkan. ?>
<h1 class="tajuk">Tambah Aset</h1>
<p class="subtajuk"><?= h($namaJabatan) ?></p>

<?php // Paparkan ralat semakan atau simpanan kalau ada. ?>
<?php if ($mesej): ?><div class="mesej err"><?= h($mesej) ?></div><?php endif; ?>

<?php // Borang bina input berdasarkan lajur yang betul-betul wujud dalam jadual assets. ?>
<form method="post" class="borang-kotak">
  <input type="hidden" name="dept" value="<?= h($dept) ?>">
  <?= csrf_field() ?>
  <div class="borang-kepala">MAKLUMAT ASET</div>
  <div class="borang-isi">
    <?php // $c metadata satu lajur; $f nama medan, $t jenisnya, $val nilai lama, $wajib semak keperluan input.
    foreach ($lajurAset as $c):
        if (diabaikan($c)) continue;
        $f   = $c['Field'];
        $t   = strtolower($c['Type']);
        $wajib = $c['Null'] === 'NO' && $c['Default'] === null;
        $val = $lama[$f] ?? '';
        $label = ($LABEL[$f] ?? ucwords(str_replace('_', ' ', $f))) . ($wajib ? ' *' : '');
        $penuh = strpos($t, 'text') !== false ? 'penuh' : '';
        $nm = 'f[' . $f . ']';
        $req = $wajib ? 'required' : '';
    ?>
      <label class="<?= $penuh ?>"><?= h($label) ?>
        <?php // Pilih jenis input ikut medan: dropdown untuk kategori/staf/status, tarikh/nombor/teks ikut jenis lajur.
        if ($f === 'category_id' && $pilihanKategori): ?>
          <select name="<?= h($nm) ?>" <?= $req ?>>
            <option value="">-- Pilih --</option>
            <?php foreach ($pilihanKategori as $kid => $knama): ?>
              <option value="<?= h($kid) ?>" <?= (string)$val === (string)$kid ? 'selected' : '' ?>><?= h($knama) ?></option>
            <?php endforeach; ?>
          </select>
        <?php elseif ($f === 'custodian_staff_id' && $pilihanStaf): ?>
          <select name="<?= h($nm) ?>" <?= $req ?>>
            <option value="">-- Pilih pegawai --</option>
            <?php foreach ($pilihanStaf as $sid => $snama): ?>
              <option value="<?= h($sid) ?>" <?= (string)$val === (string)$sid ? 'selected' : '' ?>><?= h($snama) ?> (<?= h($sid) ?>)</option>
            <?php endforeach; ?>
          </select>
        <?php elseif ($f === 'status'): $valSt = $val === '' ? 'active' : $val; ?>
          <select name="<?= h($nm) ?>" <?= $req ?>>
            <?php foreach (status_aset_pilihan() as $kv => $lbl): ?>
              <option value="<?= h($kv) ?>" <?= $valSt === $kv ? 'selected' : '' ?>><?= h($lbl) ?></option>
            <?php endforeach; ?>
          </select>
        <?php elseif (strpos($t, 'enum') === 0):
            preg_match_all("/'((?:[^']|'')*)'/", $t, $m); ?>
          <select name="<?= h($nm) ?>" <?= $req ?>>
            <?php foreach ($m[1] as $op): $op = str_replace("''", "'", $op); ?>
              <option <?= $val === $op ? 'selected' : '' ?>><?= h($op) ?></option>
            <?php endforeach; ?>
          </select>
        <?php elseif ($f === 'sub_category' || $f === 'status'): ?>
          <input type="text" name="<?= h($nm) ?>" value="<?= h($val) ?>" list="cad_<?= h($f) ?>" autocomplete="off" <?= $req ?>>
          <datalist id="cad_<?= h($f) ?>">
            <?php foreach (($f === 'status' ? $cadStatus : $cadSub) as $op): ?><option value="<?= h($op) ?>"><?php endforeach; ?>
          </datalist>
        <?php elseif (strpos($t, 'text') !== false): ?>
          <textarea name="<?= h($nm) ?>" rows="3" <?= $req ?>><?= h($val) ?></textarea>
        <?php elseif ($t === 'date'): ?>
          <input type="date" name="<?= h($nm) ?>" value="<?= h($val) ?>" <?= $req ?>>
        <?php elseif (strpos($t, 'datetime') === 0): ?>
          <input type="datetime-local" name="<?= h($nm) ?>" value="<?= h($val) ?>" <?= $req ?>>
        <?php elseif (preg_match('/int|decimal|float|double/', $t)): ?>
          <input type="number" step="any" name="<?= h($nm) ?>" value="<?= h($val) ?>" <?= $req ?>>
        <?php else: ?>
          <input type="text" name="<?= h($nm) ?>" value="<?= h($val) ?>" <?= $req ?>>
        <?php endif; ?>
      </label>
    <?php endforeach; ?>
  </div>
  <?php // Simpan aset baru atau batal dan kembali ke senarai jabatan. ?>
  <div class="borang-aksi">
    <button type="submit" name="simpan" class="btn">Simpan</button>
    <a class="btn btn-abu" href="JABATAN.php?id=<?= urlencode($dept) ?>">Batal</a>
  </div>
</form>
<?php // Tutup halaman dengan footer bersama.
include("INCLUDES/FOOTER.PHP"); ?>
