<?php
require_once 'init.php';

if (!$listid) {
    header('Location: index.php?cmd=login');
    exit();
}

if (empty($isAdmin)) {
    header('Location: index.php?cmd=receivers');
    exit();
}

$mysqli = mysqli_connect($DBhost, $DBuser, $DBpass, $DBName);
if (!$mysqli) {
    die("Could not connect to database: " . mysqli_connect_error());
}
mysqli_set_charset($mysqli, "utf8mb4");

$feedback = '';
$currentUserId = (int)($_SESSION['userid'] ?? 0);

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (function_exists('verify_csrf')) {
        verify_csrf();
    }

    // 1. Update SMS group footer text
    if (isset($_POST['save_footer'])) {
        $newFooter = trim((string)($_POST['footer_text'] ?? ''));
        if (mb_strlen($newFooter) > 255) {
            $newFooter = mb_substr($newFooter, 0, 255);
        }

        $stmt = $mysqli->prepare("UPDATE $TListName SET FooterText = ? WHERE ListId = ?");
        if ($stmt) {
            $stmt->bind_param("si", $newFooter, $listid);
            $stmt->execute();
            $stmt->close();
            $feedback = '<div class="success-msg">'
                      . htmlspecialchars(__('admin_footer_updated'), ENT_QUOTES, 'UTF-8')
                      . '</div>';
        }
    }

    // 2. Update SMS group greeting prefix
    if (isset($_POST['update_greeting'])) {
        $greetingPrefix = trim((string)($_POST['greeting_prefix'] ?? ''));
        if (mb_strlen($greetingPrefix) > 30) {
            $greetingPrefix = mb_substr($greetingPrefix, 0, 30);
        }

        $stmt = $mysqli->prepare("UPDATE $TListName SET GreetingPrefix = ? WHERE ListId = ?");
        if ($stmt) {
            $stmt->bind_param("si", $greetingPrefix, $listid);
            $stmt->execute();
            $stmt->close();
            $feedback = '<div class="success-msg">'
                      . htmlspecialchars(__('admin_greeting_updated'), ENT_QUOTES, 'UTF-8')
                      . '</div>';
        }
    }

    // 3. Create new user login
    if (isset($_POST['create_user'])) {
        $newUsername = trim((string)($_POST['username'] ?? ''));
        $tempPass    = (string)($_POST['password'] ?? '');
        $role        = ($_POST['role'] ?? 'user') === 'admin' ? 'admin' : 'user';
        $recPhone    = trim((string)($_POST['recovery_phone'] ?? ''));

        if ($newUsername === '' || strlen($tempPass) < 8) {
            $feedback = '<div class="error-msg">' . htmlspecialchars(__('admin_err_fields'), ENT_QUOTES, 'UTF-8') . '</div>';
        } else {
            $check = $mysqli->prepare("SELECT UserId FROM $TUsers WHERE Username = ?");
            $check->bind_param("s", $newUsername);
            $check->execute();
            $check->store_result();

            if ($check->num_rows > 0) {
                $feedback = '<div class="error-msg">' . htmlspecialchars(__('admin_err_exists', $newUsername), ENT_QUOTES, 'UTF-8') . '</div>';
            } else {
                $hash = password_hash($tempPass, PASSWORD_DEFAULT);
                $ins = $mysqli->prepare("INSERT INTO $TUsers (ListId, Username, Password, Role, RecoveryPhone, MustChangePassword) VALUES (?, ?, ?, ?, ?, 1)");
                $ins->bind_param("issss", $listid, $newUsername, $hash, $role, $recPhone);
                $ins->execute();
                $ins->close();
                $feedback = '<div class="success-msg">'
                          . htmlspecialchars(__('admin_msg_created', $newUsername), ENT_QUOTES, 'UTF-8')
                          . '</div>';
            }
            $check->close();
        }
    }

    // 4. Update existing user role / recovery phone
    if (isset($_POST['update_user'])) {
        $targetUserId = (int)($_POST['user_id'] ?? 0);
        $newRole      = ($_POST['role'] ?? 'user') === 'admin' ? 'admin' : 'user';
        $newRecPhone  = trim((string)($_POST['recovery_phone'] ?? ''));

        if ($targetUserId === $currentUserId) {
            // Prevent locking yourself out of admin role
            $newRole = 'admin';
        }

        $upd = $mysqli->prepare("UPDATE $TUsers SET Role = ?, RecoveryPhone = ? WHERE UserId = ? AND ListId = ?");
        if ($upd) {
            $upd->bind_param("ssii", $newRole, $newRecPhone, $targetUserId, $listid);
            $upd->execute();
            $upd->close();
            $feedback = '<div class="success-msg">'
                      . htmlspecialchars(__('admin_msg_updated'), ENT_QUOTES, 'UTF-8')
                      . '</div>';
        }
    }

    // 5. Delete user login
    if (isset($_POST['delete_user'])) {
        $delUserId = (int)($_POST['user_id'] ?? 0);
        if ($delUserId > 0 && $delUserId !== $currentUserId) {
            $del = $mysqli->prepare("DELETE FROM $TUsers WHERE UserId = ? AND ListId = ?");
            if ($del) {
                $del->bind_param("ii", $delUserId, $listid);
                $del->execute();
                $del->close();
                $feedback = '<div class="success-msg">'
                          . htmlspecialchars(__('admin_msg_deleted'), ENT_QUOTES, 'UTF-8')
                          . '</div>';
            }
        }
    }
}

