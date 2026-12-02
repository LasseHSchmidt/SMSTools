<?php
require_once 'init.php';

if (!$isAdmin) {
    header("Location: index.php?cmd=receivers");
    exit();
}

$mysqli = mysqli_connect($DBhost, $DBuser, $DBpass, $DBName);
if (!$mysqli) {
    die("Connection failed: " . mysqli_connect_error());
}
mysqli_set_charset($mysqli, "utf8mb4");

$successMsg = '';
$errorMsg   = '';

// 1. Add an additional login to the SMS group
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_user'])) {
    verify_csrf();

    $newUsername   = strtolower(trim(substr($_POST['add_username'] ?? '', 0, 50)));
    $tempPassword  = $_POST['add_password'] ?? '';
    $role          = ($_POST['add_role'] ?? 'user') === 'admin' ? 'admin' : 'user';
    $recoveryPhone = trim(substr($_POST['add_recovery_phone'] ?? '', 0, 20));

    if (empty($newUsername) || strlen($tempPassword) < 8) {
        $errorMsg = __('admin_err_fields');
    } else {
        $chk = $mysqli->prepare("SELECT UserId FROM $TUsers WHERE Username = ? LIMIT 1");
        $chk->bind_param("s", $newUsername);
        $chk->execute();
        $exists = $chk->get_result()->fetch_assoc();
        $chk->close();

        if ($exists) {
            $errorMsg = __('admin_err_exists', $newUsername);
        } else {
            $hashedPw   = password_hash($tempPassword, PASSWORD_DEFAULT);
            $mustChange = 1;
            $recVal     = !empty($recoveryPhone) ? $recoveryPhone : null;

            $uStmt = $mysqli->prepare("INSERT INTO $TUsers (ListId, Username, Password, Role, RecoveryPhone, MustChangePassword) VALUES (?, ?, ?, ?, ?, ?)");
            $uStmt->bind_param("issssi", $listid, $newUsername, $hashedPw, $role, $recVal, $mustChange);
            $uStmt->execute();
            $uStmt->close();

            $successMsg = __('admin_msg_created', $newUsername);
        }
    }
}

// 2. Update role and recovery phone for an existing user
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_user'])) {
    verify_csrf();

    $updUserId     = (int)($_POST['upd_userid'] ?? 0);
    $newRole       = ($_POST['upd_role'] ?? 'user') === 'admin' ? 'admin' : 'user';
    $recoveryPhone = trim(substr($_POST['upd_recovery_phone'] ?? '', 0, 20));
    $recVal        = !empty($recoveryPhone) ? $recoveryPhone : null;

    // Prevent current admin from demoting themselves
    if ($updUserId === $userid) {
        $newRole = 'admin';
    }

    if ($updUserId > 0) {
        $updStmt = $mysqli->prepare("UPDATE $TUsers SET Role = ?, RecoveryPhone = ? WHERE UserId = ? AND ListId = ?");
        $updStmt->bind_param("ssii", $newRole, $recVal, $updUserId, $listid);
        $updStmt->execute();
        $updStmt->close();
        $successMsg = __('admin_msg_updated');
    }
}

// 3. Delete a user login (prevent deleting yourself)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user'])) {
    verify_csrf();
    $delUserId = (int)($_POST['del_userid'] ?? 0);
    if ($delUserId > 0 && $delUserId !== $userid) {
        $delStmt = $mysqli->prepare("DELETE FROM $TUsers WHERE UserId = ? AND ListId = ?");
        $delStmt->bind_param("ii", $delUserId, $listid);
        $delStmt->execute();
        $delStmt->close();
        $successMsg = __('admin_msg_deleted');
    }
}

