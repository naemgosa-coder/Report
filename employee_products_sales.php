<?php
require 'partials/auth.php';
require_role('admin');
require 'db.php';
require 'partials/sales.php';

$user_id = intval($_GET['user_id'] ?? 0);
if ($user_id <= 0) {
    flash('dn', 'ไม่พบพนักงานที่เลือก');
    header('Location: manage_users.php');
    exit();
}
$employee_name = employee_name($conn, $user_id);
$by_year = employee_months($conn, $user_id);
$products = employee_products($conn, $user_id);
$conn->close();

$years = array_keys($by_year);
$max = max([1, ...array_merge(...array_map('array_values', array_values($products)))]);
$best = array_key_first($products);
$worst = array_key_last($products);

$page_title = "ยอดขายสินค้าทุกปีของ $employee_name";
$nav_active = 'manage_users.php';
?>
<!DOCTYPE html>
<html lang="th">
<head>
<?php include 'partials/head.php'; ?>
<style>
main{gap:18px}.card{padding:24px}.card h2{font-size:20px;line-height:1.4}
.fact{color:var(--mut);overflow-wrap:anywhere}.fact b{display:block;font-size:24px;color:var(--ink)}
.key{display:flex;align-items:center;gap:7px}.key i{width:12px;height:12px;border-radius:3px}
.pg{display:grid;grid-template-columns:minmax(0,22%) minmax(0,1fr);gap:4px 20px;padding:14px 0;border-top:1px solid var(--line)}
.pg h3{margin:0;font-size:16px;font-weight:600;overflow-wrap:anywhere}.pg h3 small{display:block;font-size:14px;font-weight:400;color:var(--mut)}
.py{display:grid;grid-template-columns:40px minmax(0,1fr) 96px;align-items:center;gap:12px;min-height:26px;font-size:15px}
.py i{height:14px;border-radius:0 4px 4px 0}.py>:last-child{text-align:right}
@media (max-width:640px){.pg{grid-template-columns:minmax(0,1fr)}}
</style>
</head>
<body>
<?php include 'partials/nav.php'; ?>
<main>
<a href="sales_details.php?user_id=<?= $user_id ?>" style="align-self:flex-start;display:flex;align-items:center;min-height:44px">กลับไปหน้ายอดขายของพนักงาน</a>
<h1><?= h($page_title) ?></h1>
<?php if (!$products): ?>
<section class="card"><h2>ยังไม่มียอดขายของพนักงานคนนี้</h2></section>
<?php else: ?>
<section class="card num" style="flex-direction:row;flex-wrap:wrap;gap:14px 48px">
    <div class="fact">ยอดรวม <?= count($years) ?> ปี<b><?= number_format(array_sum(array_map('array_sum', $products)), 2) ?> บาท</b></div>
    <div class="fact">สินค้าที่ขายได้มากที่สุด<b><?= h($best) ?></b><?= number_format(array_sum($products[$best]), 2) ?> บาท</div>
    <div class="fact">สินค้าที่ขายได้น้อยที่สุด<b><?= h($worst) ?></b><?= number_format(array_sum($products[$worst]), 2) ?> บาท</div>
</section>
<section class="card">
    <div class="hd"><div><h2>สินค้าทั้งหมด <?= count($products) ?> รายการ</h2><div class="sub">บาท เรียงจากยอดรวมทุกปีมากไปน้อย</div></div>
        <div style="display:flex;flex-wrap:wrap;gap:4px 18px"><?php foreach ($years as $i => $y): ?><span class="key"><i style="background:<?= year_color($i) ?>"></i><?= $y ?></span><?php endforeach; ?></div></div>
    <div class="num">
    <?php foreach ($products as $name => $sold): ?>
        <div class="pg"><h3><?= h($name) ?><small>รวม <?= number_format(array_sum($sold), 2) ?></small></h3><div>
        <?php foreach ($years as $i => $y): $v = $sold[$y] ?? 0; ?>
            <div class="py"><span><?= $y ?></span><i style="width:<?= round(max(0, $v / $max * 100), 2) ?>%;background:<?= year_color($i) ?>"></i><span<?= $v ? '' : ' style="color:var(--mut)"' ?>><?= number_format($v) ?></span></div>
        <?php endforeach; ?>
        </div></div>
    <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
</main>
</body>
</html>
