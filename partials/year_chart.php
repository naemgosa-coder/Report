<?php // กราฟเส้นเทียบทุกปี ต้องตั้ง $by_year (จาก employee_months) ก่อน include ?>
<style>
.plot{position:relative;height:300px}.big .plot{height:60vh}
.plot button{flex:1 1 0;min-width:0;padding:0;border:0;background:transparent;cursor:pointer}
.yl span{position:absolute;right:0;transform:translateY(50%)}
.grid{position:absolute;left:0;right:0;height:1px;background:var(--line)}
.dot{position:absolute;width:10px;height:10px;margin:0 0 -7px -7px;border:2px solid var(--card);border-radius:50%;pointer-events:none}
.xl div{flex:1 1 0;min-width:0;text-align:center;font-size:13px;color:var(--mut);white-space:nowrap}
.key{display:flex;align-items:center;gap:7px}.key i{width:14px;height:3px;border-radius:2px}
#yearPick label{display:flex;align-items:center;gap:8px;min-height:44px;box-sizing:border-box;padding:0 14px;border:1px solid var(--line2);border-radius:8px;cursor:pointer}
#yearPick input{width:20px;height:20px;margin:0}
@media (max-width:640px){.xl.m12 div:nth-child(even){visibility:hidden}}
</style>
<section class="card" id="timeCard">
    <div class="hd">
        <div><h2>ยอดขายตามช่วงเวลา</h2><div class="sub">ล้านบาท ชี้หรือแตะที่กราฟเพื่อดูยอด</div></div>
        <div style="display:flex;flex-wrap:wrap;gap:10px">
            <div class="seg" id="period"><button type="button" aria-pressed="true">รายเดือน</button><button type="button" aria-pressed="false">รายไตรมาส</button></div>
            <button type="button" class="btn" id="expand">ขยาย</button>
        </div>
    </div>
    <div id="yearPick" role="group" aria-label="เลือกปีที่แสดง" class="num" style="display:flex;flex-wrap:wrap;gap:8px">
    <?php foreach (array_keys($by_year) as $i => $y): ?>
        <label><input type="checkbox" value="<?= $y ?>" style="accent-color:<?= year_color($i) ?>" checked><b style="font-weight:600"><?= $y ?></b><span><?= number_format(array_sum($by_year[$y]), 2) ?> บาท</span></label>
    <?php endforeach; ?>
    </div>
    <div aria-live="polite" id="readout" class="num" style="display:flex;flex-wrap:wrap;gap:4px 18px;min-height:24px;font-size:15px"></div>
    <div style="display:flex;gap:10px">
        <div class="plot yl" id="yl" style="flex:none;width:46px;white-space:nowrap;font-size:13px;color:var(--mut)"></div>
        <div style="flex:1;min-width:0">
            <div class="plot" style="border-bottom:1px solid var(--line2)">
                <div class="grid" style="top:0"></div><div class="grid" style="top:50%"></div>
                <svg id="lines" role="img" aria-label="ยอดขายเทียบทุกปี" viewBox="0 0 100 100" preserveAspectRatio="none" style="position:absolute;inset:0;width:100%;height:100%"></svg>
                <div id="hits" style="position:absolute;inset:0;display:flex"></div>
                <div id="cursor" style="position:absolute;top:0;bottom:0;width:1px;background:var(--line2);pointer-events:none"></div>
                <div id="dots"></div>
            </div>
            <div class="xl" id="xl" style="display:flex;margin-top:8px"></div>
        </div>
    </div>
</section>
<script src="js/charts.js?v=<?= filemtime(__DIR__ . '/../js/charts.js') ?>"></script>
<script>
(() => {
    const all = <?= json_encode(array_map(fn($y, $i) => ['year' => $y, 'color' => year_color($i), 'months' => (object) $by_year[$y]], array_keys($by_year), array_keys(array_keys($by_year)))) ?>
        .map(y => ({ ...y, months: toList(y.months) }));
    const boxes = [...$('yearPick').querySelectorAll('input')];
    let quarterly = false, shown, names, top;

    function pick(i) {
        // ไตรมาสที่ไม่ครบ 3 เดือน ต้องบอกว่ารวมเดือนไหน
        const partial = y => {
            const have = quarterly ? quarterMonths(y.months, i) : [];
            return have.length && have.length < 3 ? ` (ยังไม่ครบ: เฉพาะ ${have.join(' ')})` : '';
        };
        const x = (i + 0.5) / names.length * 100;
        $('readout').innerHTML = shown.length
            ? `<strong style="font-weight:600;min-width:40px">${names[i]}</strong>` + shown.map(y => `<span class="key"><i style="background:${y.color}"></i>${y.year}: ${fmt(y.values[i])}${partial(y)}</span>`).join('')
            : 'เลือกอย่างน้อยหนึ่งปีเพื่อดูกราฟ';
        $('cursor').hidden = !shown.length;
        $('cursor').style.left = x + '%';
        $('dots').innerHTML = shown.filter(y => y.values[i] !== null)
            .map(y => `<div class="dot" style="left:${x}%;bottom:${y.values[i] / top * 100}%;background:${y.color}"></div>`).join('');
    }

    function draw() {
        names = quarterly ? QUARTERS : MONTHS;
        shown = all.filter((_, i) => boxes[i].checked).map(y => ({ ...y, values: quarterly ? quarters(y.months) : y.months }));
        top = niceTop(Math.max(0, ...shown.flatMap(y => y.values)));
        $('yl').innerHTML = [0, 0.5, 1].map(k => `<span style="bottom:${k * 100}%">${axis(top * k)}</span>`).join('');
        $('lines').innerHTML = [...shown].reverse().map(y => paths(y.values, top, y.color, 0.07)).join('');
        $('xl').className = quarterly ? 'xl' : 'xl m12';
        $('xl').innerHTML = names.map(n => `<div>${n}</div>`).join('');
        $('hits').replaceChildren(...names.map((n, i) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.setAttribute('aria-label', n + shown.map(y => ` ${y.year} ${fmt(y.values[i])}`).join(''));
            ['mouseenter', 'focus', 'click'].forEach(ev => b.addEventListener(ev, () => pick(i)));
            return b;
        }));
        const newest = shown[0]?.values ?? [];
        pick(Math.max(0, newest.indexOf(Math.max(...newest))));
    }

    $('yearPick').addEventListener('change', draw);
    segmented($('period'), i => { quarterly = i === 1; draw(); });
    expandable($('timeCard'), $('expand'));
    draw();
})();
</script>
