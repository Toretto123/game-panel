<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
$username = $argv[1] ?? '';
$email = $argv[2] ?? '';
if (!preg_match('/^[a-zA-Z0-9_.-]{3,64}$/', $username) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php bin/create-admin.php USERNAME EMAIL\n");
    exit(2);
}
$tty = fopen('/dev/tty', 'r+');
if ($tty === false) {
    fwrite(STDERR, "Run this command from an interactive terminal.\n");
    exit(2);
}
fwrite($tty, "Admin password (min 14 characters): ");
system('stty -echo');
$password = trim((string) fgets($tty));
system('stty echo');
fwrite($tty, PHP_EOL . "Confirm password: ");
system('stty -echo');
$confirm = trim((string) fgets($tty));
system('stty echo');
fwrite($tty, PHP_EOL);
fclose($tty);
if (strlen($password) < 14 || !hash_equals($password, $confirm)) {
    fwrite(STDERR, "Password confirmation failed or password is too short.\n");
    exit(2);
}
$stmt = GamePanel\Database::connection()->prepare(
    "INSERT INTO users (username,email,password_hash,role) VALUES (?,?,?,'admin')"
);
$stmt->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT)]);
fwrite(STDOUT, "Admin account created.\n");
