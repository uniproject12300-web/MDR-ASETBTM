<?php

function peta_aduan() {
    return [
        // Data yg pengadu isi. Nama kat kanan tu alternatif nama column, sbb kadang² nama dlm database lain-lain.
        'no_rujukan'        => ['no_rujukan', 'no_laporan', 'no_rujukan_aduan'],
        'telefon'           => ['phone_ext', 'no_tel', 'telefon', 'sambungan'],
        'tarikh_aduan'      => ['tarikh_aduan', 'created_at'],
        'jenis_aduan'       => ['jenis_aduan'],
        'catatan_kerosakan' => ['catatan_kerosakan', 'catatan'],
        'pengadu_signed'    => ['pengadu_signed_at', 'tarikh_pengadu'],
        'pengguna_signed'   => ['pengguna_signed_at', 'pengesahan_pengguna_at', 'pengguna_tarikh', 'user_signed_at'],
        // Data tindakan Unit ICT + nama column alternatif yg mungkin ada dlm database.
        'tindakan_oleh'     => ['tindakan_oleh'],
        'tarikh_tindakan'   => ['tarikh_tindakan'],
        'tarikh_siap'       => ['tarikh_siap', 'tarikh_siap_dibaiki'],
        'tindakan_lanjut'   => ['tindakan_lanjut'],
        'vendor_nama'       => ['vendor_nama', 'vendor_name', 'nama_syarikat'],
        'vendor_telefon'    => ['vendor_no_tel', 'vendor_telefon', 'vendor_tel'],
        'vendor_ambil'      => ['vendor_tarikh_ambil', 'vendor_tarikh_diambil', 'tarikh_diambil', 'tarikh_ambil', 'vendor_ambil'],
        'vendor_pulang'     => ['vendor_tarikh_pulang', 'vendor_tarikh_kembali', 'vendor_tarikh_dikembalikan', 'tarikh_dikembalikan', 'tarikh_kembali', 'vendor_pulang'],
        'vendor_catatan'    => ['vendor_catatan', 'catatan_vendor', 'vendor_notes'],
        'btm_catatan'       => ['btm_catatan', 'catatan_btm', 'tindakan_btm', 'btm_tindakan'],
        'btm_tarikh'        => ['btm_tarikh', 'tarikh_btm'],
        'btm_signed'        => ['btm_signed_at', 'btm_tandatangan', 'tandatangan_btm'],
    ];
}

// Label untuk setiap medan tindakan yg keluar kat borang edit admin.
function medan_ict() {
    return [
        'tindakan_oleh'   => 'Tindakan Oleh',
        'tarikh_tindakan' => 'Tarikh Tindakan',
        'tarikh_siap'     => 'Tarikh Siap Dibaiki',
        'tindakan_lanjut' => 'Tindakan Lanjut',
        'vendor_nama'     => 'Nama Syarikat',
        'vendor_telefon'  => 'No. Tel',
        'vendor_ambil'    => 'Tarikh Diambil',
        'vendor_pulang'   => 'Tarikh Dikembalikan',
        'vendor_catatan'  => 'Catatan',
        'btm_catatan'     => 'Catatan',
        'btm_tarikh'      => 'Tarikh',
        'btm_signed'      => 'Tarikh Tandatangan & Cop BTM',
    ];
}

// Tgk column apa je yg sebenarnya ada dlm table aduan, so code ni boleh adjust ikut struktur database.
function lajur_aduan_info($conn) {
    static $info = null; // $info simpan senarai column. "static" tu supaya tak payah tanya database banyak kali, sekali je dah cukup.
    if ($info === null) {
        $info = [];
        $r = mysqli_query($conn, "SHOW COLUMNS FROM `aduan`");
        while ($r && ($c = mysqli_fetch_assoc($r))) $info[strtolower($c['Field'])] = $c;
    }
    return $info;
}

function peta_lajur($conn) {
    $idx = lajur_aduan_info($conn); // Senarai nama column yg betul² wujud dlm database.
    $hasil = []; // Hasil akhir: padankan data borang dgn nama column database yg sesuai.
    foreach (peta_aduan() as $kunci => $calon) { // $calon = senarai nama alternatif untuk satu data borang.
        $hasil[$kunci] = null; // Default null, kekal null kalau takde satu pun nama yg match.
        foreach ($calon as $c) { // Cuba satu-satu nama, jumpa yg pertama match terus stop.
            if (isset($idx[strtolower($c)])) { $hasil[$kunci] = $idx[strtolower($c)]['Field']; break; }
        }
    }
    return $hasil; // Hantar balik peta ni untuk page aduan guna.
}

// $a = satu rekod aduan, $P = peta column, $k = nama data (contoh: 'telefon').
// Return nilai dalam bentuk teks. Kalau column atau nilai takde, return kosong je.
function nilai_aduan($a, $P, $k) {
    $c = $P[$k] ?? null;
    return ($c !== null && isset($a[$c])) ? (string)$a[$c] : '';
}

// Tukar tarikh dari YYYY-MM-DD jadi DD/MM/YYYY. Kalau kosong atau 0000-00-00, tunjuk kosong je.
function tarikh_papar($s) {
    $s = trim((string)$s);
    if ($s === '' || strpos($s, '0000-00-00') === 0) return '';
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) return $m[3] . '/' . $m[2] . '/' . $m[1];
    return $s;
}

// Senarai jenis perkakasan yg boleh pilih + nama column alternatif untuk setiap satu.
function peralatan_borang() {
    return [
        'cpu'      => ['CPU', ['cpu']],
        'monitor'  => ['Monitor', ['monitor']],
        'printer'  => ['Printer / Pencetak', ['printer', 'pencetak']],
        'keyboard' => ['Keyboard / Papan Kekunci', ['keyboard', 'papan_kekunci']],
        'mouse'    => ['Mouse / Tetikus', ['mouse', 'tetikus']],
        'others'   => ['Others / Lain-lain', ['others', 'lain', 'lain_lain']],
    ];
}

// Cari column model & no siri untuk setiap jenis perkakasan, ikut struktur table aduan.
function lajur_peralatan($conn) {
    $idx = lajur_aduan_info($conn);
    $hasil = [];
    foreach (peralatan_borang() as $k => $p) {
        $label = $p[0]; $model = null; $siri = null;
        foreach ($p[1] as $al) {
            foreach (["{$al}_model", "model_{$al}"] as $c)
                if (!$model && isset($idx[$c])) $model = $idx[$c]['Field'];
            foreach (["{$al}_no_siri", "{$al}_siri", "no_siri_{$al}", "siri_{$al}", "{$al}_serial"] as $c)
                if (!$siri && isset($idx[$c])) $siri = $idx[$c]['Field'];
        }
        $hasil[$k] = [$label, $model, $siri];
    }
    return $hasil;
}

// Cari column peralatan untuk database yg simpan cuma satu model, satu no siri & satu jenis je (versi simple).
function lajur_peralatan_umum($conn) {
    $idx = lajur_aduan_info($conn);
    $cari = function ($senarai) use ($idx) {
        foreach ($senarai as $c) if (isset($idx[$c])) return $idx[$c]['Field'];
        return null;
    };
    return [
        'model' => $cari(['model', 'model_peralatan']),
        'siri'  => $cari(['no_siri', 'siri', 'serial_no']),
        'jenis' => $cari(['peralatan', 'perkakasan', 'jenis_peralatan', 'nama_peralatan', 'equipment']),
    ];
}