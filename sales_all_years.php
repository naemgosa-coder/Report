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
$conn->close();

$totals = array_map('array_sum', $by_year);
$best = $totals ? array_search(max($totals), $totals) : null;

$page_title = "ยอดขายทุกปีของ $employee_name";
$nav_active = 'manage_users.php';
?>
<!DOCTYPE html>
<html lang="th">
<head>
<?php include 'partials/head.php'; ?>
<style>
main{gap:18px}.card{padding:24px}.card h2{font-size:20px;line-height:1.4}
.fact{color:var(--mut)}.fact b{display:block;font-size:24px;color:var(--ink)}
</style>
</head>
<body>
<?php include 'partials/nav.php'; ?>
<main>
<a href="sales_details.php?user_id=<?= $user_id ?>" style="align-self:flex-start;display:flex;align-items:center;min-height:44px">กลับไปหน้ายอดขายของพนักงาน</a>
<h1><?= h($page_title) ?></h1>
<?php if (!$by_year): ?>
<section class="card"><h2>ยังไม่มียอดขายของพนักงานคนนี้</h2></section>
<?php else: ?>
<section class="card num" style="flex-direction:row;flex-wrap:wrap;gap:14px 48px">
    <div class="fact">ยอดรวม <?= count($totals) ?> ปี<b><?= number_format(array_sum($totals), 2) ?> บาท</b></div>
    <div class="fact">ปีที่ขายได้มากที่สุด<b><?= $best ?></b><?= number_format($totals[$best], 2) ?> บาท</div>
    <div class="fact">เฉลี่ยต่อปี<b><?= number_format(array_sum($totals) / count($totals), 2) ?> บาท</b></div>
</section>
<?php include 'partials/year_chart.php'; ?>
<?php endif; ?>
</main>
</body>
</html>
