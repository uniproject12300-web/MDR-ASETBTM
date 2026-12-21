<?php
// Connect to database and load PHPMailer classes
include("INCLUDES/DB.PHP");
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/PHPMailer/Exception.php';
require_once __DIR__ . '/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/SMTP.php';

// Block access if user is not logged in as staff
if (empty($_SESSION['staff_id'])) {
    header("Location: LOGIN.PHP");
    exit();
}

// Get staff ID and name from session, and prepare empty error message string
$staff_id  = (int)$_SESSION['staff_id'];
$namaStaff = $_SESSION['nama'] ?? 'Staff';
$errorMsg  = "";
$stmtAssets = mysqli_prepare($conn, "SELECT asset_id, sub_category, brand, model, location, status
                                     FROM assets WHERE custodian_staff_id = ? ORDER BY asset_id");
mysqli_stmt_bind_param($stmtAssets, "i", $staff_id);
mysqli_stmt_execute($stmtAssets);
$assetsStaf = mysqli_fetch_all(mysqli_stmt_get_result($stmtAssets), MYSQLI_ASSOC);
$pilihanPeralatan = [
    'Monitor' => 'Monitor',
    'CPU' => 'CPU',
    'Keyboard' => 'Keyboard',
    'Mouse' => 'Mouse',
    'Laptop' => 'Laptop',
    'Pendrive' => 'Pendrive',
    'Hard disk' => 'Hard disk',
    'Printer' => 'Printer',
    'Lain-lain' => 'Lain-lain',
];
// Padankan sub kategori aset (cth "Monitor LED", "Tetikus") dgn pilihan dlm dropdown Peralatan. '' kalau tak padan.
function kategori_peralatan($subKategori) {
    $namaKategori = mb_strtolower(trim((string)$subKategori));
    if (strpos($namaKategori, 'monitor') !== false) return 'Monitor';
    if (strpos($namaKategori, 'cpu') !== false || strpos($namaKategori, 'komputer') !== false) return 'CPU';
    if (strpos($namaKategori, 'keyboard') !== false || strpos($namaKategori, 'papan kekunci') !== false) return 'Keyboard';
    if (strpos($namaKategori, 'mouse') !== false || strpos($namaKategori, 'tetikus') !== false) return 'Mouse';
    if (strpos($namaKategori, 'laptop') !== false) return 'Laptop';
    if (strpos($namaKategori, 'pendrive') !== false || strpos($namaKategori, 'flash') !== false) return 'Pendrive';
    if (strpos($namaKategori, 'hard disk') !== false || strpos($namaKategori, 'hdd') !== false) return 'Hard disk';
    if (strpos($namaKategori, 'printer') !== false || strpos($namaKategori, 'pencetak') !== false) return 'Printer';
    return '';
}

$asetMengikutPeralatan = [];
foreach ($assetsStaf as $asetStaf) {
    $kategori = kategori_peralatan($asetStaf['sub_category'] ?? '');
    if ($kategori !== '' && !empty($asetStaf['asset_id'])) {
        $asetMengikutPeralatan[$kategori][] = (string)$asetStaf['asset_id'];
    }
}
foreach ($asetMengikutPeralatan as &$senaraiAset) $senaraiAset = array_values(array_unique($senaraiAset));
unset($senaraiAset);

// CHECK IF IN EDIT MODE (?edit_id=...)
$editData = null;
if (!empty($_GET['edit_id'])) {
    $edit_id = (int)$_GET['edit_id'];
    // Fetch existing complaint only if it belongs to this staff member AND status is still 'baru' (new)
    $stEdit  = mysqli_prepare($conn, "SELECT * FROM aduan WHERE aduan_id = ? AND staff_id = ? AND LOWER(TRIM(status)) = 'baru' LIMIT 1");
    mysqli_stmt_bind_param($stEdit, "ii", $edit_id, $staff_id);
    mysqli_stmt_execute($stEdit);
    $editData = mysqli_fetch_assoc(mysqli_stmt_get_result($stEdit));
}

// ASET YANG DISCAN MELALUI QR (diset oleh IMBAS.php). Guna sekali je, lepas tu buang dari sesi
// supaya borang tak terus terisi dgn aset lama bila staf buka portal lain kali.
$asetImbas = null;
if (!empty($_SESSION['scanned_asset_id'])) {
    $idImbas = (string)$_SESSION['scanned_asset_id'];
    unset($_SESSION['scanned_asset_id']);
    $stImbas = mysqli_prepare($conn, "SELECT asset_id, sub_category, brand, model, location FROM assets WHERE asset_id = ? LIMIT 1");
    mysqli_stmt_bind_param($stImbas, "s", $idImbas);
    mysqli_stmt_execute($stImbas);
    $asetImbas = mysqli_fetch_assoc(mysqli_stmt_get_result($stImbas)) ?: null;
    if ($editData) $asetImbas = null; // Mod edit aduan lama: jangan tindih data aduan tu.
}

// 1. HANDLE FORM SUBMISSION (CREATE NEW OR UPDATE EXISTING COMPLAINT)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_aduan'])) {
    // Clean and collect form inputs
    $edit_aduan_id = (int)($_POST['edit_aduan_id'] ?? 0);
    $phone_ext     = trim($_POST['phone'] ?? '');
    $tarikh_aduan  = trim($_POST['date'] ?? date('Y-m-d'));
    $jenis_aduan   = trim($_POST['type'] ?? '');
    $equipment     = trim($_POST['equipment'] ?? '');
    $otherEquipment = trim($_POST['other_equipment'] ?? '');
    $assetReference = trim($_POST['asset_reference'] ?? '');
    $namaPeralatan = $equipment === 'Lain-lain' ? $otherEquipment : ($pilihanPeralatan[$equipment] ?? '');
    $asset_id = mb_substr($namaPeralatan, 0, 30);
    $asset_reference = mb_substr($assetReference, 0, 30);
    $catatan       = trim($_POST['details'] ?? '');

    // Validate that required fields are not empty
    if ($phone_ext === '' || $tarikh_aduan === '' || $jenis_aduan === '' || $catatan === '' || $namaPeralatan === '') {
        $errorMsg = "Sila lengkapkan semua ruangan wajib.";
    } elseif ($edit_aduan_id > 0) {
        // UPDATE MODE: Update existing record in database
        $sqlUpdate = "UPDATE aduan 
                      SET asset_id = ?, phone_ext = ?, tarikh_aduan = ?, jenis_aduan = ?, catatan_kerosakan = ?
                      WHERE aduan_id = ? AND staff_id = ? AND LOWER(TRIM(status)) = 'baru'";
        $stmtUpd = mysqli_prepare($conn, $sqlUpdate);
        mysqli_stmt_bind_param($stmtUpd, "sssssii", $asset_id, $phone_ext, $tarikh_aduan, $jenis_aduan, $catatan, $edit_aduan_id, $staff_id);

        // Redirect to the view page if update succeeds, otherwise show error
        if (mysqli_stmt_execute($stmtUpd)) {
            firebase_sync_record('aduan', (string)$edit_aduan_id, [
                'aduan_id' => (int)$edit_aduan_id,
                'asset_id' => $asset_id,
                'asset_reference' => $asset_reference,
                'staff_id' => $staff_id,
                'phone_ext' => $phone_ext,
                'tarikh_aduan' => $tarikh_aduan,
                'jenis_aduan' => $jenis_aduan,
                'catatan_kerosakan' => $catatan,
                'status' => 'baru'
            ]);
            header("Location: CLIENT_ADUANVIEW.PHP?id=" . $edit_aduan_id . "&berjaya=1");
            exit();
        } else {
            $errorMsg = "Gagal mengemas kini aduan: " . mysqli_error($conn);
        }
    } else {
        // NEW COMPLAINT MODE: Insert new record into database with status 'baru'
        $noRujukan = 'MDR/ADUAN/' . date('Y') . '/' . strtoupper(bin2hex(random_bytes(5)));
        $sqlInsert = "INSERT INTO aduan (asset_id, staff_id, phone_ext, tarikh_aduan, jenis_aduan, catatan_kerosakan, pengadu_signed_at, status)
                      VALUES (?, ?, ?, ?, ?, ?, NOW(), 'baru')";
        $stmt = mysqli_prepare($conn, $sqlInsert);
        mysqli_stmt_bind_param($stmt, "sissss", $asset_id, $staff_id, $phone_ext, $tarikh_aduan, $jenis_aduan, $catatan);

        if (mysqli_stmt_execute($stmt)) {
            // Get the newly generated auto-increment ID for redirects and notifications.
            $new_aduan_id = mysqli_insert_id($conn);
            $paparAset    = $asset_id !== '' ? $asset_id : '-';
            firebase_sync_record('aduan', (string)$new_aduan_id, [
                'aduan_id' => (int)$new_aduan_id,
                'no_rujukan' => $noRujukan,
                'asset_id' => $asset_id,
                'asset_reference' => $asset_reference,
                'staff_id' => $staff_id,
                'phone_ext' => $phone_ext,
                'tarikh_aduan' => $tarikh_aduan,
                'jenis_aduan' => $jenis_aduan,
                'catatan_kerosakan' => $catatan,
                'status' => 'baru'
            ]);

            // A. Save an in-app notification record into the 'notification' table
            try {
                $adminRows = mysqli_query($conn, "SELECT member_id FROM ict_members");
                $stNotif = mysqli_prepare($conn, "INSERT INTO notification (member_id, aduan_id, channel, sent_at, status) VALUES (?, ?, 'app', NOW(), 'sent')");
                if ($adminRows && $stNotif) {
                    while ($adminRow = mysqli_fetch_assoc($adminRows)) {
                        $adminId = (int)$adminRow['member_id'];
                        mysqli_stmt_bind_param($stNotif, "ii", $adminId, $new_aduan_id);
                        mysqli_stmt_execute($stNotif);
                    }
                }
            } catch (Throwable $e) {
                error_log('Gagal menyimpan notifikasi aplikasi aduan: ' . $e->getMessage());
            }

            // Helper closure to safely read environment variables across different server configs
            $env = function($key) {
                return function_exists('mdr_env') ? mdr_env($key) : (getenv($key) ?: ($_SERVER[$key] ?? ($_SERVER['REDIRECT_' . $key] ?? '')));
            };

            // B. Send Telegram Notification via cURL
            $botToken = $env('MDR_TELEGRAM_TOKEN');
            $chatIds  = array_values(array_unique(array_filter(array_map('trim', preg_split('/[,;\s]+/', (string)$env('MDR_TELEGRAM_CHAT_ID'))))));

            if ($botToken !== '' && $chatIds) {
                $teksTele = "📢 ADUAN KEROSAKAN ICT BAHARU\n"
                          . "No. Rujukan: $noRujukan\n"
                          . "Pengadu: $namaStaff\n"
                          . "No. Tel: $phone_ext\n"
                          . "Tarikh: " . date('d/m/Y', strtotime($tarikh_aduan)) . "\n"
                          . "ID Aset: $paparAset\n"
                          . "Jenis Aduan: " . strtoupper($jenis_aduan) . "\n"
                          . "Catatan: $catatan";

                foreach ($chatIds as $chatId) {
                    if (!preg_match('/^-?\d+$/', $chatId)) continue;
                    $ch = curl_init("https://api.telegram.org/bot{$botToken}/sendMessage");
                    curl_setopt($ch, CURLOPT_POST, true);
                    curl_setopt($ch, CURLOPT_POSTFIELDS, ['chat_id' => $chatId, 'text' => $teksTele]);
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
                    $telegramResult = curl_exec($ch);
                    $telegramHttp = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);
                    if ($telegramResult === false || $telegramHttp !== 200) {
                        error_log('Notifikasi Telegram gagal dihantar ke chat. HTTP: ' . $telegramHttp);
                    } else {
                        $telegramData = json_decode((string)$telegramResult, true);
                        if (!is_array($telegramData) || empty($telegramData['ok'])) {
                            error_log('Notifikasi Telegram ditolak oleh bot API.');
                        }
                    }
                }
            }

            // C. Send Email Notification via Gmail SMTP using PHPMailer
            // MDR_SMTP_USERNAME = satu akaun Gmail PENGIRIM sahaja. Penerima diambil dari ict_members.
            $smtpUser = trim((string)$env('MDR_SMTP_USERNAME'));
            $smtpPass = $env('MDR_SMTP_PASSWORD');
            if ($smtpUser !== '' && !filter_var($smtpUser, FILTER_VALIDATE_EMAIL)) {
                error_log('MDR_SMTP_USERNAME mesti satu alamat email pengirim sahaja. Email notifikasi tidak dihantar.');
                $smtpUser = '';
            }
            $smtpRecipients = [];
            $resAdminEmail = mysqli_query($conn, "SELECT email FROM ict_members WHERE email IS NOT NULL AND TRIM(email) <> ''");
            if ($resAdminEmail) {
                while ($rowAdminEmail = mysqli_fetch_assoc($resAdminEmail)) {
                    $smtpRecipients[] = trim((string)$rowAdminEmail['email']);
                }
            } else {
                error_log('Gagal mendapatkan penerima email admin dari database: ' . mysqli_error($conn));
            }
            $smtpRecipients = array_values(array_unique(array_filter($smtpRecipients)));
            $validRecipients = [];
            foreach ($smtpRecipients as $recipient) {
                if (filter_var($recipient, FILTER_VALIDATE_EMAIL)) $validRecipients[] = $recipient;
                else error_log('Alamat penerima email notifikasi tidak sah.');
            }

            if ($smtpUser !== '' && $smtpPass !== '' && $validRecipients && class_exists(PHPMailer::class)) {
                try {
                    $mail = new PHPMailer(true);
                    $mail->isSMTP();
                    $mail->Host       = 'smtp.gmail.com';
                    $mail->SMTPAuth   = true;
                    $mail->Username   = $smtpUser;
                    $mail->Password   = $smtpPass;
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                    $mail->Port       = 587;

                    $mail->setFrom($smtpUser, 'Sistem Pengurusan Aset BTM MDR');
                    foreach ($validRecipients as $recipient) $mail->addAddress($recipient);
                    $mail->isHTML(true);
                    $mail->Subject = "Aduan Kerosakan ICT Baharu - $noRujukan";
                    $mail->Body    = "
                        <h3>Notifikasi Aduan Kerosakan ICT Baharu</h3>
                        <p><strong>No. Rujukan:</strong> $noRujukan</p>
                        <p><strong>Nama Pengadu:</strong> $namaStaff</p>
                        <p><strong>No. Telefon:</strong> $phone_ext</p>
                        <p><strong>Tarikh Aduan:</strong> " . date('d/m/Y', strtotime($tarikh_aduan)) . "</p>
                        <p><strong>ID Aset:</strong> $paparAset</p>
                        <p><strong>Jenis Aduan:</strong> " . strtoupper($jenis_aduan) . "</p>
                        <p><strong>Catatan Kerosakan:</strong><br>" . nl2br(htmlspecialchars($catatan)) . "</p>
                    ";
                    $mail->send();
                } catch (Exception $e) {
                    error_log('Notifikasi email aduan gagal dihantar: ' . $e->getMessage());
                }
            }

            // Redirect to the view page with a success flag
            header("Location: CLIENT_ADUANVIEW.PHP?id=" . $new_aduan_id . "&berjaya=1");
            exit();
        } else {
            $errorMsg = "Gagal menyimpan aduan: " . mysqli_error($conn);
        }
    }
}

