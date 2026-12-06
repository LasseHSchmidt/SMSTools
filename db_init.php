<?php
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

require_once '/var/www/html/config.php';

$host = Config::dbHost();
$user = Config::dbUser();
$pass = Config::dbPass();
$name = Config::dbName();

// Wait up to 30 seconds for MariaDB to become ready
$mysqli = null;
for ($i = 0; $i < 30; $i++) {
    $mysqli = @mysqli_connect($host, $user, $pass, $name);
    if ($mysqli) break;
    sleep(1);
}

if (!$mysqli) {
    fwrite(STDERR, "Could not connect to database during startup.\n");
    exit(1);
}

mysqli_set_charset($mysqli, "utf8mb4");

$tGroups    = Config::TABLE_LISTNAME;
$tUsers     = Config::TABLE_USERS;
$tReceivers = Config::TABLE_RECEIVERS;
$tLog       = Config::TABLE_SENDSMS;

// 1. SMSGroups (group metadata, Sender ID, footer & greeting)
mysqli_query($mysqli, "
    CREATE TABLE IF NOT EXISTS `$tGroups` (
        ListId INT AUTO_INCREMENT PRIMARY KEY,
        GroupName VARCHAR(100) NOT NULL DEFAULT 'Standard',
        CellPhone VARCHAR(20) NOT NULL,
        FooterText VARCHAR(255) NOT NULL DEFAULT 'Kan ikke besvares',
        GreetingPrefix VARCHAR(50) NOT NULL DEFAULT ''
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
");

$colFooter = $mysqli->query("SHOW COLUMNS FROM `$tGroups` LIKE 'FooterText'");
if ($colFooter && $colFooter->num_rows === 0) {
    $mysqli->query("ALTER TABLE `$tGroups` ADD COLUMN FooterText VARCHAR(255) NOT NULL DEFAULT 'Kan ikke besvares' AFTER CellPhone");
}

$colGreeting = $mysqli->query("SHOW COLUMNS FROM `$tGroups` LIKE 'GreetingPrefix'");
if ($colGreeting && $colGreeting->num_rows === 0) {
    $mysqli->query("ALTER TABLE `$tGroups` ADD COLUMN GreetingPrefix VARCHAR(50) NOT NULL DEFAULT '' AFTER FooterText");
}

// 2. SMSUsers (user logins, roles, and password reset fields)
mysqli_query($mysqli, "
    CREATE TABLE IF NOT EXISTS `$tUsers` (
        UserId INT AUTO_INCREMENT PRIMARY KEY,
        ListId INT NOT NULL,
        Username VARCHAR(50) NOT NULL UNIQUE,
        Password VARCHAR(255) NOT NULL,
        Role VARCHAR(20) NOT NULL DEFAULT 'user',
        RecoveryPhone VARCHAR(20) DEFAULT NULL,
        MustChangePassword TINYINT(1) NOT NULL DEFAULT 1,
        ResetCodeHash VARCHAR(255) DEFAULT NULL,
        ResetExpires DATETIME DEFAULT NULL,
        ResetAttempts INT NOT NULL DEFAULT 0
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
");

// 3. SMSReceivers (contacts per group)
mysqli_query($mysqli, "
    CREATE TABLE IF NOT EXISTS `$tReceivers` (
        ReceiverId INT AUTO_INCREMENT PRIMARY KEY,
        ListId INT NOT NULL,
        FullName VARCHAR(100) NOT NULL,
        ShortName VARCHAR(50) NOT NULL,
        CellPhone VARCHAR(20) NOT NULL
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
");

// 4. SMSLog (sent SMS history)
mysqli_query($mysqli, "
    CREATE TABLE IF NOT EXISTS `$tLog` (
        SMSId INT AUTO_INCREMENT PRIMARY KEY,
        ListId INT NOT NULL,
        RecipientCount INT NOT NULL,
        Message TEXT NOT NULL,
        Status VARCHAR(50) DEFAULT 'Waiting',
        Date DATETIME NOT NULL
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
");

// Ensure SMSLog uses RecipientCount (migrate legacy CellPhone column if present)
$colRecCount = $mysqli->query("SHOW COLUMNS FROM `$tLog` LIKE 'RecipientCount'");
if ($colRecCount && $colRecCount->num_rows === 0) {
    $colLegacyPhone = $mysqli->query("SHOW COLUMNS FROM `$tLog` LIKE 'CellPhone'");
    if ($colLegacyPhone && $colLegacyPhone->num_rows > 0) {
        $mysqli->query("UPDATE `$tLog` SET CellPhone = REGEXP_REPLACE(CellPhone, '[^0-9]', '')");
        $mysqli->query("UPDATE `$tLog` SET CellPhone = '0' WHERE CellPhone = '' OR CellPhone IS NULL");
        $mysqli->query("ALTER TABLE `$tLog` CHANGE COLUMN CellPhone RecipientCount INT NOT NULL DEFAULT 0");
    } else {
        $mysqli->query("ALTER TABLE `$tLog` ADD COLUMN RecipientCount INT NOT NULL DEFAULT 0 AFTER ListId");
    }
}

// 5. Create initial default group + admin user from .env if not already present
$groupId       = (int)(getenv('SMS_GROUP_ID') ?: 1);
$groupUser     = strtolower(trim((string)getenv('SMS_GROUP_USER')));
$groupPass     = (string)getenv('SMS_GROUP_PASS');
$groupPhone    = (string)getenv('SMS_GROUP_PHONE');
$recoveryPhone = getenv('SMS_GROUP_RECOVERY_PHONE') ?: null;

if (!$recoveryPhone && $groupPhone && preg_match('/^\+?[0-9]{7,15}$/', preg_replace('/\s+/', '', $groupPhone))) {
    $recoveryPhone = $groupPhone;
}

if ($groupUser && $groupPass && $groupPhone) {
    $checkGroup = $mysqli->prepare("SELECT ListId FROM `$tGroups` WHERE ListId = ? LIMIT 1");
    $checkGroup->bind_param("i", $groupId);
    $checkGroup->execute();
    $groupExists = $checkGroup->get_result()->fetch_assoc();
    $checkGroup->close();

    if (!$groupExists) {
        $defaultName = "Standard ($groupPhone)";
        $gStmt = $mysqli->prepare("INSERT INTO `$tGroups` (ListId, GroupName, CellPhone) VALUES (?, ?, ?)");
        $gStmt->bind_param("iss", $groupId, $defaultName, $groupPhone);
        $gStmt->execute();
        $gStmt->close();
    }

    $checkUser = $mysqli->prepare("SELECT UserId FROM `$tUsers` WHERE Username = ? LIMIT 1");
    $checkUser->bind_param("s", $groupUser);
    $checkUser->execute();
    $userExists = $checkUser->get_result()->fetch_assoc();
    $checkUser->close();

    if (!$userExists) {
        $hashedPass = password_hash($groupPass, PASSWORD_DEFAULT);
        $role       = 'admin';
        $mustChange = 1;

        $uStmt = $mysqli->prepare("
            INSERT INTO `$tUsers` (ListId, Username, Password, Role, RecoveryPhone, MustChangePassword)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $uStmt->bind_param("issssi", $groupId, $groupUser, $hashedPass, $role, $recoveryPhone, $mustChange);
        $uStmt->execute();
        $uStmt->close();
        echo "Initial admin user '$groupUser' created for ListId=$groupId.\n";
    }
}

mysqli_close($mysqli);
