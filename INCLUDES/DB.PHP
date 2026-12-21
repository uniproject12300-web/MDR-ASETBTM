<?php
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

$conn = mysqli_connect("localhost", "root", "", "mdrict_assets");
if (!$conn) { die("Sambungan database gagal"); }
mysqli_set_charset($conn, "utf8mb4");

function firebase_request($method, $path, $data = null) {
    $baseUrl = 'https://mdrict-assets-default-rtdb.asia-southeast1.firebasedatabase.app';
    $url = rtrim($baseUrl, '/') . '/' . ltrim($path, '/') . '.json';
    $headers = ['Content-Type: application/json'];

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        if ($data !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data, JSON_UNESCAPED_UNICODE));
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $status >= 200 && $status < 300;
    }

    $options = [
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'timeout' => 10,
            'ignore_errors' => true,
        ],
    ];
    if ($data !== null) $options['http']['content'] = json_encode($data, JSON_UNESCAPED_UNICODE);
    $context = stream_context_create($options);
    $body = @file_get_contents($url, false, $context);
    return $body !== false;
}

function firebase_sync_record($table, $key, $record) {
    if (!is_string($table) || $table === '' || $key === null || $key === '') return false;
    $tablePath = rawurlencode($table);
    $keyPath = rawurlencode((string)$key);
    return firebase_request('PUT', $tablePath . '/' . $keyPath, $record);
}

function firebase_delete_record($table, $key) {
    if (!is_string($table) || $table === '' || $key === null || $key === '') return false;
    return firebase_request('DELETE', rawurlencode($table) . '/' . rawurlencode((string)$key));
}

// Read server environment first, then .htaccess as fallback for PHP built-in server.
if (!function_exists('mdr_env')) {
    function mdr_env($key) {
        $value = getenv($key);
        if ($value !== false && $value !== '') return $value;
        if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') return (string)$_SERVER[$key];
        if (isset($_SERVER['REDIRECT_' . $key]) && $_SERVER['REDIRECT_' . $key] !== '') return (string)$_SERVER['REDIRECT_' . $key];

        $htaccess = dirname(__DIR__) . '/.htaccess';
        if (is_file($htaccess)) {
            $lines = @file($htaccess, FILE_IGNORE_NEW_LINES);
            if ($lines) {
                foreach ($lines as $line) {
                    if (preg_match('/^\s*SetEnv\s+' . preg_quote($key, '/') . '\s+"([^"]*)"/', $line, $match)) {
                        return $match[1];
                    }
                }
            }
        }
        return '';
    }
}

// h() ni "cuci" teks sebelum masuk HTML, so input orang takkan jalan sebagai kod (anti XSS).
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// ambil() cari nilai pertama yg ada dlm $row, guna senarai nama column kat $keys. Takde satu pun, dia bagi $default.
function ambil($row, $keys, $default = '') {
    foreach ($keys as $k) {
        if (isset($row[$k]) && $row[$k] !== '') return $row[$k];
    }
    return $default;
}

// login_admin() check sesi admin. Kalau bukan admin, terus tendang ke page login.
function login_admin() {
    if (empty($_SESSION['is_admin'])) { header("Location: LOGIN.php"); exit(); }
}

// Senarai table yg dibenarkan je. Function database kat bawah cuma boleh guna table dlm list ni (keselamatan).
function jadual_dibenarkan() {
    return ['assets', 'aduan', 'penyelenggaraan', 'staff', 'department', 'notification', 'asset_categories'];
}

// jumlah() kira berapa banyak rekod dlm $jadual (kalau table tu dibenarkan).
function jumlah($conn, $jadual) {
    if (!in_array($jadual, jadual_dibenarkan(), true)) return 0;
    $r = mysqli_query($conn, "SELECT COUNT(*) AS n FROM `$jadual`");
    $row = $r ? mysqli_fetch_assoc($r) : null;
    return $row ? (int)$row['n'] : 0;
}

// semua() ambil rekod dari $jadual. $had = had maksimum rekod yg keluar.
function semua($conn, $jadual, $had = 200) {
    if (!in_array($jadual, jadual_dibenarkan(), true)) return [];
    $r = mysqli_query($conn, "SELECT * FROM `$jadual` ORDER BY 1 DESC LIMIT " . (int)$had);
    return $r ? mysqli_fetch_all($r, MYSQLI_ASSOC) : [];
}

// ada_lajur() check column $lajur tu betul² wujud ke dlm $jadual.
function ada_lajur($conn, $jadual, $lajur) {
    if (!in_array($jadual, jadual_dibenarkan(), true)) return false;
    $r = mysqli_query($conn, "SHOW COLUMNS FROM `$jadual` LIKE '" . mysqli_real_escape_string($conn, $lajur) . "'");
    return $r && mysqli_num_rows($r) > 0;
}

// lajur_id() bagi nama column pertama dlm table. Biasanya column ni la ID rekod.
function lajur_id($conn, $jadual) {
    if (!in_array($jadual, jadual_dibenarkan(), true)) return null;
    $r = mysqli_query($conn, "SELECT * FROM `$jadual` LIMIT 0");
    return $r ? $r->fetch_fields()[0]->name : null;
}

// lajur_pertama() cuba nama dlm $senarai satu-satu, jumpa yg pertama ada terus return.
function lajur_pertama($conn, $jadual, $senarai) {
    foreach ($senarai as $c) {
        if (ada_lajur($conn, $jadual, $c)) return $c;
    }
    return null;
}

// nama_baris() cari medan nama yg biasa. Kalau takde, ambil nilai dlm baris tu sebagai backup.
function nama_baris($row) {
    $n = ambil($row, ['category_name', 'sub_category', 'kategori', 'department_name', 'nama', 'name'], '');
    if ($n !== '') return $n;
    $v = array_values($row);
    return $v[1] ?? ($v[0] ?? '');
}

// senarai_jabatan() buat list pilihan jabatan. Kalau $semua=false, jabatan yg belum ada aset dia sorok.
function senarai_jabatan($conn, $semua = false) {
    $idcol = lajur_id($conn, 'department');
    if (!$idcol) return [];

    if (!$semua && ada_lajur($conn, 'assets', 'department_id')) {
        $sql = "SELECT d.* FROM department d
                WHERE EXISTS (SELECT 1 FROM assets a WHERE a.department_id = d.`$idcol`)
                ORDER BY 1";
    } else {
        $sql = "SELECT * FROM department ORDER BY 1";
    }
    $r = mysqli_query($conn, $sql);
    $baris = $r ? mysqli_fetch_all($r, MYSQLI_ASSOC) : [];

    $hasil = [];
    foreach ($baris as $d) {
        $id = $d[$idcol];
        $hasil[$id] = ambil($d, ['department_name', 'nama', 'name'], 'Jabatan ' . $id);
    }
    return $hasil;
}