// Fetch current FooterText and GreetingPrefix for this group
$currentFooter   = '';
$currentGreeting = '';
$stmtG = $mysqli->prepare("SELECT FooterText, GreetingPrefix FROM $TListName WHERE ListId = ? LIMIT 1");
if ($stmtG) {
    $stmtG->bind_param("i", $listid);
    $stmtG->execute();
    if ($rowG = $stmtG->get_result()->fetch_assoc()) {
        $currentFooter   = (string)($rowG['FooterText'] ?? '');
        $currentGreeting = (string)($rowG['GreetingPrefix'] ?? '');
    }
    $stmtG->close();
}

// Fetch all users in this group
$users = [];
$uStmt = $mysqli->prepare("SELECT UserId, Username, Role, RecoveryPhone FROM $TUsers WHERE ListId = ? ORDER BY UserId ASC");
if ($uStmt) {
    $uStmt->bind_param("i", $listid);
    $uStmt->execute();
    $uRes = $uStmt->get_result();
    while ($row = $uRes->fetch_assoc()) {
        $users[] = $row;
    }
    $uStmt->close();
}

// Fetch SMS log records for this group
$smsLogs = [];
$lStmt = $mysqli->prepare("SELECT RecipientCount, Message, Status, Date FROM $TSendSMS WHERE ListId = ? ORDER BY SMSId DESC LIMIT 20");
if ($lStmt) {
    $lStmt->bind_param("i", $listid);
    $lStmt->execute();
    $lRes = $lStmt->get_result();
    while ($row = $lRes->fetch_assoc()) {
        $smsLogs[] = $row;
    }
    $lStmt->close();
}

mysqli_close($mysqli);
?>

<style>
    .admin-section-card {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 22px;
        margin-bottom: 26px;
        box-shadow: 0 2px 6px rgba(15, 23, 42, 0.03);
    }
    .admin-section-card:last-child {
        margin-bottom: 0;
    }
    .admin-section-card h3 {
        margin-top: 0;
        margin-bottom: 18px;
        padding-bottom: 10px;
        border-bottom: 1px solid #e2e8f0;
        color: var(--header-bg);
        font-size: 1.15rem;
        font-weight: 600;
    }
    .admin-section-card .form-group select {
        width: 100%;
        padding: 12px;
        border: 1px solid var(--border-color);
        border-radius: 8px;
        font-size: 1rem;
        font-family: inherit;
        background-color: #ffffff;
        color: var(--text-main);
        box-sizing: border-box;
        transition: all 0.2s;
    }
    .admin-section-card .form-group select:focus {
        outline: none;
        border-color: var(--primary-color);
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
    }
    .admin-section-card .submit-btn {
        display: block;
        width: 100%;
        box-sizing: border-box;
    }
    .admin-section-card .modern-table {
        margin-top: 0;
        box-shadow: none;
    }
</style>

<h2><?php echo htmlspecialchars(__('admin_title'), ENT_QUOTES, 'UTF-8'); ?></h2>

<?php echo $feedback; ?>

