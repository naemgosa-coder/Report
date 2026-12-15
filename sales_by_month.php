<?php
require 'partials/auth.php';
require_role('admin');
require 'db.php';
require 'partials/sales.php';

$selected_year = isset($_GET['year']) ? intval($_GET['year']) : (int) date('Y');
$month = intval($_GET['month'] ?? 0);
if ($month < 1 || $month > 12) {
    $month = (int) date('n');
}
$years = sales_years($conn, $selected_year);
$by_month = monthly_totals($conn, $selected_year);
$products = product_months($conn, $selected_year);
$conn->close();

$list = [];
foreach (array_keys($products) as $rank => $name) {
    if (isset($products[$name][$month])) { // สีตามอันดับทั้งปี ให้ตรงกับหน้าภาพรวมและหน้าสินค้า
        $list[] = ['name' => $name, 'total' => $products[$name][$month], 'color' => product_color($rank, count($products))];
    }
}
usort($list, fn($a, $b) => $b['total'] <=> $a['total']);
$total = array_sum(array_column($list, 'total'));
$max = max(1, $list[0]['total'] ?? 0);

$title = 'ยอดขายเดือน' . MONTHS_FULL[$month] . " $selected_year";
$page_title = $title;
$nav_active = 'dashboard.php';
?>
<!DOCTYPE html>
<html lang="th">
<head>
<?php include 'partials/head.php'; ?>
<style>
main{gap:18px}.card{padding:24px}.card h2{font-size:20px;line-height:1.4}
.nm{display:flex;align-items:center;gap:10px;overflow-wrap:anywhere}.nm i{flex:none;width:12px;height:12px;border-radius:4px}
.sh{display:flex;align-items:center;gap:12px}.sh>span{flex:1;height:14px;border-radius:4px;background:var(--seg)}.sh i{display:block;height:14px;border-radius:4px}.sh b{width:48px;text-align:right;font-weight:400}
.team .r{text-align:right;font-weight:600}
</style>
</head>
<body>
<?php include 'partials/nav.php'; ?>
<main>
<a href="dashboard.php?year=<?= $selected_year ?>" style="align-self:flex-start;display:flex;align-items:center;min-height:44px">กลับไปหน้าภาพรวม</a>
<div class="hd" style="gap:12px">
    <div><h1><?= $title ?></h1><div class="num" style="color:var(--mut)"><?= $list ? 'รวม ' . number_format($total, 2) . ' บาท' : 'ไม่มีข้อมูล' ?></div></div>
    <form method="get" style="padding:0!important">
        <input type="hidden" name="month" value="<?= $month ?>">
        <label style="display:flex;align-items:center;gap:10px">ปี
            <select name="year" class="sel" onchange="this.form.submit()">
                <?php foreach ($years as $y): ?>
                <option<?= $y === $selected_year ? ' selected' : '' ?>><?= $y ?></option>
                <?php endforeach; ?>
            </select></label>
        <noscript><button class="btn">ดู</button></noscript>
    </form>
</div>

<nav aria-label="เลือกเดือน" class="ms num">
<?php foreach (MONTHS_SHORT as $m => $name): ?>
    <a href="?year=<?= $selected_year ?>&amp;month=<?= $m ?>" class="<?= isset($by_month[$m]) ? '' : 'none' ?>"<?= $m === $month ? ' aria-current="true"' : '' ?>><b><?= $name ?></b><span><?= isset($by_month[$m]) ? millions($by_month[$m]) . ' ล้าน' : 'ไม่มีข้อมูล' ?></span></a>
<?php endforeach; ?>
</nav>

<section class="card">
<?php if ($list): ?>
    <div><h2>ยอดขายตามสินค้า</h2><div class="sub"><?= count($list) ?> รายการ เรียงจากขายได้มากไปน้อย</div></div>
    <table class="t tm team">
        <thead><tr><th scope="col" style="width:28%">สินค้า</th><th scope="col" style="width:20%;text-align:right">ยอดขาย (บาท)</th><th scope="col">สัดส่วนในเดือน</th></tr></thead>
        <tbody>
        <?php foreach ($list as $p): ?>
        <tr>
            <th scope="row"><span class="nm"><i style="background:<?= $p['color'] ?>"></i><?= h($p['name']) ?></span></th>
            <td class="r"><?= number_format($p['total'], 2) ?></td>
            <td><span class="sh"><span><i style="width:<?= round(max(0, $p['total'] / $max * 100), 2) ?>%;background:<?= $p['color'] ?>"></i></span><b><?= number_format($total > 0 ? $p['total'] / $total * 100 : 0, 1) ?>%</b></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr><th scope="row" style="font-weight:600">รวม <?= count($list) ?> รายการ</th><td class="r"><?= number_format($total, 2) ?></td><td></td></tr></tfoot>
    </table>
<?php else: ?>
    <h2>ไม่มีข้อมูลยอดขายเดือน<?= MONTHS_FULL[$month] ?> <?= $selected_year ?></h2>
<?php endif; ?>
</section>
</main>
</body>
</html>
