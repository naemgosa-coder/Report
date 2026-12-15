<?php
require 'partials/auth.php';
require_role('admin');
require 'db.php';
require 'partials/sales.php';

$selected_year = isset($_GET['year']) ? intval($_GET['year']) : (int) date("Y");
$years = sales_years($conn, $selected_year);
$products = product_months($conn, $selected_year);
$months = array_keys(monthly_totals($conn, $selected_year));
$conn->close();

$names = array_keys($products);
$by_name = $names;
sort($by_name, SORT_STRING);
$stack_order = array_flip($by_name); // สีและลำดับในกราฟซ้อนเรียงตามชื่อ สีที่อยู่ติดกันจึงไม่ไล่ตามยอด
$list = [];
foreach ($names as $i => $name) {
    $list[] = [
        'name' => (string) $name,
        'total' => array_sum($products[$name]),
        'color' => product_color($i, count($names)),
        'stack' => 'hsl(' . round($stack_order[$name] * 360 / count($names), 1) . ', 50%, 80%)',
        'order' => $stack_order[$name],
        'months' => (object) $products[$name],
    ];
}
$total = array_sum(array_column($list, 'total'));
$max = max(1, $list[0]['total'] ?? 0);

$page_title = 'ยอดขายตามสินค้า';
$nav_active = 'sales_products.php';
?>
<!DOCTYPE html>
<html lang="th">
<head>
<?php include 'partials/head.php'; ?>
<style>
main{gap:18px}.card{padding:24px}.card h2{font-size:20px;line-height:1.4}
.pick{width:100%;min-height:48px;box-sizing:border-box;padding:6px 10px;border:0;border-radius:8px;background:transparent;color:var(--ink);text-align:left;font-size:15px;cursor:pointer}
.pick[aria-pressed="true"]{background:var(--seg)}
.pick>span{display:flex;justify-content:space-between;gap:10px}.pick i{display:block;height:6px;margin-top:4px;border-radius:3px}
.fact{color:var(--mut)}.fact b{display:block;font-size:24px;color:var(--ink)}
.mrow{display:grid;grid-template-columns:44px minmax(0,1fr) 96px;align-items:center;gap:12px;min-height:42px}
.mrow i{height:16px;border-radius:0 4px 4px 0}.mrow .num{text-align:right}
.plot{position:relative;height:250px}.big .plot{height:60vh}
.yl span{position:absolute;right:0;transform:translateY(50%)}
.grid{position:absolute;left:0;right:0;height:1px;background:var(--line)}
.stk{flex:1 1 0;min-width:0;height:100%;padding:0;border:0;border-radius:8px 8px 0 0;background:transparent;display:flex;flex-direction:column-reverse;align-items:center;cursor:pointer}
.stk[aria-pressed="true"]{background:var(--seg)}
.stk i{width:70%;flex:none;box-sizing:border-box;border-top:1px solid var(--card)}
.xl div{flex:1 1 0;min-width:0;text-align:center;font-size:12px;white-space:nowrap;color:var(--mut)}
.leg{display:flex;align-items:center;gap:10px;min-height:27px;font-size:14px}.leg i{width:13px;height:13px;border-radius:3px}
</style>
</head>
<body>
<?php include 'partials/nav.php'; ?>
<main>
<div class="hd" style="gap:12px"><h1>ยอดขายตามสินค้า</h1>
    <form method="get" style="padding:0!important"><label style="display:flex;align-items:center;gap:10px">ปี
        <select name="year" class="sel" onchange="this.form.submit()">
            <?php foreach ($years as $y): ?>
            <option<?= $y === $selected_year ? ' selected' : '' ?>><?= $y ?></option>
            <?php endforeach; ?>
        </select></label>
        <noscript><button class="btn">ดู</button></noscript>
    </form>
</div>

<?php if (!$list): ?>
<section class="card"><h2>ไม่มีข้อมูลยอดขายปี <?= $selected_year ?></h2></section>
<?php else: ?>
<div class="row" style="align-items:flex-start">
<section class="card" style="flex:1 1 260px;gap:12px">
    <div><h2>สินค้าทั้งหมด <?= count($list) ?> รายการ</h2><div class="sub num">รวม <?= number_format($total, 2) ?> บาท ปี <?= $selected_year ?> กดเพื่อดูรายเดือน</div></div>
    <div id="list" style="display:flex;flex-direction:column;gap:2px">
    <?php foreach ($list as $i => $p): ?>
        <button type="button" class="pick" aria-pressed="<?= $i ? 'false' : 'true' ?>"><span><span><?= h($p['name']) ?></span><span class="num"><?= number_format($p['total']) ?></span></span><i style="width:<?= round(max(0.6, $p['total'] / $max * 100), 2) ?>%;background:<?= $p['color'] ?>"></i></button>
    <?php endforeach; ?>
    </div>
</section>
<div id="detail" class="pd" style="flex:2 1 400px;min-width:0;display:flex;flex-direction:column;gap:16px">
    <section class="card" style="gap:18px">
        <h2 id="name" aria-live="polite" style="font-size:24px;font-weight:700;line-height:1.5"></h2>
        <div style="display:flex;flex-wrap:wrap;gap:14px 36px">
            <div class="fact">ยอดรวม <?= month_range($months) ?><b id="total"></b></div>
            <div class="fact">สัดส่วนของยอดทั้งหมด<b id="share"></b></div>
            <div class="fact">เดือนที่ขายได้มากที่สุด<b id="best"></b></div>
        </div>
    </section>
    <section class="card" style="gap:18px">
        <div><h2>ยอดขายรายเดือน</h2><div class="sub">บาท ปี <?= $selected_year ?></div></div>
        <div id="months" style="display:flex;flex-direction:column;gap:4px"></div>
    </section>
