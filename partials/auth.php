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
