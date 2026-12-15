<?php
require 'partials/auth.php';
require_role('admin');
require 'db.php';
require 'partials/sales.php';

$this_year = (int) date("Y");
$selected_year = isset($_GET['year']) ? intval($_GET['year']) : $this_year;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $text = fn($key) => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
    $user_id = intval($_POST['user_id'] ?? 0);
    $username = trim($text('username'));
    $password = $text(isset($_POST['add_user']) ? 'password' : 'new_password');
    try {
        if (isset($_POST['delete_user'])) {
            $stmt = $conn->prepare("DELETE FROM users WHERE id = ? AND role = 'sales'");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $stmt->affected_rows ? flash('up', 'ลบพนักงานแล้ว') : flash('dn', 'ไม่พบพนักงานที่จะลบ');
        } elseif ($username === '' || mb_strlen($username) > 255) {
            flash('dn', 'ยังไม่ได้บันทึก: กรอกชื่อผู้ใช้ ไม่เกิน 255 ตัวอักษร');
        } elseif (strlen($password) > 72) { // bcrypt ใช้แค่ 72 ไบต์แรก
            flash('dn', 'ยังไม่ได้บันทึก: รหัสผ่านยาวเกินไป');
        } elseif (isset($_POST['add_user'])) {
            if ($password === '') {
                flash('dn', 'ยังไม่ได้บันทึก: กรอกรหัสผ่าน');
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO users (username, password, role, created_at) VALUES (?, ?, 'sales', NOW())");
                $stmt->bind_param("ss", $username, $hash);
                $stmt->execute();
                flash('up', "เพิ่มพนักงาน $username แล้ว");
            }
        } elseif (isset($_POST['edit_user'])) {
            $hash = $password === '' ? null : password_hash($password, PASSWORD_DEFAULT); // เว้นว่าง = ใช้รหัสเดิม
            $stmt = $conn->prepare("UPDATE users SET username = ?, password = COALESCE(?, password) WHERE id = ? AND role = 'sales'");
            $stmt->bind_param("ssi", $username, $hash, $user_id);
            $stmt->execute();
            str_contains((string) $conn->info, 'matched: 0')
                ? flash('dn', 'ไม่พบพนักงานที่จะแก้ไข')
                : flash('up', "บันทึกข้อมูล $username แล้ว" . ($hash ? ' และเปลี่ยนรหัสผ่านแล้ว' : ''));
        }
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() === 1062) {
            flash('dn', "ยังไม่ได้บันทึก: มีชื่อผู้ใช้ $username อยู่แล้ว");
        } else {
            error_log('manage_users: ' . $e->getMessage());
            flash('dn', 'บันทึกไม่สำเร็จ ข้อมูลเดิมยังอยู่ครบ กรุณาลองอีกครั้ง');
        }
    }
    header("Location: manage_users.php?year=$selected_year");
    exit();
}

