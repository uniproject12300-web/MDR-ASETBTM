<?php
// Sambung ke database dan pastikan halaman ni hanya boleh dibuka oleh admin.
include("INCLUDES/DB.PHP");
login_admin();

// Tetapkan tajuk dan menu aktif untuk header.
$tajuk = "Borang Selenggara";
$aktif = "borangsel";

// Pilihan borang: $PILIHAN_B ialah jenis servis, $PILIHAN_C ialah butiran kerja, $BTM nama jabatan sendiri.
$PILIHAN_B = ['SELENGGARA', 'MONITOR, CPU', 'PRINTER'];
$PILIHAN_C = ['CLEANUP DATA', 'UPDATE', 'ANTIVIRUS', 'SCAN VIRUS', 'CLEANUP PRINTER'];
$BTM       = 'BAHAGIAN TEKNOLOGI MAKLUMAT';

// Nama dan jawatan ni dicetak pada surat; $PENYEMAK semak rekod, $PENGESAH sahkan rekod.
$PENYEMAK = ['MOHD JEFRI B. MOHD SHAH', 'Penolong Pegawai Teknologi Maklumat F29', 'Majlis Daerah Rompin'];
$PENGESAH = ['MOHAMAD SHAIFULNIZAM BIN GAYA', 'Pegawai Teknologi Maklumat FA29', 'Majlis Daerah Rompin'];

