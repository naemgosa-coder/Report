<?php
// ต้องตั้ง $nav_active เป็นไฟล์ของเมนูที่กำลังเปิดก่อน include
$nav_items = ($_SESSION['role'] ?? '') === 'admin' ? [
    'dashboard.php'      => ['ภาพรวม', 'M4 4h7v8H4zM13 4h7v5h-7zM13 11h7v9h-7zM4 14h7v6H4z'],
    'sales_products.php' => ['สินค้า', 'M12 3l8 4.5v9L12 21l-8-4.5v-9zM4 7.5l8 4.5 8-4.5M12 12v9'],
    'retrospect.php'     => ['เปรียบเทียบปี', 'M5 20V10M10 20V4M15 20v-7M20 20V8'],
    'manage_sales.php'   => ['พนักงานและยอดขาย', 'M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM3 20c0-3.5 2.5-6 6-6s6 2.5 6 6M16 4.5a3.5 3.5 0 0 1 0 6.5M18 14.5c2 .8 3 2.8 3 5.5'],
] : [
    'employee_dashboard.php' => ['แดชบอร์ด', 'M4 4h7v8H4zM13 4h7v5h-7zM13 11h7v9h-7zM4 14h7v6H4z'],
    'view_sales.php'         => ['ดูยอดขายของคุณ', 'M5 20V10M10 20V4M15 20v-7M20 20V8'],
];
$nav_icon = fn($d) => '<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="' . $d . '"></path></svg>';
?>
<header class="top"><div>
<div class="brand">Martha Group <span>Sales</span></div>
<nav class="tn" aria-label="เมนูหลัก">
<?php foreach ($nav_items as $nav_file => [$nav_label, $nav_path]): ?>
<a class="nb" href="<?= $nav_file ?>"<?= $nav_file === $nav_active ? ' aria-current="page"' : '' ?>><?= $nav_icon($nav_path) . $nav_label ?></a>
<?php endforeach; ?>
</nav>
<div style="margin-left:auto;display:flex;gap:4px">
<button type="button" class="nb" id="themeBtn" aria-label="ใช้ธีมมืด"><?= $nav_icon('M20 14.5A8.5 8.5 0 0 1 9.5 4 8.5 8.5 0 1 0 20 14.5z') ?><span class="tl">ใช้ธีมมืด</span></button>
<a class="nb" href="logout.php" aria-label="ออกจากระบบ"><?= $nav_icon('M14 4h5v16h-5M4 12h11M11 8l4 4-4 4') ?><span class="tl">ออกจากระบบ</span></a>
</div>
<script>
(() => {
    const root = document.documentElement, btn = document.getElementById('themeBtn');
    const label = () => {
        const text = root.dataset.theme === 'dark' ? 'ใช้ธีมสว่าง' : 'ใช้ธีมมืด';
        btn.setAttribute('aria-label', text);
        btn.querySelector('.tl').textContent = text;
    };
    btn.addEventListener('click', () => {
        const dark = root.dataset.theme !== 'dark';
        if (dark) root.dataset.theme = 'dark'; else delete root.dataset.theme;
        try { localStorage.setItem('theme', dark ? 'dark' : 'light'); } catch (e) {}
        label();
    });
    label();
})();
</script>
</div></header>
