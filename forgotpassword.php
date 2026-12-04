<?php
require_once 'init.php';

/**
 * Format phone number to international MSISDN (digits only, no leading + or 00).
 */
function format_msisdn(string $rawPhone): string {
    $rawPhone = trim($rawPhone);
    if (strpos($rawPhone, '00') === 0) {
        $rawPhone = '+' . substr($rawPhone, 2);
    }
    $hasPlus   = (strpos($rawPhone, '+') === 0);
    $digits    = preg_replace('/[^0-9]/', '', $rawPhone);
    $defaultCc = preg_replace('/[^0-9]/', '', (string)(getenv('DEFAULT_COUNTRY_CODE') ?: '45'));

    if (!$hasPlus && !empty($defaultCc) && strlen($digits) === 8) {
        $digits = $defaultCc . $digits;
    }
    return $digits;
}

/**
 * Validate password complexity and reject common weak patterns.
 */
function is_strong_reset_password(string $password): bool {
    if (strlen($password) < 10) {
        return false;
    }
    if (!preg_match('/[A-Z]/', $password) ||
        !preg_match('/[a-z]/', $password) ||
        !preg_match('/[0-9]/', $password) ||
        !preg_match('/[^A-Za-z0-9]/', $password)) {
        return false;
    }
    $lower = strtolower($password);
    $banned = [
        '123456', '234567', '345678', '456789', '654321',
        'password', 'qwerty', 'admin', 'smstools', 'changeme', 'skiftmig'
    ];
    foreach ($banned as $weak) {
        if (strpos($lower, $weak) !== false) {
            return false;
        }
    }
    if (preg_match('/(.)\1{3,}/', $password)) {
        return false;
    }
    return true;
}

$step      = 'request';
$resetUser = strtolower(trim(substr($_POST['user'] ?? ($_GET['user'] ?? ''), 0, 50)));
$infoMsg   = '';
$errorMsg  = '';
$done      = false;

// Step 1: Request 6-digit SMS verification code
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_code'])) {
    verify_csrf();
    $step = 'verify';

    $mysqli = mysqli_connect($DBhost, $DBuser, $DBpass, $DBName);
    if (!$mysqli) {
        die("Connection failed: " . mysqli_connect_error());
    }
    mysqli_set_charset($mysqli, "utf8mb4");

    $stmt = $mysqli->prepare("
        SELECT u.UserId, u.ListId, u.Username, u.RecoveryPhone, g.CellPhone
        FROM `$TUsers` u
        INNER JOIN `$TListName` g ON u.ListId = g.ListId
        WHERE u.Username = ?
        LIMIT 1
    ");
    $stmt->bind_param("s", $resetUser);
    $stmt->execute();
    $userRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($userRow && !empty($api_token)) {
        $targetRaw = !empty($userRow['RecoveryPhone']) ? $userRow['RecoveryPhone'] : $userRow['CellPhone'];
        $msisdn    = format_msisdn((string)$targetRaw);

        // Only send SMS if target resolves to a valid numeric phone number (7-15 digits)
        if (strlen($msisdn) >= 7 && strlen($msisdn) <= 15) {
            $otpCode   = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $otpHash   = password_hash($otpCode, PASSWORD_DEFAULT);
            $expiresAt = date('Y-m-d H:i:s', time() + 600); // 10 minutes
            $targetUid = (int)$userRow['UserId'];

            $upd = $mysqli->prepare("UPDATE `$TUsers` SET ResetCodeHash = ?, ResetExpires = ?, ResetAttempts = 0 WHERE UserId = ?");
            $upd->bind_param("ssi", $otpHash, $expiresAt, $targetUid);
            $upd->execute();
            $upd->close();

            // Send SMS via GatewayAPI
            $sender  = !empty($userRow['CellPhone']) ? substr($userRow['CellPhone'], 0, 15) : 'SMS-Tools';
            $message = __('fp_sms_body', $otpCode);

            $payload = json_encode([
                'sender'     => $sender,
                'message'    => $message,
                'recipients' => [['msisdn' => (int)$msisdn]]
            ]);

            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_USERPWD, $api_token . ":");
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json'
            ]);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
            curl_setopt($ch, CURLOPT_TIMEOUT, 20);
            $reply     = curl_exec($ch);
            $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

            if ($http_code === 200) {
                $response_data   = json_decode((string)$reply);
                $cost            = $response_data->usage->total_cost ?? "0";
                $currency        = $response_data->usage->currency ?? "DKK";
                $status_text     = "$currency $cost";
                $recipient_count = 1;
                $logged_username = !empty($userRow['Username']) ? $userRow['Username'] : $resetUser;
                $log_msg         = "[Glemt adgangskode] Engangskode sendt til " . $logged_username;
                $log_listid      = (int)$userRow['ListId'];

                $log_stmt = $mysqli->prepare("INSERT INTO `$TSendSMS` (ListId, RecipientCount, Message, Status, Date) VALUES (?, ?, ?, ?, NOW())");
                if ($log_stmt) {
                    $log_stmt->bind_param("iiss", $log_listid, $recipient_count, $log_msg, $status_text);
                    $log_stmt->execute();
                    $log_stmt->close();
                }
            }
        }
    }

    mysqli_close($mysqli);
    $infoMsg = __('fp_code_sent');
}