<!-- 1. Fixed SMS Footer Settings -->
<section class="admin-section-card">
    <h3><?php echo htmlspecialchars(__('admin_footer_heading'), ENT_QUOTES, 'UTF-8'); ?></h3>
    <form action="" method="post">
        <?php if (function_exists('csrf_field')) echo csrf_field(); ?>
        <div class="form-group">
            <label for="footer_text"><?php echo htmlspecialchars(__('admin_footer_label'), ENT_QUOTES, 'UTF-8'); ?></label>
            <input type="text"
                   id="footer_text"
                   name="footer_text"
                   maxlength="255"
                   value="<?php echo htmlspecialchars($currentFooter, ENT_QUOTES, 'UTF-8'); ?>"
                   placeholder="" />
        </div>
        <button type="submit" name="save_footer" class="submit-btn">
            <?php echo htmlspecialchars(__('admin_footer_btn'), ENT_QUOTES, 'UTF-8'); ?>
        </button>
    </form>
</section>

<!-- 2. Personal SMS Greeting Settings -->
<section class="admin-section-card">
    <h3><?php echo htmlspecialchars(__('admin_greeting_heading'), ENT_QUOTES, 'UTF-8'); ?></h3>
    <form method="post" action="">
        <?php if (function_exists('csrf_field')) echo csrf_field(); ?>
        <div class="form-group">
            <label for="greeting_prefix"><?php echo htmlspecialchars(__('admin_greeting_label'), ENT_QUOTES, 'UTF-8'); ?></label>
            <input type="text"
                   id="greeting_prefix"
                   name="greeting_prefix"
                   maxlength="30"
                   value="<?php echo htmlspecialchars($currentGreeting, ENT_QUOTES, 'UTF-8'); ?>"
                   placeholder="f.eks. Hej eller Dear" />
        </div>
        <button type="submit" name="update_greeting" class="submit-btn">
            <?php echo htmlspecialchars(__('admin_greeting_btn'), ENT_QUOTES, 'UTF-8'); ?>
        </button>
    </form>
</section>

<!-- 3. Add New User Login -->
<section class="admin-section-card">
    <h3><?php echo htmlspecialchars(__('admin_add_heading'), ENT_QUOTES, 'UTF-8'); ?></h3>
    <form action="" method="post">
        <?php if (function_exists('csrf_field')) echo csrf_field(); ?>

        <div class="form-group">
            <label for="username"><?php echo htmlspecialchars(__('admin_username'), ENT_QUOTES, 'UTF-8'); ?></label>
            <input type="text" id="username" name="username" placeholder="<?php echo htmlspecialchars(__('admin_ph_username'), ENT_QUOTES, 'UTF-8'); ?>" required />
        </div>

        <div class="form-group">
            <label for="password"><?php echo htmlspecialchars(__('admin_temp_pw'), ENT_QUOTES, 'UTF-8'); ?></label>
            <input type="password" id="password" name="password" minlength="8" required />
        </div>

        <div class="form-group">
            <label for="role"><?php echo htmlspecialchars(__('admin_role'), ENT_QUOTES, 'UTF-8'); ?></label>
            <select id="role" name="role">
                <option value="user"><?php echo htmlspecialchars(__('admin_role_user'), ENT_QUOTES, 'UTF-8'); ?></option>
                <option value="admin"><?php echo htmlspecialchars(__('admin_role_admin'), ENT_QUOTES, 'UTF-8'); ?></option>
            </select>
        </div>

        <div class="form-group">
            <label for="recovery_phone"><?php echo htmlspecialchars(__('admin_recovery_phone'), ENT_QUOTES, 'UTF-8'); ?></label>
            <input type="text" id="recovery_phone" name="recovery_phone" placeholder="+4512345678" />
        </div>

        <button type="submit" name="create_user" class="submit-btn">
            <?php echo htmlspecialchars(__('admin_btn_create'), ENT_QUOTES, 'UTF-8'); ?>
        </button>
    </form>
</section>

