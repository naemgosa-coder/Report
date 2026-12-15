<?php
// ตั้งรหัสผ่านใหม่ให้บัญชี admin: php tools/set_admin_password.php
// พิมพ์รหัสตอนรันเท่านั้น ไม่รับผ่าน argument เพราะจะค้างใน history และรายการ process
// ไฟล์นี้ต้องอยู่นอก public_html ถ้ากด Ctrl+C แล้วพิมพ์ไม่เห็นตัวอักษร ให้พิมพ์คำสั่ง stty echo
if (PHP_SAPI !== 'cli') {
    exit;
}
function stop(string $text): never
{
    fwrite(STDERR, "ยังไม่ได้เปลี่ยนรหัส: $text\n");
    exit(1);
}
function ask(string $label, bool $secret = false): string
{
    echo $label;
    if ($secret) {
        $failed = 1;
        if (function_exists('exec')) { // บางโฮสต์ปิด exec ไว้
            exec('stty -echo 2>&1', $output, $failed);
        }
        echo $failed ? '(เครื่องนี้ซ่อนตัวอักษรไม่ได้ ระวังคนเห็นจอ) ' : '';
    }
    $line = fgets(STDIN);
    if ($secret && !$failed) {
        exec('stty echo');
        echo "\n";
    }
    return $line === false ? stop('ไม่ได้รับข้อมูล') : rtrim($line, "\r\n");
}

if ($argc > 1) {
    stop('สคริปต์นี้ไม่รับ argument ให้รันเปล่า ๆ แล้วพิมพ์รหัสเมื่อถูกถาม');
}
require __DIR__ . '/../public_html/db.php';

$length = $conn->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'password'")->fetch_column();
if ($length < 255) {
    stop("คอลัมน์ password ยาว $length ต้องเป็น 255");
}
$admins = array_column($conn->query("SELECT id, username FROM users WHERE role = 'admin'")->fetch_all(MYSQLI_ASSOC), 'id', 'username');
if (!$admins) {
    stop('ไม่มีบัญชี admin');
}
echo 'บัญชี admin: ' . implode(', ', array_keys($admins)) . "\n";
$username = count($admins) === 1 ? array_key_first($admins) : ask('เปลี่ยนรหัสของบัญชีไหน: ');
$id = $admins[$username] ?? stop('ไม่พบบัญชี admin ชื่อนี้');

$password = ask("รหัสใหม่ของ $username: ", true);
// ใช้เฉพาะ ASCII เพราะบางเครื่องส่งอักษรไทยจากหน้าจอคำสั่งมาผิด และ bcrypt ใช้แค่ 72 ไบต์แรก
if (!preg_match('/^[\x20-\x7e]{8,72}$/D', $password)) {
    stop('รหัสต้องยาว 8-72 ตัว ใช้ภาษาอังกฤษ ตัวเลข หรือสัญลักษณ์');
}
if (ask('พิมพ์รหัสใหม่อีกครั้ง: ', true) !== $password) {
    stop('พิมพ์สองครั้งไม่ตรงกัน');
}

try {
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $conn->begin_transaction();
    $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ? AND role = 'admin'");
    $stmt->bind_param("si", $hash, $id);
    $stmt->execute();
    $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    if (!password_verify($password, (string) $stmt->get_result()->fetch_column())) {
        $conn->rollback();
        stop('ตรวจรหัสหลังบันทึกไม่ผ่าน');
    }
    $conn->commit();
} catch (mysqli_sql_exception $e) {
    stop('ฐานข้อมูลแจ้งว่า ' . $e->getMessage());
}
echo "เปลี่ยนรหัสของ $username แล้ว\n";
