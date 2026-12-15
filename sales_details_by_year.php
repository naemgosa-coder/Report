<?php
require 'partials/auth.php';
require_role('sales');
require 'db.php';
require 'partials/sales.php';

$user_id = $_SESSION['user_id'];
$by_year = employee_months($conn, $user_id);
$selected_year = isset($_GET['year']) ? intval($_GET['year']) : (int) date('Y');
$years = array_unique([...array_keys($by_year), $selected_year]);
rsort($years);

$stmt = $conn->prepare("SELECT month + 0 AS m, product, SUM(amount) AS total FROM sales WHERE user_id = ? AND year = ? GROUP BY month, product ORDER BY m, total DESC");
$stmt->bind_param("ii", $user_id, $selected_year);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$conn->close();
$total = array_sum(array_column($rows, 'total'));

$page_title = "ยอดขายของคุณ ปี $selected_year";
$nav_active = 'view_sales.php';
?>
<!DOCTYPE html>
<html lang="th">
<head>
<?php include 'partials/head.php'; ?>
<style>
main{gap:18px}.card{padding:24px}.card h2{font-size:20px;line-height:1.4}
.r{text-align:right!important}.t tbody th{overflow-wrap:anywhere}
@media (max-width:640px){.t th,.t td{padding:12px 10px}}
</style>
</head>
<body>
<?php include 'partials/nav.php'; ?>
<main>
<a href="view_sales.php" style="align-self:flex-start;display:flex;align-items:center;min-height:44px">กลับไปหน้าข้อมูลยอดขาย</a>
<div class="hd" style="gap:12px">
    <div><h1>ยอดขายของคุณ ปี <?= $selected_year ?></h1><div class="num" style="color:var(--mut)">รวม <?= number_format($total, 2) ?> บาท</div></div>
    <form method="get" style="padding:0!important"><label style="display:flex;align-items:center;gap:10px">ปี
        <select name="year" class="sel" onchange="this.form.submit()">
            <?php foreach ($years as $y): ?>
            <option<?= $y === $selected_year ? ' selected' : '' ?>><?= $y ?></option>
            <?php endforeach; ?>
        </select></label>
        <noscript><button class="btn">ดู</button></noscript>
    </form>
</div>
<section class="card">
<?php if (!$rows): ?>
    <h2>ไม่มีข้อมูลยอดขายปี <?= $selected_year ?></h2>
<?php else: ?>
    <label style="display:flex;align-items:center;gap:10px">ค้นหา <input type="search" id="search" class="inp" placeholder="เดือนหรือชื่อสินค้า" style="max-width:340px"></label>
    <table class="t">
        <thead><tr><th scope="col" style="width:30%">เดือน</th><th scope="col">สินค้า</th><th scope="col" class="r">ยอดขาย (บาท)</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $s): ?>
        <tr data-total="<?= h($s['total']) ?>"><td><?= MONTHS_FULL[$s['m']] ?? '-' ?></td><th scope="row"><?= h($s['product']) ?></th><td class="r"><?= number_format($s['total'], 2) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr style="font-weight:600"><th scope="row" colspan="2" style="font-weight:600">รวม <span id="count"><?= count($rows) ?></span> รายการ</th><td class="r" id="sum" style="font-weight:600"><?= number_format($total, 2) ?></td></tr></tfoot>
    </table>
    <script>
    (() => {
        const $ = id => document.getElementById(id), rows = [...document.querySelectorAll('tbody tr')];
        $('search').addEventListener('input', () => {
            const q = $('search').value.trim().toLowerCase();
            rows.forEach(r => { r.hidden = ![...r.cells].slice(0, 2).some(c => c.textContent.toLowerCase().includes(q)); });
            const shown = rows.filter(r => !r.hidden);
            $('count').textContent = shown.length;
            $('sum').textContent = shown.reduce((a, r) => a + +r.dataset.total, 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        });
    })();
    </script>
<?php endif; ?>
</section>
</main>
</body>
</html>
