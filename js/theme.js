// ปุ่มสลับธีม (#themeBtn) จำค่าใน localStorage ส่วนการตั้งค่าก่อนวาดหน้าอยู่ใน partials/head.php
(() => {
    const root = document.documentElement, btn = document.getElementById('themeBtn');
    const label = () => {
        const text = root.dataset.theme === 'dark' ? 'ใช้ธีมสว่าง' : 'ใช้ธีมมืด';
        btn.setAttribute('aria-label', text);
        (btn.querySelector('.tl') || btn).textContent = text;
    };
    btn.addEventListener('click', () => {
        const dark = root.dataset.theme !== 'dark';
        if (dark) root.dataset.theme = 'dark'; else delete root.dataset.theme;
        try { localStorage.setItem('theme', dark ? 'dark' : 'light'); } catch (e) {}
        label();
    });
    label();
})();