// 2. FETCH THIS STAFF MEMBER'S COMPLAINT HISTORY FROM DATABASE
$senaraiAduan = [];
$stHist = mysqli_prepare($conn, "SELECT aduan_id, asset_id, tarikh_aduan, jenis_aduan, catatan_kerosakan, status 
                                 FROM aduan WHERE staff_id = ? ORDER BY aduan_id DESC");
mysqli_stmt_bind_param($stHist, "i", $staff_id);
mysqli_stmt_execute($stHist);
$resHist = mysqli_stmt_get_result($stHist);
while ($rowH = mysqli_fetch_assoc($resHist)) {
    $senaraiAduan[] = $rowH;
}

// Set default form values (pre-fill with old data if editing, or scanned QR asset ID if available)
$valPhone   = $editData['phone_ext'] ?? '';
$valDate    = $editData['tarikh_aduan'] ?? date('Y-m-d');
$valType    = strtolower(trim((string)($editData['jenis_aduan'] ?? '')));
$valAsset   = $editData['asset_id'] ?? '';
$valDetails = $editData['catatan_kerosakan'] ?? '';
$valEquipment = '';
$valOtherEquipment = '';
$valAssetReference = '';
if (preg_match('/^(.+?) \(ID Aset: (.*)\)$/u', $valAsset, $assetParts)) {
    if (isset($pilihanPeralatan[$assetParts[1]])) {
        $valEquipment = $assetParts[1];
        $valAssetReference = $assetParts[2];
    } else {
        $valEquipment = 'Lain-lain';
        $valOtherEquipment = $assetParts[1];
        $valAssetReference = $assetParts[2];
    }
} elseif (isset($pilihanPeralatan[$valAsset])) {
    $valEquipment = $valAsset;
} elseif ($valAsset !== '') {
    // Keep an older free-text asset ID visible until the staff member selects its equipment type.
    $valAssetReference = $valAsset;
}

// Isi automatik peralatan & No. Siri dari aset yg discan. Sub kategori yg tak ada dlm dropdown masuk "Lain-lain".
if ($asetImbas) {
    $kategoriImbas = kategori_peralatan($asetImbas['sub_category'] ?? '');
    $valEquipment = $kategoriImbas !== '' ? $kategoriImbas : 'Lain-lain';
    $valOtherEquipment = $kategoriImbas !== '' ? '' : trim(ambil($asetImbas, ['sub_category'], trim(($asetImbas['brand'] ?? '') . ' ' . ($asetImbas['model'] ?? ''))));
    $valAssetReference = (string)$asetImbas['asset_id'];
}

if (isset($_POST['submit_aduan'])) {
    $valEquipment = trim((string)($_POST['equipment'] ?? ''));
    $valOtherEquipment = trim((string)($_POST['other_equipment'] ?? ''));
    $valAssetReference = trim((string)($_POST['asset_reference'] ?? ''));
}
?>
<!Doctype html>
<html lang="ms">
<head>
  <!-- Page metadata, mobile viewport setup, and title -->
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?= meta_app() ?>
  <title>Portal Staff | Majlis Daerah Rompin</title>
  <style>
    /* CSS variables, button styles, form input styles, layout grid, cards, tables, and modal dialog styling */
    @import url("https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap");
    :root{--maroon:#650015;--maroon2:#851f27;--gold:#f5c400;--ink:#241819;--muted:#76696a;--paper:#fff;--line:#eadfdb;--bg:#f8efeb}
    *{box-sizing:border-box}html,body{height:100%;margin:0;min-height:100%;font-family:Poppins,Arial,sans-serif;color:var(--ink);background:#f8efeb}
    button,input,select,textarea{font:inherit}button{cursor:pointer}a{color:inherit}
    .primary,.secondary,.link-button{min-height:44px;border-radius:8px;padding:10px 17px;font-weight:700}
    .primary{border:1px solid var(--maroon);background:var(--maroon);color:white}.primary:hover{background:var(--maroon2)}
    .secondary{border:1px solid #c8babb;background:white;color:var(--maroon)}
    .link-button{border:0;background:none;color:var(--maroon);padding:0;text-decoration:underline}
    label{display:block;font-size:12px;font-weight:600;margin:13px 0 6px}
    .input{display:block;width:100%;min-height:43px;border:1px solid #cdbfc0;border-radius:7px;background:white;padding:10px 12px;color:var(--ink)}
    textarea.input{min-height:110px;resize:vertical}
    .input:focus{outline:3px solid #f5c40055;border-color:var(--maroon)}
    body{overflow:hidden}
    .app{height:100vh;min-height:0;display:grid;grid-template-columns:260px minmax(0,1fr);grid-template-rows:70px minmax(0,1fr)}
    .topbar{grid-column:1/3;grid-row:1;display:flex;align-items:center;justify-content:space-between;gap:20px;background:#650015;color:white;padding:0 26px;box-shadow:none;z-index:2}
    .top-brand{display:flex;align-items:center;gap:11px;font-size:11px;line-height:1.35;font-weight:700}
    .top-brand img{width:42px;height:42px;object-fit:contain}
    .top-right{display:flex;align-items:center;gap:18px;font-size:12px}
    .avatar{width:35px;height:35px;display:grid;place-items:center;border-radius:50%;background:#fff;color:var(--maroon);font-weight:700}
    .avatar{border:0;padding:0;cursor:pointer}
    .profile-wrap{position:relative}
    .profile-panel{position:absolute;top:calc(100% + 13px);right:0;width:min(360px,calc(100vw - 28px));max-height:min(480px,70vh);overflow:hidden;background:#fff;color:var(--ink);border-radius:12px;box-shadow:0 12px 32px #17090b3d;z-index:30}
    .profile-panel[hidden]{display:none}
    .profile-panel-head{display:flex;justify-content:space-between;align-items:center;padding:13px 16px;border-bottom:1px solid var(--line);font-size:13px;font-weight:700}
    .profile-panel-head span{font-size:11px;color:var(--muted);font-weight:500}
    .profile-assets{max-height:calc(min(480px,70vh) - 48px);overflow-y:auto}
    .profile-asset{padding:12px 16px;border-bottom:1px solid #f0e8e5}
    .profile-asset:last-child{border-bottom:0}
    .profile-asset strong{display:block;color:var(--maroon);font-size:12px}
    .profile-asset small{display:block;margin-top:3px;color:var(--muted);font-size:11px;line-height:1.45}
    .profile-empty{padding:18px 16px;color:var(--muted);font-size:12px}
    .side{grid-column:1;grid-row:2;background:#650015;color:white;padding:0 0 14px;display:flex;flex-direction:column;min-height:0}
    .side-label{padding:17px 18px 12px;color:#e7c9cc;font-size:10px;text-transform:uppercase;letter-spacing:.12em;font-weight:700}
    .nav{display:grid;align-content:start;gap:0;flex:1;min-height:0;overflow-y:auto}
    .nav button,.nav a{border:0;background:transparent;color:#fff;text-align:left;text-decoration:none;border-radius:8px;padding:12px 18px;display:flex;align-items:center;gap:11px;font-size:12px;font-weight:600;font-family:inherit;cursor:pointer}
    .nav button:hover,.nav button.active,.nav a:hover,.nav .side-sub:hover{background:#ffffff20}
    .nav button.active,.nav .side-sub.active{background:#ffee00;color:#000;box-shadow:none}
    .nav-icon{width:19px;text-align:center;font-size:16px;flex:none}
    .side-kumpulan{border-bottom:1px solid #ffffff35}
    .nav .side-main{width:100%;justify-content:space-between;border-radius:0;padding:14px 18px;text-transform:uppercase;font-weight:700}
    .nav .side-dashboard{border-bottom:1px solid #ffffff35}
    .side-panah{width:12px;height:12px;object-fit:contain;filter:brightness(0) invert(1);transform:rotate(-90deg);transition:transform .2s}
    .side-kumpulan.buka .side-panah{transform:rotate(0)}
    .side-senarai{display:none}
    .side-kumpulan.buka .side-senarai{display:block}
    .nav .side-sub{width:100%;padding:11px 18px;border-radius:0;border-top:1px solid #ffffff35;font-size:11px;font-weight:700;text-transform:uppercase}
    .side-foot{margin-top:auto;border-top:1px solid #ffffff35;padding:14px 18px 4px;font-size:11px;color:#e7c9cc;line-height:1.6}
    .side-logout{display:flex;align-items:center;gap:9px;color:white;text-decoration:none;font-size:13px;font-weight:700;margin-bottom:8px}
    .side-logout img{width:20px;height:20px;filter:brightness(0) invert(1)}
    .main{grid-column:2;grid-row:2;min-width:0;min-height:0;padding:clamp(20px,4vw,48px);background:linear-gradient(135deg,#f4d5cc,#fff4e7 60%,#f6e2dc);overflow:auto}
    .page{display:none;max-width:1120px;margin:0 auto}.page.active{display:block}
    .page-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:20px;margin-bottom:24px}
    .page-heading h1{font-size:clamp(23px,3vw,32px);margin:0 0 6px;color:#351719}
    .page-heading p{font-size:13px;color:var(--muted);margin:0;line-height:1.5}
    .surface{background:#fff;border:1px solid #fff;border-radius:15px;box-shadow:0 9px 28px #65001510}
    .welcome{padding:28px 32px;color:#fff;background:linear-gradient(105deg,#71151d,#bd5658 62%,#df9b85);border-radius:16px;position:relative;overflow:hidden;margin-bottom:22px}
    .welcome p{margin:0 0 6px;font-size:13px;color:#ffe5d8}.welcome h2{font-size:clamp(20px,3vw,29px);margin:0}.welcome .welcome-note{font-size:12px;margin-top:10px;color:#fff}
    .quick-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr));gap:18px}
    .quick-card{padding:24px;min-height:205px;display:flex;flex-direction:column;align-items:flex-start;border-radius:16px;transition:transform .2s,box-shadow .2s}
    .quick-card:hover{transform:translateY(-3px);box-shadow:0 14px 34px #6500151c}
    .quick-card h3{font-size:15px;margin:0 0 6px}.quick-card p{font-size:12px;color:var(--muted);line-height:1.55;margin:0 0 18px}.quick-card button{margin-top:auto;width:100%;min-height:44px}
    .quick-card .primary,.quick-card .secondary{border:1px solid var(--maroon);background:var(--maroon);color:#fff}
    .quick-card .primary:hover,.quick-card .secondary:hover{background:var(--maroon2)}
    .section-card{padding:24px}.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:3px 18px}.span2{grid-column:span 2}
    #complaintForm label{font-size:10px;font-weight:600}
    #complaintForm .input{min-height:0;border:1px solid #000;border-radius:5px;padding:6px 8px;font-family:inherit;font-size:12px}
    #complaintForm textarea.input{min-height:80px}
    .form-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:20px}
    .callout{background:#fff8df;border:1px solid #f0dc91;border-radius:9px;padding:12px 14px;font-size:12px;line-height:1.55;color:#665421;margin-bottom:18px}
    .callout-qr{background:#e9f7ee;border-color:#a9dcb9;color:#1d5b32}
    .table-wrap{overflow:auto}.table{width:100%;border-collapse:collapse;font-size:12px}
    .table th,.table td{text-align:left;padding:13px 14px;border-bottom:1px solid var(--line);white-space:nowrap}
    .table th{background:#faf5f3;color:#625456;font-size:10px;text-transform:uppercase;letter-spacing:.06em}
    .empty-row{text-align:center!important;color:var(--muted);padding:34px!important}
    .status{display:inline-block;border-radius:20px;background:#fff1bf;color:#795b00;padding:4px 9px;font-size:10px;font-weight:700;text-transform:uppercase}
    .schedule-card{padding:14px;text-align:center}.schedule-card img{display:block;width:min(100%,900px);height:auto;margin:auto}
    .modal{width:min(100%,480px);background:white;padding:26px;border-radius:15px}.modal h2{font-size:19px;margin:0 0 8px}.modal p{font-size:13px;line-height:1.6;color:var(--muted)}
    .modal-summary{background:#faf5f3;border-radius:8px;padding:13px;font-size:12px;line-height:1.7;white-space:pre-line}
    .mobile-menu{display:none}
    .avatar svg{width:20px;height:20px;display:block}
    .schedule-download{display:inline-flex;align-items:center;justify-content:center;gap:9px;padding:10px 15px;border:1px solid var(--maroon);border-radius:9px;background:var(--maroon);color:#fff;font-size:12px;font-weight:700;text-decoration:none;white-space:nowrap}
    .schedule-download:hover{background:var(--maroon2);border-color:var(--maroon2)}
    .schedule-download img{width:18px;height:18px;object-fit:contain;filter:brightness(0) invert(1)}
    .page-heading>.primary,.page-heading>.schedule-download{box-sizing:border-box;width:190px;height:44px;min-height:44px;flex:none;display:inline-flex;align-items:center;justify-content:center;text-align:center;padding:10px 12px}
    .equipment-extra{grid-column:span 2}
    @media(max-width:900px){.app{grid-template-columns:220px minmax(0,1fr)}}
    @media(max-width:650px){html,body{height:auto;overflow:auto}.app{height:auto;min-height:100vh;display:block;padding-top:60px}.topbar{position:fixed;top:0;left:0;right:0;height:60px;padding:0 14px}.top-brand img{width:36px;height:36px}.mobile-menu{display:inline-grid;place-items:center;width:36px;height:36px;border:1px solid #ffffff66;border-radius:7px;background:transparent;color:white;font-size:19px}.side{display:none;position:fixed;z-index:4;top:60px;left:0;bottom:0;width:min(290px,85vw)}.side.open{display:flex}.main{min-height:calc(100vh - 60px);padding:22px 14px 40px}.quick-grid{grid-template-columns:1fr}.form-grid{grid-template-columns:1fr}.span2,.equipment-extra{grid-column:auto}.page-heading{display:block}}
  </style>
</head>
<body>
  <div class="app" id="appView">
    <!-- Top header bar -->
    <header class="topbar">
      <div class="top-brand">
        <button class="mobile-menu" id="menuButton" type="button" aria-label="Buka menu">☰</button>
        <img src="ASSETS/MDRLOGO.png" alt="">
        <span>MAJLIS DAERAH ROMPIN<br>MDR</span>
      </div>
      <div class="top-right">
        <span class="staff-name"><?= h($namaStaff) ?></span>
        <div class="profile-wrap">
          <button type="button" class="avatar" id="profileButton" aria-label="Lihat senarai aset" aria-expanded="false" aria-controls="profilePanel">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4.5 21a7.5 7.5 0 0 1 15 0"/></svg>
          </button>
          <section class="profile-panel" id="profilePanel" aria-label="Senarai aset anda yang berdaftar" hidden>
            <div class="profile-panel-head"><strong>Senarai aset anda yang berdaftar</strong><span><?= count($assetsStaf) ?> aset</span></div>
            <div class="profile-assets">
              <?php if (!$assetsStaf): ?>
                <div class="profile-empty">Tiada aset direkodkan di bawah nama anda.</div>
              <?php else: foreach ($assetsStaf as $asetStaf):
                  $butiranAset = trim(implode(' ', array_filter([
                      $asetStaf['sub_category'] ?? '',
                      $asetStaf['brand'] ?? '',
                      $asetStaf['model'] ?? '',
                  ], function ($nilai) { return trim((string)$nilai) !== ''; })));
              ?>
                <article class="profile-asset">
                  <strong><?= h($asetStaf['asset_id']) ?></strong>
                  <small><?= h($butiranAset !== '' ? $butiranAset : 'Butiran peralatan tiada') ?><?= !empty($asetStaf['location']) ? ' · ' . h($asetStaf['location']) : '' ?></small>
                </article>
              <?php endforeach; endif; ?>
            </div>
          </section>
        </div>
      </div>
    </header>

    <!-- Left sidebar menu using data-page attributes to switch views without reloading -->
    <aside class="side" id="sidebar">
      <nav class="nav">
        <button class="side-main side-dashboard active" data-page="dashboard"><span>Dashboard</span></button>
        <div class="side-kumpulan">
          <button type="button" class="side-main" aria-expanded="false"><span>Aduan</span><img src="ASSETS/ICONS/DROPDOWN.svg" class="side-panah" alt=""></button>
          <div class="side-senarai">
            <button class="side-sub" data-page="complaint">Buat Aduan</button>
            <button class="side-sub" data-page="history">Sejarah Aduan</button>
          </div>
        </div>
        <div class="side-kumpulan">
          <button type="button" class="side-main" aria-expanded="false"><span>Penyelenggaraan</span><img src="ASSETS/ICONS/DROPDOWN.svg" class="side-panah" alt=""></button>
          <div class="side-senarai">
            <button class="side-sub" data-page="schedule">Jadual Penyelenggaraan</button>
          </div>
        </div>
      </nav>
      <div class="side-foot">
        <a href="LOGOUT.php" class="side-logout"><img src="ASSETS/ICONS/LOGOUT.svg" alt=""><span>Log Keluar</span></a>
        <small>"keselesaan bersama"</small>
      </div>
    </aside>

    <main class="main">
      <!-- TAB 1: DASHBOARD OVERVIEW -->
      <section class="page active" id="page-dashboard">
        <div class="welcome">
          <p>PORTAL STAFF</p>
          <h2>Selamat Datang, <?= h($namaStaff) ?></h2>
          <p class="welcome-note">Pilih perkhidmatan yang anda perlukan.</p>
        </div>
        <!-- 3 quick-action cards linking to Complaint Form, History, and Maintenance Schedule -->
        <div class="quick-grid">
          <article class="surface quick-card"><h3>Buat Aduan ICT</h3><p>Laporkan kerosakan peralatan, perisian atau rangkaian.</p><button class="primary" data-page="complaint">Buka Borang Aduan</button></article>
          <article class="surface quick-card"><h3>Sejarah Aduan</h3><p>Semak status dan maklumat aduan yang pernah dihantar.</p><button class="secondary" data-page="history">Lihat Sejarah</button></article>
          <article class="surface quick-card"><h3>Jadual Penyelenggaraan</h3><p>Lihat jadual penyelenggaraan peralatan ICT.</p><button class="secondary" data-page="schedule">Lihat Jadual</button></article>
        </div>
      </section>

      <!-- TAB 2: CREATE / EDIT COMPLAINT FORM -->
      <section class="page" id="page-complaint">
        <div class="page-heading">
          <div>
            <!-- Change heading and subtitle depending on whether creating or editing -->
            <h1><?= $editData ? 'Edit Borang Aduan ICT' : 'Borang Aduan ICT' ?></h1>
            <p><?= $editData ? 'Kemas kini maklumat kerosakan di bawah sebelum menghantar semula.' : 'Isi maklumat kerosakan di bawah. Semak butiran sebelum menghantar.' ?></p>
          </div>
          <!-- Show a Cancel button if currently in Edit mode -->
          <?php if ($editData): ?>
            <a href="CLIENT_ADUANVIEW.PHP?id=<?= (int)$editData['aduan_id'] ?>" class="secondary" style="text-decoration:none;display:inline-flex;align-items:center">Cancel Edit</a>
          <?php endif; ?>
        </div>
        <div class="surface section-card">
          <!-- Display red error callout if validation or database save failed -->
          <?php if ($errorMsg): ?>
            <div class="callout" style="background:#fde8e8;border-color:#f5b5b5;color:#8a1f1f"><?= h($errorMsg) ?></div>
          <?php endif; ?>
          <?php if ($asetImbas):
              $butiranImbas = trim(implode(' ', array_filter([$asetImbas['sub_category'] ?? '', $asetImbas['brand'] ?? '', $asetImbas['model'] ?? ''],
                  function ($nilai) { return trim((string)$nilai) !== ''; })));
          ?>
            <!-- Aset dari QR yg discan: tunjuk apa yg dah diisi automatik supaya staf boleh semak -->
            <div class="callout callout-qr">
              <strong>Aset diimbas melalui QR: <?= h($asetImbas['asset_id']) ?></strong><br>
              <?= h($butiranImbas !== '' ? $butiranImbas : 'Butiran peralatan tiada') ?><?= !empty($asetImbas['location']) ? ' · ' . h($asetImbas['location']) : '' ?><br>
              <small>Peralatan dan No. Siri telah diisi secara automatik. Lengkapkan maklumat lain di bawah.</small>
            </div>
          <?php endif; ?>
          <div class="callout">Maklumat ini digunakan untuk membantu pihak BTM mengenal pasti dan menguruskan aduan anda.</div>
          
          <form id="complaintForm" method="post" action="CLIENT.php">
            <input type="hidden" name="submit_aduan" value="1">
            <!-- Include hidden edit ID if updating an existing complaint -->
            <?php if ($editData): ?>
              <input type="hidden" name="edit_aduan_id" value="<?= (int)$editData['aduan_id'] ?>">
            <?php endif; ?>

            <div class="form-grid">
              <div><label for="phone">No. Tel / Sambungan</label><input class="input" id="phone" name="phone" type="tel" value="<?= h($valPhone) ?>" placeholder="Contoh: 012-3456789" required></div>
              <div><label for="date">Tarikh Aduan</label><input class="input" id="date" name="date" type="date" value="<?= h($valDate) ?>" required></div>
              <div>
                <label for="type">Jenis Aduan</label>
                <select class="input" id="type" name="type" required>
                  <option value="">Pilih jenis</option>
                  <option value="hardware" <?= $valType === 'hardware' ? 'selected' : '' ?>>Hardware / Perkakasan</option>
                  <option value="software" <?= $valType === 'software' ? 'selected' : '' ?>>Software / Perisian</option>
                  <option value="network" <?= $valType === 'network' ? 'selected' : '' ?>>Network / Rangkaian</option>
                  <option value="sistem" <?= $valType === 'sistem' ? 'selected' : '' ?>>System / Sistem</option>
                  <option value="others" <?= ($valType === 'others' || $valType === 'lain_lain') ? 'selected' : '' ?>>Others / Lain-lain</option>
                </select>
              </div>
              <div>
                <label for="equipment">Peralatan</label>
                <select class="input" id="equipment" name="equipment" required>
                  <option value="">Pilih peralatan</option>
                  <?php foreach ($pilihanPeralatan as $peralatan): ?>
                    <option value="<?= h($peralatan) ?>" <?= $valEquipment === $peralatan ? 'selected' : '' ?>><?= h($peralatan) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div id="otherEquipmentWrap" class="equipment-extra" <?= $valEquipment === 'Lain-lain' ? '' : 'hidden' ?>>
                <label for="otherEquipment">Nyatakan peralatan</label>
                <input class="input" id="otherEquipment" name="other_equipment" value="<?= h($valOtherEquipment) ?>" placeholder="Contoh: Webcam" <?= $valEquipment === 'Lain-lain' ? 'required' : '' ?>>
              </div>
              <div class="span2">
                <label for="assetReference">No. Siri / ID Aset</label>
                <input class="input" id="assetReference" name="asset_reference" list="assetReferenceList" value="<?= h($valAssetReference) ?>" placeholder="Dipilih automatik berdasarkan peralatan">
                <datalist id="assetReferenceList"></datalist>
              </div>
              <div class="span2"><label for="details">Catatan Kerosakan</label><textarea class="input" id="details" name="details" placeholder="Terangkan masalah yang berlaku…" required><?= h($valDetails) ?></textarea></div>
            </div>
            <div class="form-actions">
              <button class="secondary" type="reset">Kosongkan</button>
              <button class="primary" type="submit"><?= $editData ? 'Semak Kemas Kini' : 'Semak Aduan' ?></button>
            </div>
          </form>
        </div>
      </section>

      <!-- TAB 3: COMPLAINT HISTORY TABLE -->
      <section class="page" id="page-history">
        <div class="page-heading"><div><h1>Sejarah Aduan</h1><p>Rekod aduan yang telah disimpan dalam sistem.</p></div><button class="primary" data-page="complaint">＋ Aduan Baharu</button></div>
        <div class="surface table-wrap">
          <table class="table">
            <thead>
              <tr><th>No. Rujukan</th><th>Tarikh</th><th>ID Aset</th><th>Jenis Aduan</th><th>Catatan</th><th>Status</th><th>Borang</th></tr>
            </thead>
            <tbody>
              <!-- Show empty message if staff has no complaints, otherwise loop and render each row -->
              <?php if (empty($senaraiAduan)): ?>
                <tr><td class="empty-row" colspan="7">Tiada rekod aduan dijumpai dalam pangkalan data.</td></tr>
              <?php else: ?>
                <?php foreach ($senaraiAduan as $item): ?>
                  <tr>
                    <td><strong>MDR/TM:T/5-<?= (int)$item['aduan_id'] ?></strong></td>
                    <td><?= h($item['tarikh_aduan']) ?></td>
                    <td><?= h($item['asset_id']) ?></td>
                    <td><?= h(ucfirst($item['jenis_aduan'])) ?></td>
                    <td><?= h($item['catatan_kerosakan']) ?></td>
                    <td><span class="status"><?= h($item['status']) ?></span></td>
                    <td><a href="CLIENT_ADUANVIEW.PHP?id=<?= (int)$item['aduan_id'] ?>" class="link-button">Lihat Borang</a></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>

      <!-- TAB 4: MAINTENANCE SCHEDULE -->
      <section class="page" id="page-schedule">
        <div class="page-heading"><div><h1>Jadual Penyelenggaraan</h1><p>Jadual penyelenggaraan peralatan ICT Majlis Daerah Rompin.</p></div><a class="schedule-download" href="UPLOADS/JADUAL_SELENGGARA.jpg" download><img src="ASSETS/ICONS/DOWNLOAD.svg" alt="">Muat Turun Jadual</a></div>
        <div class="surface schedule-card"><img src="UPLOADS/JADUAL_SELENGGARA.jpg" alt="Jadual penyelenggaraan peralatan ICT"></div>
      </section>
    </main> 
  </div>

  <!-- CONFIRMATION POPUP MODAL BEFORE FINAL SUBMISSION -->
  <dialog id="reviewDialog" style="border:0;border-radius:15px;padding:0;width:min(480px,calc(100% - 32px));box-shadow:0 15px 50px #0004">
    <div class="modal">
      <h2>Semak Aduan</h2>
      <p>Pastikan semua maklumat betul sebelum menghantar ke pangkalan data.</p>
      <div class="modal-summary" id="reviewSummary"></div>
      <div class="form-actions">
        <button class="secondary" id="editButton" type="button">Edit</button>
        <button class="primary" id="confirmSendButton" type="button"><?= $editData ? 'Simpan Kemas Kini' : 'Hantar Aduan' ?></button>
      </div>
    </div>
  </dialog>

  <script>
    // Grab page sections, navigation buttons, modal dialog, and form elements
    const pages = [...document.querySelectorAll('.page')];
    const navButtons = [...document.querySelectorAll('[data-page]')];
    const reviewDialog = document.getElementById('reviewDialog');
    const complaintForm = document.getElementById('complaintForm');

    // Function to switch visible tab section, highlight active sidebar button, and scroll to top
    function navigate(name) {
      pages.forEach(page => page.classList.toggle('active', page.id === `page-${name}`));
      document.querySelectorAll('.nav [data-page]').forEach(button => button.classList.toggle('active', button.dataset.page === name));
      document.querySelectorAll('.side-kumpulan').forEach(group => {
        const selected = group.querySelector(`[data-page="${name}"]`);
        group.classList.toggle('buka', Boolean(selected));
        group.querySelector('.side-main').setAttribute('aria-expanded', String(Boolean(selected)));
      });
      document.getElementById('sidebar').classList.remove('open');
      window.scrollTo({top: 0, behavior: 'smooth'});
    }

    // Attach click events to all tab buttons and the mobile menu toggle
    navButtons.forEach(button => button.addEventListener('click', () => navigate(button.dataset.page)));
    document.getElementById('menuButton').addEventListener('click', () => document.getElementById('sidebar').classList.toggle('open'));
    const profileButton = document.getElementById('profileButton');
    const profilePanel = document.getElementById('profilePanel');
    const profileWrap = profileButton.closest('.profile-wrap');
    function closeProfilePanel() {
      profilePanel.hidden = true;
      profileButton.setAttribute('aria-expanded', 'false');
    }
    profileButton.addEventListener('click', event => {
      event.stopPropagation();
      profilePanel.hidden = !profilePanel.hidden;
      profileButton.setAttribute('aria-expanded', String(!profilePanel.hidden));
    });
    document.addEventListener('click', event => {
      if (!profileWrap.contains(event.target)) closeProfilePanel();
    });
    document.addEventListener('keydown', event => {
      if (event.key === 'Escape') closeProfilePanel();
    });
    document.querySelectorAll('.side-main').forEach(button => button.addEventListener('click', () => {
      const group = button.closest('.side-kumpulan');
      const opened = group.classList.toggle('buka');
      button.setAttribute('aria-expanded', String(opened));
    }));

    const equipmentSelect = document.getElementById('equipment');
    const otherEquipmentWrap = document.getElementById('otherEquipmentWrap');
    const otherEquipmentInput = document.getElementById('otherEquipment');
    const assetReferenceInput = document.getElementById('assetReference');
    const assetReferenceList = document.getElementById('assetReferenceList');
    const asetMengikutPeralatan = <?= json_encode($asetMengikutPeralatan, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
    equipmentSelect.addEventListener('change', () => {
      const needsCustomName = equipmentSelect.value === 'Lain-lain';
      otherEquipmentWrap.hidden = !needsCustomName;
      otherEquipmentInput.required = needsCustomName;
      assetReferenceList.replaceChildren();
      if (needsCustomName) {
        otherEquipmentInput.value = '';
        assetReferenceInput.value = '';
        assetReferenceInput.placeholder = 'Tulis No. Siri / ID Aset jika ada';
      } else {
        otherEquipmentInput.value = '';
        assetReferenceInput.placeholder = 'Dipilih automatik berdasarkan peralatan';
        const asetSejajar = asetMengikutPeralatan[equipmentSelect.value] || [];
        asetSejajar.forEach(assetId => {
          const pilihan = document.createElement('option');
          pilihan.value = assetId;
          assetReferenceList.appendChild(pilihan);
        });
        assetReferenceInput.value = asetSejajar[0] || '';
      }
    });
    if (equipmentSelect.value && equipmentSelect.value !== 'Lain-lain') {
      const asetSejajar = asetMengikutPeralatan[equipmentSelect.value] || [];
      asetSejajar.forEach(assetId => {
        const pilihan = document.createElement('option');
        pilihan.value = assetId;
        assetReferenceList.appendChild(pilihan);
      });
      if (assetReferenceInput.value === '' && asetSejajar[0]) assetReferenceInput.value = asetSejajar[0];
    }

    // Auto-open the right tab on page load (Edit mode, ?tab= parameter, or QR-scanned asset)
    <?php if ($editData): ?>
      navigate('complaint');
    <?php elseif (!empty($_GET['tab']) && in_array($_GET['tab'], ['dashboard', 'complaint', 'history', 'schedule'], true)): ?>
      navigate('<?= h($_GET['tab']) ?>');
    <?php elseif ($asetImbas): ?>
      navigate('complaint');
    <?php endif; ?>

    // Intercept form submission to show the preview modal first
    complaintForm.addEventListener('submit', event => {
      event.preventDefault(); // Stop immediate submission
      const fd = new FormData(complaintForm);
      const jenisText = document.getElementById('type').options[document.getElementById('type').selectedIndex].text;
      // Populate the summary box inside the modal
      const equipmentName = fd.get('equipment') === 'Lain-lain' ? fd.get('other_equipment') : fd.get('equipment');
      const assetReference = fd.get('asset_reference');
      document.getElementById('reviewSummary').textContent =
        `No. Tel: ${fd.get('phone')}\nTarikh: ${fd.get('date')}\nJenis: ${jenisText}\nPeralatan: ${equipmentName}\nNo. Siri / ID Aset: ${assetReference || '-'}\nCatatan: ${fd.get('details')}`;
      reviewDialog.showModal(); // Open confirmation dialog
    });

    // Close modal if user clicks "Edit"
    document.getElementById('editButton').addEventListener('click', () => reviewDialog.close());

    // Actually submit the form to PHP when user clicks "Confirm / Send"
    document.getElementById('confirmSendButton').addEventListener('click', () => {
      reviewDialog.close();
      complaintForm.submit();
    });
  </script>
</body>
</html>