// พนักงานทุกคน รวมเจ้าของยอดขายที่ถูกลบไปแล้ว เพื่อให้ผลรวมเท่ากับยอดรวมของปี
$stmt = $conn->prepare("SELECT u.id, u.username, u.role, COALESCE(SUM(IF(s.year = ?, s.amount, 0)), 0) AS total, COUNT(s.id) AS items
                        FROM users u LEFT JOIN sales s ON s.user_id = u.id
                        GROUP BY u.id, u.username, u.role
                        HAVING u.role = 'sales' OR total <> 0
                        UNION ALL
                        SELECT s.user_id, NULL, NULL, SUM(s.amount), COUNT(*)
                        FROM sales s LEFT JOIN users u ON u.id = s.user_id
                        WHERE s.year = ? AND u.id IS NULL
                        GROUP BY s.user_id
                        ORDER BY total DESC, username");
$stmt->bind_param("ii", $selected_year, $selected_year);
$stmt->execute();
$employees = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$years = sales_years($conn, $selected_year, $this_year, $this_year + 1);
$conn->close();

$total = array_sum(array_column($employees, 'total'));
$max = max([1, ...array_column($employees, 'total')]);
foreach ($employees as &$e) {
    // ชื่อผู้ใช้แบบ "001-somchai" แยกเป็นรหัสกับชื่อ
    $has_code = preg_match('/^(\d+)\s*[-–]\s*(.+)$/u', (string) $e['username'], $m);
    $e['name'] = $has_code ? $m[2] : ($e['username'] ?? 'ลบแล้ว');
    $e['code'] = $has_code ? "รหัส $m[1]" : ($e['username'] === null ? "id $e[id]" : 'ไม่มีรหัส');
}
unset($e);

$action = "manage_users.php?year=$selected_year";
$icon_close = '<button type="button" class="ic" data-close aria-label="ปิด"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"></path></svg></button>';
$page_title = 'พนักงานและยอดขาย';
$nav_active = 'manage_users.php';
?>
<!DOCTYPE html>
<html lang="th">
<head>
<?php include 'partials/head.php'; ?>
<style>
main{gap:18px}.card{padding:24px;gap:16px}
.who{display:flex;align-items:center;gap:12px;overflow-wrap:anywhere;line-height:1.35}
.who i{flex:none;width:40px;height:40px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:17px;font-weight:700;font-style:normal;color:#25244D}
.who small{display:block;font-size:13px;font-weight:400;color:var(--mut)}
.sh{display:flex;align-items:center;gap:12px}.sh>span{flex:1;height:8px;border-radius:4px;background:var(--seg)}.sh i{display:block;height:8px;border-radius:4px}.sh b{width:48px;text-align:right;font-weight:400}
.team .btn.lnk{border-color:transparent;background:transparent;color:var(--link)}
.team .r{text-align:right}
</style>
</head>
<body>
<?php include 'partials/nav.php'; ?>
<main>
<div class="hd" style="gap:12px"><h1>พนักงานและยอดขาย</h1><button type="button" class="btn pri" style="padding:0 18px" id="openAdd">เพิ่มพนักงาน</button></div>
<?php show_flash(); ?>
<section class="card">
    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px 20px">
        <label style="flex:1 1 260px;display:flex;align-items:center;gap:10px">ค้นหา <input type="search" id="search" class="inp" placeholder="รหัสหรือชื่อพนักงาน" style="max-width:340px"></label>
        <form method="get" style="padding:0!important"><label style="display:flex;align-items:center;gap:10px">ปี
            <select name="year" class="sel" onchange="this.form.submit()">
                <?php foreach ($years as $y): ?>
                <option<?= $y === $selected_year ? ' selected' : '' ?>><?= $y ?></option>
                <?php endforeach; ?>
            </select></label>
            <noscript><button class="btn">ดู</button></noscript>
        </form>
    </div>
    <div style="overflow-x:auto"><div class="tw" style="min-width:670px"><table class="t tm team">
        <thead><tr><th scope="col" style="width:23%">พนักงาน</th><th scope="col" style="width:20%;text-align:right">ยอดขายปี <?= $selected_year ?> (บาท)</th><th scope="col" style="width:24%">สัดส่วนของยอดทั้งหมด</th><th scope="col" style="width:33%;text-align:right">จัดการ</th></tr></thead>
        <tbody>
        <?php foreach ($employees as $e): $share = $total > 0 ? $e['total'] / $total * 100 : 0; $color = employee_color($e['id']); ?>
        <tr data-id="<?= (int) $e['id'] ?>" data-username="<?= h($e['username'] ?? 'ลบแล้ว id ' . $e['id']) ?>" data-total="<?= h($e['total']) ?>" data-items="<?= (int) $e['items'] ?>">
            <th scope="row"><span class="who"><i aria-hidden="true" style="background:<?= $color ?>"><?= h(mb_strtoupper(mb_substr($e['name'], 0, 1))) ?></i><span><?= h($e['name']) ?><small><?= h($e['code']) ?></small></span></span></th>
            <td class="r" style="text-align:right;font-weight:600"><?= number_format($e['total'], 2) ?></td>
            <td><span class="sh"><span><i style="width:<?= round(max(0, $e['total'] / $max * 100), 2) ?>%;background:<?= $color ?>"></i></span><b><?= number_format($share, 1) ?>%</b></span></td>
            <td><div style="display:flex;justify-content:flex-end;gap:8px"><a class="btn" href="sales_details.php?user_id=<?= (int) $e['id'] ?>&amp;year=<?= $selected_year ?>">ดูยอดขาย</a><?php if ($e['role'] === 'sales'): ?><button type="button" class="btn lnk" data-edit aria-label="แก้ไข <?= h($e['username']) ?>">แก้ไข</button><?php endif; ?></div></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr><th scope="row" style="font-weight:600">รวม <span id="count"><?= count($employees) ?></span> ราย</th><td id="sum" style="text-align:right;font-weight:600"><?= number_format($total, 2) ?></td><td id="share" style="text-align:right;font-weight:600"><?= $total > 0 ? '100.0' : '0.0' ?>%</td><td><br></td></tr></tfoot>
    </table></div></div>
</section>
</main>

<dialog id="addDialog" aria-labelledby="addTitle"><form method="post" action="<?= $action ?>">
    <div class="hd"><h2 id="addTitle">เพิ่มพนักงาน</h2><?= $icon_close ?></div>
    <?= csrf_field() ?>
    <div class="fld"><label for="addName">ชื่อผู้ใช้</label><input id="addName" class="inp" name="username" maxlength="255" autocomplete="off" required></div>
    <div class="fld"><label for="addPassword">รหัสผ่าน</label><input id="addPassword" class="inp" name="password" type="password" maxlength="72" autocomplete="new-password" required></div>
    <div class="act"><button type="button" class="btn" data-close>ยกเลิก</button><button name="add_user" value="1" class="btn pri">เพิ่มพนักงาน</button></div>
</form></dialog>

<dialog id="editDialog" aria-labelledby="editTitle"><form method="post" action="<?= $action ?>">
    <div class="hd"><h2 id="editTitle">แก้ไขข้อมูลพนักงาน</h2><?= $icon_close ?></div>
    <?= csrf_field() ?>
    <input type="hidden" name="user_id">
    <div class="fld"><label for="editName">ชื่อผู้ใช้</label><input id="editName" class="inp" name="username" maxlength="255" autocomplete="off" required></div>
    <div class="fld"><label for="editPassword">รหัสผ่านใหม่</label><input id="editPassword" class="inp" name="new_password" type="password" maxlength="72" autocomplete="new-password"><div class="sub">เว้นว่างไว้ถ้าไม่ต้องการเปลี่ยน</div></div>
    <button type="button" id="askDelete" style="align-self:flex-start;min-height:44px;padding:0;border:0;background:transparent;color:var(--dn);font-weight:500;cursor:pointer">ลบพนักงานคนนี้</button>
    <div class="act"><button type="button" class="btn" data-close>ยกเลิก</button><button name="edit_user" value="1" class="btn pri">บันทึกการแก้ไข</button></div>
</form></dialog>

<dialog id="delDialog" aria-labelledby="delTitle"><form method="post" action="<?= $action ?>">
    <div class="hd"><h2 id="delTitle"></h2><?= $icon_close ?></div>
    <?= csrf_field() ?>
    <input type="hidden" name="user_id">
    <div id="delText"></div>
    <div class="act"><button type="button" class="btn" data-close>ยกเลิก</button><button name="delete_user" value="1" class="btn del">ลบ</button></div>
</form></dialog>

<script>
(() => {
    const $ = id => document.getElementById(id), TOTAL = <?= json_encode((float) $total) ?>;
    const rows = [...document.querySelectorAll('.team tbody tr')];
    document.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => b.closest('dialog').close()));
    $('openAdd').addEventListener('click', () => $('addDialog').showModal());

    $('search').addEventListener('input', () => {
        const q = $('search').value.trim().toLowerCase();
        rows.forEach(r => { r.hidden = !r.dataset.username.toLowerCase().includes(q); });
        const shown = rows.filter(r => !r.hidden), sum = shown.reduce((a, r) => a + +r.dataset.total, 0);
        $('count').textContent = shown.length;
        $('sum').textContent = sum.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        $('share').textContent = (TOTAL > 0 ? sum / TOTAL * 100 : 0).toFixed(1) + '%';
    });

    let row;
    document.querySelectorAll('[data-edit]').forEach(b => b.addEventListener('click', () => {
        row = b.closest('tr');
        const f = $('editDialog').querySelector('form');
        f.reset();
        f.elements.user_id.value = row.dataset.id;
        f.elements.username.value = row.dataset.username;
        $('editDialog').showModal();
    }));
    $('askDelete').addEventListener('click', () => {
        $('editDialog').close();
        $('delTitle').textContent = 'ลบพนักงาน ' + row.dataset.username;
        $('delText').textContent = 'พนักงานคนนี้จะเข้าสู่ระบบไม่ได้อีก' + (+row.dataset.items
            ? ` ยอดขายที่บันทึกไว้ ${(+row.dataset.items).toLocaleString('en-US')} รายการยังอยู่และยังนับในยอดรวม แต่จะแสดงเป็น "ลบแล้ว" แทนชื่อ และกู้ชื่อคืนไม่ได้`
            : ' และไม่มียอดขายที่บันทึกไว้');
        $('delDialog').querySelector('[name=user_id]').value = row.dataset.id;
        $('delDialog').showModal();
    });
})();
</script>
</body>
</html>
