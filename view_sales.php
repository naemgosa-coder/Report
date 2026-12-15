<?php
require 'partials/auth.php';
require_role('sales');
require 'db.php';
require 'partials/sales.php';

$by_year = employee_months($conn, $_SESSION['user_id']);
$conn->close();

$years = array_keys($by_year);
$totals = array_map('array_sum', $by_year);
$max = max([1, ...$totals]);

// [หัวข้อ, ชื่อคอลัมน์แรก, [ชื่อแถว => เดือนที่รวม]]
$tables = [
    ['ยอดขายรายเดือน', 'เดือน', array_combine(MONTHS_FULL, array_map(fn($m) => [$m], range(1, 12)))],
    ['ยอดขายรายไตรมาส', 'ไตรมาส', ['ไตรมาส 1' => [1, 2, 3], 'ไตรมาส 2' => [4, 5, 6], 'ไตรมาส 3' => [7, 8, 9], 'ไตรมาส 4' => [10, 11, 12]]],
];

$page_title = 'ข้อมูลยอดขายของคุณ';
$nav_active = 'view_sales.php';
?>
<!DOCTYPE html>
<html lang="th">
<head>
<?php include 'partials/head.php'; ?>
<style>
main{gap:18px}.row{gap:18px}.card{padding:24px}.card h2{font-size:20px;line-height:1.4}
.r{text-align:right!important}.t b{font-weight:600}.t tbody th{white-space:nowrap}.t small{display:block;font-size:13px;color:var(--mut)}
.yr{display:grid;grid-template-columns:52px minmax(0,1fr) auto auto;align-items:center;gap:8px 16px;min-height:60px}
.yr>span:nth-child(2){height:14px;border-radius:4px;background:var(--seg)}.yr i{display:block;height:14px;border-radius:4px}
@media (max-width:640px){.yr{grid-template-columns:52px minmax(0,1fr) auto;padding:10px 0}.yr>span:nth-child(2){grid-column:1/-1;order:4}.t th,.t td{padding:12px 8px}}
</style>
</head>
<body>
<?php include 'partials/nav.php'; ?>
<main>
<div><h1>ข้อมูลยอดขายของคุณ</h1><div class="num" style="color:var(--mut)">รวมทั้งหมด <?= number_format(array_sum($totals), 2) ?> บาท</div></div>
<?php if (!$by_year): ?>
<section class="card"><h2>ยังไม่มีข้อมูลยอดขายของคุณ</h2></section>
<?php else: ?>
<section class="card" style="gap:8px">
    <h2>ยอดขายรายปี</h2>
    <?php foreach ($years as $i => $y): ?>
    <div class="yr num"><b><?= $y ?></b><span><i style="width:<?= round(max(0, $totals[$y] / $max * 100), 2) ?>%;background:<?= year_color($i) ?>"></i></span><span class="r"><?= number_format($totals[$y], 2) ?> บาท</span><a class="btn" href="sales_details_by_year.php?year=<?= $y ?>" aria-label="ดูรายการปี <?= $y ?>">ดูรายการ</a></div>
    <?php endforeach; ?>
</section>
<div class="row" style="align-items:flex-start">
<?php foreach ($tables as [$title, $column, $rows]): ?>
<section class="card" style="flex:1 1 460px">
    <div><h2><?= $title ?></h2><div class="sub">บาท</div></div>
    <div style="overflow-x:auto"><table class="t" style="min-width:<?= 90 + 100 * count($years) ?>px">
        <thead><tr><th scope="col"><?= $column ?></th><?php foreach ($years as $y): ?><th scope="col" class="r"><?= $y ?></th><?php endforeach; ?></tr></thead>
        <tbody>
        <?php foreach ($rows as $name => $months): ?>
        <tr><th scope="row"><?= $name ?></th>
            <?php foreach ($years as $y): $have = array_intersect_key($by_year[$y], array_flip($months)); ?>
            <td class="r"<?= $have ? '' : ' style="color:var(--mut)"' ?>><?= $have ? number_format(array_sum($have), 2) : 'ไม่มีข้อมูล' ?><?= $have && count($have) < count($months) ? '<small>ยังไม่ครบ: เฉพาะ ' . month_range(array_keys($have)) . '</small>' : '' ?></td>
            <?php endforeach; ?>
        </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr><th scope="row"><b>รวม</b></th><?php foreach ($years as $y): ?><td class="r"><b style="font-size:15px"><?= number_format($totals[$y], 2) ?></b></td><?php endforeach; ?></tr></tfoot>
    </table></div>
</section>
<?php endforeach; ?>
</div>
<?php endif; ?>
</main>
</body>
</html>
