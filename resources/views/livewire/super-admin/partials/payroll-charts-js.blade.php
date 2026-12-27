@include('livewire.super-admin.partials.dash-charts-js')
<script>
    (function () {
        const TEAL = '#0d9488', INK = '#111827';
        const short = v => v >= 1e7 ? (v / 1e7).toFixed(1) + 'Cr' : v >= 1e5 ? (v / 1e5).toFixed(1) + 'L' : v >= 1e3 ? (v / 1e3).toFixed(0) + 'k' : v;
        const inr = v => '₹' + Number(v).toLocaleString('en-IN');
        const tick = { color: '#9ca3af', font: { size: 11 } };
        const tip = { backgroundColor: INK, padding: 10, cornerRadius: 8 };
        const x = { grid: { display: false }, border: { display: false }, ticks: Object.assign({ maxRotation: 0, autoSkip: true }, tick) };
        const y = t => ({ beginAtZero: true, border: { display: false }, grid: { color: 'rgba(17,24,39,0.05)' }, ticks: Object.assign({ maxTicksLimit: 5 }, t, tick) });
        const bar = (label, data, color, more) => Object.assign({ label, data, backgroundColor: color, borderRadius: 5, borderSkipped: false, maxBarThickness: 10, categoryPercentage: .52, barPercentage: .9 }, more);
        const options = (yAxis, callbacks, xAxis) => ({ responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
            plugins: { legend: { display: false }, tooltip: Object.assign({}, tip, { callbacks: callbacks || {} }) }, scales: { x: xAxis || x, y: yAxis } });

        saCharts.define('payroll', {
            prMonths: p => ({ type: 'bar',
                data: { labels: p.months.labels, datasets: [bar('Salary', p.months.salary, '#99e0d3'), bar('Paid', p.months.paid, TEAL)] },
                options: options(y({ callback: v => '₹' + short(v) }), { label: c => c.dataset.label + ' ' + inr(c.parsed.y) }) }),
            prDays: p => ({ type: 'bar',
                data: { labels: p.dayBars.labels, datasets: [bar('Paid', p.dayBars.data, TEAL)] },
                options: options(y({ callback: v => '₹' + short(v) }), {
                    title: i => i.length ? p.dayBars.full[i[0].dataIndex] : '', label: c => inr(c.parsed.y), afterBody: i => i.length ? p.dayBars.names[i[0].dataIndex] : [] }) }),
            prDaily: p => ({ type: 'bar',
                data: { labels: p.daily.labels, datasets: [['Present', 'present', TEAL], ['Half day', 'half_day', '#f59e0b'], ['Absent', 'absent', '#f87171'], ['Leave', 'leave', '#38bdf8']].map(s => bar(s[0], p.daily[s[1]], s[2], { borderRadius: 3 })) },
                options: options(Object.assign(y({ precision: 0 }), { stacked: true }), {}, Object.assign({ stacked: true }, x)) }),
            prPresent: p => ({ type: 'line',
                data: { labels: p.months.labels, datasets: [{ label: 'Present', data: p.months.present, borderColor: TEAL, backgroundColor: 'rgba(13,148,136,.12)', fill: true, tension: .35, borderWidth: 2, pointRadius: 3 }] },
                options: options(Object.assign(y({ callback: v => v + '%' }), { max: 100 }), { label: c => c.parsed.y + '% present' }) }),
        });
        saCharts.define('payout', {
            poMonths: p => ({ type: 'bar',
                data: { labels: p.labels, datasets: [bar('Salary', p.net, '#99e0d3'), bar('Paid', p.paid, TEAL)] },
                options: options(y({ callback: v => '₹' + short(v) }), { label: c => c.dataset.label + ' ' + inr(c.parsed.y) }) }),
        });
    })();
</script>
