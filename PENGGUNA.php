<?php
include("INCLUDES/DB.PHP");
login_admin();

$tajuk = "Staf & Admin";
$aktif = "pengguna";
$ralatAdmin = '';
$jabatan = senarai_jabatan($conn, true);

if (!mysqli_query($conn, "CREATE TABLE IF NOT EXISTS ict_admin_profiles (
    member_id INT NOT NULL PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    department_id INT NOT NULL,
    profile_image VARCHAR(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")) {
    error_log('Gagal menyediakan jadual profil admin: ' . mysqli_error($conn));
    http_response_code(500);
    exit('Maklumat profil admin tidak dapat disediakan. Sila semak sambungan database.');
}

$ralatPadam = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['padam_admin'])) {
    csrf_check();
    $memberIdPadam = filter_var($_POST['member_id'] ?? null, FILTER_VALIDATE_INT);
    $memberIdSemasa = (int)($_SESSION['member_id'] ?? 0);

    if (!$memberIdPadam || $memberIdPadam < 1) {
        $ralatPadam = 'Akaun admin yang dipilih tidak sah.';
    } elseif ($memberIdPadam === $memberIdSemasa) {
        $ralatPadam = 'Anda tidak boleh memadam akaun admin sendiri.';
    } else {
        $transaksiPadam = false;
        try {
            $conn->begin_transaction();
            $transaksiPadam = true;
            $adminTerkunci = mysqli_query($conn, "SELECT member_id FROM ict_members FOR UPDATE");
            if (!$adminTerkunci) throw new RuntimeException('Gagal mengunci senarai admin.');

            if (mysqli_num_rows($adminTerkunci) <= 1) {
                $conn->rollback();
                $transaksiPadam = false;
                $ralatPadam = 'Admin terakhir tidak boleh dipadam.';
            } else {
                $semakPadam = mysqli_prepare($conn, "SELECT member_id FROM ict_members WHERE member_id = ? FOR UPDATE");
                mysqli_stmt_bind_param($semakPadam, "i", $memberIdPadam);
                mysqli_stmt_execute($semakPadam);
                if (!mysqli_fetch_assoc(mysqli_stmt_get_result($semakPadam))) {
                    $conn->rollback();
                    $transaksiPadam = false;
                    $ralatPadam = 'Akaun admin itu tidak dijumpai.';
                } else {
                    $gambarProfil = null;
                    $ambilGambar = mysqli_prepare($conn, "SELECT profile_image FROM ict_admin_profiles WHERE member_id = ? FOR UPDATE");
                    mysqli_stmt_bind_param($ambilGambar, "i", $memberIdPadam);
                    mysqli_stmt_execute($ambilGambar);
                    $profilPadam = mysqli_fetch_assoc(mysqli_stmt_get_result($ambilGambar));
                    if ($profilPadam) $gambarProfil = $profilPadam['profile_image'];

                    $padamProfil = mysqli_prepare($conn, "DELETE FROM ict_admin_profiles WHERE member_id = ?");
                    mysqli_stmt_bind_param($padamProfil, "i", $memberIdPadam);
                    mysqli_stmt_execute($padamProfil);

                    $padamNotifikasi = mysqli_prepare($conn, "DELETE FROM notification WHERE member_id = ?");
                    mysqli_stmt_bind_param($padamNotifikasi, "i", $memberIdPadam);
                    mysqli_stmt_execute($padamNotifikasi);

                    $padamAdmin = mysqli_prepare($conn, "DELETE FROM ict_members WHERE member_id = ?");
                    mysqli_stmt_bind_param($padamAdmin, "i", $memberIdPadam);
                    mysqli_stmt_execute($padamAdmin);
                    if (mysqli_stmt_affected_rows($padamAdmin) !== 1) {
                        throw new RuntimeException('Rekod admin tidak berjaya dipadam.');
                    }

                    $conn->commit();
                    $transaksiPadam = false;
                    firebase_delete_record('ict_members', (string)$memberIdPadam);
                    firebase_delete_record('ict_admin_profiles', (string)$memberIdPadam);
                    $namaGambarPadam = basename((string)$gambarProfil);
                    if (preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $namaGambarPadam)) {
                        $laluanGambarPadam = __DIR__ . '/UPLOADS/ADMIN_PROFILES/' . $namaGambarPadam;
                        if (is_file($laluanGambarPadam) && !unlink($laluanGambarPadam)) {
                            error_log('Gagal memadam fail gambar profil admin yang sudah dipadam.');
                        }
                    }
                    flash_set('ok', 'Akaun admin dan profilnya berjaya dipadam daripada database.');
                    header("Location: PENGGUNA.php");
                    exit();
                }
            }
        } catch (Throwable $e) {
            if ($transaksiPadam) $conn->rollback();
            error_log('Gagal memadam akaun admin: ' . $e->getMessage());
            $ralatPadam = 'Akaun admin tidak dapat dipadam. Semak sambungan database.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_admin'])) {
    csrf_check();
    $adminName = mb_substr(trim((string)($_POST['admin_name'] ?? '')), 0, 150);
    $adminDepartment = (int)($_POST['admin_department'] ?? 0);
    $adminEmail = trim((string)($_POST['admin_email'] ?? ''));
    $adminUsername = mb_substr(trim((string)($_POST['admin_username'] ?? '')), 0, 100);
    $adminPassword = (string)($_POST['admin_password'] ?? '');
    $sahkanPassword = (string)($_POST['sahkan_password'] ?? '');

    if ($adminName === '' || $adminDepartment < 1 || $adminEmail === '' || $adminUsername === '' || $adminPassword === '' || $sahkanPassword === '') {
        $ralatAdmin = 'Sila isi semua ruangan wajib untuk akaun admin.';
    } elseif (!array_key_exists($adminDepartment, $jabatan)) {
        $ralatAdmin = 'Jabatan yang dipilih tidak sah.';
    } elseif (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
        $ralatAdmin = 'Alamat email admin tidak sah.';
    } elseif (mb_strlen($adminUsername) < 3) {
        $ralatAdmin = 'Username mesti sekurang-kurangnya 3 aksara.';
    } elseif (strlen($adminPassword) < 12) {
        $ralatAdmin = 'Kata laluan mesti sekurang-kurangnya 12 aksara.';
    } elseif (!hash_equals($adminPassword, $sahkanPassword)) {
        $ralatAdmin = 'Pengesahan kata laluan tidak sepadan.';
    } elseif (!kata_laluan_boleh_hash($conn)) {
        $ralatAdmin = 'Lajur kata laluan database tidak menyokong simpanan hash yang selamat.';
    } else {
        $semakAdmin = mysqli_prepare($conn, "SELECT member_id FROM ict_members WHERE username = ? LIMIT 1");
        mysqli_stmt_bind_param($semakAdmin, "s", $adminUsername);
        mysqli_stmt_execute($semakAdmin);
        if (mysqli_fetch_assoc(mysqli_stmt_get_result($semakAdmin))) {
            $ralatAdmin = 'Username admin itu sudah digunakan.';
        } else {
            $upload = $_FILES['gambar_admin'] ?? null;
            $profileImage = null;
            $savedImage = null;
            if ($upload && $upload['error'] !== UPLOAD_ERR_NO_FILE) {
                if ($upload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
                    $ralatAdmin = 'Gambar admin tidak dapat dimuat naik.';
                } elseif ((int)$upload['size'] > 3 * 1024 * 1024) {
                    $ralatAdmin = 'Saiz gambar maksimum ialah 3 MB.';
                } else {
                    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
                    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                    if (!isset($extensions[$mime]) || getimagesize($upload['tmp_name']) === false) {
                        $ralatAdmin = 'Gambar mesti dalam format JPG, PNG atau WEBP yang sah.';
                    } else {
                        $folderGambar = __DIR__ . '/UPLOADS/ADMIN_PROFILES';
                        if (!is_dir($folderGambar) && !mkdir($folderGambar, 0755, true) && !is_dir($folderGambar)) {
                            $ralatAdmin = 'Folder simpanan gambar admin tidak dapat disediakan.';
                        } else {
                            $namaFail = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
                            $savedImage = $folderGambar . '/' . $namaFail;
                            if (!move_uploaded_file($upload['tmp_name'], $savedImage)) {
                                $ralatAdmin = 'Gambar admin gagal disimpan.';
                                $savedImage = null;
                            } else {
                                $profileImage = 'UPLOADS/ADMIN_PROFILES/' . $namaFail;
                            }
                        }
                    }
                }
            }

            if ($ralatAdmin === '') {
                try {
                    $hashPassword = password_hash($adminPassword, PASSWORD_DEFAULT);
                    $conn->begin_transaction();
                    $tambahAdmin = mysqli_prepare($conn, "INSERT INTO ict_members (username, pass_username, email, pass_email) VALUES (?, ?, ?, '')");
                    mysqli_stmt_bind_param($tambahAdmin, "sss", $adminUsername, $hashPassword, $adminEmail);
                    mysqli_stmt_execute($tambahAdmin);
                    $memberId = (int)mysqli_insert_id($conn);

                    $tambahProfil = mysqli_prepare($conn, "INSERT INTO ict_admin_profiles (member_id, full_name, department_id, profile_image) VALUES (?, ?, ?, ?)");
                    mysqli_stmt_bind_param($tambahProfil, "isis", $memberId, $adminName, $adminDepartment, $profileImage);
                    mysqli_stmt_execute($tambahProfil);
                    $conn->commit();
                    firebase_sync_record('ict_members', (string)$memberId, [
                        'member_id' => $memberId,
                        'username' => $adminUsername,
                        'email' => $adminEmail
                    ]);
                    firebase_sync_record('ict_admin_profiles', (string)$memberId, [
                        'member_id' => $memberId,
                        'full_name' => $adminName,
                        'department_id' => $adminDepartment,
                        'profile_image' => $profileImage
                    ]);
                    flash_set('ok', 'Akaun admin berjaya ditambah dan disimpan dalam database.');
                    header("Location: PENGGUNA.php");
                    exit();
                } catch (Throwable $e) {
                    $conn->rollback();
                    if ($savedImage !== null && is_file($savedImage)) unlink($savedImage);
                    error_log('Gagal tambah akaun admin: ' . $e->getMessage());
                    $ralatAdmin = 'Akaun admin tidak dapat ditambah. Semak username, email dan sambungan database.';
                }
            }
        }
    }
}
$flash = flash_get();

