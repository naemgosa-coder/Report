<?php
require 'partials/auth.php';
require_role('sales');
require 'db.php';
require 'partials/sales.php';

$by_year = employee_months($conn, $_SESSION['user_id']);
$products = employee_products($conn, $_SESSION['user_id']);
$conn->close();

$list = [];
foreach (array_keys($products) as $i => $name) {
    $list[] = ['name' => (string) $name, 'color' => product_color($i, count($products)), 'years' => (object) $products[$name]];
}

$page_title = 'ยอดขายของคุณ';
$nav_active = 'employee_dashboard.php';
?>
<!DOCTYPE html>
<html lang="th">
<head>
<?php include 'partials/head.php'; ?>
<style>
main{gap:18px}.card{padding:24px}.card h2{font-size:20px;line-height:1.4}
.pr{display:grid;grid-template-columns:minmax(90px,20%) minmax(0,1fr) 92px;align-items:center;gap:12px;min-height:38px}
.pr>:first-child{overflow-wrap:anywhere}.pr i{height:16px;border-radius:0 4px 4px 0}.pr .num{text-align:right}
</style>
</head>
<body>
<?php include 'partials/nav.php'; ?>
<main>
<div class="hd" style="gap:12px"><h1>ยอดขายของคุณ</h1><span style="font-weight:500"><?= h($_SESSION['username'] ?? '') ?></span></div>
<?php if (!$by_year): ?>
<section class="card"><h2>ยังไม่มีข้อมูลยอดขายของคุณ</h2></section>
<?php else: ?>
<?php include 'partials/year_chart.php'; ?>
<section class="card">
    <div><h2>ยอดขายตามสินค้า</h2><div class="sub" id="prodYears" aria-live="polite"></div></div>
    <div id="products"></div>
</section>
<script>
(() => {
    const products = <?= json_encode($list, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
    const draw = () => {
        const years = [...$('yearPick').querySelectorAll('input:checked')].map(b => b.value);
        const rows = products.map(p => ({ ...p, total: years.reduce((a, y) => a + (p.years[y] ?? 0), 0) }))
            .filter(p => years.some(y => y in p.years)).sort((a, b) => b.total - a.total);
        const max = Math.max(1, ...rows.map(p => p.total));
        $('prodYears').textContent = years.length ? `บาท รวมปี ${years.join(', ')} เลือกปีได้จากกราฟด้านบน` : 'ยังไม่ได้เลือกปี';
        $('products').innerHTML = rows.map(p => `<div class="pr"><span>${esc(p.name)}</span><i style="width:${Math.max(0.5, p.total / max * 100)}%;background:${p.color}"></i><span class="num">${Math.round(p.total).toLocaleString('en-US')}</span></div>`).join('');
    };
    $('yearPick').addEventListener('change', draw);
    draw();
})();
</script>
<?php endif; ?>
</main>
</body>
</html>
