<?php

// Buka sesi sekali sahaja; data sesi ni digunakan untuk kenal pasti pengguna yang tengah login.
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

// Had umur ni dikongsi oleh fungsi pelupusan supaya syarat umur tak berbeza antara halaman.
// UMUR_LUPUS jadi had umur aset untuk kad cadangan pelupusan; sekarang hadnya 10 tahun.
if (!defined('UMUR_LUPUS')) define('UMUR_LUPUS', 10);

// Semakan function_exists elak function bantuan didefinisikan dua kali kalau fail ni di-include berulang.
// h() selamatkan teks untuk HTML, nn() tukar input kosong jadi null untuk database.
if (!function_exists('h')) {
    function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
}

// nn($v) kemaskan input; $v kosong jadi null, kalau ada isi ia dikembalikan selepas ruang tepi dibuang.
if (!function_exists('nn')) {
    function nn($v) { $v = trim((string)$v); return $v === '' ? null : $v; }
}

// is_admin()/is_staff() cam role daripada $_SESSION; require_*() halang masuk kalau role tak sesuai.
// Admin disemak melalui is_admin/member_id, staf pula melalui staff_id.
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

// csrf_token() cipta token rahsia, csrf_field() masukkan token tersembunyi ke borang,
// dan csrf_check() bandingkan token yang dihantar dengan token dalam sesi.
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

// flash_set($type, $msg) simpan mesej sementara; flash_get() ambil dan padam mesej tu supaya keluar sekali je.
if (!function_exists('flash_set')) {
    function flash_set($type, $msg) { $_SESSION['flash'] = ['type' => $type, 'msg' => $msg]; }
}
if (!function_exists('flash_get')) {
    function flash_get() { $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }
}

// q() jalankan pertanyaan database dengan prepared statement; $conn ialah sambungan, $sql arahan, $types jenis data, $params nilainya.
if (!function_exists('q')) {
    function q($conn, $sql, $types = '', $params = []) {
        $st = mysqli_prepare($conn, $sql);
        if ($st === false) return false;
        if ($types !== '' && !empty($params)) mysqli_stmt_bind_param($st, $types, ...$params);
        mysqli_stmt_execute($st);
        return mysqli_stmt_get_result($st);
    }
}

// Fungsi *_options() pulangkan pilihan dropdown; kod di kiri disimpan, label kanan yang pengguna nampak.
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

// badge() tukar status kepada lencana berwarna; $status ialah teks status daripada database.
if (!function_exists('badge')) {
    function badge($status) {
        $s = strtolower(trim((string)$status));
        $cls = 'lencana-kelabu';
        if (in_array($s, ['selesai', 'siap', 'completed', 'diselenggara', 'telah diselenggara', 'aktif', 'aktif'], true)) $cls = 'lencana-hijau';
        elseif (in_array($s, ['dalam_proses', 'dalam proses', 'pembekal', 'dijadualkan'], true)) $cls = 'lencana-oren';
        elseif (in_array($s, ['baru', 'rosak', 'batal', 'lupus', 'tidak aktif'], true)) $cls = 'lencana-merah';
        $label = status_aduan_options()[$s] ?? ucwords(str_replace('_', ' ', $s !== '' ? $s : '-'));
        return '<span class="lencana ' . $cls . '">' . h($label) . '</span>';
    }
}

// page_head() buka rangka HTML; $title jadi tajuk tab, $back_url pautan balik, dan mesej flash dipaparkan jika ada.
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
// page_foot() tutup elemen utama HTML yang dibuka oleh page_head().
if (!function_exists('page_foot')) {
    function page_foot() { echo '</div></body></html>'; }
}

// boleh_edit() tentukan sama ada $lajur boleh diedit; ID dan lajur tarikh automatik dikunci.
if (!function_exists('boleh_edit')) {
    function boleh_edit($lajur, $idcol) { return $lajur !== $idcol && substr($lajur, -3) !== '_at'; }
}

// Bahagian ni kira umur aset dan sediakan nombor untuk kad pelupusan dekat dashboard.

// umur_aset() terima tarikh atau tahun; pulangkan beza tahun, atau null kalau input tak boleh dibaca.
if (!function_exists('umur_aset')) {
    function umur_aset($tarikh) {
        if (!preg_match('/^(\d{4})/', trim((string)$tarikh), $m)) return null;
        $tahun = (int)$m[1];
        if ($tahun < 1900) return null;
        return (int)date('Y') - $tahun;
    }
}

// semak_lupus() pulangkan 1 jika umur cukup UMUR_LUPUS tahun, kalau belum pulangkan 0.
if (!function_exists('semak_lupus')) {
    function semak_lupus($tarikhAtauTahun) {
        $umur = umur_aset($tarikhAtauTahun);
        return ($umur !== null && $umur >= UMUR_LUPUS) ? 1 : 0;
    }
}