// Cipta jadual kalau belum ada; setiap baris simpan satu rekod penyelenggaraan KEW.PA-15.
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS rekod_selenggara (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tarikh DATE NOT NULL,
    sub_kategori VARCHAR(150) DEFAULT NULL,
    jenis VARCHAR(100) DEFAULT NULL,
    no_siri VARCHAR(100) DEFAULT NULL,
    lokasi VARCHAR(150) DEFAULT NULL,
    jenis_selenggara VARCHAR(50) NOT NULL,
    butir_kerja TEXT NOT NULL,
    no_pesanan VARCHAR(150) DEFAULT NULL,
    penyelenggara VARCHAR(150) NOT NULL,
    kos DECIMAL(10,2) DEFAULT NULL,
    nama_pegawai VARCHAR(150) NOT NULL,
    jawatan_pegawai VARCHAR(150) DEFAULT NULL,
    dibuat_oleh INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// t() bersihkan input dan hadkan panjangnya; $v ialah nilai input dan $max had aksara.
function t($v, $max = 150) { return is_scalar($v) ? mb_substr(trim((string)$v), 0, $max) : ''; }

// tarikh_kew() tukar tarikh database kepada gaya surat, contohnya 6 JAN 2026.
// $ymd ialah tarikh YYYY-MM-DD; kalau tak boleh dibaca, fungsi bagi balik teks kosong.
function tarikh_kew($ymd) {
    $b = ['JAN','FEB','MAC','APR','MEI','JUN','JUL','OGO','SEP','OKT','NOV','DIS'];
    $ts = strtotime((string)$ymd);
    return $ts ? date('j', $ts) . ' ' . $b[(int)date('n', $ts) - 1] . ' ' . date('Y', $ts) : '';
}

// rekod_ikut_id() cari satu rekod guna ID; $conn sambungan database dan $id ID rekodnya.
function rekod_ikut_id($conn, $id) {
    $st = mysqli_prepare($conn, "SELECT * FROM rekod_selenggara WHERE id = ?");
    mysqli_stmt_bind_param($st, "i", $id);
    mysqli_stmt_execute($st);
    return mysqli_fetch_assoc(mysqli_stmt_get_result($st));
}

// senarai_b() pecahkan $teks kepada senarai pilihan; fungsi ni juga kemaskan ejaan lama MONITER.
function senarai_b($teks) {
    $teks = str_replace(['MONITER,CPU', 'MONITOR,CPU'], 'MONITOR, CPU', (string)$teks);
    return array_values(array_filter(array_map('trim', explode("\n", $teks)), 'strlen'));
}

// Padam rekod yang dipilih selepas token keselamatan borang disahkan.
if (isset($_POST['padam_rekod'])) {
    csrf_check();
    try {
        $idp = (int)$_POST['padam_rekod'];
        $sp = mysqli_prepare($conn, "DELETE FROM rekod_selenggara WHERE id = ?");
        mysqli_stmt_bind_param($sp, "i", $idp);
        mysqli_stmt_execute($sp);
        firebase_delete_record('rekod_selenggara', (string)$idp);
        flash_set('ok', 'Rekod penyelenggaraan telah dipadam.');
    } catch (Throwable $e) {
        flash_set('err', 'Gagal memadam rekod: ' . $e->getMessage());
    }
    header("Location: BORANGSEL.php");
    exit();
}
// Ambil mesej sementara sekali sahaja supaya status tindakan boleh dipaparkan.
$flash = flash_get();

// $idEdit tentukan rekod yang sedang diedit, $idLihat pula rekod yang nak dipaparkan.
$idEdit  = (int)($_GET['edit'] ?? 0);
$idLihat = (int)($_GET['lihat'] ?? 0);
$ralat   = [];

// $d pegang nilai semua medan borang; mula-mula isi dengan default untuk rekod baru.
$d = ['tarikh' => date('Y-m-d'), 'b' => [], 'sub_kategori' => '', 'jenis' => '', 'no_siri' => '', 'lokasi' => '',
      'c' => [], 'no_pesanan' => '', 'kos' => '', 'e' => 'tetap', 'e_lain' => '', 'nama' => '', 'jawatan' => ''];

// Kalau $idEdit ada, isi $d dengan nilai rekod lama supaya admin boleh ubahnya.
if ($idEdit) {
    $r0 = rekod_ikut_id($conn, $idEdit);
    if ($r0) {
        $d = ['tarikh' => $r0['tarikh'], 'b' => senarai_b($r0['jenis_selenggara']), 'sub_kategori' => (string)$r0['sub_kategori'],
              'jenis' => (string)$r0['jenis'], 'no_siri' => (string)$r0['no_siri'], 'lokasi' => (string)$r0['lokasi'],
              'c' => explode("\n", $r0['butir_kerja']), 'no_pesanan' => (string)$r0['no_pesanan'],
              'kos' => $r0['kos'] === null ? '' : $r0['kos'],
              'e' => $r0['penyelenggara'] === $BTM ? 'tetap' : 'lain',
              'e_lain' => $r0['penyelenggara'] === $BTM ? '' : $r0['penyelenggara'],
              'nama' => (string)$r0['nama_pegawai'], 'jawatan' => (string)$r0['jawatan_pegawai']];
    } else { $idEdit = 0; }
}

// Bila butang simpan ditekan, bersihkan input, sahkan nilai dan simpan rekod.
if (isset($_POST['simpan'])) {
    csrf_check();
    // $in ialah input borang; checkbox ditapis supaya cuma pilihan yang dibenarkan diterima.
    $in = $_POST['f'] ?? [];
    $pilihB = array_filter((array)($in['b'] ?? []), 'is_string');
    $pilihC = array_filter((array)($in['c'] ?? []), 'is_string');
    $d = [
        'tarikh' => t($in['tarikh'] ?? '', 10),
        'b' => array_values(array_intersect($PILIHAN_B, $pilihB)),
        'sub_kategori' => t($in['sub_kategori'] ?? ''), 'jenis' => t($in['jenis'] ?? '', 100),
        'no_siri' => t($in['no_siri'] ?? '', 100), 'lokasi' => t($in['lokasi'] ?? ''),
        'c' => array_values(array_intersect($PILIHAN_C, $pilihC)),
        'no_pesanan' => t($in['no_pesanan'] ?? ''), 'kos' => t($in['kos'] ?? '', 12),
        'e' => (($in['e'] ?? '') === 'lain') ? 'lain' : 'tetap', 'e_lain' => t($in['e_lain'] ?? ''),
        'nama' => t($in['nama'] ?? ''), 'jawatan' => t($in['jawatan'] ?? ''),
    ];

    // Semak medan wajib serta format tarikh dan kos sebelum hantar apa-apa ke database.
    $dt = DateTime::createFromFormat('Y-m-d', $d['tarikh']);
    if (!$dt || $dt->format('Y-m-d') !== $d['tarikh']) $ralat[] = "Tarikh tidak sah.";
    if (!$d['b']) $ralat[] = "Sila pilih sekurang-kurangnya satu Jenis Penyelenggaraan.";
    if (!$d['c']) $ralat[] = "Sila pilih sekurang-kurangnya satu Butir-butir Kerja.";
    $penyelenggara = $d['e'] === 'lain' ? $d['e_lain'] : $BTM;
    if ($penyelenggara === '') $ralat[] = "Sila isi Nama Syarikat / Jabatan yang menyelenggara.";
    $kosBersih = str_replace(',', '', $d['kos']);
    if ($kosBersih !== '' && !preg_match('/^\d{1,8}(\.\d{1,2})?$/', $kosBersih)) $ralat[] = "Kos tidak sah (contoh: 150.00).";
    if ($d['nama'] === '') $ralat[] = "Sila isi Nama pegawai.";

    // Kalau $ralat kosong, susun nilai ikut turutan lajur SQL untuk simpan rekod.
    if (!$ralat) {
        $v = [$d['tarikh'], $d['sub_kategori'], $d['jenis'], $d['no_siri'], $d['lokasi'],
              implode("\n", $d['b']), implode("\n", $d['c']), $d['no_pesanan'], $penyelenggara,
              $kosBersih === '' ? null : $kosBersih, $d['nama'], $d['jawatan']];
        try {
            // Mod edit kemas kini rekod lama; mod baru tambah rekod dan ID admin yang buat rekod.
            if ($idEdit) {
                $st = mysqli_prepare($conn, "UPDATE rekod_selenggara SET tarikh=?, sub_kategori=?, jenis=?, no_siri=?, lokasi=?,
                    jenis_selenggara=?, butir_kerja=?, no_pesanan=?, penyelenggara=?, kos=?, nama_pegawai=?, jawatan_pegawai=? WHERE id=?");
                $v[] = $idEdit;
            } else {
                $st = mysqli_prepare($conn, "INSERT INTO rekod_selenggara (tarikh, sub_kategori, jenis, no_siri, lokasi,
                    jenis_selenggara, butir_kerja, no_pesanan, penyelenggara, kos, nama_pegawai, jawatan_pegawai, dibuat_oleh)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
                $ms = (int)($_SESSION['member_id'] ?? $_SESSION['admin_id'] ?? 0);
                $v[] = $ms > 0 ? $ms : null;
            }
            mysqli_stmt_bind_param($st, "ssssssssssssi", ...$v);
            mysqli_stmt_execute($st);
            $idBaru = $idEdit ?: mysqli_insert_id($conn);
            $rekodFirebase = [
                'id' => (int)$idBaru,
                'tarikh' => $d['tarikh'],
                'sub_kategori' => $d['sub_kategori'],
                'jenis' => $d['jenis'],
                'no_siri' => $d['no_siri'],
                'lokasi' => $d['lokasi'],
                'jenis_selenggara' => implode("\n", $d['b']),
                'butir_kerja' => implode("\n", $d['c']),
                'no_pesanan' => $d['no_pesanan'],
                'penyelenggara' => $penyelenggara,
                'kos' => $kosBersih === '' ? null : (float)$kosBersih,
                'nama_pegawai' => $d['nama'],
                'jawatan_pegawai' => $d['jawatan']
            ];
            firebase_sync_record('rekod_selenggara', (string)$idBaru, $rekodFirebase);

            // Rekod baru turut disalin ke jadual utama supaya statistik dan laporan boleh guna data yang sama.
            if (!$idEdit && $d['no_siri'] !== '') {
                $penyelenggaraanId = sync_penyelenggaraan($conn, $d['no_siri'], (int)($_SESSION['member_id'] ?? 0), $d['tarikh'],
                    implode(', ', $d['b']), implode("\n", $d['c']), $d['no_pesanan'], $penyelenggara,
                    $kosBersih === '' ? null : $kosBersih,
                    $d['nama'] . ($d['jawatan'] !== '' ? ' / ' . $d['jawatan'] : ''));
                if ($penyelenggaraanId) {
                    firebase_sync_record('penyelenggaraan', (string)$penyelenggaraanId, [
                        'penyelenggaraan_id' => (int)$penyelenggaraanId,
                        'asset_id' => $d['no_siri'],
                        'created_by' => (int)($_SESSION['member_id'] ?? 0),
                        'tarikh' => $d['tarikh'],
                        'jenis' => implode(', ', $d['b']),
                        'nama_syarikat' => $penyelenggara,
                        'kos' => $kosBersih === '' ? null : (float)$kosBersih,
                        'status' => 'Selesai',
                        'nota' => implode("\n", $d['c'])
                    ]);
                }
            }
            // Buka surat rekod yang baru disimpan supaya admin boleh terus semak hasilnya.
            header("Location: BORANGSEL.php?lihat=" . (int)$idBaru . "&baru=1");
            exit();
        } catch (Throwable $ex) {
            $ralat[] = "Gagal simpan: " . $ex->getMessage();
        }
    }
}

// $rekod simpan data untuk paparan surat jika URL minta satu rekod tertentu.
$rekod = $idLihat ? rekod_ikut_id($conn, $idLihat) : null;

// $senaraiAset jadi pilihan No. Siri dan sumber data auto-isi subkategori, jenis serta lokasi.
$senaraiAset = [];
try {
    $resAs = q($conn, "SELECT a.asset_id, a.sub_category, a.location, s.name AS staff_name
                       FROM assets a LEFT JOIN staff s ON s.staff_id = a.custodian_staff_id
                       ORDER BY a.asset_id ASC");
    while ($resAs && ($as = mysqli_fetch_assoc($resAs))) $senaraiAset[] = $as;
} catch (Throwable $e) {}

// Masukkan header bersama menu dan notifikasi admin.
include("INCLUDES/HEADER.php");
?>
<?php // Gaya untuk borang KEW.PA-15 dan rupa surat bila dipaparkan atau dicetak. ?>
<style>
  .borang-isi label[hidden] { display: none; }
  .borang-isi .kew-semak { display: flex; flex-wrap: wrap; gap: 6px 18px; }
  .borang-isi .kew-semak label { flex-direction: row; align-items: center; gap: 6px; font-size: 12px; }
  .borang-isi .kew-semak input { width: auto; }
  .kew-ttl { font-size: 10px; display: block; margin-bottom: 4px; }

  /* Gaya cetakan surat KEW.PA-15 supaya susun atur ikut templat borang rasmi. */
  .kew-surat { background: #fff; color: #000; font-family: Arial, Helvetica, sans-serif; font-size: 12.5px; line-height: 1.35;
    max-width: 1100px; margin: 0 auto; padding: 30px 42px 26px; box-shadow: 0 2px 10px rgba(0,0,0,.12); box-sizing: border-box; page: kew; }
  .kew-kod { text-align: right; font-weight: 700; }
  .kew-judul { text-align: center; font-weight: 700; margin: 4px 0 22px; }
  .kew-meta { display: flex; justify-content: space-between; margin-bottom: 12px; }
  .kew-meta-kol { width: 46%; }
  .kew-meta-kol:last-child { width: 40%; }
  .kew-meta-kol div { margin-bottom: 5px; min-height: 17px; }
  .kew-meta b { display: inline-block; width: 150px; }
  .kew-meta .nilai { text-transform: uppercase; }
  .kew-jadual { border-collapse: collapse; width: 100%; table-layout: fixed; border: 2px solid #000; }
  .kew-jadual th { border: 1px solid #000; font-weight: 700; text-align: center; padding: 8px 6px; height: 84px; line-height: 1.35; }
  .kew-jadual td { border: 1px solid #000; padding: 2px 6px; height: 23px; vertical-align: middle; text-transform: uppercase; }
  .kew-nota { display: flex; margin-top: 12px; }
  .kew-nota .k { flex: none; width: 230px; padding-left: 26px; }
  .kew-nota p { margin: 0; line-height: 1.5; }
  .kew-nota p.d { padding-left: 14px; margin-bottom: 3px; }
  .kew-tt { display: flex; justify-content: space-between; padding: 0 5% 0 9%; margin-top: 18px; }
  .kew-tt > div { width: 40%; }
  .kew-ruang { height: 40px; }
  @page kew { size: A4 landscape; margin: 8mm; }
  @media print { .kew-surat { box-shadow: none; padding: 0; max-width: none; } }
</style>

<?php // Mod lihat: kalau URL ada ID, tunjuk surat KEW.PA-15; kalau tak, tunjuk borang isi/edit. ?>
<?php if ($idLihat): ?>
  <?php if (!$rekod): ?>
    <p class="kosong">Rekod tidak dijumpai.</p>
    <p class="noprint"><a class="btn-kecil" href="BORANGSEL.php">← Kembali</a></p>
  <?php else:
      // Pecahkan senarai kerja, kemaskan paparan kos dan kira baris minimum untuk surat.
      $senaraiB = senarai_b($rekod['jenis_selenggara']);
      $senaraiC = array_values(array_filter(array_map('trim', explode("\n", $rekod['butir_kerja'])), 'strlen'));
      $kosPapar = ($rekod['kos'] !== null && $rekod['kos'] !== '') ? number_format((float)$rekod['kos'], 2) : '';
      $nBaris   = max(5, count($senaraiB), count($senaraiC), 2);
  ?>
    <?php // Butang untuk edit rekod ini atau muat turun surat yang dipaparkan sebagai PDF. // ?>
    <div class="bar-alat">
      <a class="bar-btn" href="BORANGSEL.php?edit=<?= (int)$rekod['id'] ?>" title="Edit" aria-label="Edit">
        <img src="ASSETS/ICONS/EDIT.svg" alt=""><span class="bar-teks">Edit</span>
      </a>
      <button type="button" class="bar-btn" id="btnMuat" title="Muat Turun PDF" aria-label="Muat Turun">
        <img src="ASSETS/ICONS/DOWNLOAD.svg" alt=""><span class="bar-teks">Muat Turun</span>
      </button>
    </div>

    <?php // Mesej ni muncul selepas rekod baru berjaya disimpan. ?>
    <?php if (isset($_GET['baru'])): ?><div class="mesej ok noprint">Rekod berjaya disimpan. Surat KEW.PA-15 sedia di bawah.</div><?php endif; ?>

    <?php // Kepala surat dan ringkasan aset yang diselenggara. ?>
    <div class="kew-surat">
      <div class="kew-kod">KEW.PA-15</div>
      <div class="kew-judul">REKOD PENYELENGGARAAN ASET ALIH</div>

      <div class="kew-meta">
        <div class="kew-meta-kol">
          <div><b>Sub Kategori</b>: <span class="nilai"><?= h($rekod['sub_kategori']) ?></span></div>
          <div><b>Jenis</b>: <span class="nilai"><?= h($rekod['jenis']) ?></span></div>
        </div>
        <div class="kew-meta-kol">
          <div><b>No. Siri Pendaftaran</b>: <span class="nilai"><?= h($rekod['no_siri']) ?></span></div>
          <div><b>Lokasi</b>: <span class="nilai"><?= h($rekod['lokasi']) ?></span></div>
        </div>
      </div>

      <?php // Jadual rasmi KEW.PA-15; maklumat kerja diisi pada baris yang sepadan. ?>
      <table class="kew-jadual">
        <colgroup><col style="width:9.5%"><col style="width:11%"><col style="width:21.5%"><col style="width:18.5%"><col style="width:22%"><col style="width:7.3%"><col style="width:10.2%"></colgroup>
        <thead><tr>
          <th>(a)<br>Tarikh</th>
          <th>(b)<br>Jenis<br>Penyelenggaraan</th>
          <th>(c)<br>Butir-butir Kerja</th>
          <th>(d)<br>No. Pesanan Kerajaan/<br>No. Kontrak<br>dan Tarikh</th>
          <th>(e)<br>Nama Syarikat/<br>Jabatan Yang Menyelenggara</th>
          <th>(f)<br>Kos<br>(RM)</th>
          <th>(g)<br>Nama dan<br>Jawatan</th>
        </tr></thead>
        <tbody>
          <?php for ($i = 0; $i < $nBaris; $i++): ?>
            <tr>
              <td><?= $i === 0 ? h(tarikh_kew($rekod['tarikh'])) : '' ?></td>
              <td><?= h($senaraiB[$i] ?? '') ?></td>
              <td><?= h($senaraiC[$i] ?? '') ?></td>
              <td><?= $i === 0 ? h($rekod['no_pesanan']) : '' ?></td>
              <td><?= $i === 0 ? h($rekod['penyelenggara']) : '' ?></td>
              <td><?= $i === 0 ? h($kosPapar) : '' ?></td>
              <td><?= $i === 0 ? h($rekod['nama_pegawai']) : ($i === 1 ? h($rekod['jawatan_pegawai']) : '') ?></td>
            </tr>
          <?php endfor; ?>
        </tbody>
      </table>

      <?php // Nota ni terangkan maksud setiap ruangan dalam jadual rasmi. ?>
      <div class="kew-nota">
        <div class="k">Nota &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;:</div>
        <div>
          <p><b>a) Tarikh pembaikan/ penyelenggaraan yang telah dilakukan bagi Aset Alih berkenaan.</b></p>
          <p><b>b) Jenis Penyelenggaraan</b></p>
          <p class="d">Penyelenggaraan Pencegahan atau Penyelenggaraan Pembaikan</p>
          <p><b>c) Butir-butir kerja</b></p>
          <p class="d">Keterangan mengenai kerja-kerja pembaikan termasuk alat ganti yang dibeli.</p>
          <p><b>d) No. Pesanan Kerajaan/ No. Kontrak dan Tarikh</b></p>
          <p class="d">No. Rujukan Pesanan Kerajaan/ Nombor Kontrak berserta tarikh.</p>
          <p><b>e) Nama Syarikat/Jabatan yang menyelenggara</b></p>
          <p class="d">Nama syarikat atau Jabatan yang melaksanakan kerja-kerja penyelenggaraan.</p>
          <p><b>f) Kos</b></p>
          <p class="d">Kos alat ganti atau kos pembaikan atau kedua-duanya sekali.</p>
          <p><b>g) Nama dan Jawatan</b></p>
          <p class="d">Pegawai yang mengesahkan penyelenggaraan telah dilaksanakan.</p>
        </div>
      </div>

      <?php // Nama penyemak dan pengesah dicetak di bahagian tandatangan surat. ?>
      <div class="kew-tt">
        <div>
          <b>DISEMAK OLEH:</b>
          <div class="kew-ruang"></div>
          <b><?= h($PENYEMAK[0]) ?></b><br><?= h($PENYEMAK[1]) ?><br><?= h($PENYEMAK[2]) ?>
        </div>
        <div>
          <b>DISAHKAN OLEH:</b>
          <div class="kew-ruang"></div>
          <b><?= h($PENGESAH[0]) ?></b><br><?= h($PENGESAH[1]) ?><br><?= h($PENGESAH[2]) ?>
        </div>
      </div>
    </div>

    <p class="noprint" style="text-align:center"><a class="btn-kecil" href="BORANGSEL.php">← Rekod Baharu</a></p>

    <?php // Skrip PDF guna surat ni sebagai kandungan fail yang dimuat turun. ?>
    <?= skrip_pdf() ?>
    <script>
      // Hasilkan PDF A4 melintang terus supaya pengguna tak perlu pilih arahan cetak sendiri.
      document.getElementById('btnMuat').onclick = function () {
        muatTurunPdf(document.querySelector('.kew-surat'),
          'KEW.PA-15_<?= h(preg_replace('/[^A-Za-z0-9_-]/', '_', (string)$rekod['no_siri'])) ?>_<?= h($rekod['tarikh']) ?>', 1100, 'landscape');
      };
    </script>
  <?php endif; ?>

