<?php
// กฎการคำนวณที่ใช้ร่วมกันหลายหน้า (ดู "กฎการคำนวณ" ใน SPEC.md)
const MONTHS_SHORT = [1 => 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

/** [เดือน => ยอด] เฉพาะเดือนที่มีรายการ */
function monthly_totals(mysqli $conn, int $year): array
{
    $stmt = $conn->prepare("SELECT month + 0 AS m, SUM(amount) AS total FROM sales WHERE year = ? GROUP BY month ORDER BY m");
    $stmt->bind_param("i", $year);
    $stmt->execute();
    return array_map('floatval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'total', 'm'));
}

/** [1,2,3,5] => "ม.ค.–มี.ค., พ.ค." */
function month_range(array $months): string
{
    sort($months);
    $runs = [];
    foreach ($months as $m) {
        if ($runs && end($runs)[1] === $m - 1) {
            $runs[count($runs) - 1][1] = $m;
        } else {
            $runs[] = [$m, $m];
        }
    }
    return implode(', ', array_map(fn($r) => MONTHS_SHORT[$r[0]] . ($r[1] > $r[0] ? '–' . MONTHS_SHORT[$r[1]] : ''), $runs));
}

/** [class, ข้อความ] ของ % เปลี่ยนแปลง ปีก่อนเป็น 0 = "ใหม่" */
function change_text(float $now, float $before): array
{
    if ($before == 0) {
        return $now == 0 ? ['', '0.0%'] : ['up', 'ใหม่'];
    }
    $pct = round(($now - $before) / $before * 100, 1);
    return $pct < 0 ? ['dn', '▼ ' . number_format(-$pct, 1) . '%'] : ['up', '▲ ' . number_format($pct, 1) . '%'];
}

function millions(float $v): string
{
    return number_format($v / 1e6, 2);
}

const MONTHS_FULL = [1 => 'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];

/**
 * ตรวจค่าจากฟอร์มหรือ Excel ก่อนบันทึก
 * คืน [เดือน, ไตรมาส, สินค้า, ยอด] หรือข้อความบอกสาเหตุที่ใช้ไม่ได้
 */
function clean_sale($month, $product, $amount): array|string
{
    if (is_array($month) || is_array($product) || is_array($amount)) {
        return 'ข้อมูลไม่ถูกต้อง';
    }
    $month = trim((string) $month);
    $m = array_search($month, MONTHS_FULL, true) ?: array_search($month, MONTHS_SHORT, true)
        ?: (is_numeric($month) ? (float) $month : 0);
    if ($m < 1 || $m > 12 || $m != (int) $m) {
        return 'เดือนไม่ถูกต้อง';
    }
    $m = (int) $m;
    $product = strtoupper(preg_replace('/\s+/u', ' ', trim((string) $product)) ?? '');
    if ($product === '') {
        return 'ไม่มีชื่อสินค้า';
    }
    if (mb_strlen($product) > 255) {
        return 'ชื่อสินค้ายาวเกินไป';
    }
    $amount = str_replace([',', ' '], '', (string) $amount);
    $value = is_numeric($amount) ? round((float) $amount, 2) : 0;
    if ($value <= 0) {
        return 'ยอดขายต้องเป็นตัวเลขมากกว่า 0';
    }
    if ($value > 99999999.99) { // sales.amount เป็น decimal(10,2)
        return 'ยอดขายสูงเกินที่ระบบบันทึกได้';
    }
    return [$m, intdiv($m + 2, 3), $product, number_format($value, 2, '.', '')];
}
