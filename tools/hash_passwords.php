<?php
// แปลงรหัสผ่านเดิมในตาราง users เป็น password_hash โดยทุกคนยังใช้รหัสเดิมได้
// ดูก่อนว่าจะแปลงกี่คน: php tools/hash_passwords.php
// แปลงจริง:            php tools/hash_passwords.php --run
// รันซ้ำได้ ข้ามคนที่แปลงแล้ว ไฟล์นี้ต้องอยู่นอก public_html และควรสำรองตาราง users ก่อนรัน
if (PHP_SAPI !== 'cli') {
    exit;
}
require $argv[2] ?? __DIR__ . '/../public_html/db.php';

$run = ($argv[1] ?? '') === '--run';
$length = $conn->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'password'")->fetch_column();
if ($length < 255) {
    exit("หยุด: คอลัมน์ password ยาว $length ต้องเป็น 255\n");
}

$conn->begin_transaction();
$users = $conn->query("SELECT id, password FROM users FOR UPDATE")->fetch_all(MYSQLI_ASSOC);
$todo = array_filter($users, fn($u) => password_get_info($u['password'])['algo'] === null);
echo 'ผู้ใช้ ' . count($users) . ' คน ยังไม่ได้แปลง ' . count($todo) . " คน\n";
foreach ($todo as $u) {
    if ($u['password'] === '' || strlen($u['password']) > 72) { // bcrypt ใช้แค่ 72 ไบต์แรก
        $conn->rollback();
        exit("หยุด: ผู้ใช้ id {$u['id']} มีรหัสว่างหรือยาวเกิน 72 ไบต์ ยังไม่ได้แปลงใครเลย\n");
    }
}
if ($run) {
    $update = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
    $read = $conn->prepare("SELECT password FROM users WHERE id = ?");
    foreach ($todo as $u) {
        $hash = password_hash($u['password'], PASSWORD_DEFAULT);
        $update->bind_param("si", $hash, $u['id']);
        $update->execute();
        $read->bind_param("i", $u['id']);
        $read->execute();
        if (!password_verify($u['password'], $read->get_result()->fetch_column())) {
            $conn->rollback();
            exit("หยุด: ตรวจผู้ใช้ id {$u['id']} ไม่ผ่าน ยังไม่ได้แปลงใครเลย\n");
        }
    }
    echo 'แปลงและตรวจแล้ว ' . count($todo) . " คน\n";
}
$conn->commit();
