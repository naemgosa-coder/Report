<?php
require 'partials/auth.php';
require_role('admin');
require 'db.php';
require 'partials/sales.php';

$year1 = isset($_GET['year1']) ? intval($_GET['year1']) : (int) date("Y");
$year2 = isset($_GET['year2']) ? intval($_GET['year2']) : $year1 - 1;
if ($year2 === $year1) {
    $year2 = $year1 - 1;
}
$years = sales_years($conn, $year1, $year2);
$now = monthly_totals($conn, $year1);
$before = monthly_totals($conn, $year2);
$products1 = product_months($conn, $year1);
$products2 = product_months($conn, $year2);
$conn->close();

// เทียบเฉพาะเดือนที่มีข้อมูลทั้งสองปี
$common = array_intersect_key($now, $before);
$range = month_range(array_keys($common));
$sum1 = array_sum($common);
$sum2 = array_sum(array_intersect_key($before, $common));
$diffs = [];
foreach ($common as $m => $v) {
    $diffs[$m] = $v - $before[$m];
}
asort($diffs);
$drop = array_key_first($diffs);
$rise = array_key_last($diffs);

$names = array_unique([...array_keys($products1), ...array_keys($products2)]);
$rank1 = array_flip(array_keys($products1));
$list = [];
foreach ($names as $name) {
    $p1 = $products1[$name] ?? [];
    $p2 = $products2[$name] ?? [];
    $list[] = [
        'name' => (string) $name,
        'a' => array_sum($p1),
        'b' => array_sum($p2),
        'same_a' => array_sum(array_intersect_key($p1, $common)),
        'same_b' => array_sum(array_intersect_key($p2, $common)),
        'color' => isset($rank1[$name]) ? product_color($rank1[$name], count($rank1)) : '#A9ABC8',
    ];
}
usort($list, fn($x, $y) => $y['a'] + $y['b'] <=> $x['a'] + $x['b']);

$month_max = max([1, ...$now, ...$before]);
$pill = function (float $a, float $b): string {
    [$class, $text] = change_text($a, $b);
    return "<span class=\"pill $class\">$text</span>";
};
$class_of = fn(float $v) => $v > 0 ? 'up' : ($v < 0 ? 'dn' : '');
$amount = function (?float $v, string $color) use ($month_max): string {
    return $v === null ? '<span class="pill none">ไม่มีข้อมูล</span>'
        : number_format($v) . '<span class="bar"><i style="width:' . round(max(0, $v / $month_max * 100), 1) . "%;background:$color\"></i></span>";
};

