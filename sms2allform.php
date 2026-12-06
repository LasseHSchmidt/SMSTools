<?php
require_once 'init.php';

if (!$listid) {
    header('Location: index.php?cmd=login');
    exit();
}

$mysqli = mysqli_connect($DBhost, $DBuser, $DBpass, $DBName);
if (!$mysqli) {
    die("Could not connect to database: " . mysqli_connect_error());
}
mysqli_set_charset($mysqli, "utf8mb4");

// Fetch fixed footer text for the current SMS group
$footerText = '';
$fStmt = $mysqli->prepare("SELECT FooterText FROM SMSGroups WHERE ListId = ?");
if ($fStmt) {
    $fStmt->bind_param("i", $listid);
    $fStmt->execute();
    $fRes = $fStmt->get_result();
    if ($fRow = $fRes->fetch_assoc()) {
        $footerText = trim((string)$fRow['FooterText']);
    }
    $fStmt->close();
}

$feedback = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ok'])) {
    if (function_exists('verify_csrf')) {
        verify_csrf();
    }

    $rawMessage = trim((string)($_POST['message'] ?? ''));

    if ($rawMessage !== '') {
        // Append fixed footer text at the bottom if configured
        $fullMessage = $rawMessage;
        if ($footerText !== '') {
            $fullMessage = $rawMessage . "\n\n" . $footerText;
        }

        // Fetch recipients for the session's ListId
        $stmt = $mysqli->prepare("SELECT CellPhone FROM $TReceivers WHERE ListId = ?");
        $stmt->bind_param("i", $listid);
        $stmt->execute();
        $results = $stmt->get_result();

        $default_cc = preg_replace('/[^0-9]/', '', (string)(getenv('DEFAULT_COUNTRY_CODE') ?: ''));
        $recipients = [];

        while ($line = $results->fetch_assoc()) {
            $raw_phone = trim((string)$line["CellPhone"]);

            if (strpos($raw_phone, '00') === 0) {
                $raw_phone = '+' . substr($raw_phone, 2);
            }

            $has_plus = (strpos($raw_phone, '+') === 0);
            $clean_phone = preg_replace('/[^0-9]/', '', $raw_phone);

            if (!$has_plus && !empty($default_cc) && strlen($clean_phone) === 8) {
                $clean_phone = $default_cc . $clean_phone;
            }

            if (strlen($clean_phone) >= 7 && strlen($clean_phone) <= 15) {
                $recipients[] = ['msisdn' => (int)$clean_phone];
            }
        }
        $stmt->close();

        $recipient_count = count($recipients);

        if ($recipient_count > 0) {
            $payload = [
                'sender'     => (string)$fromphone,
                'message'    => $fullMessage,
                'recipients' => $recipients
            ];

            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_USERPWD, $api_token . ":");
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

            $reply = curl_exec($ch);
            $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($http_code === 200) {
                $response_data = json_decode($reply);
                $cost = $response_data->usage->total_cost ?? "0";
                $currency = $response_data->usage->currency ?? "DKK";
                $msg_id = $response_data->ids[0] ?? "-";
                $status_text = "$currency $cost";

                // Log full sent message (including footer) and pure integer recipient count
                $log_stmt = $mysqli->prepare("INSERT INTO $TSendSMS (ListId, RecipientCount, Message, Status, Date) VALUES (?, ?, ?, ?, NOW())");
                if ($log_stmt) {
                    $log_stmt->bind_param("iiss", $listid, $recipient_count, $fullMessage, $status_text);
                    $log_stmt->execute();
                    $log_stmt->close();
                }

                $feedback = '<div class="success-msg" style="background:#e6f4ea; color:#137333; padding:12px; border-radius:6px; margin-bottom:16px;">'
                          . sprintf(
                                __('sms_success'),
                                $recipient_count,
                                htmlspecialchars((string)$fromphone, ENT_QUOTES, 'UTF-8'),
                                htmlspecialchars((string)$cost, ENT_QUOTES, 'UTF-8'),
                                htmlspecialchars((string)$currency, ENT_QUOTES, 'UTF-8'),
                                htmlspecialchars((string)$msg_id, ENT_QUOTES, 'UTF-8')
                            )
                          . '</div>';
            } else {
                $feedback = '<div class="error-msg">'
                          . htmlspecialchars(__('sms_api_error', (string)$http_code), ENT_QUOTES, 'UTF-8')
                          . htmlspecialchars((string)$reply, ENT_QUOTES, 'UTF-8')
                          . '</div>';
            }
        } else {
            $feedback = '<div class="error-msg">' . htmlspecialchars(__('sms_no_recipients'), ENT_QUOTES, 'UTF-8') . '</div>';
        }
    }
}

mysqli_close($mysqli);

// Reserve character space for "\n\n" + footerText if set
$footerOverhead = ($footerText !== '') ? (mb_strlen($footerText) + 2) : 0;
$maxUserChars   = max(50, 300 - $footerOverhead);
?>

<h2><?php echo htmlspecialchars(__('sms_title'), ENT_QUOTES, 'UTF-8'); ?></h2>

<?php echo $feedback; ?>

<form action="" method="post" id="smsForm">
    <?php if (function_exists('csrf_field')) echo csrf_field(); ?>

    <div class="form-group">
        <label for="message"><?php echo htmlspecialchars(__('sms_label_msg', (string)$fromphone), ENT_QUOTES, 'UTF-8'); ?></label>
        <textarea id="message" name="message" rows="6" maxlength="<?php echo $maxUserChars; ?>"
            placeholder="<?php echo htmlspecialchars(__('sms_ph_msg'), ENT_QUOTES, 'UTF-8'); ?>" required
            oninput="updateCount(this)"></textarea>

        <?php if ($footerText !== ''): ?>
            <div style="margin-top:8px; padding:10px 12px; background:#f1f5f9; border-left:4px solid #0284c7; border-radius:4px; color:#334155; font-size:0.95em;">
                <div style="font-size:0.85em; color:#64748b; margin-bottom:2px;">
                    <?php echo htmlspecialchars(__('sms_footer_notice'), ENT_QUOTES, 'UTF-8'); ?>
                </div>
                <strong><?php echo htmlspecialchars($footerText, ENT_QUOTES, 'UTF-8'); ?></strong>
            </div>
        <?php endif; ?>

        <div class="char-count" style="margin-top:6px;">
            <span id="chars">0</span> / <?php echo $maxUserChars; ?> <?php echo htmlspecialchars(__('sms_chars'), ENT_QUOTES, 'UTF-8'); ?>
        </div>
    </div>

    <button type="submit" name="ok" class="send-btn" id="submitBtn"
        onclick="if(document.getElementById('message').value.trim() !== '') { this.innerText=<?php echo htmlspecialchars(json_encode(__('sms_btn_sending')), ENT_QUOTES, 'UTF-8'); ?>; this.style.opacity='0.7'; }">
        <?php echo htmlspecialchars(__('sms_btn_send'), ENT_QUOTES, 'UTF-8'); ?>
    </button>
</form>

<script>
function updateCount(el) {
    document.getElementById('chars').textContent = el.value.length;
}
</script>
