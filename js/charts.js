// ฟังก์ชันกราฟที่ใช้ร่วมกันหลายหน้า: null = ไม่มีข้อมูล
const MONTHS = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
const QUARTERS = ['ไตรมาส 1', 'ไตรมาส 2', 'ไตรมาส 3', 'ไตรมาส 4'];
const $ = id => document.getElementById(id);
const toList = o => MONTHS.map((_, i) => o[i + 1] ?? null);
const fmt = v => v === null ? 'ไม่มีข้อมูล' : (v / 1e6).toFixed(2) + ' ล้าน';
const axis = v => v ? +(v / 1e6).toPrecision(3) + ' ล้าน' : '0';

const quarters = v => [0, 3, 6, 9].map(i => {
    const have = v.slice(i, i + 3).filter(x => x !== null);
    return have.length ? have.reduce((a, b) => a + b, 0) : null;
});
const quarterMonths = (v, q) => MONTHS.slice(q * 3, q * 3 + 3).filter((_, k) => v[q * 3 + k] !== null);

// แยกเส้นเป็นช่วงที่มีข้อมูลต่อเนื่องกัน ไม่ลากผ่านเดือนที่ไม่มีข้อมูล
const paths = (v, top, color, opacity) => {
    const runs = [];
    v.forEach((y, i) => {
        if (y === null) return;
        const p = [(i + 0.5) / v.length * 100, 100 - y / top * 100];
        if (i && v[i - 1] !== null) runs[runs.length - 1].push(p); else runs.push([p]);
    });
    return runs.map(r => {
        const line = r.length === 1 ? `M${r[0]} h0.01` : r.map((p, i) => {
            if (!i) return 'M' + p;
            const m = (r[i - 1][0] + p[0]) / 2;
            return `C${m} ${r[i - 1][1]} ${m} ${p[1]} ${p}`;
        }).join(' ');
        return `<path d="${line} L${r[r.length - 1][0]} 100 L${r[0][0]} 100 Z" fill="${color}" opacity="${opacity}"></path>` +
            `<path d="${line}" stroke="${color}" fill="none" stroke-width="2.5" stroke-linecap="round" vector-effect="non-scaling-stroke"></path>`;
    }).join('');
};

// กลุ่มปุ่มแบบเลือกได้หนึ่งอัน: เรียก onPick(ลำดับ, ปุ่ม)
const segmented = (group, onPick) => [...group.children].forEach((btn, i, all) => btn.addEventListener('click', () => {
    all.forEach(b => b.setAttribute('aria-pressed', b === btn));
    onPick(i, btn);
}));

const expandable = (card, btn) => {
    const set = on => {
        card.classList.toggle('big', on);
        btn.textContent = on ? 'ย่อ' : 'ขยาย';
        document.body.style.overflow = on ? 'hidden' : '';
    };
    btn.addEventListener('click', () => set(!card.classList.contains('big')));
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && card.classList.contains('big')) set(false); });
};

// เพดานแกนของกราฟแท่ง เช่น 9.99 ล้าน => 10 ล้าน
const niceTop = max => {
    const step = 10 ** Math.floor(Math.log10(Math.max(max, 1))) / 2;
    return Math.max(1, Math.ceil(max / step)) * step;
};

const esc = s => String(s).replace(/[&<>"']/g, c => `&#${c.charCodeAt(0)};`);
