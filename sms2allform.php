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

// Fetch fixed footer and greeting text for the current SMS group
$footerText     = '';
$greetingPrefix = '';
$stmtGroup = $mysqli->prepare("SELECT FooterText, GreetingPrefix FROM $TListName WHERE ListId = ? LIMIT 1");
$stmtGroup->bind_param("i", $listid);
$stmtGroup->execute();
if ($groupRow = $stmtGroup->get_result()->fetch_assoc()) {
    $footerText     = trim((string)($groupRow['FooterText'] ?? ''));
    $greetingPrefix = trim((string)($groupRow['GreetingPrefix'] ?? ''));
}
$stmtGroup->close();

$feedback = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ok'])) {
    if (function_exists('verify_csrf')) {
        verify_csrf();
    }

    $rawMessage = trim((string)($_POST['message'] ?? ''));

    if ($rawMessage !== '') {
        // Fetch recipients (including ShortName for personalized greeting)
        $stmt = $mysqli->prepare("SELECT CellPhone, ShortName FROM $TReceivers WHERE ListId = ?");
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
                $recipientObj = ['msisdn' => (int)$clean_phone];

                if ($greetingPrefix !== '') {
                    $firstName = trim((string)($line['ShortName'] ?? ''));
                    $greetingValue = ($firstName !== '') ? ($greetingPrefix . ' ' . $firstName) : $greetingPrefix;
                    $recipientObj['tagvalues'] = [$greetingValue];
                }

                // Deduplicate by phone number while keeping recipient data
                $recipients[$clean_phone] = $recipientObj;
            }
        }
        $stmt->close();

        $recipients = array_values($recipients);
        $recipient_count = count($recipients);

        if ($recipient_count > 0) {
            // Build GatewayAPI message and readable log message
            $apiMessage = $rawMessage;
            $logMessage = $rawMessage;

            if ($greetingPrefix !== '') {
                $apiMessage = "%GREETING%\n" . $apiMessage;
                $logMessage = $greetingPrefix . " (fornavn)\n" . $logMessage;
            }

            if ($footerText !== '') {
                $apiMessage .= "\n\n" . $footerText;
                $logMessage .= "\n\n" . $footerText;
            }

            $payload = [
                'sender'     => (string)$fromphone,
                'message'    => $apiMessage,
                'recipients' => $recipients
            ];

            if ($greetingPrefix !== '') {
                $payload['tags'] = ['%GREETING%'];
            }

            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_USERPWD, $api_token . ":");
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
            curl_setopt($ch, CURLOPT_TIMEOUT, 20);

            $reply = curl_exec($ch);
            $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

            if ($http_code === 200) {
                $response_data = json_decode($reply);
                $cost = $response_data->usage->total_cost ?? "0";
                $currency = $response_data->usage->currency ?? "DKK";
                $msg_id = $response_data->ids[0] ?? "-";
                $status_text = "$currency $cost";

                // Log full sent message and pure integer recipient count
                $log_stmt = $mysqli->prepare("INSERT INTO $TSendSMS (ListId, RecipientCount, Message, Status, Date) VALUES (?, ?, ?, ?, NOW())");
                if ($log_stmt) {
                    $log_stmt->bind_param("iiss", $listid, $recipient_count, $logMessage, $status_text);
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

// Reserve character space for greeting ("Hej <name>\n") and footer ("\n\n" + footerText)
$greetingOverhead = ($greetingPrefix !== '') ? (mb_strlen($greetingPrefix) + 16) : 0;
$footerOverhead   = ($footerText !== '') ? (mb_strlen($footerText) + 2) : 0;
$maxUserChars     = max(50, 300 - $greetingOverhead - $footerOverhead);
?>

<h2><?php echo htmlspecialchars(__('sms_title'), ENT_QUOTES, 'UTF-8'); ?></h2>

<?php echo $feedback; ?>

<form action="" method="post" id="smsForm">
    <?php if (function_exists('csrf_field')) echo csrf_field(); ?>

    <div class="form-group">
        <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 10px; padding: 10px 14px; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px;">
            <span style="font-size: 0.9rem; font-weight: 600; color: #1e40af; text-transform: uppercase; letter-spacing: 0.03em;">
                <?php echo htmlspecialchars(__('sms_label_msg'), ENT_QUOTES, 'UTF-8'); ?>
            </span>
            <span style="display: inline-block; padding: 3px 10px; background: #2563eb; color: #ffffff; font-weight: 600; font-size: 0.95rem; border-radius: 6px; letter-spacing: 0.02em;">
                <?php echo htmlspecialchars((string)$fromphone, ENT_QUOTES, 'UTF-8'); ?>
            </span>
        </div>

       <?php if ($greetingPrefix !== ''): ?>
            <div style="margin-top:6px; margin-bottom:10px; padding:10px 12px; background:#f1f5f9; border-left:4px solid #0284c7; border-radius:4px; color:#334155; font-size:0.95em;">
                <div style="font-size:0.85em; color:#64748b; margin-bottom:2px;">
                    <?php echo htmlspecialchars(__('sms_greeting_notice'), ENT_QUOTES, 'UTF-8'); ?>
                </div>
                <strong><?php echo htmlspecialchars($greetingPrefix . ' (fornavn)', ENT_QUOTES, 'UTF-8'); ?></strong>
            </div>
        <?php endif; ?>

        <textarea id="message" name="message" aria-label="<?php echo htmlspecialchars(__('sms_label_msg') . ' ' . (string)$fromphone, ENT_QUOTES, 'UTF-8'); ?>" rows="6" maxlength="<?php echo $maxUserChars; ?>"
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