<?php
// เรียกก่อนมี output ของทุกหน้าที่ย้ายมาแบบใหม่
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function require_role(string $role): void
{
    if (!isset($_SESSION['user_id'])) {
        header('Location: index.php');
        exit();
    }
    if (($_SESSION['role'] ?? '') !== $role) {
        header('Location: ' . (($_SESSION['role'] ?? '') === 'admin' ? 'dashboard.php' : 'employee_dashboard.php'));
        exit();
    }
}

function csrf_field(): string
{
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    return '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
}

function require_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['csrf'] ?? '')) || empty($_SESSION['csrf'])) {
        http_response_code(403);
        exit('หน้านี้หมดอายุ กรุณากลับไปโหลดหน้าใหม่แล้วลองอีกครั้ง');
    }
}

/** เก็บข้อความไว้แสดงหลัง redirect: $type เป็น 'up' (สำเร็จ) หรือ 'dn' (ผิดพลาด) */
function flash(string $type, string $text): void
{
    $_SESSION['flash'] = [$type, $text];
}

function show_flash(): void
{
    if (isset($_SESSION['flash'])) {
        [$type, $text] = $_SESSION['flash'];
        unset($_SESSION['flash']);
        echo '<div class="flash ' . $type . '" role="status">' . h($text) . '</div>';
    }
}

/** คืน true ถ้ารหัสถูก รองรับรหัสเดิมที่ยังไม่ได้แปลงเป็น hash */
function check_password(string $password, string $stored): bool
{
    // shortcut: ยังรับรหัสแบบเดิมที่ไม่ได้เข้ารหัส ลบบรรทัดนี้ได้เมื่อรัน tools/hash_passwords.php บนเว็บจริงแล้ว
    if (password_get_info($stored)['algo'] === null) {
        return $stored !== '' && hash_equals($stored, $password);
    }
    return password_verify($password, $stored);
}

/** แปลงรหัสเป็น hash ตอนล็อกอินสำเร็จ ถ้าแปลงไม่ได้ให้ใช้รหัสเดิมต่อ ห้ามทำให้ล็อกอินล้มเหลว */
function upgrade_password(mysqli $conn, int $user_id, string $password, string $stored): void
{
    if (!password_needs_rehash($stored, PASSWORD_DEFAULT)) {
        return;
    }
    try {
        // คอลัมน์สั้นกว่านี้ ฐานข้อมูลบางตัวจะตัดท้าย hash ทิ้งเงียบ ๆ แล้วล็อกอินไม่ได้อีกเลย
        $length = $conn->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'password'")->fetch_column();
        if ($length < 255) {
            return;
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        $stmt->bind_param("si", $hash, $user_id);
        $stmt->execute();
    } catch (Throwable $e) {
        error_log('upgrade_password: ' . $e->getMessage());
    }
}