// statistik_aset() kira jumlah dan kumpulan umur aset, serta senarai lima aset tertua untuk dashboard.
if (!function_exists('statistik_aset')) {
    function statistik_aset($conn) {
        // $hasil pegang kiraan default; kalau query gagal, fungsi pulangkan nilai kosong ni.
        $hasil = [
            'jumlah' => 0, 'aktif' => 0, 'layak_lupus' => 0, 'belum_layak' => 0, 'tiada_tarikh' => 0,
            'kumpulan' => ['u0' => 0, 'u5' => 0, 'u10' => 0, 'u15' => 0],
            'senarai_lama' => [],
        ];
        try {
            $res = q($conn, "SELECT asset_id, department_id, sub_category, brand, model, purchase_date, status
                             FROM assets ORDER BY purchase_date ASC");
        } catch (Throwable $e) { return $hasil; }
        if (!$res) return $hasil;

        // $L ialah umur minimum pelupusan; $a ialah satu rekod aset yang sedang dikira.
        $L = UMUR_LUPUS;
        while ($a = mysqli_fetch_assoc($res)) {
            $hasil['jumlah']++;
            if (in_array(strtolower(trim((string)$a['status'])), ['active', 'aktif'], true)) $hasil['aktif']++;

            // Kira umur daripada tarikh beli; kalau tarikh tiada, asingkan aset ni daripada kiraan umur.
            $umur = umur_aset($a['purchase_date']);
            if ($umur === null) { $hasil['tiada_tarikh']++; continue; }

            if (semak_lupus($a['purchase_date'])) {
                $hasil['layak_lupus']++;
                if (count($hasil['senarai_lama']) < 5) { $a['umur'] = $umur; $hasil['senarai_lama'][] = $a; }
            } else {
                $hasil['belum_layak']++;
            }
            // $k pilih kumpulan umur supaya carta boleh kira aset bawah 5, 5-9, 10-14 atau 15+ tahun.
            $k = $umur < $L / 2 ? 'u0' : ($umur < $L ? 'u5' : ($umur < $L + 5 ? 'u10' : 'u15'));
            $hasil['kumpulan'][$k]++;
        }
        return $hasil;
    }
}

// Kira aduan yang statusnya ada perkataan $kata, contohnya 'lupus' atau 'selesai'.
if (!function_exists('bilangan_aduan_status')) {
    function bilangan_aduan_status($conn, $kata) {
        try {
            // $col cari nama lajur status yang betul; $like jadikan $kata carian teks separa.
            $col = lajur_pertama($conn, 'aduan', ['status', 'status_aduan']);
            if (!$col) return 0;
            $like = '%' . addcslashes((string)$kata, '%_\\') . '%';
            $res = q($conn, "SELECT COUNT(*) AS n FROM aduan WHERE LOWER(TRIM(`$col`)) LIKE ?", 's', [$like]);
            // $row mengandungi kiraan database; kalau kosong, fungsi pulangkan 0.
            $row = $res ? mysqli_fetch_assoc($res) : null;
            return (int)($row['n'] ?? 0);
        } catch (Throwable $e) { return 0; }
    }
}

// Kira aset yang ada rekod KEW.PA.15 pada $tahun; No. Siri rekod kena sepadan dengan asset_id.
if (!function_exists('status_penyelenggaraan')) {
    function status_penyelenggaraan($conn, $tahun = null, $hanyaAktif = true) {
        // Kalau tahun tak diberi guna tahun sekarang; $tapis hadkan kiraan kepada aset aktif jika diminta.
        $tahun = (int)($tahun ?: date('Y'));
        $tapis = $hanyaAktif ? "AND LOWER(TRIM(COALESCE(a.`status`,''))) IN ('active','aktif')" : '';
        try {
            // Kira No. Siri unik yang ada rekod servis pada tahun ini, kemudian pulangkan jumlahnya.
            $res = q($conn, "SELECT COUNT(DISTINCT a.asset_id) AS n
                FROM assets a JOIN rekod_selenggara r
                  ON CONVERT(r.no_siri USING utf8mb4) COLLATE utf8mb4_unicode_ci
                   = CONVERT(a.asset_id USING utf8mb4) COLLATE utf8mb4_unicode_ci
                WHERE YEAR(r.tarikh) = ? $tapis", 'i', [$tahun]);
            $row = $res ? mysqli_fetch_assoc($res) : null;
        // ada_rekod=true maksud query berjaya; sudah ialah bilangan aset yang jumpa rekod.
        return ['ada_rekod' => true, 'sudah' => (int)($row['n'] ?? 0)];
        } catch (Throwable $e) {
        // Kalau query bermasalah, bezakan daripada keputusan sah yang jumlahnya memang sifar.
            return ['ada_rekod' => false, 'sudah' => 0];
        }
    }
}

if (!function_exists('semak_lupus')) {
    // Fallback lama: hanya didefinisikan kalau semak_lupus() belum disediakan oleh fail lain.
    // $Years ialah tahun perolehan; fungsi pulangkan 1 kalau dah cukup 10 tahun, selain itu 0.
    function semak_lupus($Years) {
        $Years = (int)$Years;
        if ($Years <= 0) {
            return 0;
        }
        $umur = (int)date('Y') - $Years;
        return ($umur >= 10) ? 1 : 0;
    }
}
if (!function_exists('senarai_jabatan')) {
    // Ambil semua jabatan dan pulangkan peta [ID jabatan => nama] untuk menu.
    function senarai_jabatan($conn): array
    {
        // $hasil akan diisi dengan ID dan nama setiap jabatan yang berjaya dibaca.
        $hasil = [];
        // Ambil semua jabatan untuk menu; nama jadual dan lajur di sini mesti ikut database projek.
        $q = $conn->query("SELECT department_id, department_name FROM departments ORDER BY department_name ASC");
        if (!$q) { die('Query jabatan gagal: ' . $conn->error); }
        while ($r = $q->fetch_assoc()) {
            $hasil[$r['department_id']] = $r['department_name'];
        }
        return $hasil;
    }
}