// Fetch all users on the active group
$users = [];
$uStmt = $mysqli->prepare("
    SELECT u.UserId, u.Username, u.Role, u.RecoveryPhone, u.MustChangePassword
    FROM $TUsers u
    WHERE u.ListId = ?
    ORDER BY u.UserId ASC
");
$uStmt->bind_param("i", $listid);
$uStmt->execute();
$uRes = $uStmt->get_result();
while ($uRes && ($row = $uRes->fetch_assoc())) {
    $users[] = $row;
}
$uStmt->close();

mysqli_close($mysqli);
?>

<div class="admin-container">
    <h2><?php echo htmlspecialchars(__('admin_title'), ENT_QUOTES, 'UTF-8'); ?></h2>

    <?php if (!empty($successMsg)): ?>
        <div style="padding: 12px; margin-bottom: 18px; border-radius: 6px; background: #e8f5e9; color: #2e7d32; border: 1px solid #c8e6c9;">
            <?php echo htmlspecialchars($successMsg, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($errorMsg)): ?>
        <div class="error-msg"><?php echo htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <div style="max-width: 480px; padding: 18px; border: 1px solid #e5e7eb; border-radius: 8px; background: #f9fafb; margin-bottom: 32px;">
        <h3 style="margin-top: 0;"><?php echo htmlspecialchars(__('admin_add_heading'), ENT_QUOTES, 'UTF-8'); ?></h3>
        <form method="post" action="index.php?cmd=admingroups">
            <?php echo csrf_field(); ?>
            <div class="form-group">
                <label for="add_username"><?php echo htmlspecialchars(__('admin_username'), ENT_QUOTES, 'UTF-8'); ?></label>
                <input type="text" id="add_username" name="add_username" placeholder="<?php echo htmlspecialchars(__('admin_ph_username'), ENT_QUOTES, 'UTF-8'); ?>" required />
            </div>
            <div class="form-group">
                <label for="add_password"><?php echo htmlspecialchars(__('admin_temp_pw'), ENT_QUOTES, 'UTF-8'); ?></label>
                <input type="password" id="add_password" name="add_password" minlength="8" required />
            </div>
            <div class="form-group">
                <label for="add_role"><?php echo htmlspecialchars(__('admin_role'), ENT_QUOTES, 'UTF-8'); ?></label>
                <select id="add_role" name="add_role" style="width: 100%; padding: 10px; border: 1px solid #d1d5db; border-radius: 6px;">
                    <option value="user"><?php echo htmlspecialchars(__('admin_role_user'), ENT_QUOTES, 'UTF-8'); ?></option>
                    <option value="admin"><?php echo htmlspecialchars(__('admin_role_admin'), ENT_QUOTES, 'UTF-8'); ?></option>
                </select>
            </div>
            <div class="form-group">
                <label for="add_recovery_phone"><?php echo htmlspecialchars(__('admin_recovery_phone'), ENT_QUOTES, 'UTF-8'); ?></label>
                <input type="text" id="add_recovery_phone" name="add_recovery_phone" placeholder="+4512345678" />
            </div>
            <button type="submit" name="add_user" class="submit-btn"><?php echo htmlspecialchars(__('admin_btn_create'), ENT_QUOTES, 'UTF-8'); ?></button>
        </form>
    </div>

    <h3><?php echo htmlspecialchars(__('admin_existing_title'), ENT_QUOTES, 'UTF-8'); ?></h3>
    <table style="width: 100%; border-collapse: collapse;">
        <thead>
            <tr style="border-bottom: 2px solid #e5e7eb; text-align: left;">
                <th style="padding: 8px;"><?php echo htmlspecialchars(__('admin_col_user'), ENT_QUOTES, 'UTF-8'); ?></th>
                <th style="padding: 8px;"><?php echo htmlspecialchars(__('admin_col_role'), ENT_QUOTES, 'UTF-8'); ?></th>
                <th style="padding: 8px;"><?php echo htmlspecialchars(__('admin_col_recovery'), ENT_QUOTES, 'UTF-8'); ?></th>
                <th style="padding: 8px;"><?php echo htmlspecialchars(__('admin_col_action'), ENT_QUOTES, 'UTF-8'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($users as $u): ?>
                <?php
                    $rowUserId = (int)$u['UserId'];
                    $isSelf    = ($rowUserId === $userid);
                    $formId    = "upd_form_" . $rowUserId;
                ?>
                <tr style="border-bottom: 1px solid #e5e7eb;">
                    <td style="padding: 8px;">
                        <strong><?php echo htmlspecialchars($u['Username'], ENT_QUOTES, 'UTF-8'); ?></strong>
                        <?php if ($isSelf): ?>
                            <span style="color: #6b7280; font-size: 0.85rem;"><?php echo htmlspecialchars(__('admin_you'), ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php endif; ?>
                    </td>
                    <td style="padding: 8px;">
                        <select name="upd_role" form="<?php echo $formId; ?>" <?php echo $isSelf ? 'disabled' : ''; ?> style="padding: 6px 8px; border: 1px solid #d1d5db; border-radius: 6px;">
                            <option value="user" <?php echo $u['Role'] === 'user' ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars(__('admin_role_short_user'), ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                            <option value="admin" <?php echo $u['Role'] === 'admin' ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars(__('admin_role_short_admin'), ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        </select>
                        <?php if ($isSelf): ?>
                            <input type="hidden" name="upd_role" form="<?php echo $formId; ?>" value="admin" />
                        <?php endif; ?>
                    </td>
                    <td style="padding: 8px;">
                        <input type="text"
                               name="upd_recovery_phone"
                               form="<?php echo $formId; ?>"
                               value="<?php echo htmlspecialchars((string)($u['RecoveryPhone'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                               placeholder="+4512345678"
                               maxlength="20"
                               style="padding: 6px 8px; border: 1px solid #d1d5db; border-radius: 6px; width: 150px;" />
                    </td>
                    <td style="padding: 8px; white-space: nowrap;">
                        <form id="<?php echo $formId; ?>" method="post" action="index.php?cmd=admingroups" style="display:inline;">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="upd_userid" value="<?php echo $rowUserId; ?>" />
                            <button type="submit" name="update_user" style="background: #1e88e5; color: #fff; border: none; padding: 6px 12px; border-radius: 4px; cursor: pointer;">
                                <?php echo htmlspecialchars(__('admin_btn_save'), ENT_QUOTES, 'UTF-8'); ?>
                            </button>
                        </form>

                        <?php if (!$isSelf): ?>
                            <form method="post" action="index.php?cmd=admingroups" style="display:inline; margin-left: 6px;" onsubmit="return confirm(<?php echo htmlspecialchars(json_encode(__('admin_confirm_delete')), ENT_QUOTES, 'UTF-8'); ?>);">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="del_userid" value="<?php echo $rowUserId; ?>" />
                                <button type="submit" name="delete_user" style="background: #dc2626; color: #fff; border: none; padding: 6px 12px; border-radius: 4px; cursor: pointer;">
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
