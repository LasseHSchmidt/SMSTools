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

// 1. Create required tables if they do not exist
$tGroups    = Config::TABLE_LISTNAME;
$tReceivers = Config::TABLE_RECEIVERS;
$tLog       = Config::TABLE_SENDSMS;

mysqli_query($mysqli, "
    CREATE TABLE IF NOT EXISTS `$tGroups` (
        ListId INT AUTO_INCREMENT PRIMARY KEY,
        Username VARCHAR(50) NOT NULL,
        Password VARCHAR(255) NOT NULL,
        CellPhone VARCHAR(20) NOT NULL,
        RecoveryPhone VARCHAR(20) DEFAULT NULL,
        MustChangePassword TINYINT(1) NOT NULL DEFAULT 1,
        ResetCodeHash VARCHAR(255) DEFAULT NULL,
        ResetExpires DATETIME DEFAULT NULL,
        ResetAttempts INT NOT NULL DEFAULT 0
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
");

// Ensure existing databases have required columns
mysqli_query($mysqli, "ALTER TABLE `$tGroups` MODIFY Password VARCHAR(255) NOT NULL;");

$columns = [
    'MustChangePassword' => "ALTER TABLE `$tGroups` ADD COLUMN MustChangePassword TINYINT(1) NOT NULL DEFAULT 1;",
    'RecoveryPhone'      => "ALTER TABLE `$tGroups` ADD COLUMN RecoveryPhone VARCHAR(20) DEFAULT NULL;",
    'ResetCodeHash'      => "ALTER TABLE `$tGroups` ADD COLUMN ResetCodeHash VARCHAR(255) DEFAULT NULL;",
    'ResetExpires'       => "ALTER TABLE `$tGroups` ADD COLUMN ResetExpires DATETIME DEFAULT NULL;",
    'ResetAttempts'      => "ALTER TABLE `$tGroups` ADD COLUMN ResetAttempts INT NOT NULL DEFAULT 0;"
];

foreach ($columns as $colName => $alterSql) {
    $colCheck = mysqli_query($mysqli, "SHOW COLUMNS FROM `$tGroups` LIKE '$colName'");
    if ($colCheck && mysqli_num_rows($colCheck) === 0) {
        mysqli_query($mysqli, $alterSql);
    }
}

mysqli_query($mysqli, "
    CREATE TABLE IF NOT EXISTS `$tReceivers` (
        ReceiverId INT AUTO_INCREMENT PRIMARY KEY,
        ListId INT NOT NULL,
        FullName VARCHAR(100) NOT NULL,
        ShortName VARCHAR(50) NOT NULL,
        CellPhone VARCHAR(20) NOT NULL,
        Phone VARCHAR(20) DEFAULT '0',
        Email VARCHAR(100) DEFAULT '',
        BirthDay VARCHAR(20) DEFAULT '0000-00-00'
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
");

mysqli_query($mysqli, "
    CREATE TABLE IF NOT EXISTS `$tLog` (
        SMSId INT AUTO_INCREMENT PRIMARY KEY,
        ListId INT NOT NULL,
        CellPhone VARCHAR(50) NOT NULL,
        Message TEXT NOT NULL,
        Status VARCHAR(50) DEFAULT 'Waiting',
        Date DATETIME NOT NULL
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
");

// 2. Insert initial default SMSGroups entry ONLY if it does not already exist
$groupId       = (int)(getenv('SMS_GROUP_ID') ?: 1);
$groupUser     = getenv('SMS_GROUP_USER');
$groupPass     = getenv('SMS_GROUP_PASS');
$groupPhone    = getenv('SMS_GROUP_PHONE');
$recoveryPhone = getenv('SMS_GROUP_RECOVERY_PHONE') ?: null;

// If no explicit recovery phone is set, use SMS_GROUP_PHONE if it looks like a numeric phone number
if (!$recoveryPhone && $groupPhone && preg_match('/^\+?[0-9]{7,15}$/', preg_replace('/\s+/', '', $groupPhone))) {
    $recoveryPhone = $groupPhone;
}

if ($groupUser && $groupPass && $groupPhone) {
    $checkStmt = $mysqli->prepare("SELECT ListId FROM `$tGroups` WHERE ListId = ? LIMIT 1");
    $checkStmt->bind_param("i", $groupId);
    $checkStmt->execute();
    $exists = $checkStmt->get_result()->fetch_assoc();
    $checkStmt->close();

    if (!$exists) {
        $hashedPass = password_hash($groupPass, PASSWORD_DEFAULT);
        $mustChange = 1;

        $stmt = $mysqli->prepare("
            INSERT INTO `$tGroups` (ListId, Username, Password, CellPhone, RecoveryPhone, MustChangePassword)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("issssi", $groupId, $groupUser, $hashedPass, $groupPhone, $recoveryPhone, $mustChange);
        $stmt->execute();
        $stmt->close();
        echo "Initial SMSGroups user created for ListId=$groupId ($groupUser).\n";
    } else {
        // Sync RecoveryPhone if provided in .env and currently empty in DB
        if ($recoveryPhone) {
            $upd = $mysqli->prepare("UPDATE `$tGroups` SET RecoveryPhone = ? WHERE ListId = ? AND (RecoveryPhone IS NULL OR RecoveryPhone = '')");
            $upd->bind_param("si", $recoveryPhone, $groupId);
            $upd->execute();
            $upd->close();
        }
        echo "SMSGroups entry for ListId=$groupId already exists; skipping password overwrite.\n";
    }
}

mysqli_close($mysqli);