// Ambil aduan terbaru + nama staf, untuk paparan aktiviti kat dashboard.
function aktiviti_terkini($conn, $had = 5) {
    $idcol = lajur_id($conn, 'aduan');
    if (!$idcol) return [];
    $susun = ada_lajur($conn, 'aduan', 'created_at') ? 'created_at' : $idcol;
    $had   = (int)$had;

    if (ada_lajur($conn, 'aduan', 'staff_id')) {
        $sql = "SELECT a.*, s.name AS nama_staf
                FROM aduan a LEFT JOIN staff s ON s.staff_id = a.staff_id
                ORDER BY a.`$susun` DESC LIMIT $had";
    } else {
        $sql = "SELECT a.*, NULL AS nama_staf FROM aduan a ORDER BY a.`$susun` DESC LIMIT $had";
    }
    $r = mysqli_query($conn, $sql);
    return $r ? mysqli_fetch_all($r, MYSQLI_ASSOC) : [];
}

// Tukar masa dari database jadi ayat yg senang baca, macam "5 minit lalu" atau "2 hari lalu".
function recent_activity($tarikh) {
    if (!$tarikh) return '';
    $t = strtotime($tarikh);
    if (!$t) return '';
    $s = time() - $t;
    if ($s < 60)     return 'baru sebentar tadi';
    if ($s < 3600)   return floor($s / 60) . ' minit lalu';
    if ($s < 86400)  return floor($s / 3600) . ' jam lalu';
    if ($s < 604800) return floor($s / 86400) . ' hari lalu';
    return date('d/m/Y', $t);
}

