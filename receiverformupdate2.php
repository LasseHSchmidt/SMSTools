<?php
require_once 'init.php';

if (!$listid) {
    header('Location: index.php?cmd=login');
    exit();
}

$con = mysqli_connect($DBhost, $DBuser, $DBpass, $DBName);
if (!$con) {
    die("Connection error: " . mysqli_connect_error());
}
mysqli_set_charset($con, "utf8mb4");

// 1. Handle form submission (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ok'])) {
    verify_csrf();

    $receiverid = (int)($_POST['receiverid'] ?? 0);
    $fullname   = trim($_POST['fullname'] ?? '');
    $shortname  = trim($_POST['shortname'] ?? '');
    $cellphone  = trim($_POST['cellphone'] ?? '');

    $stmt = $con->prepare("UPDATE $TReceivers SET FullName = ?, ShortName = ?, CellPhone = ? WHERE ReceiverId = ? AND ListId = ?");
    $stmt->bind_param("sssii", $fullname, $shortname, $cellphone, $receiverid, $listid);

    if ($stmt->execute()) {
        $stmt->close();
        mysqli_close($con);

        header("Location: index.php?cmd=receivers&listid=$listid&phone=$fromphone");
        exit();
    } else {
        $error = "Error updating record: " . $stmt->error;
        $stmt->close();
    }
} else {
    // 2. Fetch existing contact details (GET)
    $receiverid = (int)($_GET['receiverid'] ?? 0);
    $stmt = $con->prepare("SELECT FullName, ShortName, CellPhone FROM $TReceivers WHERE ReceiverId = ? AND ListId = ? LIMIT 1");
    $stmt->bind_param("ii", $receiverid, $listid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        mysqli_close($con);
        die(htmlspecialchars(__('err_not_found'), ENT_QUOTES, 'UTF-8'));
    }

    $fullname  = $row['FullName'];
    $shortname = $row['ShortName'];
    $cellphone = $row['CellPhone'];
}

mysqli_close($con);
?>

<div class="form-container">
    <h2><?php echo htmlspecialchars(__('update_title'), ENT_QUOTES, 'UTF-8'); ?></h2>

    <?php if (isset($error)): ?>
        <div class="error-msg"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <form action="" method="post">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="receiverid" value="<?php echo htmlspecialchars((string)$receiverid, ENT_QUOTES, 'UTF-8'); ?>" />
        <input type="hidden" name="listid" value="<?php echo htmlspecialchars((string)$listid, ENT_QUOTES, 'UTF-8'); ?>" />
        
        <div class="form-group">
            <label for="fullname"><?php echo htmlspecialchars(__('label_fullname'), ENT_QUOTES, 'UTF-8'); ?></label>
            <input type="text" id="fullname" name="fullname" value="<?php echo htmlspecialchars((string)$fullname, ENT_QUOTES, 'UTF-8'); ?>" required />
        </div>

        <div class="form-group">
            <label for="shortname"><?php echo htmlspecialchars(__('label_shortname'), ENT_QUOTES, 'UTF-8'); ?></label>
            <input type="text" id="shortname" name="shortname" value="<?php echo htmlspecialchars((string)$shortname, ENT_QUOTES, 'UTF-8'); ?>" />
        </div>

        <div class="form-group">
            <label for="cellphone"><?php echo htmlspecialchars(__('label_cellphone'), ENT_QUOTES, 'UTF-8'); ?></label>
            <input type="text" 
                   id="cellphone" 
                   name="cellphone" 
                   value="<?php echo htmlspecialchars((string)$cellphone, ENT_QUOTES, 'UTF-8'); ?>" 
                   required 
                   maxlength="20" 
                   pattern="^\+?[0-9\s\-]{7,20}$"
                   oninput="this.value = this.value.replace(/[^0-9+\s\-]/g, '');" />
        </div>

        <button type="submit" name="ok" class="submit-btn"><?php echo htmlspecialchars(__('btn_save_changes'), ENT_QUOTES, 'UTF-8'); ?></button>
    </form>
</div>
