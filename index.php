<?php
require 'partials/auth.php';
require 'db.php';

$username = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if ($username === '' || $password === '') {
        $error = 'กรอกชื่อผู้ใช้และรหัสผ่านก่อนเข้าสู่ระบบ';
    } else {
        $stmt = $conn->prepare("SELECT id, username, password, role FROM users WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();

        // ไม่พบชื่อก็ตรวจกับ hash หลอก เวลาตอบจะได้ไม่บอกว่ามีชื่อนี้อยู่หรือไม่
        $stored = $user['password'] ?? '$2y$10$abcdefghijklmnopqrstuuqkoaYwrTlJUlW3kJCFG4RvqtOBC/4iK';
        if (check_password($password, $stored) && $user) {
            upgrade_password($conn, $user['id'], $password, $stored);
            session_regenerate_id(true);
            $_SESSION = [
                'user_id' => $user['id'],
                'username' => $user['username'],
                'role' => $user['role'],
            ];
            header('Location: ' . ($user['role'] === 'admin' ? 'dashboard.php' : 'employee_dashboard.php'));
            exit();
        }
        $error = 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง';
    }
}
$icon = fn($d) => '<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="' . $d . '"></path></svg>';
$page_title = 'เข้าสู่ระบบ';
?>
<!DOCTYPE html>
<html lang="th">
<head>
<?php include 'partials/head.php'; ?>
<meta name="description" content="ระบบจัดการยอดขาย Martha Group.">
<style>
body{display:flex;flex-wrap:wrap;background:var(--card)}
.lp{flex:1 1 520px;box-sizing:border-box;padding:48px 56px 0;background:var(--pn);display:flex;flex-direction:column;justify-content:space-between;gap:32px;overflow:hidden}
.lp p{margin:0}.lh{font-size:44px;font-weight:700;line-height:1.35;max-width:520px}
main{flex:1 1 400px;max-width:none;margin:0;padding:32px 24px;gap:32px}
.box{flex:1;display:flex;flex-direction:column;justify-content:center;gap:28px;width:100%;max-width:400px;margin:0 auto}
.txt{align-self:flex-end;min-height:44px;padding:0 14px;border:0;border-radius:10px;background:transparent;color:var(--link);font-weight:500;cursor:pointer}
.logo{align-self:flex-start;display:block;box-sizing:border-box;width:200px;height:60px;object-fit:contain;object-position:left}
[data-theme="dark"] .logo{padding:6px 10px;border-radius:10px;background:#fff;object-position:center}
.box form{display:flex;flex-direction:column;gap:20px;padding:0!important}
.in{display:flex;flex-direction:column;gap:8px}.in label{font-weight:500}
.in>div{position:relative}.in svg{position:absolute;left:16px;top:17px;color:var(--mut);pointer-events:none}
.in input{width:100%;box-sizing:border-box;min-height:54px;padding:0 16px 0 48px;border:1px solid var(--line2);border-radius:12px;background:var(--card);color:var(--ink)}
#password{padding-right:84px}
#eye{position:absolute;right:5px;top:5px;min-width:68px;height:44px;border:0;border-radius:8px;background:transparent;color:var(--link);font-weight:500;cursor:pointer}
.go{min-height:54px;border:0;border-radius:12px;background:var(--acc);color:#fff;font-size:17px;font-weight:600;cursor:pointer}
</style>
</head>
<body>
<div class="lp">
    <div><p style="font-size:20px;font-weight:700">Martha Group <span style="font-weight:500;color:var(--mut)">Sales</span></p>
    <p class="lh" style="margin-top:72px">ยอดขายของทุกคน ทุกเดือน <span style="display:inline-block">ดูได้ในที่เดียว</span></p></div>
    <?php // ภาพตกแต่ง ไม่ใช่ยอดขายจริง ?>
    <svg class="la" aria-hidden="true" viewBox="0 0 760 460" style="display:block;width:100%;max-width:760px;height:auto"><path d="M20 460V324q0 -14 14 -14h44q14 0 14 14V460z" fill="#BEEEA3"></path><path d="M112 460V264q0 -14 14 -14h44q14 0 14 14V460z" fill="#A3F0EA"></path><path d="M204 460V294q0 -14 14 -14h44q14 0 14 14V460z" fill="#A5A3F0"></path><path d="M296 460V209q0 -14 14 -14h44q14 0 14 14V460z" fill="#B7A3EC"></path><path d="M388 460V239q0 -14 14 -14h44q14 0 14 14V460z" fill="#A8D3FA"></path><path d="M480 460V144q0 -14 14 -14h44q14 0 14 14V460z" fill="#FDC6B5"></path><path d="M572 460V174q0 -14 14 -14h44q14 0 14 14V460z" fill="#F0A3A3"></path><path d="M664 460V89q0 -14 14 -14h44q14 0 14 14V460z" fill="#F7DFA0"></path><path d="M56 268C102 268 102 208 148 208C194 208 194 238 240 238C286 238 286 153 332 153C378 153 378 183 424 183C470 183 470 88 516 88C562 88 562 118 608 118C654 118 654 33 700 33" fill="none" stroke="#7C5CE6" stroke-width="6" stroke-linecap="round"></path><circle cx="700" cy="33" r="13" fill="#7C5CE6"></circle><circle cx="700" cy="33" r="6" fill="#FFFFFF"></circle></svg>
</div>
<main>
<button type="button" class="txt" id="themeBtn">ใช้ธีมมืด</button>
<div class="box">
    <img class="logo" src="https://martha-group.com/PIC/LogoMartha380px.png" alt="Martha Group">
    <div><h1 style="font-size:32px;line-height:1.3">เข้าสู่ระบบ</h1><p style="margin:6px 0 0;color:var(--mut)">ระบบจัดการยอดขาย</p></div>
    <form method="post" action="index.php" novalidate>
        <div class="in"><label for="username">ชื่อผู้ใช้</label><div><?= $icon('M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 20.500c.6-3.800 3.800-6 8-6s7.400 2.200 8 6') ?><input id="username" name="username" autocomplete="username" autocapitalize="none" value="<?= h($username) ?>" required></div></div>
        <div class="in"><label for="password">รหัสผ่าน</label><div><?= $icon('M6 11h12v9H6zM8.500 11V8a3.500 3.500 0 0 1 7 0v3') ?><input id="password" name="password" type="password" autocomplete="current-password" required><button type="button" id="eye" aria-controls="password">แสดง</button></div></div>
        <div role="alert" id="error" style="padding:12px 16px;border-radius:12px;background:var(--dnb);color:var(--dn);font-weight:500"<?= $error ? '' : ' hidden' ?>><?= h($error) ?></div>
        <button class="go">เข้าสู่ระบบ</button>
    </form>
    <p style="margin:0;color:var(--mut);font-size:15px">ลืมรหัสผ่าน ให้ติดต่อผู้ดูแลระบบ</p>
</div>
<p style="margin:0;text-align:center;color:var(--mut);font-size:14px">© <?= date('Y') ?> Martha Group</p>
</main>
<script src="js/theme.js?v=<?= filemtime('js/theme.js') ?>"></script>
<script>
(() => {
    const form = document.querySelector('form'), pw = form.elements.password, eye = document.getElementById('eye'), error = document.getElementById('error');
    eye.addEventListener('click', () => {
        pw.type = pw.type === 'password' ? 'text' : 'password';
        eye.textContent = pw.type === 'password' ? 'แสดง' : 'ซ่อน';
    });
    form.addEventListener('submit', e => {
        if (form.elements.username.value.trim() && pw.value) return;
        e.preventDefault();
        error.textContent = 'กรอกชื่อผู้ใช้และรหัสผ่านก่อนเข้าสู่ระบบ';
        error.hidden = false;
    });
})();
</script>
</body>
</html>
