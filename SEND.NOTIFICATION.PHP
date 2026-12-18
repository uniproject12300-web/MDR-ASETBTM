<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/PHPMailer/Exception.php';
require_once __DIR__ . '/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/SMTP.php';

function sendAduanNotifications($aduanData)
{
    // Get values safely with default fallback
    $noRujukan  = $aduanData['no_rujukan'] ?? '-';
    $aduanId    = $aduanData['aduan_id'] ?? '-';
    $assetId    = $aduanData['asset_id'] ?? 'Aset tidak dinyatakan';
    $assetInfo  = $aduanData['asset_info'] ?? '';
    $department = $aduanData['department'] ?? '';
    $reporter   = $aduanData['staff_name'] ?? 'Staf tidak dinyatakan';
    $phoneExt   = $aduanData['phone_ext'] ?? '-';
    $keterangan = $aduanData['keterangan'] ?? '-';

    $isUpdate   = (($aduanData['event'] ?? '') === 'dikemaskini');
    $actionText = $isUpdate ? 'dikemaskini' : 'baharu';

    // Build simple plain text message for Telegram
    $plainText  = "📢 ADUAN KEROSAKAN ICT " . strtoupper($actionText) . "\n\n";
    $plainText .= "No. Rujukan: $noRujukan\n";
    $plainText .= "No. Aduan: $aduanId\n";
    $plainText .= "ID Aset: $assetId\n";
    if ($assetInfo !== '')  $plainText .= "Maklumat Aset: $assetInfo\n";
    if ($department !== '') $plainText .= "Jabatan: $department\n";
    $plainText .= "Pengadu: $reporter\n";
    $plainText .= "No. Tel: $phoneExt\n";
    $plainText .= "Keterangan: $keterangan\n";

    // Build simple HTML table for Email
    $htmlBody  = "<h3>Aduan Kerosakan ICT ($actionText)</h3>";
    $htmlBody .= "<table border='1' cellpadding='6' cellspacing='0'>";
    $htmlBody .= "<tr><th align='left'>No. Rujukan</th><td>" . htmlspecialchars($noRujukan) . "</td></tr>";
    $htmlBody .= "<tr><th align='left'>No. Aduan</th><td>" . htmlspecialchars($aduanId) . "</td></tr>";
    $htmlBody .= "<tr><th align='left'>ID Aset</th><td>" . htmlspecialchars($assetId) . "</td></tr>";
    if ($assetInfo !== '')  $htmlBody .= "<tr><th align='left'>Maklumat Aset</th><td>" . htmlspecialchars($assetInfo) . "</td></tr>";
    if ($department !== '') $htmlBody .= "<tr><th align='left'>Jabatan</th><td>" . htmlspecialchars($department) . "</td></tr>";
    $htmlBody .= "<tr><th align='left'>Pengadu</th><td>" . htmlspecialchars($reporter) . "</td></tr>";
    $htmlBody .= "<tr><th align='left'>No. Tel</th><td>" . htmlspecialchars($phoneExt) . "</td></tr>";
    $htmlBody .= "<tr><th align='left'>Keterangan</th><td>" . nl2br(htmlspecialchars($keterangan)) . "</td></tr>";
    $htmlBody .= "</table>";

    // 1. Send Email using PHPMailer
    $emailOk   = false;
    $env = function ($key) {
        $value = getenv($key);
        if ($value !== false && $value !== '') return $value;
        if (!empty($_SERVER[$key])) return (string)$_SERVER[$key];
        $htaccess = __DIR__ . '/.htaccess';
        if (is_file($htaccess)) {
            foreach (@file($htaccess, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                if (preg_match('/^\s*SetEnv\s+' . preg_quote($key, '/') . '\s+"([^"]*)"/', $line, $match)) return $match[1];
            }
        }
        return '';
    };
    // MDR_SMTP_USERNAME = satu akaun Gmail PENGIRIM sahaja. Penerima diambil dari ict_members.
    $username = trim((string)$env('MDR_SMTP_USERNAME'));
    $password = $env('MDR_SMTP_PASSWORD');
    if ($username !== '' && !filter_var($username, FILTER_VALIDATE_EMAIL)) {
        error_log('MDR_SMTP_USERNAME mesti satu alamat email pengirim sahaja. Email notifikasi tidak dihantar.');
        $username = '';
    }
    $recipients = [];
    $notificationConn = $GLOBALS['conn'] ?? null;
    if ($notificationConn instanceof mysqli) {
        $resRecipients = mysqli_query($notificationConn, "SELECT email FROM ict_members WHERE email IS NOT NULL AND TRIM(email) <> ''");
        if ($resRecipients) {
            while ($recipientRow = mysqli_fetch_assoc($resRecipients)) {
                $recipients[] = trim((string)$recipientRow['email']);
            }
        }
    }
    $recipients = array_values(array_unique(array_filter($recipients)));
    $validRecipients = [];
    foreach ($recipients as $recipient) {
        if (filter_var($recipient, FILTER_VALIDATE_EMAIL)) $validRecipients[] = $recipient;
        else error_log('Email admin dalam database tidak sah.');
    }

    if (!empty($username) && !empty($password) && $validRecipients) {
        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = 'smtp.gmail.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = $username;
            $mail->Password   = $password;
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587;
            $mail->CharSet    = 'UTF-8';

            $mail->setFrom($username, 'Sistem Aduan ICT MDR');
            foreach ($validRecipients as $recipient) $mail->addAddress($recipient);
            $mail->isHTML(true);
            $mail->Subject = "Aduan ICT $actionText: $assetId ($reporter)";
            $mail->Body    = $htmlBody;
            $mail->AltBody = $plainText;

            $mail->send();
            $emailOk = true;
        } catch (Exception $e) {
            error_log('PHPMailer error: ' . $e->getMessage());
        }
    }

    // 2. Send Telegram using standard cURL
    $tgOk     = false;
    $tgToken  = $env('MDR_TELEGRAM_TOKEN');
    $tgChatIds = array_values(array_unique(array_filter(array_map('trim', preg_split('/[,;\s]+/', (string)$env('MDR_TELEGRAM_CHAT_ID'))))));

    if (!empty($tgToken) && $tgChatIds) {
        foreach ($tgChatIds as $tgChatId) {
            if (!preg_match('/^-?\d+$/', $tgChatId)) continue;
            $url = "https://api.telegram.org/bot$tgToken/sendMessage";
            $data = [
                'chat_id' => $tgChatId,
                'text'    => $plainText
            ];

            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 8);
            $res = curl_exec($ch);
            curl_close($ch);

            if ($res !== false) {
                $tgOk = true;
            }
        }
    }

    return ($emailOk || $tgOk);
}
?>