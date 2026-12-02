<?php
require_once 'init.php';

// Handle form submission (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ok'])) {
    verify_csrf();

    $con = mysqli_connect($DBhost, $DBuser, $DBpass, $DBName);
    if (!$con) {
        die("Connection error: " . mysqli_connect_error());
    }
    mysqli_set_charset($con, "utf8mb4");

    $fullname  = trim($_POST['fullname'] ?? '');
    $shortname = trim($_POST['shortname'] ?? '');
    $cellphone = trim($_POST['cellphone'] ?? '');

    $query = "INSERT INTO $TReceivers (ListId, FullName, ShortName, CellPhone) VALUES (?, ?, ?, ?)";
    $stmt = $con->prepare($query);
    $stmt->bind_param("isss", $listid, $fullname, $shortname, $cellphone);

    if ($stmt->execute()) {
        $stmt->close();
        mysqli_close($con);

        header("Location: index.php?cmd=receivers&listid=$listid&phone=$fromphone");
        exit();
    } else {
        $error = "Error inserting record: " . $stmt->error;
        $stmt->close();
        mysqli_close($con);
    }
}
?>

<div class="form-container">
    <h2><?php echo htmlspecialchars(__('insert_title'), ENT_QUOTES, 'UTF-8'); ?></h2>

    <?php if (isset($error)): ?>
        <div class="error-msg"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <form action="" method="post">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="listid" value="<?php echo htmlspecialchars((string)$listid, ENT_QUOTES, 'UTF-8'); ?>" />
        
        <div class="form-group">
            <label for="fullname"><?php echo htmlspecialchars(__('label_fullname'), ENT_QUOTES, 'UTF-8'); ?></label>
            <input type="text" id="fullname" name="fullname" placeholder="<?php echo htmlspecialchars(__('ph_fullname'), ENT_QUOTES, 'UTF-8'); ?>" required onblur="copyFirstName()" />
        </div>

        <div class="form-group">
            <label for="shortname"><?php echo htmlspecialchars(__('label_shortname'), ENT_QUOTES, 'UTF-8'); ?></label>
            <input type="text" id="shortname" name="shortname" placeholder="<?php echo htmlspecialchars(__('ph_shortname'), ENT_QUOTES, 'UTF-8'); ?>" />
        </div>

        <div class="form-group">
            <label for="cellphone"><?php echo htmlspecialchars(__('label_cellphone'), ENT_QUOTES, 'UTF-8'); ?></label>
            <input type="text" 
                   id="cellphone" 
                   name="cellphone" 
                   placeholder="+4512345678" 
                   required 
                   maxlength="20" 
                   pattern="^\+?[0-9\s\-]{7,20}$"
                   oninput="this.value = this.value.replace(/[^0-9+\s\-]/g, '');" />
        </div>

        <button type="submit" name="ok" class="submit-btn"><?php echo htmlspecialchars(__('btn_save_contact'), ENT_QUOTES, 'UTF-8'); ?></button>
    </form>
</div>

<script>
function copyFirstName() {
    var fullNameInput = document.getElementById('fullname');
    var shortNameInput = document.getElementById('shortname');

    if (shortNameInput.value.trim() === "") {
        var name = fullNameInput.value.trim();
        if (name !== "") {
            shortNameInput.value = name.split(' ')[0];
        }
    }
}
</script>
