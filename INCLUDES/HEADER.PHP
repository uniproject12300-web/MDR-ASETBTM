<?php
$aktif = $aktif ?? '';
$tajuk = $tajuk ?? 'MDR';

// Path ikon untuk header & sidebar. Nama fail kena sama dgn yg ada dlm folder ikon.
$ikonPanah  = "ASSETS/ICONS/DROPDOWN.svg";
$ikonKeluar = "ASSETS/ICONS/LOGOUT.svg";
$akar       = __DIR__ . '/../';

// $subJabatan bina link jabatan terus dari database, so menu sentiasa ikut rekod terbaru.
$subJabatan = [];
foreach (senarai_jabatan($conn) as $jid => $jnama) {
    $subJabatan['d' . $jid] = [$jnama, 'JABATAN.php?id=' . urlencode($jid)];
}

$menu = [
    'JABATAN' => ['url' => 'JABATAN.php', 'sub' => $subJabatan],
    'LAPORAN' => ['url' => 'ADUAN.php', 'sub' => [
        'aduan'       => ['ADUAN', 'ADUAN.php'],
        'borangaduan' => ['BORANG ADUAN ICT', 'BORANGADUAN.php'],
    ]],
    'PENYELENGGARAAN' => ['url' => 'JADUALSEL.php', 'sub' => [
        'jadualsel' => ['JADUAL SELENGGARA', 'JADUALSEL.php'],
        'borangsel' => ['BORANG SELENGGARA', 'BORANGSEL.php'],
    ]],
    'PENGGUNA' => ['url' => 'PENGGUNA.php', 'sub' => [
        'pengguna' => ['STAF & ADMIN', 'PENGGUNA.php'],
    ]],
];

// $memberId = ID admin yg tengah login. Dua variable lepas ni simpan senarai notifikasi & jumlah yg belum dibaca.
$memberId     = (int)($_SESSION['member_id'] ?? 0);
$notifSenarai = notif_aduan($conn, $memberId, 8);
$belumBaca    = notif_belum_baca($conn, $memberId);
?>
<!DOCTYPE html>
<html lang="ms">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?= meta_app() ?>
  <title><?= h($tajuk) ?> | MDR</title>
  <link rel="stylesheet" href="CSS/STYLE.css?v=<?= @filemtime(__DIR__ . '/../CSS/STYLE.css') ?: time() ?>">