</div>
</div>

<section class="card" id="stackCard" style="gap:16px">
    <div class="hd" style="gap:12px"><div><h2>ยอดขายแยกตามสินค้า รายเดือน</h2><div class="sub">ล้านบาท ปี <?= $selected_year ?> กดที่เดือนเพื่อดูว่าขายอะไรบ้าง</div></div><button type="button" class="btn" id="expand">ขยาย</button></div>
    <div style="display:flex;flex-wrap:wrap;gap:24px">
        <div style="flex:3 1 440px;min-width:0;display:flex;gap:10px">
            <div class="plot yl" id="yl" style="flex:none;width:46px;white-space:nowrap;font-size:13px;color:var(--mut)"></div>
            <div style="flex:1;min-width:0">
                <div class="plot" style="border-bottom:1px solid var(--line2)">
                    <div class="grid" style="top:0"></div><div class="grid" style="top:50%"></div>
                    <div id="stack" style="position:absolute;inset:0;display:flex"></div>
                </div>
                <div class="xl" id="xl" style="display:flex;margin-top:8px"></div>
            </div>
        </div>
        <div style="flex:2 1 280px;min-width:0">
            <div aria-live="polite" class="num" style="display:flex;justify-content:space-between;gap:10px;padding-bottom:8px;border-bottom:1px solid var(--line);font-weight:600"><span id="monthName"></span><span id="monthTotal"></span></div>
            <div id="monthList"></div>
        </div>
    </div>
</section>

<script src="js/charts.js?v=<?= filemtime('js/charts.js') ?>"></script>
<script>
(() => {
    const YEAR = <?= $selected_year ?>, TOTAL = <?= json_encode($total) ?>;
    const products = <?= json_encode($list, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
    const recorded = new Set(<?= json_encode($months) ?>); // เดือนที่มีข้อมูล แม้สินค้านั้นจะขายไม่ได้
    const baht = v => Math.round(v).toLocaleString('en-US');
    const picks = [...document.querySelectorAll('.pick')];

    function pickProduct(i) {
        const p = products[i], values = Object.values(p.months), max = Math.max(...values, 1);
        picks.forEach((b, k) => b.setAttribute('aria-pressed', k === i));
        $('name').textContent = p.name;
        $('total').textContent = baht(p.total) + ' บาท';
        $('share').textContent = (TOTAL > 0 ? p.total / TOTAL * 100 : 0).toFixed(1) + '%';
        $('best').textContent = MONTHS[Object.keys(p.months).find(m => p.months[m] === Math.max(...values)) - 1];
        $('months').innerHTML = MONTHS.map((n, k) => {
            const v = p.months[k + 1] ?? 0, has = recorded.has(k + 1);
            return `<div class="mrow"><span>${n}</span><i style="width:${Math.max(0, v / max * 100)}%;background:${p.color}"></i><span class="num"${has ? '' : ' style="color:var(--mut)"'}>${has ? baht(v) : 'ไม่มีข้อมูล'}</span></div>`;
        }).join('');
    }
    picks.forEach((b, i) => b.addEventListener('click', () => {
        pickProduct(i);
        if (innerWidth <= 640) $('detail').scrollIntoView({ behavior: 'smooth' });
    }));

    const stacked = [...products].sort((a, b) => a.order - b.order);
    const sold = m => stacked.filter(p => p.months[m] > 0);
    const totals = MONTHS.map((_, k) => products.reduce((a, p) => a + (p.months[k + 1] ?? 0), 0));
    const top = niceTop(Math.max(...totals));
    $('yl').innerHTML = [0, 0.5, 1].map(k => `<span style="bottom:${k * 100}%">${axis(top * k)}</span>`).join('');
    $('xl').innerHTML = MONTHS.map(n => `<div>${n}</div>`).join('');
    $('stack').innerHTML = MONTHS.map((n, k) => `<button type="button" class="stk" aria-label="${n} ${recorded.has(k + 1) ? baht(totals[k]) + ' บาท' : 'ไม่มีข้อมูล'}">` +
        sold(k + 1).map(p => `<i style="height:${p.months[k + 1] / top * 100}%;background:${p.stack}"></i>`).join('') + '</button>').join('');
    const bars = [...$('stack').children];

    function pickMonth(k) {
        bars.forEach((b, i) => b.setAttribute('aria-pressed', i === k));
        $('monthName').textContent = `${MONTHS[k]} ${YEAR}`;
        $('monthTotal').textContent = recorded.has(k + 1) ? baht(totals[k]) + ' บาท' : 'ไม่มีข้อมูล';
        $('monthList').innerHTML = sold(k + 1).sort((a, b) => b.months[k + 1] - a.months[k + 1])
            .map(p => `<div class="leg"><i style="background:${p.stack}"></i><span style="flex:1">${esc(p.name)}</span><span class="num">${baht(p.months[k + 1])}</span></div>`).join('');
    }
    bars.forEach((b, k) => b.addEventListener('click', () => pickMonth(k)));
    expandable($('stackCard'), $('expand'));
    pickProduct(0);
    pickMonth(totals.indexOf(Math.max(...totals)));
})();
</script>
<?php endif; ?>
</main>
</body>
</html>
