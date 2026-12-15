<?php
require 'partials/auth.php';
require_role('admin');
require 'db.php';
require 'partials/sales.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: manage_sales.php');
    exit();
}

$user_id = intval($_POST['user_id'] ?? 0);
$year = intval($_POST['year'] ?? 0);

function finish(string $type, string $text): never
{
    global $user_id, $year;
    flash($type, $text);
    header("Location: sales_details.php?user_id=$user_id&year=$year");
    exit();
}

// ไฟล์ใหญ่เกิน post_max_size ทำให้ $_POST ว่างทั้งหมด รวมถึง csrf
if (!$_POST) {
    flash('dn', 'ไฟล์ใหญ่เกินไป ยังไม่ได้นำเข้า');
    header('Location: dashboard.php');
    exit();
}
require_csrf();

$file = $_FILES['excel_file'] ?? null;
if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
    finish('dn', 'อัปโหลดไฟล์ไม่สำเร็จ ไฟล์อาจใหญ่เกินไป ยังไม่ได้นำเข้า');
}
if ($file['size'] > 5 * 1024 * 1024) {
    finish('dn', 'ไฟล์ใหญ่เกิน 5 MB ยังไม่ได้นำเข้า');
}
if (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'xlsx') {
    finish('dn', 'รองรับเฉพาะไฟล์ .xlsx ยังไม่ได้นำเข้า');
}
if ($year < 2000 || $year > 2100) {
    finish('dn', 'ปีไม่ถูกต้อง ยังไม่ได้นำเข้า');
}
$stmt = $conn->prepare("SELECT 1 FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
if (!$stmt->get_result()->fetch_column()) {
    finish('dn', 'ไม่พบพนักงานคนนี้ในระบบ ยังไม่ได้นำเข้า');
}

require 'vendor/autoload.php';

$inserted = 0;
$skipped = [];
try {
    $reader = new PhpOffice\PhpSpreadsheet\Reader\Xlsx();
    if (!$reader->canRead($file['tmp_name'])) { // ตรวจเนื้อไฟล์จริง ไม่ใช่แค่นามสกุล
        finish('dn', 'ไฟล์นี้ไม่ใช่ Excel .xlsx ที่อ่านได้ ยังไม่ได้นำเข้า');
    }
    $reader->setReadDataOnly(true);
    // formatData = false: เอาค่าตัวเลขจริง ไม่ใช่ข้อความที่จัดรูปแบบแล้ว เช่น "1,234.50"
    $rows = $reader->load($file['tmp_name'])->getActiveSheet()->toArray(null, true, false);

    $conn->begin_transaction();
    $stmt = $conn->prepare("INSERT INTO sales (user_id, year, month, quarter, product, amount) VALUES (?, ?, ?, ?, ?, ?)");
    foreach ($rows as $index => $row) {
        $cells = array_map(fn($c) => trim((string) $c), array_pad(array_slice($row, 0, 3), 3, ''));
        if ($index === 0 || implode('', $cells) === '') {
            continue; // หัวตารางและแถวว่าง
        }
        $sale = clean_sale(...$cells);
        if (is_string($sale)) {
            $skipped[] = 'แถว ' . ($index + 1) . " ($sale)";
            continue;
        }
        [$month, $quarter, $product, $amount] = $sale;
        $stmt->bind_param("iiiiss", $user_id, $year, $month, $quarter, $product, $amount);
        $stmt->execute();
        $inserted++;
    }
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    error_log('import_excel: ' . $e->getMessage());
    finish('dn', 'อ่านหรือบันทึกไฟล์ไม่สำเร็จ ยังไม่ได้นำเข้ารายการใด');
}

$text = "นำเข้าแล้ว $inserted รายการ";
if ($skipped) {
    $text .= ' ข้าม ' . count($skipped) . ' แถว: ' . implode(', ', array_slice($skipped, 0, 5)) . (count($skipped) > 5 ? ' …' : '');
}
finish($inserted ? 'up' : 'dn', $text);