$filterJabatan = trim((string)($_GET['jabatan'] ?? ''));
if ($filterJabatan !== '' && !array_key_exists($filterJabatan, $jabatan)) $filterJabatan = '';
$carian = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);

$admins = [];
$resAdmin = mysqli_query($conn, "SELECT m.member_id, m.username, m.email, p.full_name, p.department_id,
                                        p.profile_image, d.name AS department_name
                                 FROM ict_members m
                                 LEFT JOIN ict_admin_profiles p ON p.member_id = m.member_id
                                 LEFT JOIN department d ON d.department_id = p.department_id
                                 ORDER BY m.username LIMIT 500");
if (!$resAdmin) {
    error_log('Gagal mendapatkan senarai admin: ' . mysqli_error($conn));
    http_response_code(500);
    exit('Senarai admin tidak dapat dimuatkan. Sila semak sambungan database.');
}
$admins = mysqli_fetch_all($resAdmin, MYSQLI_ASSOC);

$adaIdJabatanStaf = ada_lajur($conn, 'staff', 'department_id');
$adaNamaJabatanStaf = ada_lajur($conn, 'staff', 'department_name');
$adaStatusStaf = ada_lajur($conn, 'staff', 'is_active');
$statusSelect = $adaStatusStaf ? ', s.is_active' : '';
$jabatanStafSelect = [];
if ($adaNamaJabatanStaf) $jabatanStafSelect[] = "NULLIF(TRIM(s.department_name), '')";
if ($adaIdJabatanStaf && $departmentId && $departmentName) {
    $jabatanStafSelect[] = "sd.`$departmentName`";
}
if ($adaIdJabatanStaf && !$departmentName) {
    $jabatanStafSelect[] = "CAST(NULLIF(s.department_id, 0) AS CHAR)";
}
if ($departmentName) {
    $jabatanStafSelect[] = "GROUP_CONCAT(DISTINCT ad.`$departmentName` ORDER BY ad.`$departmentName` SEPARATOR ', ')";
} elseif (ada_lajur($conn, 'assets', 'department_id')) {
    $jabatanStafSelect[] = "GROUP_CONCAT(DISTINCT a.department_id ORDER BY a.department_id SEPARATOR ', ')";
}
$namaSelect = $jabatanStafSelect ? 'COALESCE(' . implode(', ', $jabatanStafSelect) . ')' : "'Belum dikaitkan'";

$sqlStaf = "SELECT s.staff_id, s.name$statusSelect, $namaSelect AS jabatan
            FROM staff s
            LEFT JOIN assets a ON a.custodian_staff_id = s.staff_id
            LEFT JOIN department ad ON ad.`$departmentId` = a.department_id";
if ($adaIdJabatanStaf && $departmentId && $departmentName) {
    $sqlStaf .= " LEFT JOIN department sd ON sd.`$departmentId` = s.department_id";
}
$where = [];
$types = '';
$params = [];
if ($filterJabatan !== '') {
    $jabatanFilter = [];
    if ($adaIdJabatanStaf) {
        $jabatanFilter[] = 's.department_id = ?';
        $types .= 's';
        $params[] = $filterJabatan;
    }
    if ($adaNamaJabatanStaf && isset($jabatan[$filterJabatan])) {
        $jabatanFilter[] = 's.department_name = ?';
        $types .= 's';
        $params[] = $jabatan[$filterJabatan];
    }
    if (ada_lajur($conn, 'assets', 'department_id')) {
        $assetFilter = 'a.department_id = ?';
        if ($adaIdJabatanStaf) $assetFilter = '(NULLIF(s.department_id, 0) IS NULL AND ' . $assetFilter . ')';
        elseif ($adaNamaJabatanStaf) $assetFilter = "((s.department_name IS NULL OR TRIM(s.department_name) = '') AND " . $assetFilter . ')';
        $jabatanFilter[] = $assetFilter;
        $types .= 's';
        $params[] = $filterJabatan;
    }
    if ($jabatanFilter) $where[] = '(' . implode(' OR ', $jabatanFilter) . ')';
}
if ($carian !== '') {
    $where[] = "(s.name LIKE ? OR CAST(s.staff_id AS CHAR) LIKE ?)";
    $like = '%' . addcslashes($carian, '%_\\') . '%';
    $types .= 'ss';
    $params[] = $like;
    $params[] = $like;
}
if ($where) $sqlStaf .= ' WHERE ' . implode(' AND ', $where);
$sqlStaf .= " GROUP BY s.staff_id, s.name"
    . ($adaIdJabatanStaf ? ', s.department_id' : '')
    . ($adaNamaJabatanStaf ? ', s.department_name' : '')
    . ($adaStatusStaf ? ', s.is_active' : '')
    . " ORDER BY s.name LIMIT 1000";

$stmtStaf = mysqli_prepare($conn, $sqlStaf);
if ($types !== '') mysqli_stmt_bind_param($stmtStaf, $types, ...$params);
mysqli_stmt_execute($stmtStaf);
$staf = mysqli_fetch_all(mysqli_stmt_get_result($stmtStaf), MYSQLI_ASSOC);

include("INCLUDES/HEADER.PHP");
?>
<style>
  .pengguna-wrap { max-width: 1100px; margin: 0 auto; }
  .pengguna-panel { background: rgba(255,255,255,.9); border: 1px solid #fff; border-radius: 16px; box-shadow: 0 8px 26px rgba(101,0,21,.12); overflow: hidden; margin: 0 0 24px; }
  .pengguna-panel h2 { margin: 0; padding: 17px 20px; font-size: 16px; border-bottom: 1px solid #eadfdb; }
  .pengguna-cari { display: flex; flex-wrap: wrap; align-items: end; gap: 12px; padding: 16px 20px; }
  .pengguna-cari label { display: grid; gap: 6px; min-width: 180px; flex: 1; font-size: 12px; font-weight: 600; }
  .pengguna-cari input, .pengguna-cari select { width: 100%; min-height: 40px; border: 1px solid #cdbfc0; border-radius: 8px; padding: 8px 10px; background: #fff; font: inherit; }
  .pengguna-cari button { min-height: 40px; border: 0; border-radius: 8px; padding: 8px 16px; background: #650015; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
  .pengguna-cari .pengguna-reset { min-height: 40px; display: inline-flex; align-items: center; justify-content: center; box-sizing: border-box; border-radius: 8px; padding: 8px 16px; background: #650015; color: #fff; font: inherit; font-weight: 700; text-decoration: none; }
  .pengguna-cari .pengguna-reset:hover { background: #7a1028; }
  .pengguna-table { width: 100%; border-collapse: collapse; font-size: 12px; }
  .pengguna-table th, .pengguna-table td { text-align: left; padding: 12px 16px; border-top: 1px solid #eee5e2; }
  .pengguna-table th { background: #faf5f3; color: #625456; font-size: 10px; text-transform: uppercase; letter-spacing: .05em; }
  .pengguna-kosong { padding: 20px; color: #76696a; font-size: 13px; }
  .pengguna-status { display: inline-block; border-radius: 99px; padding: 4px 9px; background: #dff3e5; color: #17633a; font-size: 10px; font-weight: 700; }
  .pengguna-status.tidak-aktif { background: #f8d9de; color: #8b0f26; }
  .admin-profiles { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 18px; padding: 20px; }
  .admin-profile { min-width: 0; min-height: 104px; padding: 12px; border: 1px solid #eee5e2; border-radius: 13px; background: #fff; display: flex; align-items: center; gap: 14px; text-align: left; }
  .admin-photo { width: 80px; height: 80px; flex: 0 0 80px; overflow: hidden; border-radius: 10px; background: #f8efeb; display: grid; place-items: center; }
  .admin-photo img { width: 100%; height: 100%; object-fit: cover; }
  .admin-photo svg { width: 38px; height: 38px; color: #650015; }
  .admin-profile-info { display: grid; gap: 4px; min-width: 0; }
  .admin-profile h3 { margin: 0; font-size: 14px; }
  .admin-profile small { color: #76696a; font-size: 11px; }
  .admin-detail-box { margin: 0 20px 16px; overflow-x: auto; border: 1px solid #eee5e2; border-radius: 12px; background: #fff; }
  .admin-detail-heading { padding: 13px 16px; border-bottom: 1px solid #eee5e2; font-size: 13px; font-weight: 700; }
  .admin-detail-table { width: 100%; border-collapse: collapse; font-size: 12px; }
  .admin-detail-table th, .admin-detail-table td { padding: 11px 14px; border-bottom: 1px solid #f0e8e5; text-align: left; }
  .admin-detail-table th { background: #faf5f3; font-size: 10px; text-transform: uppercase; }
  .admin-detail-table tr:last-child td { border-bottom: 0; }
  .admin-delete-form { margin: 0; }
  .admin-delete-button { min-height: 34px; border: 0; border-radius: 7px; padding: 7px 12px; background: #8b0f26; color: #fff; font: inherit; font-size: 11px; font-weight: 700; cursor: pointer; }
  .admin-delete-button:hover { background: #650015; }
  .admin-delete-protected { color: #76696a; font-size: 11px; }
  .admin-action { padding: 0 20px 16px; }
  .admin-form { padding: 16px 20px; border-top: 1px solid #eadfdb; }
  .admin-form[hidden] { display: none; }
  .admin-form-grid { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 12px 16px; }
  .admin-form label { display: grid; gap: 6px; font-size: 12px; font-weight: 600; }
  .admin-form input, .admin-form select { width: 100%; min-height: 40px; border: 1px solid #cdbfc0; border-radius: 8px; padding: 8px 10px; background: #fff; font: inherit; }
  .admin-form .full { grid-column: 1 / -1; }
  .admin-form button { min-height: 42px; border: 0; border-radius: 8px; padding: 9px 18px; background: #650015; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
  .admin-password-wrap { position: relative; width: 100%; }
  .admin-password-wrap input { padding-right: 48px; }
  .admin-form .admin-password-toggle { position: absolute; top: 50%; right: 7px; transform: translateY(-50%); display: grid; place-items: center; width: 34px; min-height: 34px; padding: 5px; border-radius: 6px; background: transparent; color: #650015; }
  .admin-form .admin-password-toggle:hover { background: #f8efeb; }
  .admin-password-toggle svg { width: 20px; height: 20px; }
  .admin-password-toggle svg[hidden] { display: none; }
  .admin-status { display: inline-block; border-radius: 99px; padding: 5px 10px; background: #f8e8e5; color: #650015; font-size: 11px; font-weight: 700; }
  .admin-nota { margin: 0; padding: 0 20px 16px; color: #76696a; font-size: 11px; }
  @media(max-width:650px) { .admin-profiles { grid-template-columns: 1fr; } .admin-form-grid { grid-template-columns: 1fr; } .admin-form .full { grid-column: auto; } }
  @media(max-width:600px) { .pengguna-table th, .pengguna-table td { padding: 10px 9px; } }
</style>

<main class="pengguna-wrap">
  <h1 class="tajuk">Staf &amp; Admin</h1>
  <p class="subtajuk">Senarai Staf/Kakitangan Majlis Daerah Rompin.</p>

  <section class="pengguna-panel">
    <h2>Admin</h2>
    <?php if ($flash): ?><div class="mesej <?= h($flash['type']) ?>" style="margin:14px 20px 0"><?= h($flash['msg']) ?></div><?php endif; ?>
    <?php if ($ralatAdmin !== ''): ?><div class="mesej err" style="margin:14px 20px 0"><?= h($ralatAdmin) ?></div><?php endif; ?>
    <?php if ($ralatPadam !== ''): ?><div class="mesej err" style="margin:14px 20px 0"><?= h($ralatPadam) ?></div><?php endif; ?>
    <?php if (!$admins): ?>
      <div class="pengguna-kosong">Tiada akaun admin dijumpai.</div>
    <?php else: ?>
      <div class="admin-profiles">
        <?php foreach ($admins as $admin):
            $namaAdmin = trim((string)($admin['full_name'] ?? '')) ?: $admin['username'];
            $gambarAdmin = '';
            $namaGambar = basename((string)($admin['profile_image'] ?? ''));
            if (preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $namaGambar)
                && is_file(__DIR__ . '/UPLOADS/ADMIN_PROFILES/' . $namaGambar)) {
                $gambarAdmin = 'UPLOADS/ADMIN_PROFILES/' . $namaGambar;
            }
        ?>
          <article class="admin-profile">
            <div class="admin-photo">
              <?php if ($gambarAdmin): ?>
                <img src="<?= h($gambarAdmin) ?>" alt="Gambar profil <?= h($namaAdmin) ?>">
              <?php else: ?>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4.5 21a7.5 7.5 0 0 1 15 0"/></svg>
              <?php endif; ?>
            </div>
            <div class="admin-profile-info">
              <h3><?= h($namaAdmin) ?></h3>
              <small><?= h($admin['username']) ?></small>
            </div>
          </article>
        <?php endforeach; ?>
        <?php if (count($admins) === 1): ?>
          <article class="admin-profile">
            <div class="admin-photo">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4.5 21a7.5 7.5 0 0 1 15 0"/></svg>
            </div>
            <div class="admin-profile-info">
              <h3>Profil Admin Baharu</h3>
              <small>Tambah admin untuk melengkapkan profil ini</small>
            </div>
          </article>
        <?php endif; ?>
      </div>

      <div class="admin-detail-box">
        <div class="admin-detail-heading">Butiran Admin</div>
        <table class="admin-detail-table">
          <thead><tr><th>Nama</th><th>Dari Jabatan</th><th>Status</th><th>Tindakan</th></tr></thead>
          <tbody>
            <?php foreach ($admins as $admin): ?>
              <tr>
                <td><?= h(trim((string)($admin['full_name'] ?? '')) ?: $admin['username']) ?></td>
                <td><?= h($admin['department_name'] ?: 'Belum ditetapkan') ?></td>
                <td><span class="admin-status">Admin</span></td>
                <td>
                  <?php if ((int)$admin['member_id'] === (int)($_SESSION['member_id'] ?? 0)): ?>
                    <span class="admin-delete-protected">Akaun anda</span>
                  <?php else: ?>
                    <form method="post" class="admin-delete-form">
                      <?= csrf_field() ?>
                      <input type="hidden" name="member_id" value="<?= h($admin['member_id']) ?>">
                      <button type="submit" class="admin-delete-button" name="padam_admin" value="1">Padam</button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

    <div class="admin-action">
      <button type="button" class="btn" id="toggleAdminForm">Tambah Admin Baharu</button>
    </div>
    <form method="post" enctype="multipart/form-data" class="admin-form" id="adminForm" <?= $ralatAdmin === '' ? 'hidden' : '' ?>>
      <?= csrf_field() ?>
      <div class="admin-form-grid">
        <label>Nama penuh
          <input type="text" name="admin_name" value="<?= h($_POST['admin_name'] ?? '') ?>" maxlength="150" required>
        </label>
        <label>Dari jabatan mana
          <select name="admin_department" required>
            <option value="">Pilih jabatan</option>
            <?php foreach ($jabatan as $id => $nama): ?>
              <option value="<?= h($id) ?>" <?= (string)($_POST['admin_department'] ?? '') === (string)$id ? 'selected' : '' ?>><?= h($nama) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Email notifikasi
          <input type="email" name="admin_email" value="<?= h($_POST['admin_email'] ?? '') ?>" maxlength="100" autocomplete="email" required>
        </label>
        <label>Username admin
          <input type="text" name="admin_username" value="<?= h($_POST['admin_username'] ?? '') ?>" maxlength="100" autocomplete="username" required>
        </label>
        <label>Kata laluan (minimum 12 aksara)
          <div class="admin-password-wrap">
            <input id="adminPassword" type="password" name="admin_password" minlength="12" autocomplete="new-password" required>
            <button type="button" class="admin-password-toggle" aria-label="Papar kata laluan" aria-pressed="false" aria-controls="adminPassword">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/><path d="m3 3 18 18"/></svg>
            </button>
          </div>
        </label>
        <label>Sahkan kata laluan
          <div class="admin-password-wrap">
            <input id="confirmAdminPassword" type="password" name="sahkan_password" minlength="12" autocomplete="new-password" required>
            <button type="button" class="admin-password-toggle" aria-label="Papar kata laluan" aria-pressed="false" aria-controls="confirmAdminPassword">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/><path d="m3 3 18 18"/></svg>
            </button>
          </div>
        </label>
        <label class="full">Gambar admin (JPG, PNG atau WEBP, maksimum 3 MB)
          <input type="file" name="gambar_admin" accept="image/jpeg,image/png,image/webp">
        </label>
        <div><span>Status</span><br><span class="admin-status">Admin</span></div>
        <div class="full"><button type="submit" name="tambah_admin" value="1">Simpan Admin</button></div>
      </div>
    </form>
    <p class="admin-nota">Nama, jabatan, email dan gambar profil disimpan dalam database. Email admin berdaftar akan menerima notifikasi aduan.</p>
  </section>

  <section class="pengguna-panel">
    <h2>Staf</h2>
    <form method="get" class="pengguna-cari" role="search">
      <label for="jabatan">Jabatan
        <select name="jabatan" id="jabatan">
          <option value="">Semua jabatan</option>
          <?php foreach ($jabatan as $id => $nama): ?>
            <option value="<?= h($id) ?>" <?= (string)$filterJabatan === (string)$id ? 'selected' : '' ?>><?= h($nama) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label for="q">Cari nama / No. Pekerja
        <input type="search" name="q" id="q" value="<?= h($carian) ?>" placeholder="Masukkan nama atau nombor">
      </label>
      <button type="submit">Cari</button>
      <a class="pengguna-reset" href="PENGGUNA.php" aria-label="Reset carian staf dan jabatan">Reset</a>
    </form>

    <?php if (!$staf): ?>
      <div class="pengguna-kosong">Tiada staf sepadan dengan carian ini.</div>
    <?php else: ?>
      <div class="jadual-bungkus" style="border:0;padding:0">
        <table class="pengguna-table">
          <thead><tr><th>No. Pekerja</th><th>Nama Staf</th><th>Jabatan</th><?php if ($adaStatusStaf): ?><th>Status</th><?php endif; ?></tr></thead>
          <tbody>
            <?php foreach ($staf as $item): ?>
              <tr>
                <td><?= h($item['staff_id']) ?></td>
                <td><?= h($item['name']) ?></td>
                <td><?= h($item['jabatan'] ?: 'Belum dikaitkan dengan aset/jabatan') ?></td>
                <?php if ($adaStatusStaf): ?>
                  <td><span class="pengguna-status <?= empty($item['is_active']) ? 'tidak-aktif' : '' ?>"><?= empty($item['is_active']) ? 'Tidak aktif' : 'Aktif' ?></span></td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</main>
<script>
  document.querySelectorAll('.admin-delete-form').forEach(form => {
    form.addEventListener('submit', event => {
      if (!window.confirm('Pasti mahu padam akaun admin ini? Akaun ini tidak boleh log masuk selepas dipadam.')) {
        event.preventDefault();
      }
    });
  });

  document.querySelectorAll('.admin-password-toggle').forEach(button => {
    const passwordInput = document.getElementById(button.getAttribute('aria-controls'));
    const icons = button.querySelectorAll('svg');
    button.addEventListener('click', () => {
      const passwordVisible = passwordInput.type === 'password';
      passwordInput.type = passwordVisible ? 'text' : 'password';
      button.setAttribute('aria-pressed', String(passwordVisible));
      button.setAttribute('aria-label', passwordVisible ? 'Sembunyikan kata laluan' : 'Papar kata laluan');
      icons[0].hidden = passwordVisible;
      icons[1].hidden = !passwordVisible;
    });
  });

  const toggleAdminForm = document.getElementById('toggleAdminForm');
  const adminForm = document.getElementById('adminForm');
  toggleAdminForm.textContent = adminForm.hidden ? 'Tambah Admin Baharu' : 'Tutup Borang';
  toggleAdminForm.addEventListener('click', () => {
    adminForm.hidden = !adminForm.hidden;
    toggleAdminForm.textContent = adminForm.hidden ? 'Tambah Admin Baharu' : 'Tutup Borang';
    if (!adminForm.hidden) adminForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });
</script>
<?php include("INCLUDES/FOOTER.PHP"); ?>
