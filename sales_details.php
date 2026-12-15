<?php
require 'partials/auth.php';
require_role('admin');
require 'db.php';
require 'partials/sales.php';

$this_year = (int) date("Y");
$user_id = intval($_GET['user_id'] ?? 0);
$selected_year = isset($_GET['year']) ? intval($_GET['year']) : $this_year;

$stmt = $conn->prepare("SELECT username FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$username = $stmt->get_result()->fetch_column(); // false = พนักงานถูกลบไปแล้ว (ยอดขายยังอยู่)

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $back_year = $selected_year;
    $back_month = intval($_GET['month'] ?? 0);
    try {
        if (isset($_POST['add_sale']) || isset($_POST['edit_sale'])) {
            $year = intval($_POST['year'] ?? 0);
            $sale = clean_sale($_POST['month'] ?? '', $_POST['product'] ?? '', $_POST['amount'] ?? '');
            if ($year < 2000 || $year > 2100) {
                $sale = 'ปีไม่ถูกต้อง';
            } elseif ($username === false && isset($_POST['add_sale'])) {
                $sale = 'ไม่พบพนักงานคนนี้ในระบบ';
            }
            if (is_string($sale)) {
                flash('dn', "ยังไม่ได้บันทึก: $sale");
            } else {
                [$month, $quarter, $product, $amount] = $sale;
                if (isset($_POST['add_sale'])) {
                    $stmt = $conn->prepare("INSERT INTO sales (user_id, year, month, quarter, product, amount) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("iiiiss", $user_id, $year, $month, $quarter, $product, $amount);
                } else {
                    $sale_id = intval($_POST['sale_id'] ?? 0);
                    $stmt = $conn->prepare("UPDATE sales SET year = ?, month = ?, quarter = ?, product = ?, amount = ? WHERE id = ? AND user_id = ?");
                    $stmt->bind_param("iiissii", $year, $month, $quarter, $product, $amount, $sale_id, $user_id);
                }
                $stmt->execute();
                // affected_rows เป็น 0 เมื่อกดบันทึกโดยไม่แก้อะไร จึงดูจำนวนแถวที่ตรงเงื่อนไขแทน
                if (isset($_POST['edit_sale']) && str_contains((string) $conn->info, 'matched: 0')) {
                    flash('dn', 'ไม่พบรายการที่จะแก้ไข อาจถูกลบไปแล้ว');
                } else {
                    flash('up', "บันทึกแล้ว: $product " . number_format((float) $amount, 2) . ' บาท ' . MONTHS_FULL[$month] . " $year");
                    [$back_year, $back_month] = [$year, $month];
                }
            }
        } elseif (isset($_POST['delete_sales'])) {
            $ids = array_map('intval', array_filter((array) ($_POST['sale_ids'] ?? []), 'is_scalar'));
            if ($ids) {
                $stmt = $conn->prepare("DELETE FROM sales WHERE user_id = ? AND id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")");
                $stmt->bind_param(str_repeat('i', count($ids) + 1), $user_id, ...$ids);
                $stmt->execute();
                flash('up', "ลบแล้ว {$stmt->affected_rows} รายการ");
            }
        }
    } catch (mysqli_sql_exception $e) {
        error_log('sales_details: ' . $e->getMessage());
        flash('dn', 'บันทึกไม่สำเร็จ ข้อมูลเดิมยังอยู่ครบ กรุณาลองอีกครั้ง');
    }
    header("Location: sales_details.php?user_id=$user_id&year=$back_year&month=$back_month");
    exit();
}

$stmt = $conn->prepare("SELECT id, month + 0 AS m, product, amount FROM sales WHERE user_id = ? AND year = ? ORDER BY m, id");
$stmt->bind_param("ii", $user_id, $selected_year);
$stmt->execute();
$sales = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

if ($username === false) {
    $stmt = $conn->prepare("SELECT 1 FROM sales WHERE user_id = ? LIMIT 1");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    if (!$stmt->get_result()->fetch_column()) {
        flash('dn', 'ไม่พบพนักงานที่เลือก');
        header('Location: dashboard.php');
        exit();
    }
}
$employee_name = $username === false ? "พนักงานที่ถูกลบแล้ว (id $user_id)" : $username;

// ปีที่มีข้อมูล + ปีนี้และปีหน้า เพื่อให้เริ่มบันทึกปีใหม่ได้
$years = array_map('intval', array_column($conn->query("SELECT DISTINCT year FROM sales")->fetch_all(MYSQLI_ASSOC), 'year'));
$years = array_unique([...$years, $selected_year, $this_year, $this_year + 1]);
rsort($years);
$product_names = array_column($conn->query("SELECT product FROM sales GROUP BY product ORDER BY SUM(amount) DESC")->fetch_all(MYSQLI_ASSOC), 'product');
$conn->close();

$palette = ['255,99,132', '255,159,64', '255,205,86', '75,192,192', '54,162,235', '153,102,255', '201,203,207'];
$by_month = $by_product = $colors = [];
foreach ($sales as $s) {
    $by_month[$s['m']] = ($by_month[$s['m']] ?? 0) + $s['amount'];
    $by_product[$s['product']] = ($by_product[$s['product']] ?? 0) + $s['amount'];
    $colors[$s['product']] ??= 'rgba(' . $palette[count($colors) % 7] . ',0.6)'; // สีคงที่ต่อสินค้าทั้งหน้า
}
arsort($by_product);

$month = intval($_GET['month'] ?? 0);
if ($month < 1 || $month > 12) {
    $month = $by_month ? max(array_keys($by_month)) : ($selected_year === $this_year ? (int) date('n') : 1);
}
$rows = array_filter($sales, fn($s) => (int) $s['m'] === $month);
$month_total = $by_month[$month] ?? 0;
$quarterly = ($_GET['timePeriod'] ?? '') === 'quarterly';
$self = "sales_details.php?user_id=$user_id&amp;year=$selected_year&amp;month=";
$icon = fn($d) => '<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="' . $d . '"></path></svg>';
$close = '<button type="button" class="ic" data-close aria-label="ปิด">' . $icon('M6 6l12 12M18 6L6 18') . '</button>';

$page_title = "ยอดขายของ $employee_name";
$nav_active = 'manage_sales.php';
?>
<!DOCTYPE html>
<html lang="th">
<head>
<?php include 'partials/head.php'; ?>
<style>
main{gap:18px}.row{gap:18px}
.card{padding:24px}.card h2{font-size:20px;line-height:1.4}
.ms{display:grid;grid-template-columns:repeat(auto-fit,minmax(76px,1fr));gap:8px}
.ms a{display:block;box-sizing:border-box;min-height:62px;padding:8px 4px 5px;border:1px solid var(--line2);border-radius:8px;background:var(--card);color:var(--ink);text-align:center;text-decoration:none;line-height:1.3}
.ms a.none{border-color:var(--wl);background:var(--wb);color:var(--wt)}
.ms a[aria-current]{border-color:var(--acc);background:var(--acc);color:#fff}
.ms b{display:block;font-weight:600}.ms span{display:block;font-size:13px}
.ent input{width:20px;height:20px;accent-color:#6A3FE0}
.ent .r{text-align:right}.ent .nm{display:flex;align-items:center;gap:10px;overflow-wrap:anywhere}.ent .nm i{flex:none;width:12px;height:12px;border-radius:4px}
.ent .sh{display:flex;align-items:center;gap:12px}.ent .sh>span{flex:1;height:8px;border-radius:4px;background:var(--seg)}.ent .sh i{display:block;height:8px;border-radius:4px}.ent .sh b{width:48px;text-align:right;font-weight:400}
.plot{position:relative;height:250px}.big .plot{height:60vh}
.yl span{position:absolute;right:0;transform:translateY(50%)}
.grid{position:absolute;left:0;right:0;height:1px;background:var(--line)}
.col{flex:1 1 0;min-width:0;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;font-size:12px;font-weight:600;white-space:nowrap;color:var(--ink);text-decoration:none}
.col i{flex:none;width:56%;max-width:46px;border-radius:4px 4px 0 0}
.xl2 div{flex:1 1 0;min-width:0;text-align:center;font-size:13px;line-height:1.5;color:var(--mut)}.xl2 span{display:block;min-height:19.5px;font-size:12px;line-height:19.5px;font-weight:600;white-space:nowrap}
.pr{display:grid;grid-template-columns:124px minmax(0,1fr) 84px;align-items:center;gap:10px;min-height:34px;font-size:15px}.pr>:first-child{overflow-wrap:anywhere}.pr i{height:14px;border-radius:0 4px 4px 0}.pr .num{text-align:right}
.more{display:inline-block;padding:12px 0;margin:-12px 0}
@media (max-width:640px){dialog form{padding:20px!important}}
</style>
</head>
<body>
<?php include 'partials/nav.php'; ?>
<main>
<a href="manage_sales.php?year=<?= $selected_year ?>" style="align-self:flex-start;display:flex;align-items:center;min-height:44px">กลับไปหน้าพนักงาน</a>
<div class="hd" style="gap:12px">
    <div><h1><?= $username === false ? '' : 'ยอดขายของ ' ?><?= h($employee_name) ?></h1><div class="num" style="color:var(--mut)">รวมปี <?= $selected_year ?>: <?= number_format(array_sum($by_month), 2) ?> บาท</div></div>
    <form method="get" style="padding:0!important">
        <input type="hidden" name="user_id" value="<?= $user_id ?>">
        <label style="display:flex;align-items:center;gap:10px">ปี
            <select name="year" class="sel" onchange="this.form.submit()">
                <?php foreach ($years as $y): ?>
                <option<?= $y === $selected_year ? ' selected' : '' ?>><?= $y ?></option>
                <?php endforeach; ?>
            </select></label>
        <noscript><button class="btn">ดู</button></noscript>
    </form>
</div>
<?php show_flash(); ?>

<nav aria-label="เลือกเดือน" class="ms num">
<?php foreach (MONTHS_SHORT as $m => $name): ?>
    <a href="<?= $self . $m ?>" class="<?= isset($by_month[$m]) ? '' : 'none' ?>"<?= $m === $month ? ' aria-current="true"' : '' ?>><b><?= $name ?></b><span><?= isset($by_month[$m]) ? millions($by_month[$m]) . ' ล้าน' : 'ไม่มีข้อมูล' ?></span></a>
<?php endforeach; ?>
</nav>

<div class="row" style="align-items:flex-start">
<section class="card" style="flex:999 1 560px">
    <div class="hd" style="gap:12px"><h2><?= MONTHS_FULL[$month] ?> <?= $selected_year ?></h2><button type="button" class="btn" id="delSelected" disabled>ลบที่เลือก</button></div>
    <?php if ($rows): ?>
    <div style="overflow-x:auto"><div class="tw" style="min-width:560px"><table class="t tm ent">
        <thead><tr><th scope="col" style="width:10%">เลือก</th><th scope="col" style="width:28%">สินค้า</th><th scope="col" class="r" style="width:20%;text-align:right">ยอดขาย (บาท)</th><th scope="col" style="width:25%">สัดส่วนในเดือน</th><th scope="col" style="width:17%;text-align:right">จัดการ</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $s): $share = $month_total > 0 ? $s['amount'] / $month_total * 100 : 0; $p = h($s['product']); ?>
        <tr data-id="<?= (int) $s['id'] ?>" data-product="<?= $p ?>" data-amount="<?= h($s['amount']) ?>">
            <td><input type="checkbox" aria-label="เลือก <?= $p ?>"></td>
            <th scope="row"><span class="nm"><i style="background:<?= $colors[$s['product']] ?>"></i><?= $p ?></span></th>
            <td style="text-align:right;font-weight:600"><?= number_format($s['amount'], 2) ?></td>
            <td><span class="sh"><span><i style="width:<?= round(max(0, $share), 2) ?>%;background:<?= $colors[$s['product']] ?>"></i></span><b><?= number_format($share, 1) ?>%</b></span></td>
            <td><div style="display:flex;justify-content:flex-end"><button type="button" class="ic" data-edit aria-label="แก้ไข <?= $p ?>" style="color:var(--link)"><?= $icon('M4 20h4L19 9l-4-4L4 16zM13 7l4 4') ?></button><button type="button" class="ic" data-del aria-label="ลบ <?= $p ?>" style="color:var(--dn)"><?= $icon('M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5') ?></button></div></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr><td></td><th scope="row" style="font-weight:600">รวม <?= count($rows) ?> รายการ</th><td style="text-align:right;font-weight:600"><?= number_format($month_total, 2) ?></td><td></td><td></td></tr></tfoot>
    </table></div></div>
    <?php else: ?>
    <div style="padding:18px 14px;color:var(--mut)">ยังไม่มีรายการของเดือนนี้ เพิ่มได้จากฟอร์ม หรือนำเข้า Excel</div>
    <?php endif; ?>
</section>

<?php if ($username !== false): ?>
<div class="fc" style="flex:1 1 320px;display:flex;flex-direction:column;gap:18px">
<form method="post" action="<?= $self . $month ?>" class="card" style="gap:16px">
    <h2>เพิ่มรายการเดือน<?= MONTHS_FULL[$month] ?></h2>
    <?= csrf_field() ?>
    <input type="hidden" name="year" value="<?= $selected_year ?>"><input type="hidden" name="month" value="<?= $month ?>">
    <div class="fld"><label for="addProduct">สินค้า</label><input id="addProduct" class="inp" name="product" list="products" maxlength="255" autocomplete="off" placeholder="เลือกหรือพิมพ์ชื่อสินค้า" required></div>
    <div class="fld" style="margin-bottom:16px"><label for="addAmount">ยอดขาย (บาท)</label><input id="addAmount" class="inp" name="amount" inputmode="decimal" autocomplete="off" placeholder="0.00" style="text-align:right" required data-amount-input></div>
    <button name="add_sale" value="1" class="btn pri">บันทึกรายการ</button>
</form>
<section class="card" style="gap:12px"><h2>นำเข้าหลายรายการ</h2><div style="color:var(--mut)">ใช้ไฟล์ Excel เมื่อต้องบันทึกหลายเดือนหรือหลายสินค้าพร้อมกัน</div><button type="button" class="btn" id="openImport">นำเข้า Excel</button></section>
</div>
<?php endif; ?>
</div>

<?php if ($sales): ?>
<div class="row" style="align-items:flex-start">
<section class="card" id="timeCard" style="flex:3 1 560px;gap:18px">
    <div class="hd" style="gap:12px">
        <div><h2>ยอดขายตามช่วงเวลา</h2><div class="sub">ล้านบาท ปี <?= $selected_year ?> เปอร์เซ็นต์เทียบกับช่วงก่อนหน้า <a class="more" href="sales_all_years.php?user_id=<?= $user_id ?>">ดูทุกปี</a></div></div>
        <div style="display:flex;flex-wrap:wrap;gap:10px">
            <div class="seg" id="period"><button type="button" style="padding:0 12px" aria-pressed="<?= $quarterly ? 'false' : 'true' ?>">รายเดือน</button><button type="button" style="padding:0 12px" aria-pressed="<?= $quarterly ? 'true' : 'false' ?>">รายไตรมาส</button></div>
            <div class="seg" id="kind"><button type="button" style="padding:0 12px" aria-pressed="true">แท่ง</button><button type="button" style="padding:0 12px" aria-pressed="false">เส้น</button></div>
            <button type="button" class="btn" id="expand">ขยาย</button>
        </div>
    </div>
    <div style="overflow-x:auto"><div style="min-width:690px;padding-top:20px;display:flex;gap:10px">
        <div class="plot yl" id="yl" style="flex:none;width:46px;white-space:nowrap;font-size:13px;color:var(--mut)"></div>
        <div style="flex:1;min-width:0">
            <div class="plot" style="border-bottom:1px solid var(--line2)">
                <div id="grid"></div>
                <svg id="lines" aria-hidden="true" viewBox="0 0 100 100" preserveAspectRatio="none" style="position:absolute;inset:0;width:100%;height:100%"></svg>
                <div id="bars" class="num" style="position:absolute;inset:0;display:flex"></div>
            </div>
            <div class="xl2" id="xl" style="display:flex;margin-top:8px"></div>
        </div>
    </div></div>
</section>

<section class="card" style="flex:2 1 360px;gap:10px">
    <div><h2>ยอดขายสินค้า <?= count($by_product) ?> รายการ</h2><div class="sub">บาท ปี <?= $selected_year ?> <a class="more" href="employee_products_sales.php?user_id=<?= $user_id ?>">ดูทุกปี</a></div></div>
    <div>
    <?php $max = max(1, max($by_product)); foreach ($by_product as $name => $value): ?>
        <div class="pr"><span><?= h($name) ?></span><i style="width:<?= round(max(0.5, $value / $max * 100), 2) ?>%;background:<?= $colors[$name] ?>"></i><span class="num"><?= number_format($value) ?></span></div>
    <?php endforeach; ?>
    </div>
</section>
</div>
<?php endif; ?>
</main>

<datalist id="products"><?php foreach ($product_names as $name): ?><option value="<?= h($name) ?>"></option><?php endforeach; ?></datalist>

<dialog id="editDialog" aria-labelledby="editTitle"><form method="post" action="<?= $self . $month ?>">
    <div class="hd"><h2 id="editTitle">แก้ไขยอดขาย</h2><?= $close ?></div>
    <?= csrf_field() ?>
    <input type="hidden" name="sale_id">
    <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px">
        <div class="fld"><label for="editMonth">เดือน</label><select id="editMonth" class="inp" name="month"><?php foreach (MONTHS_FULL as $m => $name): ?><option value="<?= $m ?>"<?= $m === $month ? ' selected' : '' ?>><?= $name ?></option><?php endforeach; ?></select></div>
        <div class="fld"><label for="editYear">ปี ค.ศ.</label><select id="editYear" class="inp" name="year"><?php foreach ($years as $y): ?><option<?= $y === $selected_year ? ' selected' : '' ?>><?= $y ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="fld"><label for="editProduct">สินค้า</label><input id="editProduct" class="inp" name="product" list="products" maxlength="255" autocomplete="off" required></div>
    <div class="fld"><label for="editAmount">ยอดขาย (บาท)</label><input id="editAmount" class="inp" name="amount" inputmode="decimal" autocomplete="off" style="text-align:right" required data-amount-input></div>
    <div class="act"><button type="button" class="btn" data-close>ยกเลิก</button><button name="edit_sale" value="1" class="btn pri">บันทึก</button></div>
</form></dialog>

<dialog id="delDialog" aria-labelledby="delTitle"><form method="post" action="<?= $self . $month ?>">
    <div class="hd"><h2 id="delTitle">ลบรายการยอดขาย</h2><?= $close ?></div>
    <?= csrf_field() ?>
    <div id="delText"></div><div id="delIds" hidden></div>
    <div class="act"><button type="button" class="btn" data-close>ยกเลิก</button><button name="delete_sales" value="1" class="btn del">ลบ</button></div>
</form></dialog>

<?php if ($username !== false): ?>
<dialog id="importDialog" aria-labelledby="importTitle"><form method="post" action="import_excel.php" enctype="multipart/form-data">
    <div class="hd"><h2 id="importTitle">นำเข้ายอดขายจาก Excel</h2><?= $close ?></div>
    <?= csrf_field() ?>
    <input type="hidden" name="user_id" value="<?= $user_id ?>"><input type="hidden" name="year" value="<?= $selected_year ?>">
    <div>บันทึกเป็นยอดขายของ <strong><?= h($employee_name) ?></strong> ปี <strong><?= $selected_year ?></strong></div>
    <ol style="margin:0;padding-left:22px;display:flex;flex-direction:column;gap:14px">
        <li>เตรียมไฟล์ให้มี 3 คอลัมน์: เดือน, สินค้า, ยอดขาย<br><a class="btn" style="margin-top:8px" href="https://docs.google.com/spreadsheets/d/1aNTM4jjaW2OImlnB1VyEEkMDMWsCAPqg/export?format=xlsx">ดาวน์โหลดไฟล์ตัวอย่าง</a></li>
        <li><label for="excelFile">เลือกไฟล์ .xlsx</label><br><input id="excelFile" type="file" name="excel_file" accept=".xlsx" required style="margin-top:8px;max-width:100%;min-height:44px"></li>
    </ol>
    <div class="act"><button type="button" class="btn" data-close>ยกเลิก</button><button class="btn pri">นำเข้า</button></div>
</form></dialog>
<?php endif; ?>

<script src="js/charts.js?v=<?= filemtime('js/charts.js') ?>"></script>
<script>
(() => {
    document.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => b.closest('dialog').close()));
    $('openImport')?.addEventListener('click', () => $('importDialog').showModal());

    // กันกดบันทึกซ้ำสองครั้ง
    document.querySelectorAll('form[method=post]').forEach(f => f.addEventListener('submit', e => {
        if (f.dataset.sent) e.preventDefault();
        f.dataset.sent = 1;
    }));
    window.addEventListener('pageshow', () => document.querySelectorAll('form').forEach(f => delete f.dataset.sent));

    document.querySelectorAll('[data-amount-input]').forEach(input => input.addEventListener('input', () => {
        const ok = /^[\d,]*\.?\d*$/.test(input.value.trim()) && parseFloat(input.value.replace(/,/g, '')) > 0;
        input.setCustomValidity(ok || !input.value ? '' : 'กรอกยอดขายเป็นตัวเลขมากกว่า 0');
    }));

    const where = <?= json_encode('ของเดือน' . MONTHS_FULL[$month] . " $selected_year", JSON_UNESCAPED_UNICODE) ?>;
    const askDelete = rows => {
        $('delText').textContent = rows.length === 1 ? `ลบ ${rows[0].dataset.product} ${where} ใช่ไหม` : `ลบ ${rows.length} รายการ ${where} ใช่ไหม`;
        $('delIds').replaceChildren(...rows.map(r => Object.assign(document.createElement('input'), { type: 'hidden', name: 'sale_ids[]', value: r.dataset.id })));
        $('delDialog').showModal();
    };
    const rows = [...document.querySelectorAll('.ent tbody tr')];
    const ticked = () => rows.filter(r => r.querySelector('input').checked);
    const refresh = () => {
        const n = ticked().length;
        $('delSelected').disabled = !n;
        $('delSelected').classList.toggle('dn', n > 0);
        $('delSelected').textContent = n ? `ลบที่เลือก ${n} รายการ` : 'ลบที่เลือก';
    };
    rows.forEach(r => {
        r.querySelector('input').addEventListener('change', refresh);
        r.querySelector('[data-del]').addEventListener('click', () => askDelete([r]));
        r.querySelector('[data-edit]').addEventListener('click', () => {
            const f = $('editDialog').querySelector('form');
            f.reset();
            f.elements.sale_id.value = r.dataset.id;
            f.elements.product.value = r.dataset.product;
            f.elements.amount.value = r.dataset.amount;
            f.elements.amount.setCustomValidity('');
            $('editDialog').showModal();
        });
    });
    $('delSelected').addEventListener('click', () => askDelete(ticked()));
    refresh();

    if (!$('timeCard')) return;
    const months = toList(<?= json_encode((object) $by_month) ?>);
    const colors = <?= json_encode(array_map(fn($c) => "rgba($c,0.6)", $palette)) ?>;
    const monthUrl = <?= json_encode(html_entity_decode($self)) ?>;
    let quarterly = <?= $quarterly ? 'true' : 'false' ?>, line = false;

    function draw() {
        const V = quarterly ? quarters(months) : months, names = quarterly ? QUARTERS : MONTHS;
        const partial = i => quarterly && V[i] !== null && quarterMonths(months, i).length < 3;
        const max = Math.max(...V, 1), step = 10 ** Math.floor(Math.log10(max)) / 2;
        const top = Math.max(1, Math.ceil(max * 1.08 / step)) * step;
        $('yl').innerHTML = [0, 0.5, 1].map(k => `<span style="bottom:${k * 100}%">${axis(top * k)}</span>`).join('');
        $('grid').innerHTML = '<div class="grid" style="top:0"></div><div class="grid" style="top:50%"></div>';
        $('lines').innerHTML = line ? paths(V, top, '#FF6384', 0.2) : '';
        $('bars').innerHTML = V.map((v, i) => {
            const body = (v === null ? '' : fmt(v)) + `<i style="height:${Math.max(0, (v ?? 0) / top * 100)}%;background:${line ? 'transparent' : colors[i % 7]}"></i>`;
            return quarterly ? `<div class="col">${body}</div>` : `<a class="col" href="${monthUrl}${i + 1}" aria-label="ดูรายการ ${names[i]} ${fmt(v)}">${body}</a>`;
        }).join('');
        $('xl').innerHTML = names.map((n, i) => {
            const prev = i ? V[i - 1] : null;
            let cls = '', text = '';
            if (partial(i)) text = 'ยังไม่ครบ';
            else if (V[i] !== null && prev !== null && !partial(i - 1)) {
                const g = prev === 0 ? null : (V[i] / prev - 1) * 100;
                cls = g === null || g >= 0 ? 'up' : 'dn';
                text = g === null ? 'ใหม่' : (g >= 0 ? '▲ ' : '▼ ') + Math.abs(g).toFixed(Math.abs(g) >= 100 ? 0 : 1) + '%';
            }
            return `<div>${n}<span class="${cls}">${text}</span></div>`;
        }).join('');
    }
    segmented($('period'), i => { quarterly = i === 1; draw(); });
    segmented($('kind'), i => { line = i === 1; draw(); });
    expandable($('timeCard'), $('expand'));
    draw();
})();
</script>
</body>
</html>
