<?php
require 'partials/auth.php';
require_role('admin');
require 'db.php';
require 'partials/sales.php';

$selected_year = isset($_GET['year']) ? intval($_GET['year']) : (int) date("Y");
$prev_year = $selected_year - 1;

$years = array_map('intval', array_column($conn->query("SELECT DISTINCT year FROM sales ORDER BY year DESC")->fetch_all(MYSQLI_ASSOC), 'year'));
if (!in_array($selected_year, $years, true)) {
    $years[] = $selected_year;
    rsort($years);
}

$now = monthly_totals($conn, $selected_year);
$before = monthly_totals($conn, $prev_year);
$total = array_sum($now);

// LEFT JOIN: ยอดของพนักงานที่ถูกลบยังอยู่ในยอดรวม จึงต้องแสดงด้วยเพื่อให้ผลรวมเท่ากัน
$stmt = $conn->prepare("SELECT s.user_id, u.username, SUM(s.amount) AS total
                        FROM sales s LEFT JOIN users u ON u.id = s.user_id
                        WHERE s.year = ?
                        GROUP BY s.user_id, u.username
                        ORDER BY total DESC");
$stmt->bind_param("i", $selected_year);
$stmt->execute();
$employees = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt = $conn->prepare("SELECT product, SUM(amount) AS total FROM sales WHERE year = ? GROUP BY product ORDER BY total DESC, product");
$stmt->bind_param("i", $selected_year);
$stmt->execute();
$products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$conn->close();

// 10 อันดับแรกไล่สีจากบน ที่เหลือไล่สีจากล่าง ให้ "ขายน้อย 10" สีไม่ซ้ำกัน
foreach ($products as $i => &$p) {
    $p['color'] = 'hsl(' . (($i < 10 ? $i : count($products) - 1 - $i) * 36 % 360) . ', 70%, 70%)';
}
unset($p);
$product_views = [
    'top' => ['ขายดี 10', array_slice($products, 0, 10)],
    'low' => ['ขายน้อย 10', array_slice(array_reverse($products), 0, 10)],
    'all' => ['ทั้งหมด', $products],
];

$slices = array_slice($products, 0, 5);
if (count($products) > 5) {
    $rest = array_slice($products, 5);
    $slices[] = ['product' => 'อีก ' . count($rest) . ' รายการ', 'total' => array_sum(array_column($rest, 'total')), 'color' => '#A9ABC8'];
}

$employee_colors = ['#BEEEA3', '#A3F0EA', '#A5A3F0', '#B7A3EC', '#A6EFA5', '#A3D8EE', '#A3EFC1', '#A3F0E3', '#EEB7A3', '#F0A3A3'];

// การ์ดสรุป: ยอดรวมเทียบเฉพาะเดือนที่มีข้อมูลทั้งสองปี
$cards = [];
if ($now) {
    $common = array_intersect_key($now, $before);
    $compare = ['', "ไม่มีข้อมูลปี $prev_year ให้เทียบ"];
    if ($common) {
        $compare = change_text(array_sum($common), array_sum(array_intersect_key($before, $now)));
        $compare[1] .= count($common) === count($now)
            ? " จากช่วงเดียวกันปี $prev_year"
            : ' เทียบ ' . month_range(array_keys($common)) . " กับปี $prev_year";
    }
    $cards[] = ['ยอดรวม ' . month_range(array_keys($now)) . " $selected_year", $total, $compare, null];

    $latest = max(array_keys($now));
    $best = array_search(max($now), $now);
    foreach (['เดือนล่าสุดที่มีข้อมูล' => $latest, 'เดือนที่ขายดีที่สุด' => $best] as $label => $m) {
        $name = MONTHS_SHORT[$m];
        $compare = ['', "ไม่มีข้อมูล $name $prev_year ให้เทียบ"];
        if (isset($before[$m])) {
            $compare = change_text($now[$m], $before[$m]);
            $compare[1] .= " จาก $name $prev_year";
        }
        $cards[] = ["$label ($name)", $now[$m], $compare, $m];
    }
}
$missing = array_values(array_diff(range(1, 12), array_keys($now)));

$page_title = 'ภาพรวมยอดขาย';
$nav_active = 'dashboard.php';
?>
<!DOCTYPE html>
<html lang="th">
<head>
<?php include 'partials/head.php'; ?>
<style>
.kpi{padding:18px;flex:1 1 210px;gap:4px}
.kpi h2{font-size:15px;font-weight:500;color:var(--mut)}
.kpi .v{font-size:28px;font-weight:700;line-height:1.3;white-space:nowrap}.kpi .v span{font-size:14px;font-weight:500}
.mini{display:flex;align-items:flex-end;gap:3px;height:44px}
.mini span{width:18px;box-sizing:border-box;border:1px solid #3B99EE;border-bottom:0;border-radius:4px 4px 0 0;background:#A8D3FA}
.mini span.p{border-color:#F4845F;background:#FDC6B5}
.plot{position:relative;height:250px}.big .plot{height:60vh}
.plot button{flex:1 1 0;min-width:0;padding:0;border:0;background:transparent;cursor:pointer}
.yl span{position:absolute;right:0;transform:translateY(50%)}
.grid{position:absolute;left:0;right:0;height:1px;background:var(--line)}
.dot{position:absolute;width:10px;height:10px;margin:0 0 -7px -7px;border:2px solid var(--card);border-radius:50%;pointer-events:none}
.xl div{flex:1 1 0;min-width:0;text-align:center;font-size:13px;color:var(--mut);white-space:nowrap}
.key{display:flex;align-items:center;gap:7px}.key i{width:14px;height:3px;border-radius:2px}
.emp{display:grid;grid-template-columns:128px minmax(0,1fr) 88px;align-items:center;gap:12px;min-height:44px;text-decoration:none;color:var(--ink)}
.emp>:first-child{font-weight:500;overflow-wrap:anywhere}.emp>:last-child{text-align:right}
.emp i{display:block;height:14px;border-radius:0 4px 4px 0}
.mo{flex:1;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}
.mo>*{display:flex;flex-direction:column;justify-content:center;min-height:44px;box-sizing:border-box;padding:8px 4px;border-radius:8px;text-align:center;font-size:14px;background:var(--seg);color:var(--ink);text-decoration:none}
.mo>div{background:var(--wb);color:var(--wt)}.mo small{font-size:13px}
.leg{display:flex;align-items:center;gap:10px;min-height:28px;font-size:15px}
.leg i{width:11px;height:11px;border-radius:50%}
.prod{padding:7px 0;font-size:15px}
.prod>div{height:6px;margin-top:4px;border-radius:3px;background:var(--seg)}.prod>div i{display:block;height:6px;border-radius:3px}
</style>
</head>
<body>
<?php include 'partials/nav.php'; ?>
<main>
<div class="hd" style="gap:12px">
    <h1>ภาพรวมยอดขาย</h1>
    <div style="display:flex;align-items:center;gap:18px">
        <form method="get" style="padding:0!important"><label style="display:flex;align-items:center;gap:10px">ปี
            <select name="year" class="sel" onchange="this.form.submit()">
                <?php foreach ($years as $y): ?>
                <option value="<?= $y ?>"<?= $y === $selected_year ? ' selected' : '' ?>><?= $y ?></option>
                <?php endforeach; ?>
            </select></label>
            <noscript><button class="btn">ดู</button></noscript>
        </form>
        <span style="font-weight:500"><?= h($_SESSION['username'] ?? '') ?></span>
    </div>
</div>

<?php if (!$now): ?>
<section class="card">
    <h2>ไม่มีข้อมูลยอดขายปี <?= $selected_year ?></h2>
    <div><a class="btn pri" href="manage_sales.php?year=<?= $selected_year ?>">ไปบันทึกยอดขาย</a></div>
</section>
<?php else: ?>
<div class="row" style="align-items:flex-start">
<div style="flex:999 1 560px;min-width:0;display:flex;flex-direction:column;gap:16px">

<div class="row">
<?php foreach ($cards as [$label, $value, [$class, $text], $m]): ?>
<section class="card kpi">
    <h2><?= $label ?></h2>
    <div style="display:flex;align-items:flex-end;justify-content:space-between;gap:10px">
        <div class="v"><?= millions($value) ?> <span>ล้านบาท</span></div>
        <?php if ($m === null): ?>
        <svg id="spark" aria-hidden="true" viewBox="0 0 100 104" preserveAspectRatio="none" style="flex:none;width:72px;height:44px"></svg>
        <?php elseif (isset($before[$m])): $scale = max($value, $before[$m], 1); ?>
        <div class="mini" aria-hidden="true"><span class="p" style="height:<?= round($before[$m] / $scale * 44) ?>px"></span><span style="height:<?= round($value / $scale * 44) ?>px"></span></div>
        <?php endif; ?>
    </div>
    <div class="<?= $class ?>" style="font-size:14px;font-weight:500"><?= $text ?></div>
</section>
<?php endforeach; ?>
</div>

<section class="card" id="timeCard">
    <div class="hd">
        <div><h2>ยอดขายตามช่วงเวลา</h2><div class="sub">ล้านบาท ชี้หรือแตะที่กราฟเพื่อดูยอด</div></div>
        <div style="display:flex;flex-wrap:wrap;gap:10px">
            <div class="seg" id="period"><button type="button" aria-pressed="true">รายเดือน</button><button type="button" aria-pressed="false">รายไตรมาส</button></div>
            <button type="button" class="btn" id="expand">ขยาย</button>
        </div>
    </div>
    <div aria-live="polite" class="num" style="display:flex;flex-wrap:wrap;gap:4px 18px;font-size:15px">
        <strong id="selName" style="font-weight:600;min-width:40px"></strong>
        <span class="key"><i style="background:#3B99EE"></i><span id="selNow"></span></span>
        <span class="key"><i style="background:#F4845F"></i><span id="selBefore"></span></span>
    </div>
    <div style="display:flex;gap:10px">
        <div class="plot yl" id="yl" style="flex:none;width:46px;white-space:nowrap;font-size:13px;color:var(--mut)"></div>
        <div style="flex:1;min-width:0">
            <div class="plot" style="border-bottom:1px solid var(--line2)">
                <div id="grid"></div>
                <svg id="lines" role="img" viewBox="0 0 100 100" preserveAspectRatio="none" style="position:absolute;inset:0;width:100%;height:100%"></svg>
                <div id="hits" style="position:absolute;inset:0;display:flex"></div>
                <div id="cursor" style="position:absolute;top:0;bottom:0;width:1px;background:var(--line2);pointer-events:none"></div>
                <div id="dotBefore" class="dot" style="background:#F4845F"></div>
                <div id="dotNow" class="dot" style="background:#3B99EE"></div>
            </div>
            <div class="xl" id="xl" style="display:flex;margin-top:8px"></div>
        </div>
    </div>
</section>

<div class="row">
<section class="card" style="flex:3 1 400px">
    <div><h2>ยอดขายตามพนักงาน</h2><div class="sub">บาท ปี <?= $selected_year ?> กดที่แถวเพื่อดูรายการ</div></div>
    <div>
    <?php $max = max(1, max(array_column($employees, 'total'))); foreach ($employees as $e): ?>
        <a class="emp" href="sales_details.php?user_id=<?= (int) $e['user_id'] ?>&amp;year=<?= $selected_year ?>">
            <span><?= $e['username'] === null ? 'ลบแล้ว (id ' . (int) $e['user_id'] . ')' : h($e['username']) ?></span>
            <span><i style="width:<?= round(max(0, $e['total'] / $max * 100), 1) ?>%;background:<?= $employee_colors[$e['user_id'] % count($employee_colors)] ?>"></i></span>
            <span class="num"><?= number_format($e['total']) ?></span>
        </a>
    <?php endforeach; ?>
    </div>
</section>

<section class="card" style="flex:2 1 240px">
    <div><h2>ข้อมูลที่บันทึกแล้ว</h2><div class="sub">ปี <?= $selected_year ?></div></div>
    <div class="mo">
    <?php foreach (MONTHS_SHORT as $m => $name): ?>
        <?php if (isset($now[$m])): ?>
        <a href="sales_by_month.php?year=<?= $selected_year ?>&amp;month=<?= $m ?>" title="ดูยอดขายสินค้าเดือนนี้"><span><?= $name ?></span><small>มีข้อมูล</small></a>
        <?php else: ?>
        <div><span><?= $name ?></span><small>ไม่มี</small></div>
        <?php endif; ?>
    <?php endforeach; ?>
    </div>
    <div style="font-size:15px"><?= $missing
        ? 'ยังไม่มียอดขายเดือน ' . month_range($missing) . ' ยอดรวมในหน้านี้จึงนับเฉพาะ ' . month_range(array_keys($now))
        : 'มีข้อมูลครบทั้ง 12 เดือน' ?></div>
    <a class="btn pri" href="manage_sales.php?year=<?= $selected_year ?>">ไปบันทึกยอดขาย</a>
</section>
</div>
</div>

<div class="rc" style="flex:1 1 max(300px, 23%);min-width:0;display:flex;flex-direction:column;gap:16px">
<section class="card">
    <div><h2>สัดส่วนสินค้า</h2><div class="sub">ปี <?= $selected_year ?></div></div>
    <div style="position:relative;width:190px;height:190px;align-self:center">
        <svg role="img" aria-label="สัดส่วนยอดขายตามสินค้า" viewBox="0 0 42 42" style="width:100%;height:100%">
        <?php $sum = 0; foreach ($slices as $s): $pct = $total > 0 ? $s['total'] / $total * 100 : 0; $len = max(0.1, $pct - 0.7); ?>
            <circle cx="21" cy="21" r="15.915" fill="none" stroke="<?= $s['color'] ?>" stroke-width="5" stroke-dasharray="<?= round($len, 2) ?> <?= round(100 - $len, 2) ?>" stroke-dashoffset="<?= round(25 - $sum, 2) ?>"></circle>
        <?php $sum += $pct; endforeach; ?>
        </svg>
        <div style="position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center"><span style="font-size:26px;font-weight:700;line-height:1.2"><?= millions($total) ?></span><span class="sub">ล้านบาท</span></div>
    </div>
    <div>
    <?php foreach ($slices as $s): ?>
        <div class="leg"><i style="background:<?= $s['color'] ?>"></i><span style="flex:1"><?= h($s['product']) ?></span><span class="num" style="font-weight:600"><?= number_format($total > 0 ? $s['total'] / $total * 100 : 0, 1) ?>%</span></div>
    <?php endforeach; ?>
    </div>
</section>

<section class="card">
    <div><h2>ยอดขายตามสินค้า</h2><div class="sub">บาท ปี <?= $selected_year ?></div></div>
    <a href="sales_products.php?year=<?= $selected_year ?>" style="display:flex;align-items:center;min-height:44px">ดูรายเดือนของแต่ละสินค้า</a>
    <div class="seg" id="prodTabs">
    <?php foreach ($product_views as $key => [$label]): ?>
        <button type="button" data-view="<?= $key ?>" aria-pressed="<?= $key === 'top' ? 'true' : 'false' ?>" style="flex:1 1 auto;padding:0 8px"><?= $label ?></button>
    <?php endforeach; ?>
    </div>
    <?php foreach ($product_views as $key => [, $list]): $max = max(1, max(array_column($list, 'total'))); ?>
    <div id="prod-<?= $key ?>"<?= $key === 'top' ? '' : ' hidden' ?>>
        <?php foreach ($list as $p): ?>
        <div class="prod"><span style="display:flex;justify-content:space-between;gap:10px"><span><?= h($p['product']) ?></span><span class="num"><?= number_format($p['total']) ?></span></span><div><i style="width:<?= round(max(0.6, $p['total'] / $max * 100), 2) ?>%;background:<?= $p['color'] ?>"></i></div></div>
        <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
</section>
</div>
</div>

<script src="js/charts.js?v=<?= filemtime('js/charts.js') ?>"></script>
<script>
(() => {
    const YEAR = <?= $selected_year ?>, PREV = <?= $prev_year ?>;
    const now = toList(<?= json_encode((object) $now) ?>), before = toList(<?= json_encode((object) $before) ?>);
    // ไตรมาสที่ไม่ครบ 3 เดือน ต้องบอกว่ารวมเดือนไหน
    const partial = (v, q) => {
        const have = quarterMonths(v, q);
        return have.length && have.length < 3 ? ` (ยังไม่ครบ: เฉพาะ ${have.join(' ')})` : '';
    };

    const scale = max => {
        const raw = Math.max(max, 1) / 3, mag = 10 ** Math.floor(Math.log10(raw));
        const step = [1, 2, 5, 10].find(k => k * mag >= raw) * mag;
        const last = Math.ceil(max / step) * step || step;
        return { step, last, top: max > last * 0.95 ? last * 1.1 : last };
    };

    let quarterly = false, A, B, names, top;

    function pick(i) {
        $('selName').textContent = names[i];
        $('selNow').textContent = `${YEAR}: ${fmt(A[i])}` + (quarterly ? partial(now, i) : '');
        $('selBefore').textContent = `${PREV}: ${fmt(B[i])}` + (quarterly ? partial(before, i) : '');
        const x = (i + 0.5) / A.length * 100 + '%';
        $('cursor').style.left = x;
        [['dotNow', A], ['dotBefore', B]].forEach(([id, v]) => {
            $(id).hidden = v[i] === null;
            $(id).style.left = x;
            $(id).style.bottom = v[i] / top * 100 + '%';
        });
    }

    function draw() {
        A = quarterly ? quarters(now) : now;
        B = quarterly ? quarters(before) : before;
        names = quarterly ? QUARTERS : MONTHS;
        const s = scale(Math.max(...A, ...B));
        top = s.top;
        let labels = '', grid = '';
        for (let k = 0; k * s.step <= s.last * 1.001; k++) {
            const bottom = k * s.step / top * 100;
            labels += `<span style="bottom:${bottom}%">${axis(k * s.step)}</span>`;
            grid += `<div class="grid" style="bottom:${bottom}%"></div>`;
        }
        $('yl').innerHTML = labels;
        $('grid').innerHTML = grid;
        $('lines').setAttribute('aria-label', `ยอดขาย${quarterly ? 'รายไตรมาส' : 'รายเดือน'}ปี ${YEAR} เทียบกับปี ${PREV}`);
        $('lines').innerHTML = paths(B, top, '#F4845F', 0.1) + paths(A, top, '#3B99EE', 0.16);
        $('xl').innerHTML = names.map(n => `<div>${n}</div>`).join('');
        $('hits').replaceChildren(...names.map((n, i) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.setAttribute('aria-label', `${n} ${YEAR} ${fmt(A[i])} ${PREV} ${fmt(B[i])} บาท`);
            ['mouseenter', 'focus', 'click'].forEach(ev => b.addEventListener(ev, () => pick(i)));
            return b;
        }));
        pick(A.indexOf(Math.max(...A)));
    }

    segmented($('period'), i => { quarterly = i === 1; draw(); });
    segmented($('prodTabs'), (_, btn) => $('prodTabs').querySelectorAll('button').forEach(b => { $('prod-' + b.dataset.view).hidden = b !== btn; }));
    expandable($('timeCard'), $('expand'));

    $('spark').innerHTML = paths(now, scale(Math.max(...now)).top, '#3B99EE', 0.16);
    draw();
})();
</script>
<?php endif; ?>
</main>
</body>
</html>