// Step 2: Verify 6-digit SMS code and save new password
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_pw'])) {
    verify_csrf();
    $step      = 'verify';
    $otpInput  = preg_replace('/[^0-9]/', '', $_POST['otp_code'] ?? '');
    $newPw     = $_POST['new_password'] ?? '';
    $confirmPw = $_POST['confirm_password'] ?? '';

    if (strlen($newPw) < 10) {
        $errorMsg = __('pw_err_short');
    } elseif (!is_strong_reset_password($newPw)) {
        $errorMsg = __('pw_err_weak');
    } elseif ($newPw !== $confirmPw) {
        $errorMsg = __('pw_err_mismatch');
    } else {
        $mysqli = mysqli_connect($DBhost, $DBuser, $DBpass, $DBName);
        if (!$mysqli) {
            die("Connection failed: " . mysqli_connect_error());
        }
        mysqli_set_charset($mysqli, "utf8mb4");

        $stmt = $mysqli->prepare("SELECT UserId, Password, ResetCodeHash, ResetExpires, ResetAttempts FROM `$TUsers` WHERE Username = ? LIMIT 1");
        $stmt->bind_param("s", $resetUser);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row || empty($row['ResetCodeHash']) || empty($row['ResetExpires'])) {
            $errorMsg = __('fp_err_invalid');
        } elseif ((int)$row['ResetAttempts'] >= 5) {
            $errorMsg = __('fp_err_attempts');
        } elseif (strtotime($row['ResetExpires']) < time()) {
            $errorMsg = __('fp_err_invalid');
        } elseif (!password_verify($otpInput, $row['ResetCodeHash'])) {
            $targetUid = (int)$row['UserId'];
            $inc = $mysqli->prepare("UPDATE `$TUsers` SET ResetAttempts = ResetAttempts + 1 WHERE UserId = ?");
            $inc->bind_param("i", $targetUid);
            $inc->execute();
            $inc->close();
            $errorMsg = __('fp_err_invalid');
        } elseif (password_verify($newPw, $row['Password'])) {
            $errorMsg = __('pw_err_same');
        } else {
            $targetUid = (int)$row['UserId'];
            $hashedPw  = password_hash($newPw, PASSWORD_DEFAULT);

            $upd = $mysqli->prepare("
                UPDATE `$TUsers`
                SET Password = ?, MustChangePassword = 0, ResetCodeHash = NULL, ResetExpires = NULL, ResetAttempts = 0
                WHERE UserId = ?
            ");
            $upd->bind_param("si", $hashedPw, $targetUid);
            $upd->execute();
            $upd->close();

            $done = true;
        }

        mysqli_close($mysqli);
    }
}
?>

