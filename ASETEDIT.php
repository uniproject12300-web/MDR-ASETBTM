<?php
include("INCLUDES/DB.PHP");
login_admin();

$tajuk = "Edit Aset";
$aktif = "";

$id = trim((string)($_GET['id'] ?? ''));
$stmt = mysqli_prepare($conn, "SELECT * FROM assets WHERE asset_id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, "s", $id);
mysqli_stmt_execute($stmt);
$aset = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
if (!$aset) { header("Location: JABATAN.php"); exit(); }

$lajurAset = mysqli_fetch_all(mysqli_query($conn, "SHOW COLUMNS FROM `assets`"), MYSQLI_ASSOC);
$namaLajur = array_column($lajurAset, 'Field');

$LABEL = [
    'asset_id' => 'No. Siri / ID Aset', 'category_id' => 'Kategori', 'sub_category' => 'Sub Kategori',
    'department_id' => 'Jabatan', 'location' => 'Lokasi', 'custodian_staff_id' => 'Pegawai Bertanggungjawab',
    'purchase_date' => 'Tarikh Pembelian', 'status' => 'Status', 'brand' => 'Jenama', 'model' => 'Model',
    'years' => 'Tahun Aset (cth 2023)',
];

// diabaikan_edit() tentukan medan mana tak boleh diubah. $c ialah info satu lajur dari database;
// contoh ID automatik, tarikh sistem, token QR dan No. Siri kita biar sistem urus.
function diabaikan_edit($c) {
    return stripos($c['Extra'], 'auto_increment') !== false || substr($c['Field'], -3) === '_at'
        || in_array($c['Field'], ['qr_token', 'asset_id'], true);
}

$pilihanKategori = [];
$idKat = lajur_id($conn, 'asset_categories');
if ($idKat) foreach (semua($conn, 'asset_categories', 500) as $k) $pilihanKategori[$k[$idKat]] = nama_baris($k);
$pilihanStaf    = senarai_staf($conn, false);
$pilihanJabatan = senarai_jabatan($conn, true);

// cadangan_edit() ambil nilai unik untuk cadangan input. $conn sambungan database,
// $lajur nama medan yang dicari, dan $namaLajur senarai medan yang memang wujud.
function cadangan_edit($conn, $lajur, $namaLajur) {
    if (!in_array($lajur, $namaLajur, true)) return [];
    $r = mysqli_query($conn, "SELECT DISTINCT `$lajur` AS v FROM assets WHERE `$lajur` IS NOT NULL AND `$lajur` <> '' ORDER BY 1 LIMIT 100");
    return $r ? array_column(mysqli_fetch_all($r, MYSQLI_ASSOC), 'v') : [];
}
$cadSub    = cadangan_edit($conn, 'sub_category', $namaLajur);
$cadStatus = cadangan_edit($conn, 'status', $namaLajur);

$mesej = "";
$nilai = [];                       // $nilai pegang data aset yang akan muncul dalam setiap input borang.
foreach ($lajurAset as $c) $nilai[$c['Field']] = (string)($aset[$c['Field']] ?? '');
if (isset($nilai['status']) && !isset(status_aset_pilihan()[$nilai['status']])) {
    $nilai['status'] = status_aset_dilupus($nilai['status']) ? 'disposed' : 'active';
}

if (isset($_POST['simpan'])) {
    csrf_check();
    if (in_array('years', $namaLajur, true) && trim((string)($_POST['f']['years'] ?? '')) === '') {
        $t = tahun_aset(['asset_id' => $id]);
        if ($t) $_POST['f']['years'] = (string)$t;
    }
    $set = []; $param = []; $ralat = [];
    foreach ($lajurAset as $c) {
        $f = $c['Field'];
        if (diabaikan_edit($c)) continue;
        $v = $_POST['f'][$f] ?? '';
        $v = is_scalar($v) ? mb_substr(trim((string)$v), 0, 1000) : '';
        $nilai[$f] = $v;
        $nama = $LABEL[$f] ?? ucwords(str_replace('_', ' ', $f));
        if (stripos($c['Type'], 'datetime') === 0) $v = str_replace('T', ' ', $v);
        if ($f === 'custodian_staff_id' && $v !== '' && !isset($pilihanStaf[$v])) { $ralat[] = "$nama tidak sah."; continue; }
        if ($f === 'department_id' && $v !== '' && !isset($pilihanJabatan[$v]))   { $ralat[] = "$nama tidak sah."; continue; }
        if ($f === 'category_id' && $v !== '' && $pilihanKategori && !isset($pilihanKategori[$v])) { $ralat[] = "$nama tidak sah."; continue; }
        if ($f === 'status' && $v !== '' && !isset(status_aset_pilihan()[$v])) { $ralat[] = "$nama tidak sah (pilih Aktif atau Lupus)."; continue; }
        if ($v === '') {
            if ($c['Null'] === 'YES') $v = null;
            elseif ($c['Default'] !== null) continue;
            else { $ralat[] = "$nama wajib diisi."; continue; }
        }
        $set[] = "`$f` = ?"; $param[] = $v;
    }
    if ($ralat) {
        $mesej = implode(" ", $ralat);
    } elseif ($set) {
        try {
            $param[] = $id;
            $st = mysqli_prepare($conn, "UPDATE assets SET " . implode(", ", $set) . " WHERE asset_id = ?");
            mysqli_stmt_bind_param($st, str_repeat("s", count($param)), ...$param);
            mysqli_stmt_execute($st);
            firebase_sync_record('assets', $id, array_merge($aset, $nilai, ['asset_id' => $id]));
            $dept = $nilai['department_id'] ?? ($aset['department_id'] ?? '');
            header("Location: JABATAN.php?id=" . urlencode((string)$dept) . "&cari=" . urlencode($id));
            exit();
        } catch (Throwable $e) {
            $mesej = "Gagal simpan: " . $e->getMessage();
        }
    }
}

$tunjukFab = false;
include("INCLUDES/HEADER.PHP");
?>
<h1 class="tajuk">Edit Aset</h1>
<p class="subtajuk"><?= h($id) ?></p>

<?php if ($mesej): ?><div class="mesej err"><?= h($mesej) ?></div><?php endif; ?>

<form method="post" class="borang-kotak">
  <?= csrf_field() ?>
  <div class="borang-kepala">MAKLUMAT ASET</div>
  <div class="borang-isi">
    <label>No. Siri / ID Aset (tidak boleh diubah)
      <input type="text" value="<?= h($id) ?>" disabled>
    </label>
    <?php foreach ($lajurAset as $c):
        if (diabaikan_edit($c)) continue;
        $f = $c['Field']; $t = strtolower($c['Type']);
        $wajib = $c['Null'] === 'NO' && $c['Default'] === null;
        $val = $nilai[$f];
        $label = ($LABEL[$f] ?? ucwords(str_replace('_', ' ', $f))) . ($wajib ? ' *' : '');
        $nm = 'f[' . $f . ']'; $req = $wajib ? 'required' : '';
        $penuh = strpos($t, 'text') !== false ? 'penuh' : '';
    ?>
      <label class="<?= $penuh ?>"><?= h($label) ?>
        <?php if ($f === 'category_id' && $pilihanKategori): ?>
          <select name="<?= h($nm) ?>" <?= $req ?>>
            <option value="">-- Pilih --</option>
            <?php foreach ($pilihanKategori as $kid => $knama): ?>
              <option value="<?= h($kid) ?>" <?= (string)$val === (string)$kid ? 'selected' : '' ?>><?= h($knama) ?></option>
            <?php endforeach; ?>
          </select>
        <?php elseif ($f === 'department_id' && $pilihanJabatan): ?>
          <select name="<?= h($nm) ?>" <?= $req ?>>
            <?php foreach ($pilihanJabatan as $jid => $jnama): ?>
              <option value="<?= h($jid) ?>" <?= (string)$val === (string)$jid ? 'selected' : '' ?>><?= h($jnama) ?></option>
            <?php endforeach; ?>
          </select>
        <?php elseif ($f === 'custodian_staff_id' && $pilihanStaf): ?>
          <select name="<?= h($nm) ?>" <?= $req ?>>
            <option value="">-- Tiada penjaga --</option>
            <?php foreach ($pilihanStaf as $sid => $snama): ?>
              <option value="<?= h($sid) ?>" <?= (string)$val === (string)$sid ? 'selected' : '' ?>><?= h($snama) ?> (<?= h($sid) ?>)</option>
            <?php endforeach; ?>
          </select>
        <?php elseif ($f === 'status'): ?>
          <select name="<?= h($nm) ?>" <?= $req ?>>
            <?php foreach (status_aset_pilihan() as $kv => $lbl): ?>
              <option value="<?= h($kv) ?>" <?= $val === $kv ? 'selected' : '' ?>><?= h($lbl) ?></option>
            <?php endforeach; ?>
          </select>
        <?php elseif (strpos($t, 'enum') === 0): preg_match_all("/'((?:[^']|'')*)'/", $t, $m); ?>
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
          <input type="date" name="<?= h($nm) ?>" value="<?= h(substr($val, 0, 10)) ?>" <?= $req ?>>
        <?php elseif (strpos($t, 'datetime') === 0): ?>
          <input type="datetime-local" name="<?= h($nm) ?>" value="<?= h(substr(str_replace(' ', 'T', $val), 0, 16)) ?>" <?= $req ?>>
        <?php elseif (preg_match('/int|decimal|float|double/', $t)): ?>
          <input type="number" step="any" name="<?= h($nm) ?>" value="<?= h($val) ?>" <?= $req ?>>
        <?php else: ?>
          <input type="text" name="<?= h($nm) ?>" value="<?= h($val) ?>" <?= $req ?>>
        <?php endif; ?>
      </label>
    <?php endforeach; ?>
  </div>
  <div class="borang-aksi">
    <button type="submit" name="simpan" class="btn">Simpan</button>
    <a class="btn btn-abu" href="JABATAN.php?id=<?= urlencode((string)($aset['department_id'] ?? '')) ?>&cari=<?= urlencode($id) ?>">Batal</a>
  </div>
</form>
<?php include("INCLUDES/FOOTER.PHP"); ?>
