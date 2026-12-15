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
    $product = strtoupper(trim(preg_replace(['/\s*ๆ/u', '/\s+/u'], [' ๆ', ' '], (string) $product) ?? '')); // "อื่นๆ" กับ "อื่น ๆ" ต้องเป็นสินค้าเดียวกัน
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

/** ปีที่มีข้อมูลในฐานข้อมูล รวมกับปีที่ระบุ เรียงจากใหม่ไปเก่า */
function sales_years(mysqli $conn, int ...$extra): array
{
    $years = array_column($conn->query("SELECT DISTINCT year FROM sales")->fetch_all(MYSQLI_ASSOC), 'year');
    $years = array_unique([...array_map('intval', $years), ...$extra]);
    rsort($years);
    return $years;
}

/** [สินค้า => [เดือน => ยอด]] ของปีนั้น เรียงจากยอดรวมมากไปน้อย */
function product_months(mysqli $conn, int $year): array
{
    $stmt = $conn->prepare("SELECT product, month + 0 AS m, SUM(amount) AS total FROM sales WHERE year = ? GROUP BY product, month ORDER BY product, m");
    $stmt->bind_param("i", $year);
    $stmt->execute();
    $products = [];
    foreach ($stmt->get_result() as $row) {
        // ฐานข้อมูลไม่แยกตัวพิมพ์เล็กใหญ่ จึงรวมชื่อให้ตรงกันก่อนใช้เป็น key
        $products[mb_strtoupper(trim($row['product']))][(int) $row['m']] = (float) $row['total'];
    }
    uasort($products, fn($a, $b) => array_sum($b) <=> array_sum($a));
    return $products;
}

/** 10 อันดับแรกไล่สีจากบน ที่เหลือไล่สีจากล่าง ให้ "ขายน้อย 10" สีไม่ซ้ำกัน */
function product_color(int $rank, int $count): string
{
    return 'hsl(' . (($rank < 10 ? $rank : $count - 1 - $rank) * 36 % 360) . ', 70%, 70%)';
}

/** สีประจำตัวพนักงาน คงที่ต่อคนทุกหน้า */
function employee_color(int $user_id): string
{
    $colors = ['#BEEEA3', '#A3F0EA', '#A5A3F0', '#B7A3EC', '#A6EFA5', '#A3D8EE', '#A3EFC1', '#A3F0E3', '#EEB7A3', '#F0A3A3'];
    return $colors[$user_id % count($colors)];
}

/** 1234 => "+1,234" และ -1234 => "−1,234" */
function signed(float $v, int $decimals = 0): string
{
    $v = round($v, $decimals);
    return ($v > 0 ? '+' : ($v < 0 ? '−' : '')) . number_format(abs($v), $decimals);
}

/** ชื่อพนักงาน รวมคนที่ถูกลบไปแล้ว */
function employee_name(mysqli $conn, int $user_id): string
{
    $stmt = $conn->prepare("SELECT username FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $name = $stmt->get_result()->fetch_column();
    return $name === false ? "พนักงานที่ถูกลบแล้ว (id $user_id)" : $name;
}

/** [ปี => [เดือน => ยอด]] ของพนักงานหนึ่งคน เฉพาะเดือนที่มีรายการ ปีใหม่อยู่ก่อน */
function employee_months(mysqli $conn, int $user_id): array
{
    $stmt = $conn->prepare("SELECT year, month + 0 AS m, SUM(amount) AS total FROM sales WHERE user_id = ? GROUP BY year, month ORDER BY year DESC, m");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $years = [];
    foreach ($stmt->get_result() as $row) {
        $years[(int) $row['year']][(int) $row['m']] = (float) $row['total'];
    }
    return $years;
}

/** [สินค้า => [ปี => ยอด]] ของพนักงานหนึ่งคน เรียงจากยอดรวมทุกปีมากไปน้อย */
function employee_products(mysqli $conn, int $user_id): array
{
    $stmt = $conn->prepare("SELECT product, year, SUM(amount) AS total FROM sales WHERE user_id = ? GROUP BY product, year");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $products = [];
    foreach ($stmt->get_result() as $row) {
        $products[mb_strtoupper(trim($row['product']))][(int) $row['year']] = (float) $row['total'];
    }
    uasort($products, fn($a, $b) => array_sum($b) <=> array_sum($a));
    return $products;
}

/** สีของปี นับจากปีล่าสุด สองสีแรกตรงกับกราฟหน้าภาพรวม */
function year_color(int $index): string
{
    return ['#3B99EE', '#F4845F', '#2DAA7F', '#9A6BE8', '#D9A21B', '#E0609A'][$index % 6];
}