<div class="login-container">
    <h2><?php echo htmlspecialchars(__('fp_title'), ENT_QUOTES, 'UTF-8'); ?></h2>

    <?php if ($done): ?>
        <div style="padding: 12px; margin-bottom: 18px; border-radius: 6px; background: #e8f5e9; color: #2e7d32; border: 1px solid #c8e6c9;">
            <?php echo htmlspecialchars(__('fp_success'), ENT_QUOTES, 'UTF-8'); ?>
        </div>
        <a href="index.php?cmd=login" class="login-btn" style="display: block; text-align: center; text-decoration: none;">
            <?php echo htmlspecialchars(__('fp_back_login'), ENT_QUOTES, 'UTF-8'); ?>
        </a>
    <?php else: ?>
        <?php if (!empty($infoMsg)): ?>
            <div style="padding: 12px; margin-bottom: 18px; border-radius: 6px; background: #e3f2fd; color: #1565c0; border: 1px solid #bbdefb;">
                <?php echo htmlspecialchars($infoMsg, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($errorMsg)): ?>
            <div class="error-msg"><?php echo htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <?php if ($step === 'request'): ?>
            <p style="margin-bottom: 20px; color: var(--text-muted);"><?php echo htmlspecialchars(__('fp_intro'), ENT_QUOTES, 'UTF-8'); ?></p>

            <form method="post" action="index.php?cmd=forgotpassword">
                <?php echo csrf_field(); ?>
                <div class="form-group">
                    <label for="user"><?php echo htmlspecialchars(__('login_username'), ENT_QUOTES, 'UTF-8'); ?></label>
                    <input type="text" name="user" id="user" value="<?php echo htmlspecialchars($resetUser, ENT_QUOTES, 'UTF-8'); ?>" autocomplete="username" required autofocus />
                </div>

                <button type="submit" name="request_code" class="login-btn">
                    <?php echo htmlspecialchars(__('fp_btn_send_code'), ENT_QUOTES, 'UTF-8'); ?>
                </button>
            </form>
        <?php else: ?>
            <form method="post" action="index.php?cmd=forgotpassword">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="user" value="<?php echo htmlspecialchars($resetUser, ENT_QUOTES, 'UTF-8'); ?>" />

                <div class="form-group">
                    <label for="otp_code"><?php echo htmlspecialchars(__('fp_code_label'), ENT_QUOTES, 'UTF-8'); ?></label>
                    <input type="text" name="otp_code" id="otp_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="123456" required autofocus />
                </div>

                <div class="form-group">
                    <label for="new_password"><?php echo htmlspecialchars(__('pw_new'), ENT_QUOTES, 'UTF-8'); ?></label>
                    <input type="password" name="new_password" id="new_password" autocomplete="new-password" minlength="10" required />
                </div>

                <div class="form-group">
                    <label for="confirm_password"><?php echo htmlspecialchars(__('pw_confirm'), ENT_QUOTES, 'UTF-8'); ?></label>
                    <input type="password" name="confirm_password" id="confirm_password" autocomplete="new-password" minlength="10" required />
                </div>

                <button type="submit" name="reset_pw" class="login-btn">
                    <?php echo htmlspecialchars(__('fp_btn_reset'), ENT_QUOTES, 'UTF-8'); ?>
                </button>
            </form>
        <?php endif; ?>

        <div style="margin-top: 16px; text-align: center;">
            <a href="index.php?cmd=login" style="font-size: 0.9rem; color: var(--primary-color, #1e88e5); text-decoration: none;">
                <?php echo htmlspecialchars(__('fp_back_login'), ENT_QUOTES, 'UTF-8'); ?>
            </a>
        </div>
    <?php endif; ?>
</div>