<style>
  .cari-bungkus { position: relative; }
  .cari-hasil { position: absolute; top: calc(100% + 8px); right: 0; width: 380px; max-width: 92vw; background: #fff; color: #222;
    border-radius: 10px; box-shadow: 0 8px 24px rgba(0,0,0,.25); overflow: hidden; z-index: 60; }
  .cari-item { display: flex; align-items: center; gap: 10px; padding: 10px 14px; text-decoration: none; color: inherit; border-bottom: 1px solid #eee; }
  .cari-item:hover, .cari-item.fokus { background: #fbeeea; }
  .cari-jenis { flex: none; font-size: 10px; font-weight: 700; color: #fff; background: #650015; border-radius: 4px; padding: 2px 6px; }
  .cari-jenis.staf { background: #2e6f9a; }
  .cari-isi { display: flex; flex-direction: column; min-width: 0; }
  .cari-isi strong { font-size: 13px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .cari-isi small { font-size: 11px; color: #777; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .cari-kosong, .cari-semua { display: block; padding: 10px 14px; font-size: 12px; text-align: center; color: #777; }
  .notif-semua { background: none; border: 0; padding: 0; cursor: pointer; font: inherit; font-size: 12px; font-weight: 600; color: #650015; }
  .notif-semua:hover { text-decoration: underline; }
  .cari-semua { color: #650015; font-weight: 600; text-decoration: none; background: #faf6f5; }
</style>
</head>
<body class="app <?= h($kelas ?? '') ?>">

<header class="hdr">
  <div class="hdr-brand">
    <?php // Butang ☰ cuma nampak kat phone: buka/tutup menu tepi. ?>
    <button type="button" class="hdr-menu" id="btnMenu" aria-label="Buka menu" aria-expanded="false">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
    </button>
    <img src="ASSETS/MDRLOGO.png" alt="Logo MDR">
    <span>MAJLIS DAERAH ROMPIN<br>MDR</span>
  </div>
  <div class="hdr-tools">
    <form action="CARI.php" method="get" role="search" style="display:contents">
      <div class="cari-bungkus">
        <input type="search" name="q" class="hdr-search" placeholder="e.g: Staff/No. Siri" value="<?= h($_GET['q'] ?? '') ?>" autocomplete="off">
        <div class="cari-hasil" id="cariHasil" hidden></div>
      </div>
    </form>

    <div class="notif-bungkus">
      <button type="button" class="hdr-icon notif-btn" id="btnNotif" title="Notifikasi" aria-expanded="false">
        <img src="ASSETS/ICONS/BELL.svg" alt="Notifikasi">
        <?php if ($belumBaca > 0): ?><span class="notif-lencana"></span><?php endif; ?>
      </button>

      <div class="notif-panel" id="panelNotif" hidden>
        <div class="notif-kepala">
          <strong>Notifikasi</strong>
          <?php if ($belumBaca > 0): ?>
            <form method="post" action="TANDABACA.php" style="margin:0"><?= csrf_field() ?><button type="submit" class="notif-semua">Tanda semua dibaca</button></form>
          <?php endif; ?>
        </div>

        <?php if (!$notifSenarai): ?>
          <div class="notif-kosong">Tiada aduan.</div>
        <?php else: foreach ($notifSenarai as $nt):
            $ntId   = $nt[array_key_first($nt)];
            $ntBaru = empty($nt['sudah_baca']);
            $ntNama = $nt['nama_staf'] ?: 'Staf';
            $ntInfo = ambil($nt, ['catatan_kerosakan', 'jenis_aduan'], '');
            $ntMasa = recent_activity(ambil($nt, ['pengadu_signed_at', 'tarikh_aduan', 'created_at']));
            $ntSelesai = kelas_status(ambil($nt, ['status', 'status_aduan'], '')) === 'lencana-hijau';
        ?>
          <a class="notif-item <?= $ntBaru ? 'baru' : 'dibaca' ?><?= $ntSelesai ? ' selesai' : '' ?>" href="ADUANLIHAT.php?id=<?= urlencode($ntId) ?>">
            <span class="notif-titik"<?= $ntSelesai ? ' title="Aduan selesai"' : '' ?>></span>
            <span class="notif-isi">
              <strong>Aduan daripada <?= h($ntNama) ?></strong>
              <small><?= h(trim($ntInfo . ($ntInfo && $ntMasa ? ' • ' : '') . $ntMasa)) ?></small>
            </span>
          </a>
        <?php endforeach; endif; ?>

        <div class="notif-kaki"><a href="NOTIFICATION.php">Lihat semua notifikasi</a></div>
      </div>
    </div>

    <a href="DASHBOARD.php" class="hdr-icon" title="Utama"><img src="ASSETS/ICONS/HOME.svg" alt="Utama"></a>
  </div>
</header>

<aside class="side">
  <nav>
    <?php foreach ($menu as $menuNama => $m):
        $terbuka = array_key_exists($aktif, $m['sub']) || ($menuNama === 'JABATAN' && $aktif === 'jabatan'); ?>
      <div class="side-kumpulan <?= $terbuka ? 'buka' : '' ?>">
        <button type="button" class="side-main" aria-expanded="<?= $terbuka ? 'true' : 'false' ?>">
          <span><?= h($menuNama) ?></span>
          <?php if (is_file($akar . $ikonPanah)): ?>
            <img src="<?= h($ikonPanah) ?>" alt="" class="side-panah">
          <?php else: ?>
            <svg class="side-panah" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg>
          <?php endif; ?>
        </button>
        <div class="side-senarai">
          <?php foreach ($m['sub'] as $kunci => $s): ?>
            <a class="side-sub <?= $kunci === $aktif ? 'active' : '' ?>" href="<?= h($s[1]) ?>"><?= h($s[0]) ?></a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </nav>

  <div class="side-foot">
    <a href="LOGOUT.php" class="side-keluar">
      <?php if (is_file($akar . $ikonKeluar)): ?>
        <img src="<?= h($ikonKeluar) ?>" alt="">
      <?php else: ?>
        <svg class="ikon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
      <?php endif; ?>
      <span>Log Keluar</span>
    </a>
    <small>"keselesaan bersama"</small>
  </div>
</aside>
<?php // Tirai gelap belakang menu phone; tekan untuk tutup menu. ?>
<div class="side-tirai" id="tiraiMenu"></div>

<script>
  (function () {
    // Buka & tutup popup yg tunjuk notifikasi terbaru.
    var btn = document.getElementById('btnNotif');
    var panel = document.getElementById('panelNotif');
    if (btn && panel) {
      var tutup = function () { panel.setAttribute('hidden', ''); btn.setAttribute('aria-expanded', 'false'); };
      btn.addEventListener('click', function (e) {
        e.stopPropagation();
        var sedangTutup = panel.hasAttribute('hidden');
        panel.toggleAttribute('hidden', !sedangTutup);
        btn.setAttribute('aria-expanded', String(sedangTutup));
      });
      document.addEventListener('click', function (e) { if (!panel.contains(e.target)) tutup(); });
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape') tutup(); });
    }

    // Menu phone: butang ☰ buka sidebar; tekan tirai, Escape atau pautan menu untuk tutup.
    var btnMenu = document.getElementById('btnMenu');
    var tirai = document.getElementById('tiraiMenu');
    var tutupMenu = function () {
      document.body.classList.remove('menu-buka');
      if (btnMenu) btnMenu.setAttribute('aria-expanded', 'false');
    };
    if (btnMenu) {
      btnMenu.addEventListener('click', function (e) {
        e.stopPropagation();
        var buka = document.body.classList.toggle('menu-buka');
        btnMenu.setAttribute('aria-expanded', String(buka));
      });
    }
    if (tirai) tirai.addEventListener('click', tutupMenu);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') tutupMenu(); });
    document.querySelectorAll('.side a').forEach(function (a) { a.addEventListener('click', tutupMenu); });

    // Buka/tutup submenu sidebar bila tekan tajuk kumpulan.
    document.querySelectorAll('.side-main').forEach(function (b) {
      b.addEventListener('click', function () {
        var kumpulan = b.closest('.side-kumpulan');
        var buka = kumpulan.classList.toggle('buka');
        b.setAttribute('aria-expanded', String(buka));
      });
    });
  })();
</script>

<script>
  (function () {
    // Hantar teks carian ke endpoint, lepas tu tunjuk hasil dlm dropdown kat bawah kotak carian.
    var inp = document.querySelector('.hdr-search');
    var kotak = document.getElementById('cariHasil');
    if (!inp || !kotak) return;
    var timer, ctrl;

    function esc(s) {
      return String(s).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
      });
    }
    function tutup() { kotak.hidden = true; kotak.innerHTML = ''; }
    function papar(data, q) {
      var h = '';
      if (!data.length) {
        h = '<span class="cari-kosong">Tiada hasil untuk "' + esc(q) + '"</span>';
      } else {
        data.forEach(function (d) {
          h += '<a class="cari-item" href="' + esc(d.url) + '">' +
               '<span class="cari-jenis ' + (d.jenis === 'STAF' ? 'staf' : '') + '">' + esc(d.jenis) + '</span>' +
               '<span class="cari-isi"><strong>' + esc(d.tajuk) + '</strong><small>' + esc(d.sub) + '</small></span></a>';
        });
        h += '<a class="cari-semua" href="CARI.php?q=' + encodeURIComponent(q) + '">Lihat semua hasil</a>';
      }
      kotak.innerHTML = h;
      kotak.hidden = false;
    }

    inp.addEventListener('input', function () {
      clearTimeout(timer);
      var q = inp.value.trim();
      if (!q) { tutup(); return; }
      timer = setTimeout(function () {
        if (ctrl) ctrl.abort();
        ctrl = new AbortController();
        fetch('CARIJSON.php?q=' + encodeURIComponent(q), { signal: ctrl.signal, credentials: 'same-origin' })
          .then(function (r) { return r.ok ? r.json() : []; })
          .then(function (data) { if (inp.value.trim() === q) papar(data, q); })
          .catch(function () {});
      }, 250);
    });
    inp.addEventListener('focus', function () { if (kotak.innerHTML) kotak.hidden = false; });
    document.addEventListener('click', function (e) { if (e.target !== inp && !kotak.contains(e.target)) kotak.hidden = true; });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') kotak.hidden = true; });
  })();
</script>

<main class="main">