<?php else: ?>
  <?php // Mod borang: tajuk di bawah berubah ikut sama ada rekod baru atau rekod lama diedit. ?>
  <h1 class="tajuk">Rekod Penyelenggaraan Aset Alih</h1>
  <p class="subtajuk">KEW.PA-15 — <?= $idEdit ? 'Edit rekod' : 'isi borang, kemudian simpan untuk jana surat' ?></p>

  <?php // Paparkan mesej proses dan ralat semakan input kalau ada. ?>
  <?php if ($flash): ?><div class="mesej <?= h($flash['type']) ?>"><?= h($flash['msg']) ?></div><?php endif; ?>
  <?php foreach ($ralat as $msg): ?><div class="mesej err"><?= h($msg) ?></div><?php endforeach; ?>

  <?php // Borang utama kumpul butiran aset, servis, kos dan pegawai yang mengesahkan kerja. ?>
  <form method="post" class="borang-kotak" action="BORANGSEL.php<?= $idEdit ? '?edit=' . $idEdit : '' ?>">
    <?= csrf_field() ?>
    <div class="borang-kepala">ICT</div>
    <div class="borang-isi">
      <?php // Pilih No. Siri aset untuk auto-isi subkategori, jenis dan lokasi. ?>
      <label>No. Siri Pendaftaran (pilih aset untuk auto-isi)
        <input type="text" name="f[no_siri]" value="<?= h($d['no_siri']) ?>" maxlength="100" list="senaraiAset" autocomplete="off">
        <datalist id="senaraiAset">
          <?php foreach ($senaraiAset as $as): ?>
            <option value="<?= h($as['asset_id']) ?>"><?= h(trim(($as['sub_category'] ?? '') . ' — ' . ($as['staff_name'] ?? ''), ' —')) ?></option>
          <?php endforeach; ?>
        </datalist>
      </label>
      <label>Sub Kategori
        <input type="text" name="f[sub_kategori]" value="<?= h($d['sub_kategori']) ?>" maxlength="150">
      </label>
      <label>Jenis
        <input type="text" name="f[jenis]" value="<?= h($d['jenis']) ?>" maxlength="100" placeholder="cth: KOMPUTER">
      </label>
      <label>Lokasi
        <input type="text" name="f[lokasi]" value="<?= h($d['lokasi']) ?>" maxlength="150">
      </label>

      <?php // Ruangan tarikh servis dan nombor pesanan/kontrak. ?>
      <label>(a) Tarikh
        <input type="date" name="f[tarikh]" value="<?= h($d['tarikh']) ?>" required>
      </label>
      <label>(d) No. Pesanan Kerajaan / No. Kontrak dan Tarikh
        <input type="text" name="f[no_pesanan]" value="<?= h($d['no_pesanan']) ?>" maxlength="150">
      </label>

      <?php // Checkbox ni benarkan lebih daripada satu jenis servis dipilih. ?>
      <div class="penuh">
        <span class="kew-ttl">(b) Jenis Penyelenggaraan (boleh pilih lebih daripada satu)</span>
        <div class="kew-semak">
          <?php foreach ($PILIHAN_B as $p): ?>
            <label><input type="checkbox" name="f[b][]" value="<?= h($p) ?>" <?= in_array($p, $d['b'], true) ? 'checked' : '' ?>> <?= h($p) ?></label>
          <?php endforeach; ?>
        </div>
      </div>

      <?php // Checkbox ni benarkan beberapa butiran kerja dipilih sekali gus. ?>
      <div class="penuh">
        <span class="kew-ttl">(c) Butir-butir Kerja (boleh pilih lebih daripada satu)</span>
        <div class="kew-semak">
          <?php foreach ($PILIHAN_C as $p): ?>
            <label><input type="checkbox" name="f[c][]" value="<?= h($p) ?>" <?= in_array($p, $d['c'], true) ? 'checked' : '' ?>> <?= h($p) ?></label>
          <?php endforeach; ?>
        </div>
      </div>

      <?php // Pilih BTM atau masukkan nama syarikat/jabatan lain yang buat kerja. ?>
      <label>(e) Nama Syarikat / Jabatan yang Menyelenggara
        <select name="f[e]" id="pilihE">
          <option value="tetap" <?= $d['e'] === 'tetap' ? 'selected' : '' ?>><?= h($BTM) ?></option>
          <option value="lain" <?= $d['e'] === 'lain' ? 'selected' : '' ?>>Lain-lain...</option>
        </select>
      </label>
      <label id="kotakLain" hidden>Nama Syarikat / Jabatan lain
        <input type="text" name="f[e_lain]" value="<?= h($d['e_lain']) ?>" maxlength="150">
      </label>

     <?php // Masukkan kos dan nama/jawatan pegawai untuk rekod surat. ?>
      <label>(f) Kos (RM)
        <input type="text" name="f[kos]" value="<?= h($d['kos']) ?>" inputmode="decimal">
      </label>
      <label>(g) Nama Pegawai
        <input type="text" name="f[nama]" value="<?= h($d['nama']) ?>" maxlength="150" required>
      </label>
      <label>(g) Jawatan
        <input type="text" name="f[jawatan]" value="<?= h($d['jawatan']) ?>" maxlength="150">
      </label>
    </div>
    <?php // Simpan rekod atau batal edit dan kembali ke surat asal. ?>
    <div class="borang-aksi">
      <button type="submit" name="simpan" class="btn">Simpan &amp; Jana Surat</button>
      <?php if ($idEdit): ?><a class="btn btn-abu" href="BORANGSEL.php?lihat=<?= $idEdit ?>">Batal</a><?php endif; ?>
    </div>
  </form>

  <?php
    // $asetMap mudahkan carian aset ikut No. Siri; $terkini ambil 15 rekod penyelenggaraan paling baru.
    $asetMap = array_column($senaraiAset, null, 'asset_id');
    $terkini = mysqli_fetch_all(mysqli_query($conn,
        "SELECT id, tarikh, no_siri, sub_kategori, jenis_selenggara FROM rekod_selenggara ORDER BY id DESC LIMIT 15"), MYSQLI_ASSOC);
  ?>
  <?php // Jadual bawah tunjuk rekod lama dengan pautan untuk lihat, edit atau padam setiap satu. ?>
  <h2 style="font-size:15px;margin:28px 0 10px">Rekod Terdahulu</h2>
  <div class="jadual-bungkus" style="max-width:760px">
    <?php if (!$terkini): ?>
      <div class="kosong">Belum ada rekod.</div>
    <?php else: ?>
      <table class="jadual">
        <tr><th>Tarikh</th><th>No. Siri</th><th>Sub Kategori</th><th>Jenis</th><th>Tindakan</th></tr>
        <?php // $rk ialah satu rekod lama; pautan No. Siri muncul kalau aset itu masih berdaftar.
        foreach ($terkini as $rk): ?>
          <tr>
            <td><?= h(tarikh_kew($rk['tarikh'])) ?></td>
            <td><?php if (isset($asetMap[$rk['no_siri']])): ?><a href="ASETLIHAT.php?id=<?= urlencode($rk['no_siri']) ?>" title="Maklumat aset dan sejarah"><?= h($rk['no_siri']) ?></a><?php else: ?><?= h($rk['no_siri']) ?><?php endif; ?></td>
            <td><?= h($rk['sub_kategori']) ?></td>
            <td><?= h(implode(', ', senarai_b($rk['jenis_selenggara']))) ?></td>
            <td style="white-space:nowrap">
              <a href="BORANGSEL.php?lihat=<?= (int)$rk['id'] ?>">Lihat</a> ·
              <form method="post" style="display:inline;margin:0" onsubmit="return confirm('Padam rekod ini? Tindakan ini tidak boleh dibatalkan.')">
                <?= csrf_field() ?>
                <button type="submit" name="padam_rekod" value="<?= (int)$rk['id'] ?>" style="background:none;border:0;padding:0;cursor:pointer;font:inherit;color:#b3261e">Padam</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </table>
    <?php endif; ?>
  </div>

  <script>
    // $pilihE ialah dropdown BTM/syarikat lain; $kotakLain ialah input nama yang hanya perlu untuk pilihan lain.
    const pilihE = document.getElementById('pilihE'), kotakLain = document.getElementById('kotakLain');
    // togol() tunjuk input tambahan dan jadikan wajib hanya bila pilihan 'Lain-lain' dipilih.
    const togol = () => {
      const lain = pilihE.value === 'lain';
      kotakLain.hidden = !lain;
      kotakLain.querySelector('input').required = lain;
    };
    pilihE.onchange = togol; togol();
  </script>

  <script>
    // Bila No. Siri dikenali, cari rekod dalam $aset dan isi medan borang daripada butiran aset itu.
    (function () {
      // $aset ialah peta data aset ikut No. Siri; pemboleh ubah bawah rujuk input yang akan diisi.
      var aset = <?= json_encode((object)array_column($senaraiAset, null, 'asset_id'), JSON_UNESCAPED_UNICODE) ?>;
      var noSiri = document.querySelector('[name="f[no_siri]"]');
      var sub    = document.querySelector('[name="f[sub_kategori]"]');
      var jenis  = document.querySelector('[name="f[jenis]"]');
      var lokasi = document.querySelector('[name="f[lokasi]"]');
      // isi() cari aset ikut teks No. Siri semasa dan kemas kini medan yang berkaitan.
      function isi() {
        var a = aset[noSiri.value.trim()];
        if (!a) return;
        sub.value    = a.staff_name || '';
        jenis.value  = (a.sub_category || '').toUpperCase();
        lokasi.value = a.location || '';
      }
      noSiri.addEventListener('input', isi);
      noSiri.addEventListener('change', isi);
    })();
  </script>
<?php endif; ?>
<?php include("INCLUDES/FOOTER.php"); ?>