// Ambil 2 huruf awal dari nama, nak letak kat avatar kecik tu.
function inisial($nama) {
    $perkataan = preg_split('/\s+/', trim((string)$nama));
    $huruf = '';
    foreach (array_slice($perkataan, 0, 2) as $p) {
        $huruf .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $huruf !== '' ? $huruf : '?';
}

// Pilih warna badge ikut status aduan (hijau, oren, merah, kelabu).
function kelas_status($status) {
    $s = strtolower((string)$status);
    if ($s === '') return 'lencana-kelabu';
    if (strpos($s, 'selesai') !== false || strpos($s, 'selenggara') !== false) return 'lencana-hijau';
    if (strpos($s, 'proses') !== false) return 'lencana-oren';
    if (strpos($s, 'baru') !== false) return 'lencana-merah';
    return 'lencana-kelabu';
}

// Tukar bulan format YYYY-MM jadi nama bulan Bahasa Melayu (contoh: 2026-03 jadi Mac 2026).
function nama_bulan($ym) {
    $bulan = ['', 'Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];
    [$tahun, $b] = array_pad(explode('-', $ym), 2, '01');
    return ($bulan[(int)$b] ?? '') . ' ' . $tahun;
}

// Kira aduan dlm $bulan. Kalau $selesai=true, kira yg dah selesai je. Return null kalau column takde.
function aduan_bulan($conn, $bulan, $selesai = false) {
    try {
        $tarikh = $selesai
            ? lajur_pertama($conn, 'aduan', ['updated_at', 'created_at', 'tarikh'])
            : lajur_pertama($conn, 'aduan', ['created_at', 'tarikh', 'tarikh_aduan']);
        if (!$tarikh) return null;

        $sql = "SELECT COUNT(*) AS n FROM aduan WHERE DATE_FORMAT(`$tarikh`, '%Y-%m') = ?";
        if ($selesai) {
            $status = lajur_pertama($conn, 'aduan', ['status', 'status_aduan']);
            if (!$status) return null;
            $sql .= " AND LOWER(`$status`) IN ('selesai','diselenggara','telah diselenggara','completed','closed','done','resolved')";
        }
        $st = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($st, "s", $bulan);
        mysqli_stmt_execute($st);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
        return (int)$row['n'];
    } catch (Throwable $e) {
        return null;
    }
}

// Bahagian notifikasi: simpan status dah baca ke belum, untuk setiap aduan & setiap admin.

// Buat table status baca kalau belum ada, supaya notifikasi boleh track ikut admin masing².
function sedia_dibaca($conn) {
    static $siap = false;
    if ($siap) return;
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS aduan_dibaca (
        member_id INT NOT NULL,
        aduan_id VARCHAR(64) COLLATE utf8mb4_unicode_ci NOT NULL,
        dibaca_pada DATETIME DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (member_id, aduan_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $siap = true;
}

// Ambil aduan terbaru + status baca (0/1) untuk admin yg ID dia kita bagi.
function notif_aduan($conn, $memberId, $had = 8) {
    try {
        sedia_dibaca($conn);
        $idcol = lajur_id($conn, 'aduan');
        if (!$idcol) return [];
        $susun   = ada_lajur($conn, 'aduan', 'created_at') ? 'created_at' : $idcol;
        $adaStaf = ada_lajur($conn, 'aduan', 'staff_id');
        $had     = (int)$had;

        $sql = "SELECT a.*, " . ($adaStaf ? "s.name" : "NULL") . " AS nama_staf,
                       (d.aduan_id IS NOT NULL) AS sudah_baca
                FROM aduan a "
             . ($adaStaf ? "LEFT JOIN staff s ON s.staff_id = a.staff_id " : "")
             . "LEFT JOIN aduan_dibaca d ON d.member_id = ? AND d.aduan_id = a.`$idcol`
                ORDER BY a.`$susun` DESC LIMIT $had";
        $st = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($st, "i", $memberId);
        mysqli_stmt_execute($st);
        return mysqli_fetch_all(mysqli_stmt_get_result($st), MYSQLI_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
}

// Kira berapa notifikasi yg admin tu belum baca.
function notif_belum_baca($conn, $memberId) {
    try {
        sedia_dibaca($conn);
        $idcol = lajur_id($conn, 'aduan');
        if (!$idcol) return 0;
        $st = mysqli_prepare($conn, "SELECT COUNT(*) AS n FROM aduan a
            LEFT JOIN aduan_dibaca d ON d.member_id = ? AND d.aduan_id = a.`$idcol`
            WHERE d.aduan_id IS NULL");
        mysqli_stmt_bind_param($st, "i", $memberId);
        mysqli_stmt_execute($st);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
        return (int)$row['n'];
    } catch (Throwable $e) {
        return 0;
    }
}

// Simpan tanda "dah baca" untuk satu aduan & satu admin.
function tanda_dibaca($conn, $memberId, $aduanId) {
    try {
        sedia_dibaca($conn);
        $aduanId = (string)$aduanId;
        $st = mysqli_prepare($conn, "INSERT IGNORE INTO aduan_dibaca (member_id, aduan_id) VALUES (?, ?)");
        mysqli_stmt_bind_param($st, "is", $memberId, $aduanId);
        mysqli_stmt_execute($st);
    } catch (Throwable $e) {}
}

// Tandakan semua notifikasi aduan sebagai dah baca untuk admin tu (butang "mark all as read").
function tanda_semua_dibaca($conn, $memberId) {
    try {
        sedia_dibaca($conn);
        $idcol = lajur_id($conn, 'aduan');
        if (!$idcol) return;
        $st = mysqli_prepare($conn, "INSERT IGNORE INTO aduan_dibaca (member_id, aduan_id)
            SELECT ?, a.`$idcol` FROM aduan a");
        mysqli_stmt_bind_param($st, "i", $memberId);
        mysqli_stmt_execute($st);
    } catch (Throwable $e) {}
}

// Function bantuan yg dikongsi: akses, query database, status & statistik aset.
if (!defined('UMUR_LUPUS')) define('UMUR_LUPUS', 10);

// Function asas untuk cuci input & format data sebelum dipaparkan.
if (!function_exists('h')) {
    function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
}

// Tukar teks kosong jadi null, supaya database tak simpan string kosong.
if (!function_exists('nn')) {
    function nn($v) { $v = trim((string)$v); return $v === '' ? null : $v; }
}

// Check siapa yg login. Admin, staf atau user yg dah login je boleh masuk.
if (!function_exists('is_admin')) {
    function is_admin() { return !empty($_SESSION['is_admin']) || isset($_SESSION['member_id']); }
}
if (!function_exists('is_staff')) {
    function is_staff() { return isset($_SESSION['staff_id']) && empty($_SESSION['is_admin']); }
}
if (!function_exists('require_login')) {
    function require_login() {
        if (!is_admin() && !is_staff()) { header("Location: LOGIN.php"); exit(); }
    }
}
if (!function_exists('require_admin')) {
    function require_admin() {
        if (!is_admin()) { header("Location: LOGIN.php"); exit(); }
    }
}
if (!function_exists('require_staff')) {
    function require_staff() {
        if (!is_staff()) { header("Location: LOGIN.php"); exit(); }
    }
}

// Token keselamatan ni letak dlm borang, untuk pastikan request yg ubah data tu memang datang dari borang kita (anti CSRF).
if (!function_exists('csrf_token')) {
    function csrf_token() {
        if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        return $_SESSION['csrf_token'];
    }
}
if (!function_exists('csrf_field')) {
    function csrf_field() { return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">'; }
}
if (!function_exists('csrf_check')) {
    function csrf_check() {
        $token = $_POST['csrf_token'] ?? '';
        if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)$token)) {
            http_response_code(403);
            exit('Sesi keselamatan tidak sah (CSRF). Sila muat semula halaman dan cuba lagi.');
        }
    }
}

// Simpan mesej sementara dlm sesi, supaya boleh keluar lepas redirect (contoh: "Berjaya disimpan").
if (!function_exists('flash_set')) {
    function flash_set($type, $msg) { $_SESSION['flash'] = ['type' => $type, 'msg' => $msg]; }
}
if (!function_exists('flash_get')) {
    function flash_get() { $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }
}

// q() jalankan SQL dgn parameter asing (selamat dari SQL injection). $conn = sambungan DB, $sql = arahan, $types = jenis data, $params = nilai dia.
if (!function_exists('q')) {
    function q($conn, $sql, $types = '', $params = []) {
        $st = mysqli_prepare($conn, $sql);
        if ($st === false) return false;
        if ($types !== '' && !empty($params)) mysqli_stmt_bind_param($st, $types, ...$params);
        mysqli_stmt_execute($st);
        return mysqli_stmt_get_result($st);
    }
}

// Pilihan dlm borang: kiri = kod yg disimpan dlm database, kanan = label yg user nampak.
if (!function_exists('jenis_aduan_options')) {
    function jenis_aduan_options() {
        return [
            'hardware'  => 'Hardware / Perkakasan',
            'software'  => 'Software / Perisian',
            'network'   => 'Network / Rangkaian',
            'sistem'    => 'System / Sistem',
            'lain_lain' => 'Others / Lain-lain',
        ];
    }
}
if (!function_exists('status_aduan_options')) {
    function status_aduan_options() {
        return [
            'baru'         => 'Baru',
            'dalam_proses' => 'Dalam Proses',
            'pembekal'     => 'Tindakan Pembekal',
            'selesai'      => 'Selesai',
            'lupus'        => 'Cadangan Lupus',
        ];
    }
}
if (!function_exists('kategori_aset_options')) {
    function kategori_aset_options() {
        return [
            'komputer' => 'Komputer / CPU',
            'monitor'  => 'Monitor',
            'printer'  => 'Printer / Pencetak',
            'laptop'   => 'Laptop / Komputer Riba',
            'lain'     => 'Perkakasan Lain',
        ];
    }
}
if (!function_exists('status_jadual_options')) {
    function status_jadual_options() {
        return ['dijadualkan' => 'Dijadualkan', 'selesai' => 'Selesai', 'batal' => 'Batal'];
    }
}

// Buat badge HTML untuk $status, warna dia ambil dari kelas dlm STYLE.css.
if (!function_exists('badge')) {
    function badge($status) {
        $s = strtolower(trim((string)$status));
        $cls = 'lencana-kelabu';
        if (in_array($s, ['selesai', 'siap', 'completed', 'diselenggara', 'telah diselenggara', 'active', 'aktif'], true)) $cls = 'lencana-hijau';
        elseif (in_array($s, ['dalam_proses', 'dalam proses', 'pembekal', 'dijadualkan'], true)) $cls = 'lencana-oren';
        elseif (in_array($s, ['baru', 'rosak', 'batal', 'lupus', 'inactive'], true)) $cls = 'lencana-merah';
        $label = status_aduan_options()[$s] ?? ucwords(str_replace('_', ' ', $s !== '' ? $s : '-'));
        return '<span class="lencana ' . $cls . '">' . h($label) . '</span>';
    }
}

// Buat header & footer halaman yg simple, untuk skrin yg tak guna sidebar.
if (!function_exists('page_head')) {
    function page_head($title = 'MDR ICT', $hide_nav = false, $back_url = '') {
        $flash = flash_get();
        echo '<!DOCTYPE html><html lang="ms"><head><meta charset="UTF-8">'
           . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
           . '<title>' . h($title) . ' | MDR</title>'
           . '<link rel="stylesheet" href="CSS/STYLE.css">'
           . '</head><body style="padding: 20px;">'
           . '<div style="max-width: 960px; margin: 0 auto;">';
        if ($back_url !== '') echo '<p class="noprint"><a class="btn-kecil" href="' . h($back_url) . '">&larr; Kembali</a></p>';
        if ($flash) {
            $cls = ($flash['type'] === 'success' || $flash['type'] === 'ok') ? 'ok' : 'err';
            echo '<div class="mesej ' . $cls . '">' . h($flash['msg']) . '</div>';
        }
    }
}
if (!function_exists('page_foot')) {
    function page_foot() { echo '</div></body></html>'; }
}

// Tentukan $lajur boleh edit ke tak. Column ID & column tarikh auto (_at) dikunci.
if (!function_exists('boleh_edit')) {
    function boleh_edit($lajur, $idcol) { return $lajur !== $idcol && substr($lajur, -3) !== '_at'; }
}

// Function pasal umur aset & kelayakan lupus start kat sini.

// Kira umur dari tarikh atau tahun beli. Return null kalau nilai tak valid.
if (!function_exists('umur_aset')) {
    function umur_aset($tarikh) {
        if (!preg_match('/^(\d{4})/', trim((string)$tarikh), $m)) return null;
        $tahun = (int)$m[1];
        if ($tahun < 1900) return null;
        return (int)date('Y') - $tahun;
    }
}

// Return 1 kalau umur aset dah cecah had UMUR_LUPUS, 0 kalau belum.
if (!function_exists('semak_lupus')) {
    function semak_lupus($tarikhAtauTahun) {
        $umur = umur_aset($tarikhAtauTahun);
        return ($umur !== null && $umur >= UMUR_LUPUS) ? 1 : 0;
    }
}

// Cari tahun aset ikut urutan ni, supaya aset yg takde tarikh beli pun masih boleh dikira:
//  1) Guna column tahun terus dari table assets kalau ada.
//  2) Kalau takde, ambil tahun dari tarikh beli.
//  3) Kalau masih takde, cuba baca tahun dlm No. Siri. Format 2 atau 4 digit boleh.
//     - 4 digit: MDR/JKP/BTM/R/2022/04 -> 2022
//     - 2 digit: MDR/JP/H/12/023 -> 2012, MDR/BTM/I/16/023/1-1 -> 2016, MDR/JP/R/R/19/2-97 -> 2019
// Teks dlm kurungan diabaikan. $sumber bagitau tahun tu datang dari column, tarikh atau No. Siri.
if (!function_exists('tahun_aset')) {
    function tahun_aset($aset, &$sumber = null) {
        $sumber = null;
        $tahunSemasa = (int)date('Y');

        foreach (['years', 'year', 'tahun', 'tahun_beli', 'tahun_perolehan', 'purchase_year'] as $k) {
            if (!isset($aset[$k])) continue;
            $v = trim((string)$aset[$k]);
            if (preg_match('/^(19|20)\d{2}$/', $v)) { $sumber = 'lajur'; return (int)$v; }
            if (preg_match('/^\d{2}$/', $v) && (int)$v > 0) {                      // 2 digit je, contoh 19 jadi 2019
                $yy = (int)$v; $sumber = 'lajur';
                return $yy <= ($tahunSemasa % 100) ? 2000 + $yy : 1900 + $yy;
            }
        }

        $u = umur_aset($aset['purchase_date'] ?? '');
        if ($u !== null) { $sumber = 'tarikh'; return $tahunSemasa - $u; }

        $id  = preg_replace('/\([^)]*\)/', '', (string)($aset['asset_id'] ?? ''));     // buang benda dlm kurungan, contoh (4/7), (P), (418)
        $bhg = array_values(array_filter(array_map('trim', explode('/', $id)), 'strlen'));

        // Cari tahun 4 digit kat hujung No. Siri, contoh 2022.
        for ($i = count($bhg) - 1; $i >= 0; $i--) {
            if (preg_match('/^(19|20)\d{2}$/', $bhg[$i]) && (int)$bhg[$i] <= $tahunSemasa + 1) {
                $sumber = 'no_siri';
                return (int)$bhg[$i];
            }
        }
        // Kalau takde tahun 4 digit, cuba tahun 2 digit lepas kod MDR.
        for ($i = 1; $i < count($bhg) - 1; $i++) {
            if (preg_match('/^\d{2}$/', $bhg[$i])) {
                $yy = (int)$bhg[$i];
                $sumber = 'no_siri';
                return $yy <= ($tahunSemasa % 100) ? 2000 + $yy : 1900 + $yy;
            }
        }
        return null;
    }
}

// Kira jumlah, status aktif & umur aset untuk kad dashboard + senarai aset paling lama.
if (!function_exists('statistik_aset')) {
    function statistik_aset($conn) {
        $hasil = [
            'jumlah' => 0, 'aktif' => 0, 'layak_lupus' => 0, 'belum_layak' => 0, 'tiada_tarikh' => 0, 'dari_no_siri' => 0, 'dilupuskan' => 0,
            'kumpulan' => ['u0' => 0, 'u5' => 0, 'u10' => 0, 'u15' => 0],
            'senarai_lama' => [],
        ];
        try {
            $res = q($conn, "SELECT a.* FROM assets a");
        } catch (Throwable $e) { return $hasil; }
        if (!$res) return $hasil;

        $L = UMUR_LUPUS;
        $tahunSemasa = (int)date('Y');
        $layak = [];
        while ($a = mysqli_fetch_assoc($res)) {
            $hasil['jumlah']++;
            if (in_array(strtolower(trim((string)($a['status'] ?? ''))), ['active', 'aktif'], true)) $hasil['aktif']++;
            if (status_aset_dilupus($a['status'] ?? '')) { $hasil['dilupuskan']++; continue; }   // dah lupus, so skip: tak payah kira umur / layak lupus

            $tahun = tahun_aset($a, $sumber);
            if ($tahun === null) { $hasil['tiada_tarikh']++; continue; }
            if ($sumber === 'no_siri') $hasil['dari_no_siri']++;

            $umur = $tahunSemasa - $tahun;
            if (semak_lupus($tahun)) {
                $hasil['layak_lupus']++;
                $a['umur'] = $umur; $a['tahun'] = $tahun;
                $layak[] = $a;
            } else {
                $hasil['belum_layak']++;
            }
            $k = $umur < $L / 2 ? 'u0' : ($umur < $L ? 'u5' : ($umur < $L + 5 ? 'u10' : 'u15'));
            $hasil['kumpulan'][$k]++;
        }
        usort($layak, function ($x, $y) { return $x['tahun'] <=> $y['tahun']; });
        $hasil['senarai_lama'] = array_slice($layak, 0, 5);
        return $hasil;
    }
}

// Kira aduan yg statusnya ada perkataan carian, contoh 'lupus' atau 'selesai'.
if (!function_exists('bilangan_aduan_status')) {
    function bilangan_aduan_status($conn, $kata) {
        try {
            $col = lajur_pertama($conn, 'aduan', ['status', 'status_aduan']);
            if (!$col) return 0;
            $like = '%' . addcslashes((string)$kata, '%_\\') . '%';
            $res = q($conn, "SELECT COUNT(*) AS n FROM aduan WHERE LOWER(TRIM(`$col`)) LIKE ?", 's', [$like]);
            $row = $res ? mysqli_fetch_assoc($res) : null;
            return (int)($row['n'] ?? 0);
        } catch (Throwable $e) { return 0; }
    }
}

// Kumpul ID aset yg dah diselenggara pada tahun yg dipilih, dari dua sumber rekod.
// Sumber dia table penyelenggaraan & KEW.PA.15. No. Siri rekod kena sama dgn asset_id.
// Padanan teks dibuat dlm PHP, supaya hasil tak bergantung pada setting huruf besar/kecil database.
if (!function_exists('status_penyelenggaraan')) {
    function status_penyelenggaraan($conn, $tahun = null, $hanyaAktif = true) {
        $tahun = (int)($tahun ?: date('Y'));
        $ids = [];
        $ada = false;

        // Sumber pertama: rekod dari modul penyelenggaraan dlm sistem.
        try {
            try {
                $res = q($conn, "SELECT DISTINCT asset_id FROM penyelenggaraan
                                 WHERE YEAR(tarikh) = ? AND LOWER(TRIM(COALESCE(`status`,''))) IN ('selesai','completed','done')", 'i', [$tahun]);
            } catch (Throwable $e) {
                $res = q($conn, "SELECT DISTINCT asset_id FROM penyelenggaraan WHERE YEAR(tarikh) = ?", 'i', [$tahun]);
            }
            if ($res) {
                $ada = true;
                while ($r = mysqli_fetch_assoc($res)) $ids[strtolower(trim((string)$r['asset_id']))] = true;
            }
        } catch (Throwable $e) {}

        // Sumber kedua: rekod dari borang rasmi KEW.PA.15.
        try {
            $res = q($conn, "SELECT DISTINCT no_siri FROM rekod_selenggara WHERE YEAR(tarikh) = ?", 'i', [$tahun]);
            if ($res) {
                $ada = true;
                while ($r = mysqli_fetch_assoc($res)) {
                    if ($r['no_siri'] !== null) $ids[strtolower(trim((string)$r['no_siri']))] = true;
                }
            }
        } catch (Throwable $e) {}

        // Padankan no. siri rekod dgn aset. Kalau $hanyaAktif, tapis aset aktif je.
        $sudah = 0;
        try {
            $res = q($conn, "SELECT asset_id, status FROM assets");
            while ($res && ($a = mysqli_fetch_assoc($res))) {
                if (!isset($ids[strtolower(trim((string)$a['asset_id']))])) continue;
                if ($hanyaAktif && !in_array(strtolower(trim((string)$a['status'])), ['active', 'aktif'], true)) continue;
                $sudah++;
            }
        } catch (Throwable $e) {}

        return ['ada_rekod' => $ada, 'sudah' => $sudah];
    }
}

// Salin ringkasan KEW.PA.15 ke table penyelenggaraan, supaya laporan lain boleh guna rekod yg sama.
// Cuma jalan kalau No. Siri tu berdaftar sebagai aset. Return true kalau berjaya.
if (!function_exists('sync_penyelenggaraan')) {
    function sync_penyelenggaraan($conn, $assetId, $createdBy, $tarikh, $jenisKerja, $butirKerja, $noPesanan, $syarikat, $kos, $pegawai) {
        $assetId = trim((string)$assetId);
        if ($assetId === '') return false;
        try {
            $r = q($conn, "SELECT 1 FROM assets WHERE asset_id = ? LIMIT 1", 's', [$assetId]);
            if (!$r || !mysqli_fetch_row($r)) return false;

            // Pilih jenis penyelenggaraan yg database bagi.
            $jenisDb = 'pencegahan';
            $r = mysqli_query($conn, "SHOW COLUMNS FROM penyelenggaraan LIKE 'jenis'");
            if ($r && ($c = mysqli_fetch_assoc($r)) && preg_match("/^enum\((.*)\)$/i", $c['Type'], $m)) {
                $opsi = array_map(function ($v) { return trim($v, " '\""); }, explode(',', $m[1]));
                if ($opsi) {
                    $jenisDb = $opsi[0];
                    foreach ($opsi as $o) {
                        if (stripos($jenisKerja, 'pembaikan') !== false && stripos($o, 'baik') !== false) { $jenisDb = $o; break; }
                    }
                }
            }

            // Rekod KEW.PA.15 yg disalin ni kira dah selesai.
            $statusDb = 'Selesai';
            $r = mysqli_query($conn, "SHOW COLUMNS FROM penyelenggaraan LIKE 'status'");
            if ($r && ($c = mysqli_fetch_assoc($r)) && preg_match("/^enum\((.*)\)$/i", $c['Type'], $m)) {
                foreach (array_map(function ($v) { return trim($v, " '\""); }, explode(',', $m[1])) as $o) {
                    if (strtolower($o) === 'selesai') { $statusDb = $o; break; }
                }
            }

            $baris = [];
            if ($jenisKerja !== '')  $baris[] = "Jenis Selenggara: " . $jenisKerja;
            if ($butirKerja !== '')  $baris[] = "Kerja Selenggara: " . str_replace("\n", ', ', $butirKerja);
            if ($noPesanan !== '')   $baris[] = "No. Pesanan/Kontrak: " . $noPesanan;
            if ($pegawai !== '')     $baris[] = "Pegawai: " . $pegawai;
            $nota = implode("\n", $baris);

            $createdParam = ((int)$createdBy > 0) ? (int)$createdBy : null;
            $syarikatP    = trim((string)$syarikat) !== '' ? $syarikat : null;
            $kosP         = ($kos !== null && $kos !== '') ? $kos : null;

            $st = mysqli_prepare($conn, "INSERT INTO penyelenggaraan
                (asset_id, created_by, tarikh, jenis, nama_syarikat, kos, status, nota, completed_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
            mysqli_stmt_bind_param($st, "sissssss", $assetId, $createdParam, $tarikh, $jenisDb, $syarikatP, $kosP, $statusDb, $nota);
            mysqli_stmt_execute($st);
            $idBaru = mysqli_insert_id($conn);

            // Kalau ada butiran kerja, simpan senarai kerja tu sebagai item asing².
            $rt = mysqli_query($conn, "SHOW TABLES LIKE 'penyelenggaraan_items'");
            if ($rt && mysqli_num_rows($rt) > 0 && $idBaru > 0) {
                $lajur = [];
                $ri = mysqli_query($conn, "SHOW COLUMNS FROM penyelenggaraan_items");
                while ($ri && ($ic = mysqli_fetch_assoc($ri))) $lajur[$ic['Field']] = true;
                $kerjaCol = null;
                foreach (['butir_kerja', 'item_name', 'kerja', 'jenis_kerja', 'description', 'catatan'] as $k) {
                    if (isset($lajur[$k])) { $kerjaCol = $k; break; }
                }
                if (isset($lajur['penyelenggaraan_id']) && $kerjaCol !== null) {
                    foreach (explode("\n", $butirKerja) as $item) {
                        $item = trim($item);
                        if ($item === '') continue;
                        q($conn, "INSERT INTO penyelenggaraan_items (penyelenggaraan_id, `$kerjaCol`) VALUES (?, ?)", 'is', [$idBaru, $item]);
                    }
                }
            }
            return $idBaru;
        } catch (Throwable $e) {
            return false;
        }
    }
}

// Skrip untuk save elemen halaman jadi PDF terus bila tekan butang muat turun.
// skrip_pdf() masukkan library. muatTurunPdf() terima elemen, nama fail, lebar & arah halaman.
// Library dimuat dari CDN. Kalau nak, boleh letak salinan local dlm ASSETS/JS.
if (!function_exists('skrip_pdf')) {
    function skrip_pdf() {
        return <<<'HTML'
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"
        onerror="var s=document.createElement('script');s.src='ASSETS/JS/html2pdf.bundle.min.js';document.head.appendChild(s);"></script>
<script>
window.muatTurunPdf = function (el, nama, lebar, orientasi) {
  if (typeof html2pdf === 'undefined') {
    alert('Pustaka PDF tidak dapat dimuatkan (perlukan sambungan internet). Dialog cetak dibuka sebagai ganti - pilih "Save as PDF".');
    window.print();
    return;
  }
  var tepi = 8, datar = (orientasi === 'landscape');
  var lebarA4 = datar ? 297 : 210, tinggiA4 = datar ? 210 : 297;

  // Klon elemen guna lebar tetap, supaya rupa PDF sama je walaupun skrin lain-lain saiz.
  var klon = el.cloneNode(true);
  klon.removeAttribute('id');
  klon.style.width = lebar + 'px';
  klon.style.maxWidth = 'none';
  klon.style.margin = '0';
  klon.style.boxShadow = 'none';
  var bungkus = document.createElement('div');
  bungkus.style.cssText = 'position:absolute;left:-30000px;top:0;width:' + lebar + 'px;background:#fff;';
  bungkus.appendChild(klon);
  document.body.appendChild(bungkus);

  // Laras tinggi PDF supaya semua kandungan muat dlm satu page, walaupun lebih tinggi dari A4.
  var perluH = klon.offsetHeight / klon.offsetWidth * (lebarA4 - 2 * tepi);
  var format = 'a4';
  if (perluH > tinggiA4 - 2 * tepi - 1) format = [lebarA4, perluH + 2 * tepi + 2];
  var orient = (format === 'a4') ? (datar ? 'landscape' : 'portrait') : (format[0] > format[1] ? 'landscape' : 'portrait');

  var pilihan = {
    margin: tepi,
    filename: nama + '.pdf',
    image: { type: 'jpeg', quality: 0.98 },
    html2canvas: { scale: 2, useCORS: true, backgroundColor: '#ffffff', scrollX: 0, scrollY: 0 },
    jsPDF: { unit: 'mm', format: format, orientation: orient },
    pagebreak: { mode: ['avoid-all'] }
  };
  var siap = function () { if (bungkus.parentNode) bungkus.parentNode.removeChild(bungkus); };
  return html2pdf().set(pilihan).from(klon).save().then(siap).catch(function () {
    siap();
    alert('PDF gagal dijana. Cuba sekali lagi.');
  });
};
</script>
HTML;
    }
}

// Function kat bawah ni urus nama staf, link QR, sejarah aset & kata laluan admin.

// Cari nama dari nombor pekerja. Hasil di-cache, so kalau cari benda sama banyak kali, tak payah query lagi.
if (!function_exists('nama_staf_id')) {
    function nama_staf_id($conn, $id) {
        static $cache = [];
        $id = trim((string)$id);
        if ($id === '') return '';
        if (!isset($cache[$id])) {
            $cache[$id] = '';
            try {
                $r = q($conn, "SELECT name FROM staff WHERE staff_id = ? LIMIT 1", 's', [$id]);
                $row = $r ? mysqli_fetch_assoc($r) : null;
                if ($row) $cache[$id] = (string)$row['name'];
            } catch (Throwable $e) {}
        }
        return $cache[$id];
    }
}

// Buat senarai staf dlm bentuk ID => nama, untuk dropdown dlm borang.
if (!function_exists('senarai_staf')) {
    function senarai_staf($conn, $hanyaAktif = true) {
        $hasil = [];
        try {
            $sql = "SELECT staff_id, name FROM staff " . ($hanyaAktif ? "WHERE is_active = 1 " : "") . "ORDER BY name";
            $res = q($conn, $sql);
            while ($res && ($r = mysqli_fetch_assoc($res))) $hasil[(string)$r['staff_id']] = (string)$r['name'];
        } catch (Throwable $e) {}
        return $hasil;
    }
}

// Dapatkan alamat asas website, supaya bila scan QR terus pergi ke rekod aset yg betul.
if (!function_exists('url_asas')) {
    function url_asas() {
        $skema  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $folder = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
        return $skema . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $folder;
    }
}

// Alamat asas yg dimasukkan dlm QR. Telefon staf tak boleh buka "localhost", so kalau admin buka
// sistem guna localhost, set alamat sebenar server dlm .htaccess, cth:
//   SetEnv MDR_BASE_URL "http://192.168.1.10/MDR-ASETBTM"
if (!function_exists('url_qr_asas')) {
    function url_qr_asas() {
        $tetap = rtrim(trim((string)mdr_env('MDR_BASE_URL')), '/');
        return $tetap !== '' ? $tetap : url_asas();
    }
}

// Link penuh dlm QR satu aset. Bila discan, IMBAS.php hantar staf ke borang aduan & admin ke maklumat aset.
if (!function_exists('url_qr_aset')) {
    function url_qr_aset($token) {
        return url_qr_asas() . '/IMBAS.php?t=' . urlencode((string)$token);
    }
}

// true kalau link QR guna alamat yg hanya wujud dlm PC ni (localhost / .test), so telefon tak boleh buka.
if (!function_exists('qr_alamat_tempatan')) {
    function qr_alamat_tempatan() {
        $host = strtolower(trim((string)parse_url(url_qr_asas(), PHP_URL_HOST), '[]'));
        return $host === 'localhost' || $host === '::1' || strpos($host, '127.') === 0
            || substr($host, -5) === '.test' || substr($host, -10) === '.localhost';
    }
}

// Jana token rawak untuk link QR. Panjang token ikut had column qr_token.
if (!function_exists('token_qr_baru')) {
    function token_qr_baru($conn) {
        $t = bin2hex(random_bytes(16));
        try {
            $r = mysqli_query($conn, "SHOW COLUMNS FROM assets LIKE 'qr_token'");
            $c = $r ? mysqli_fetch_assoc($r) : null;
            if ($c && preg_match('/\((\d+)\)/', $c['Type'], $m) && (int)$m[1] > 0) $t = substr($t, 0, min(32, (int)$m[1]));
        } catch (Throwable $e) {}
        return $t;
    }
}

// Tag <head> supaya website boleh dipasang ke skrin utama phone macam app
// (iPhone: Safari > Kongsi > Tambah ke Skrin Utama). Ikon & manifest ada dlm folder APP/.
if (!function_exists('meta_app')) {
    function meta_app() {
        return '<link rel="manifest" href="manifest.json">' . "\n"
             . '  <meta name="theme-color" content="#650015">' . "\n"
             . '  <link rel="apple-touch-icon" href="APP/ikon-180.png">' . "\n"
             . '  <meta name="mobile-web-app-capable" content="yes">' . "\n"
             . '  <meta name="apple-mobile-web-app-capable" content="yes">' . "\n"
             . '  <meta name="apple-mobile-web-app-title" content="MDR Aset">' . "\n"
             . '  <meta name="apple-mobile-web-app-status-bar-style" content="default">' . "\n";
    }
}

// Sediakan library QR. binaQr() terima ID kotak HTML, teks yg nak dikodkan & saiz gambar.
if (!function_exists('skrip_qr')) {
    function skrip_qr() {
        return <<<'HTML'
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"
        onerror="var s=document.createElement('script');s.src='ASSETS/JS/qrcode.min.js';document.head.appendChild(s);"></script>
<script>
window.binaQr = function (id, teks, saiz) {
  var kotak = document.getElementById(id);
  if (!kotak) return;
  if (typeof QRCode === 'undefined') { kotak.textContent = 'Kod QR tidak dapat dijana (perlukan sambungan internet).'; return; }
  kotak.innerHTML = '';
  new QRCode(kotak, { text: teks, width: saiz, height: saiz, correctLevel: QRCode.CorrectLevel.M });
};
</script>
HTML;
    }
}

// Gabung sejarah aset dari rekod KEW.PA-15 & modul penyelenggaraan sistem.
if (!function_exists('sejarah_penyelenggaraan')) {
    function sejarah_penyelenggaraan($conn, $assetId) {
        $hasil = [];
        $tarikhRekod = [];
        try {
            $res = q($conn, "SELECT id, tarikh, jenis_selenggara, butir_kerja, penyelenggara, kos
                              FROM rekod_selenggara WHERE no_siri = ? ORDER BY tarikh DESC, id DESC", 's', [$assetId]);
            while ($res && ($r = mysqli_fetch_assoc($res))) {
                $tarikhRekod[$r['tarikh']] = true;
                $hasil[] = ['tarikh' => $r['tarikh'], 'sumber' => 'KEW.PA-15',
                            'jenis' => str_replace("\n", ', ', (string)$r['jenis_selenggara']),
                            'butiran' => str_replace("\n", ', ', (string)$r['butir_kerja']),
                            'oleh' => (string)$r['penyelenggara'], 'kos' => $r['kos'],
                            'url' => 'BORANGSEL.php?lihat=' . (int)$r['id']];
            }
        } catch (Throwable $e) {}
        try {
            $res = q($conn, "SELECT * FROM penyelenggaraan WHERE asset_id = ? ORDER BY tarikh DESC", 's', [$assetId]);
            while ($res && ($r = mysqli_fetch_assoc($res))) {
                $t = substr((string)($r['tarikh'] ?? ''), 0, 10);
                if ($t !== '' && isset($tarikhRekod[$t])) continue;      // ni salinan rekod KEW.PA-15 yg sama, so skip
                $hasil[] = ['tarikh' => $t, 'sumber' => 'Sistem', 'jenis' => (string)($r['jenis'] ?? ''),
                            'butiran' => str_replace("\n", ', ', (string)($r['nota'] ?? '')),
                            'oleh' => (string)($r['nama_syarikat'] ?? ''), 'kos' => $r['kos'] ?? null, 'url' => ''];
            }
        } catch (Throwable $e) {}
        usort($hasil, function ($a, $b) { return strcmp((string)$b['tarikh'], (string)$a['tarikh']); });
        return $hasil;
    }
}

// Check column kata laluan cukup besar ke tak untuk simpan hash. Kalau cukup, kata laluan boleh disimpan lebih selamat.
if (!function_exists('kata_laluan_boleh_hash')) {
    function kata_laluan_boleh_hash($conn) {
        try {
            $r = mysqli_query($conn, "SHOW COLUMNS FROM ict_members LIKE 'pass_username'");
            $c = $r ? mysqli_fetch_assoc($r) : null;
            if (!$c) return false;
            $t = strtolower($c['Type']);
            if (strpos($t, 'text') !== false) return true;
            if (preg_match('/^(var)?char\((\d+)\)/', $t, $m)) return (int)$m[2] >= 60;
        } catch (Throwable $e) {}
        return false;
    }
}
if (!function_exists('kata_laluan_ialah_hash')) {
    function kata_laluan_ialah_hash($simpan) {
        return (bool)preg_match('/^\$2[ayb]\$|^\$argon2/', (string)$simpan);
    }
}
if (!function_exists('simpan_kata_laluan')) {
    function simpan_kata_laluan($conn, $plain) {
        return kata_laluan_boleh_hash($conn) ? password_hash($plain, PASSWORD_DEFAULT) : $plain;
    }
}
if (!function_exists('semak_kata_laluan')) {
    function semak_kata_laluan($simpan, $input) {
        $simpan = (string)$simpan;
        if (kata_laluan_ialah_hash($simpan)) return password_verify((string)$input, $simpan);
        return hash_equals($simpan, (string)$input);
    }
}

// Function lepas ni urus status aset & tanda penyelenggaraan tahunan jabatan.

// Status rasmi dlm database cuma active atau disposed. Pilihan under_repair dah tak guna.
if (!function_exists('status_aset_pilihan')) {
    function status_aset_pilihan() { return ['active' => 'Aktif', 'disposed' => 'Lupus']; }
}
if (!function_exists('status_aset_dilupus')) {
    function status_aset_dilupus($status) {
        $k = strtolower(trim((string)$status));
        return $k === 'disposed' || strpos($k, 'lupus') !== false || strpos($k, 'dispos') !== false;
    }
}
if (!function_exists('status_aset_label')) {
    function status_aset_label($status) {
        $k = strtolower(trim((string)$status));
        $k = preg_replace('/^status:\s*/u', '', $k);
        $k = preg_replace('/\s+dahulu$/u', '', $k);
        $k = trim($k);
        if ($k === 'aktif') $k = 'active';
        if (status_aset_dilupus($k)) return 'Lupus';
        if ($k === 'active') return 'Aktif';
        if ($k === 'under_repair') return 'Dalam pembaikan';
        return $k === '' ? '-' : ucwords(str_replace('_', ' ', $k));
    }
}
if (!function_exists('badge_aset')) {
    function badge_aset($status) {
        $k = strtolower(trim((string)$status));
        $cls = 'lencana-kelabu';
        if ($k === 'active' || $k === 'aktif') $cls = 'lencana-hijau';
        elseif (status_aset_dilupus($k))       $cls = 'lencana-merah';
        elseif ($k === 'under_repair')          $cls = 'lencana-oren';
        return '<span class="lencana ' . $cls . '" style="font-size:12px;padding:3px 14px">' . h(status_aset_label($status)) . '</span>';
    }
}

// Kumpul ID aset yg ada rekod selesai pada tahun yg dipilih, dari dua table penyelenggaraan.
if (!function_exists('id_aset_diselenggara')) {
    function id_aset_diselenggara($conn, $tahun, &$ada = false) {
        $ids = [];
        $ada = false;
        try {
            try {
                $res = q($conn, "SELECT DISTINCT asset_id FROM penyelenggaraan
                                 WHERE YEAR(tarikh) = ? AND LOWER(TRIM(COALESCE(`status`,''))) IN ('selesai','completed','done')", 'i', [$tahun]);
            } catch (Throwable $e) {
                $res = q($conn, "SELECT DISTINCT asset_id FROM penyelenggaraan WHERE YEAR(tarikh) = ?", 'i', [$tahun]);
            }
            if ($res) { $ada = true; while ($r = mysqli_fetch_assoc($res)) $ids[strtolower(trim((string)$r['asset_id']))] = true; }
        } catch (Throwable $e) {}
        try {
            $res = q($conn, "SELECT DISTINCT no_siri FROM rekod_selenggara WHERE YEAR(tarikh) = ?", 'i', [$tahun]);
            if ($res) {
                $ada = true;
                while ($r = mysqli_fetch_assoc($res)) if ($r['no_siri'] !== null) $ids[strtolower(trim((string)$r['no_siri']))] = true;
            }
        } catch (Throwable $e) {}
        return $ids;
    }
}

// Tentukan jabatan mana yg dah buat penyelenggaraan tahun ni.
// Satu jabatan kira siap kalau sekurang-kurangnya satu aset dia ada rekod penyelenggaraan.
if (!function_exists('status_penyelenggaraan_jabatan')) {
    function status_penyelenggaraan_jabatan($conn, $tahun = null) {
        $tahun = (int)($tahun ?: date('Y'));
        $hasil = ['jumlah' => 0, 'sudah' => 0, 'belum' => 0, 'senarai_belum' => [], 'ada_rekod' => false];
        $ids = id_aset_diselenggara($conn, $tahun, $ada);
        $hasil['ada_rekod'] = $ada;

        $bil = [];
        try {
            $res = q($conn, "SELECT asset_id, department_id, status FROM assets");
            while ($res && ($a = mysqli_fetch_assoc($res))) {
                if (status_aset_dilupus($a['status'] ?? '')) continue;          // aset lupus tak payah diselenggara
                $d = (string)$a['department_id'];
                if (!isset($bil[$d])) $bil[$d] = ['aset' => 0, 'sudah' => 0];
                $bil[$d]['aset']++;
                if (isset($ids[strtolower(trim((string)$a['asset_id']))])) $bil[$d]['sudah']++;
            }
        } catch (Throwable $e) { return $hasil; }

        $jabatan = senarai_jabatan($conn, true);
        foreach ($bil as $d => $b) {
            $hasil['jumlah']++;
            if ($b['sudah'] > 0) { $hasil['sudah']++; }
            else { $hasil['senarai_belum'][] = ['id' => $d, 'nama' => $jabatan[$d] ?? ('Jabatan ' . $d), 'aset' => $b['aset']]; }
        }
        $hasil['belum'] = $hasil['jumlah'] - $hasil['sudah'];
        usort($hasil['senarai_belum'], function ($x, $y) { return strcmp($x['nama'], $y['nama']); });
        return $hasil;
    }
}

// Kira aduan yg masih terbuka, maksudnya status dia bukan selesai & bukan cadangan lupus.
if (!function_exists('bilangan_aduan_belum_selesai')) {
    function bilangan_aduan_belum_selesai($conn) {
        try {
            $col = lajur_pertama($conn, 'aduan', ['status', 'status_aduan']);
            if (!$col) return 0;
            $n = "REPLACE(LOWER(TRIM(COALESCE(`$col`,''))),' ','_')";
            $res = q($conn, "SELECT COUNT(*) AS n FROM aduan WHERE $n NOT LIKE '%selesai%' AND $n NOT LIKE '%lupus%'");
            $row = $res ? mysqli_fetch_assoc($res) : null;
            return (int)($row['n'] ?? 0);
        } catch (Throwable $e) { return 0; }
    }
}

// Function ni simpan & kira tanda siap untuk setiap pusingan penyelenggaraan tahunan.

// Tetapkan berapa pusingan setahun. Setiap pusingan keluar sebagai satu titik dlm jadual.
if (!function_exists('bil_pusingan_selenggara')) {
    function bil_pusingan_selenggara() { return 2; }
}

// Buat table tanda siap kalau belum ada. Satu rekod = satu jabatan, satu pusingan, satu tahun.
if (!function_exists('sedia_jadual_status')) {
    function sedia_jadual_status($conn) {
        static $siap = false;
        if ($siap) return;
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS jadual_selenggara_status (
            id INT AUTO_INCREMENT PRIMARY KEY,
            tahun SMALLINT NOT NULL,
            department_id VARCHAR(64) COLLATE utf8mb4_unicode_ci NOT NULL,
            pusingan TINYINT NOT NULL,
            tarikh_siap DATE DEFAULT NULL,
            dikemaskini_oleh INT DEFAULT NULL,
            UNIQUE KEY uk_jss (tahun, department_id, pusingan)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $siap = true;
    }
}

// $hasil guna ID jabatan + nombor pusingan sebagai key, dan tarikh siap sebagai nilai.
if (!function_exists('jadual_status_tahun')) {
    function jadual_status_tahun($conn, $tahun) {
        $hasil = [];
        try {
            sedia_jadual_status($conn);
            $res = q($conn, "SELECT department_id, pusingan, tarikh_siap FROM jadual_selenggara_status WHERE tahun = ?", 'i', [(int)$tahun]);
            while ($res && ($r = mysqli_fetch_assoc($res))) {
                $hasil[(string)$r['department_id']][(int)$r['pusingan']] = (string)$r['tarikh_siap'];
            }
        } catch (Throwable $e) {}
        return $hasil;
    }
}

// $tanda[jabatan][pusingan] tentukan pusingan mana dah siap. Tanda yg dah ada kekal, tarikh asal pun kekal.
if (!function_exists('simpan_jadual_status')) {
    function simpan_jadual_status($conn, $tahun, $tanda, $jabatanSah, $memberId = 0) {
        $tahun = (int)$tahun;
        $bil   = bil_pusingan_selenggara();
        $oleh  = ((int)$memberId > 0) ? (int)$memberId : null;
        try {
            sedia_jadual_status($conn);
            $lama = jadual_status_tahun($conn, $tahun);
            mysqli_begin_transaction($conn);
            $ins = mysqli_prepare($conn, "INSERT INTO jadual_selenggara_status (tahun, department_id, pusingan, tarikh_siap, dikemaskini_oleh) VALUES (?, ?, ?, CURDATE(), ?)");
            $del = mysqli_prepare($conn, "DELETE FROM jadual_selenggara_status WHERE tahun = ? AND department_id = ? AND pusingan = ?");
            foreach ($jabatanSah as $d => $_) {
                $d = (string)$d;
                for ($p = 1; $p <= $bil; $p++) {
                    $mahu = !empty($tanda[$d][$p]);
                    $ada  = isset($lama[$d][$p]);
                    if ($mahu && !$ada) {
                        mysqli_stmt_bind_param($ins, "isii", $tahun, $d, $p, $oleh);
                        mysqli_stmt_execute($ins);
                    } elseif (!$mahu && $ada) {
                        mysqli_stmt_bind_param($del, "isi", $tahun, $d, $p);
                        mysqli_stmt_execute($del);
                    }
                }
            }
            mysqli_commit($conn);
            $baru = jadual_status_tahun($conn, $tahun);
            foreach ($jabatanSah as $d => $_) {
                $d = (string)$d;
                for ($p = 1; $p <= $bil; $p++) {
                    $key = $tahun . '_' . $d . '_' . $p;
                    if (isset($baru[$d][$p])) {
                        firebase_sync_record('jadual_selenggara_status', $key, [
                            'tahun' => $tahun,
                            'department_id' => $d,
                            'pusingan' => $p,
                            'tarikh_siap' => $baru[$d][$p],
                            'dikemaskini_oleh' => $oleh
                        ]);
                    } else {
                        firebase_delete_record('jadual_selenggara_status', $key);
                    }
                }
            }
            return true;
        } catch (Throwable $e) {
            try { mysqli_rollback($conn); } catch (Throwable $e2) {}
            return false;
        }
    }
}

// Sediakan ringkasan berapa jabatan yg dah siap semua pusingan, siap sebahagian, atau belum mula.
if (!function_exists('status_jadual_jabatan')) {
    function status_jadual_jabatan($conn, $tahun = null) {
        $tahun = (int)($tahun ?: date('Y'));
        $bil   = bil_pusingan_selenggara();
        $jab   = senarai_jabatan($conn);                 // jabatan yg ada aset je
        $tanda = jadual_status_tahun($conn, $tahun);
        $hasil = ['jumlah' => count($jab), 'sudah' => 0, 'sebahagian' => 0, 'belum' => 0, 'senarai_belum' => [], 'ada_data' => !empty($tanda)];
        foreach ($jab as $id => $nama) {
            $n = isset($tanda[(string)$id]) ? count($tanda[(string)$id]) : 0;
            if ($n >= $bil)    $hasil['sudah']++;
            elseif ($n > 0)    $hasil['sebahagian']++;
            else { $hasil['belum']++; $hasil['senarai_belum'][] = ['id' => $id, 'nama' => $nama]; }
        }
        return $hasil;
    }
}