$page_title = 'เปรียบเทียบยอดขายรายปี';
$nav_active = 'retrospect.php';
?>
<!DOCTYPE html>
<html lang="th">
<head>
<?php include 'partials/head.php'; ?>
<style>
main{gap:20px}h1{font-size:28px}.card{padding:24px}.card h2{font-size:20px;line-height:1.4}
.fact{flex:1 1 240px;color:var(--mut)}.fact b{display:block;font-size:32px;line-height:1.35}.fact b:not([class]){color:var(--ink)}
.t .r{text-align:right}
.bar{display:flex;justify-content:flex-end;height:5px;margin-top:4px}.bar i{border-radius:3px}
.plot{position:relative;height:250px}.big .plot{height:60vh}
.yl span{position:absolute;right:0;transform:translateY(50%)}
.grid{position:absolute;left:0;right:0;height:1px;background:var(--line)}
.pair{flex:1 1 0;min-width:0;height:100%;padding:0;border:0;border-radius:8px 8px 0 0;background:transparent;display:flex;align-items:flex-end;justify-content:center;gap:2px;cursor:pointer}
.pair[aria-pressed="true"]{background:var(--seg)}
.pair i{width:38%;max-width:24px;box-sizing:border-box;border:1px solid #3B99EE;border-bottom:0;border-radius:4px 4px 0 0;background:#A8D3FA}.pair i+i{border-color:#F4845F;background:#FDC6B5}
.xl div{flex:1 1 0;min-width:0;text-align:center;font-size:13px;color:var(--mut)}
.pb{display:grid;grid-template-columns:minmax(90px,138px) minmax(0,1fr) 92px;align-items:center;gap:12px;padding:7px 0;border-bottom:1px solid var(--line);font-size:15px}
.pb>:first-child{font-weight:500;overflow-wrap:anywhere}.pb>:nth-child(2){display:flex;flex-direction:column;gap:2px}.pb>:last-child{text-align:right;font-size:14px;line-height:1.15}
.pb i{height:13px;border-radius:0 4px 4px 0;background:#A8D3FA}.pb i+i{background:#FDC6B5}
.rank{display:inline-flex;align-items:center;justify-content:center;width:30px;height:30px;border-radius:50%;font-size:14px;font-weight:600;background:var(--seg)}
.rank.top3{background:var(--acc);color:#fff}
.nm{display:flex;align-items:center;gap:10px;overflow-wrap:anywhere}.nm i{flex:none;width:12px;height:12px;border-radius:4px}
</style>
</head>
<body>
<?php include 'partials/nav.php'; ?>
<main>
<div class="hd" style="gap:12px"><h1>เปรียบเทียบยอดขายรายปี</h1>
    <form method="get" style="padding:0!important;display:flex;flex-wrap:wrap;gap:12px 16px">
        <?php foreach (['year1' => ['ปี', $year1], 'year2' => ['เทียบกับ', $year2]] as $field => [$label, $selected]): ?>
        <label style="display:flex;align-items:center;gap:8px"><?= $label ?>
            <select name="<?= $field ?>" class="sel" onchange="this.form.submit()">
                <?php foreach ($years as $y): ?>
                <option<?= $y === $selected ? ' selected' : '' ?><?= $field === 'year2' && $y === $year1 ? ' disabled' : '' ?>><?= $y ?></option>
                <?php endforeach; ?>
            </select></label>
        <?php endforeach; ?>
        <noscript><button class="btn">เปรียบเทียบ</button></noscript>
    </form>
</div>

<section class="card num" style="flex-direction:row;flex-wrap:wrap;gap:20px 32px">
<?php if (!$common): ?>
    <div class="fact">ปี <?= $year1 ?> และ <?= $year2 ?> ไม่มีเดือนที่มีข้อมูลตรงกัน จึงยังเทียบผลต่างไม่ได้</div>
<?php else: ?>
    <div class="fact">ผลต่างช่วง <?= $range ?><b class="<?= $class_of($sum1 - $sum2) ?>"><?= signed(($sum1 - $sum2) / 1e6, 2) ?> ล้านบาท</b>เทียบเฉพาะเดือนที่มีข้อมูลทั้งสองปี</div>
    <?php foreach ([['เดือนที่ลดลงมากสุด', $drop, $diffs[$drop] < 0, 'ไม่มีเดือนที่ลดลง'], ['เดือนที่เพิ่มขึ้นมากสุด', $rise, $diffs[$rise] > 0, 'ไม่มีเดือนที่เพิ่มขึ้น']] as [$label, $m, $found, $none]): ?>
    <div class="fact"><?= $label ?><?php if ($found): ?><b><?= MONTHS_SHORT[$m] ?> <?= signed($diffs[$m] / 1e6, 2) ?> ล้านบาท</b><?= millions($now[$m]) ?> จาก <?= millions($before[$m]) ?> ล้านบาท<?php else: ?><b>–</b><?= $none ?><?php endif; ?></div>
    <?php endforeach; ?>
<?php endif; ?>
</section>

<section class="card" id="timeCard" style="gap:20px">
    <div class="hd" style="gap:12px">
        <div><h2>ยอดขายตามช่วงเวลา</h2><div class="sub num" id="picked" aria-live="polite">ล้านบาท แตะที่แท่งเพื่อดูยอด</div></div>
        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px 20px">
            <div class="key2"><span><i></i><?= $year1 ?></span><span><i></i><?= $year2 ?></span></div>
            <div class="seg" id="period"><button type="button" aria-pressed="true">รายเดือน</button><button type="button" aria-pressed="false">รายไตรมาส</button></div>
            <button type="button" class="btn" id="expand">ขยาย</button>
        </div>
    </div>
    <div style="display:flex;gap:10px">
        <div class="plot yl" id="yl" style="flex:none;width:46px;white-space:nowrap;font-size:13px;color:var(--mut)"></div>
        <div style="flex:1;min-width:0">
            <div class="plot" style="border-bottom:1px solid var(--line2)">
                <div class="grid" style="top:0"></div><div class="grid" style="top:50%"></div>
                <div id="bars" style="position:absolute;inset:0;display:flex"></div>
            </div>
            <div class="xl" id="xl" style="display:flex;margin-top:8px"></div>
        </div>
    </div>
</section>

<section class="card" style="gap:12px">
    <h2>รายเดือน</h2>
    <div style="overflow-x:auto"><div class="tw" style="min-width:640px"><table class="t tm mon">
        <thead><tr><th scope="col" style="width:16%">เดือน</th><th scope="col" style="width:22%;text-align:right"><?= $year1 ?> (บาท)</th><th scope="col" style="width:22%;text-align:right"><?= $year2 ?> (บาท)</th><th scope="col" style="width:22%;text-align:right">ส่วนต่าง</th><th scope="col" style="width:18%;text-align:right">เปลี่ยนแปลง</th></tr></thead>
        <tbody>
        <?php foreach (MONTHS_SHORT as $m => $name): ?>
        <tr><th scope="row"><?= $name ?></th>
            <td class="r" data-label="<?= $year1 ?>"><?= $amount($now[$m] ?? null, '#7DBCF5') ?></td>
            <td class="r" data-label="<?= $year2 ?>"><?= $amount($before[$m] ?? null, '#F9A98D') ?></td>
            <?php if (isset($diffs[$m])): ?>
            <td class="r <?= $class_of($diffs[$m]) ?>" style="font-weight:500"><?= signed($diffs[$m]) ?></td><td class="r"><?= $pill($now[$m], $before[$m]) ?></td>
            <?php else: ?><td><br></td><td><br></td><?php endif; ?>
        </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot style="font-weight:600">
        <?php if ($common): ?>
        <tr><th scope="row" style="font-weight:600"><?= $range ?></th><td class="r" style="font-weight:600" data-label="<?= $year1 ?>"><?= number_format($sum1) ?></td><td class="r" style="font-weight:600" data-label="<?= $year2 ?>"><?= number_format($sum2) ?></td><td class="r" style="font-weight:600"><?= signed($sum1 - $sum2) ?></td><td class="r"><?= $pill($sum1, $sum2) ?></td></tr>
        <?php endif; ?>
        <?php if (count($common) !== count($now) || count($common) !== count($before)): // ปีที่มีเดือนเกินช่วงที่เทียบ ต้องเห็นยอดทั้งปีด้วย ?>
        <tr><th scope="row" style="font-weight:600">ทั้งปี</th><td class="r" style="font-weight:600" data-label="<?= $year1 ?>"><?= number_format(array_sum($now)) ?></td><td class="r" style="font-weight:600" data-label="<?= $year2 ?>"><?= number_format(array_sum($before)) ?></td><td><br></td><td><br></td></tr>
        <?php endif; ?>
        </tfoot>
    </table></div></div>
</section>

<?php if ($list): ?>
<section class="card" style="gap:16px">
    <div class="hd" style="gap:12px"><div><h2>เปรียบเทียบยอดขายสินค้า</h2><div class="sub" id="unit"></div></div>
        <div class="key2"><span><i></i><?= $year1 ?> (<?= count($now) ?> เดือน)</span><span><i></i><?= $year2 ?> (<?= count($before) ?> เดือน)</span></div></div>
    <div style="display:flex;flex-wrap:wrap;gap:10px">
        <div class="seg" id="view"><button type="button" style="padding:0 12px" aria-pressed="true">ขายดี 10</button><button type="button" style="padding:0 12px" aria-pressed="false">ขายน้อย 10</button><button type="button" style="padding:0 12px" aria-pressed="false">ทั้งหมด</button></div>
        <div class="seg" id="mode"><button type="button" style="padding:0 12px" aria-pressed="true">ยอดรวม</button><button type="button" style="padding:0 12px" aria-pressed="false">เฉลี่ยต่อเดือน</button></div>
    </div>
    <div id="products"></div>
</section>

<section class="card" style="gap:12px">
    <div><h2>ตารางเปรียบเทียบสินค้า <?= count($list) ?> รายการ</h2><div style="color:var(--mut)"><?= $common ? "บาท เฉพาะ $range ทั้งสองปี" : 'บาท ทั้งปี ยังไม่มีเดือนที่เทียบกันได้' ?></div></div>
    <div style="overflow-x:auto"><div class="tw" style="min-width:660px"><table class="t tm prc">
        <thead><tr><th scope="col" style="width:9%">ลำดับ</th><th scope="col" style="width:25%">สินค้า</th><th scope="col" style="width:17%;text-align:right"><?= $year1 ?></th><th scope="col" style="width:17%;text-align:right"><?= $year2 ?></th><th scope="col" style="width:17%;text-align:right">ส่วนต่าง</th><th scope="col" style="width:15%;text-align:right">เปลี่ยนแปลง</th></tr></thead>
        <tbody>
        <?php foreach ($list as $i => $p): [$a, $b] = $common ? [$p['same_a'], $p['same_b']] : [$p['a'], $p['b']]; ?>
        <tr><td><span class="rank<?= $i < 3 ? ' top3' : '' ?>"><?= $i + 1 ?></span></td>
            <th scope="row"><span class="nm"><i style="background:<?= $p['color'] ?>"></i><?= h($p['name']) ?></span></th>
            <td class="r" data-label="<?= $year1 ?>"><?= number_format($a) ?></td><td class="r" data-label="<?= $year2 ?>"><?= number_format($b) ?></td>
            <?php if ($common): ?><td class="r <?= $class_of($a - $b) ?>" style="font-weight:500"><?= signed($a - $b) ?></td><td class="r"><?= $pill($a, $b) ?></td><?php else: ?><td class="r">–</td><td class="r">–</td><?php endif; ?>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div></div>
</section>
<?php endif; ?>
</main>

<script src="js/charts.js?v=<?= filemtime('js/charts.js') ?>"></script>
<script>
(() => {
    const Y1 = <?= $year1 ?>, Y2 = <?= $year2 ?>;
    const now = toList(<?= json_encode((object) $now) ?>), before = toList(<?= json_encode((object) $before) ?>);
    const partial = (v, q) => {
        const have = quarterMonths(v, q);
        return have.length && have.length < 3 ? ` (ยังไม่ครบ: เฉพาะ ${have.join(' ')})` : '';
    };
    const text = (year, v, i, quarterly) => `${year}: ${fmt(v[i])}${quarterly ? partial(year === Y1 ? now : before, i) : ''}`;

    function draw(quarterly) {
        const A = quarterly ? quarters(now) : now, B = quarterly ? quarters(before) : before, names = quarterly ? QUARTERS : MONTHS;
        const top = niceTop(Math.max(...A, ...B));
        const label = i => `${names[i]}  ${text(Y1, A, i, quarterly)}  |  ${text(Y2, B, i, quarterly)}`;
        $('yl').innerHTML = [0, 0.5, 1].map(k => `<span style="bottom:${k * 100}%">${axis(top * k)}</span>`).join('');
        $('xl').innerHTML = names.map((n, i) => `<div>${n}${quarterly && (partial(now, i) || partial(before, i)) ? '<br>ยังไม่ครบ' : ''}</div>`).join('');
        $('bars').innerHTML = names.map((_, i) => `<button type="button" class="pair" aria-label="${label(i)}">` +
            [A[i], B[i]].map(v => `<i style="height:${Math.max(0, (v ?? 0) / top * 100)}%${v === null ? ';visibility:hidden' : ''}"></i>`).join('') + '</button>').join('');
        const bars = [...$('bars').children];
        bars.forEach((b, i) => ['mouseenter', 'focus', 'click'].forEach(ev => b.addEventListener(ev, () => {
            bars.forEach(x => x.setAttribute('aria-pressed', x === b));
            $('picked').textContent = label(i);
        })));
        $('picked').textContent = 'ล้านบาท แตะที่แท่งเพื่อดูยอด';
    }
    segmented($('period'), i => draw(i === 1));
    expandable($('timeCard'), $('expand'));
    draw(false);

    if (!$('products')) return;
    const all = <?= json_encode(array_map(fn($p) => [$p['name'], $p['a'], $p['b']], $list), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
    const n1 = <?= count($now) ?>, n2 = <?= count($before) ?>;
    const ranges = <?= json_encode([month_range(array_keys($now)), month_range(array_keys($before))], JSON_UNESCAPED_UNICODE) ?>;
    let view = 0, average = false;
    function drawProducts() {
        const rows = (view === 0 ? all.slice(0, 10) : view === 1 ? all.slice(-10).reverse() : all)
            .map(([name, a, b]) => average ? [name, n1 ? a / n1 : 0, n2 ? b / n2 : 0] : [name, a, b]);
        const max = Math.max(1, ...rows.flatMap(r => [r[1], r[2]]));
        const bar = v => `<i style="width:${v > 0 ? Math.max(0.5, v / max * 100) + '%' : 0}"></i>`;
        $('products').innerHTML = rows.map(([name, a, b]) => `<div class="pb"><span>${esc(name)}</span><span>${bar(a)}${bar(b)}</span><span class="num">${Math.round(a).toLocaleString('en-US')}<br>${Math.round(b).toLocaleString('en-US')}</span></div>`).join('');
        $('unit').textContent = average ? `บาทต่อเดือน: ปี ${Y1} หาร ${n1} เดือน ปี ${Y2} หาร ${n2} เดือน`
            : `บาท: ${[Y1, Y2].map((y, i) => `ปี ${y} ${ranges[i] ? 'นับ ' + ranges[i] : 'ไม่มีข้อมูล'}`).join(' ')}`;
    }
    segmented($('view'), i => { view = i; drawProducts(); });
    segmented($('mode'), i => { average = i === 1; drawProducts(); });
    drawProducts();
})();
</script>
</body>
</html>