<!-- 4. Existing Logins -->
<section class="admin-section-card">
    <h3><?php echo htmlspecialchars(__('admin_existing_title'), ENT_QUOTES, 'UTF-8'); ?></h3>
    <div class="table-container">
        <table class="modern-table">
            <thead>
                <tr>
                    <th><?php echo htmlspecialchars(__('admin_col_user'), ENT_QUOTES, 'UTF-8'); ?></th>
                    <th><?php echo htmlspecialchars(__('admin_col_role'), ENT_QUOTES, 'UTF-8'); ?></th>
                    <th><?php echo htmlspecialchars(__('admin_col_recovery'), ENT_QUOTES, 'UTF-8'); ?></th>
                    <th><?php echo htmlspecialchars(__('admin_col_action'), ENT_QUOTES, 'UTF-8'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u):
                    $uid = (int)$u['UserId'];
                    $isSelf = ($uid === $currentUserId);
                    $formId = 'update-user-' . $uid;
                ?>
                    <tr>
                        <td>
                            <strong><?php echo htmlspecialchars($u['Username'], ENT_QUOTES, 'UTF-8'); ?></strong>
                            <?php if ($isSelf): ?>
                                <span style="color:#64748b; font-size:0.85em;"><?php echo htmlspecialchars(__('admin_you'), ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php endif; ?>
                            <form id="<?php echo $formId; ?>" action="" method="post" style="display:none;">
                                <?php if (function_exists('csrf_field')) echo csrf_field(); ?>
                                <input type="hidden" name="user_id" value="<?php echo $uid; ?>" />
                                <?php if ($isSelf): ?>
                                    <input type="hidden" name="role" value="admin" />
                                <?php endif; ?>
                            </form>
                        </td>
                        <td>
                            <select name="role" form="<?php echo $formId; ?>" <?php echo $isSelf ? 'disabled' : ''; ?>
                                    style="padding:8px 10px; border-radius:6px; border:1px solid #cbd5e1; background:#fff; font-family:inherit; font-size:0.9rem;">
                                <option value="user" <?php echo $u['Role'] === 'user' ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars(__('admin_role_short_user'), ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                                <option value="admin" <?php echo $u['Role'] === 'admin' ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars(__('admin_role_short_admin'), ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            </select>
                        </td>
                        <td>
                            <input type="text"
                                   name="recovery_phone"
                                   form="<?php echo $formId; ?>"
                                   value="<?php echo htmlspecialchars((string)$u['RecoveryPhone'], ENT_QUOTES, 'UTF-8'); ?>"
                                   placeholder="+45..."
                                   style="padding:8px 10px; border-radius:6px; border:1px solid #cbd5e1; background:#fff; font-family:inherit; font-size:0.9rem; width:150px;" />
                        </td>
                        <td style="white-space:nowrap;">
                            <button type="submit" name="update_user" form="<?php echo $formId; ?>" class="btn-edit" style="cursor:pointer; border:1px solid #bfdbfe; background:#fff;">
                                <?php echo htmlspecialchars(__('admin_btn_save'), ENT_QUOTES, 'UTF-8'); ?>
                            </button>

                            <?php if (!$isSelf): ?>
                                <form action="" method="post" style="display:inline; margin-left:4px;"
                                      onsubmit="return confirm(<?php echo htmlspecialchars(json_encode(__('admin_confirm_delete')), ENT_QUOTES, 'UTF-8'); ?>);">
                                    <?php if (function_exists('csrf_field')) echo csrf_field(); ?>
                                    <input type="hidden" name="user_id" value="<?php echo $uid; ?>" />
                                    <button type="submit" name="delete_user" class="btn-delete" style="cursor:pointer; border:1px solid #fecaca; background:#fff;">
                                        <?php echo htmlspecialchars(__('admin_btn_delete'), ENT_QUOTES, 'UTF-8'); ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- 5. SMS Log -->
<section class="admin-section-card">
    <h3><?php echo htmlspecialchars(__('admin_log_heading'), ENT_QUOTES, 'UTF-8'); ?></h3>
    <div class="table-container">
        <table class="modern-table">
            <thead>
                <tr>
                    <th><?php echo htmlspecialchars(__('log_recipients_count'), ENT_QUOTES, 'UTF-8'); ?></th>
                    <th><?php echo htmlspecialchars(__('log_message'), ENT_QUOTES, 'UTF-8'); ?></th>
                    <th><?php echo htmlspecialchars(__('log_status'), ENT_QUOTES, 'UTF-8'); ?></th>
                    <th><?php echo htmlspecialchars(__('log_date'), ENT_QUOTES, 'UTF-8'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($smsLogs as $line):
                    $status = $line['Status'] ?: 'Waiting';
                ?>
                    <tr>
                        <td><?php echo (int)$line['RecipientCount']; ?></td>
                        <td style="white-space: pre-line;"><?php echo htmlspecialchars((string)$line['Message'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td>
                            <span class="status-badge <?php echo htmlspecialchars(strtolower($status), ENT_QUOTES, 'UTF-8'); ?>">
                                <?php echo htmlspecialchars($status, ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                        <td style="white-space: nowrap;"><?php echo htmlspecialchars((string)$line['Date'], ENT_QUOTES, 'UTF-8'); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>