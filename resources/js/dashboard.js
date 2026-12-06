import { ArcElement, BarController, BarElement, CategoryScale, Chart, DoughnutController, Legend, LinearScale, Tooltip } from 'chart.js';

Chart.register(ArcElement, BarController, BarElement, CategoryScale, DoughnutController, Legend, LinearScale, Tooltip);

const source = document.getElementById('chart-data');

if (source) {
    const data = JSON.parse(source.textContent);
    const money = (value) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value);

    Chart.defaults.color = '#94a3b8';
    Chart.defaults.font.family = "'Instrument Sans', sans-serif";
    Chart.defaults.animation.duration = 900;
    Chart.defaults.animation.easing = 'easeOutQuart';
    Object.assign(Chart.defaults.plugins.tooltip, {
        backgroundColor: 'rgba(12, 15, 24, 0.95)',
        borderColor: 'rgba(255, 255, 255, 0.1)',
        borderWidth: 1,
        padding: 12,
        cornerRadius: 12,
        titleColor: '#ffffff',
        bodyColor: '#cbd5e1',
        boxPadding: 6,
        usePointStyle: true,
    });

    const gradient = (top, bottom) => ({ chart }) => {
        if (!chart.chartArea) {
            return top;
        }

        const fill = chart.ctx.createLinearGradient(0, chart.chartArea.bottom, 0, chart.chartArea.top);
        fill.addColorStop(0, bottom);
        fill.addColorStop(1, top);

        return fill;
    };

    const bars = (id, labels, datasets) => {
        const canvas = document.getElementById(id);

        if (!canvas) {
            return;
        }

        new Chart(canvas, {
            type: 'bar',
            data: {
                labels,
                datasets: datasets.map((set) => ({ borderRadius: 10, borderSkipped: 'bottom', maxBarThickness: 44, categoryPercentage: 0.7, barPercentage: 0.85, ...set })),
            },
            options: {
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: datasets.length > 1, align: 'end', labels: { usePointStyle: true, pointStyle: 'circle', boxWidth: 8, boxHeight: 8, padding: 18, color: '#cbd5e1' } },
                    tooltip: { callbacks: { label: (item) => ` ${item.dataset.label}: ${money(item.raw)}` } },
                },
                scales: {
                    x: { grid: { display: false }, border: { display: false }, ticks: { padding: 8 } },
                    y: {
                        beginAtZero: true,
                        border: { display: false, dash: [4, 6] },
                        grid: { color: 'rgba(255, 255, 255, 0.06)' },
                        ticks: { callback: money, padding: 10, maxTicksLimit: 6 },
                    },
                },
            },
        });
    };

    bars('weeks-chart', data.weeks.map((_, index) => `Semana ${index + 1}`), [
        { label: 'Gasto', data: data.weeks, backgroundColor: gradient('#5aa9ff', 'rgba(57, 135, 229, 0.35)'), hoverBackgroundColor: gradient('#8cc4ff', 'rgba(57, 135, 229, 0.3)') },
    ]);

    bars('months-chart', data.months.labels, [
        { label: 'Ingresos', data: data.months.income, backgroundColor: gradient('#5aa9ff', 'rgba(57, 135, 229, 0.55)'), pointStyle: 'circle' },
        { label: 'Gastos', data: data.months.expenses, backgroundColor: gradient('#f0703a', 'rgba(217, 89, 38, 0.45)'), pointStyle: 'circle' },
    ]);

    const categories = document.getElementById('categories-chart');

    if (categories) {
        new Chart(categories, {
            type: 'doughnut',
            data: {
                labels: data.categories.labels,
                datasets: [{ data: data.categories.values, backgroundColor: data.categories.colors, borderWidth: 0, borderRadius: 6, spacing: 3, hoverOffset: 10 }],
            },
            options: {
                maintainAspectRatio: false,
                cutout: '72%',
                layout: { padding: 10 },
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: (item) => ` ${money(item.raw)}` } },
                },
            },
        });
    }
}

const rows = [...document.querySelectorAll('[data-movement]')];
const search = document.getElementById('filter-search');
const category = document.getElementById('filter-category');
const card = document.getElementById('filter-card');

const filterMovements = () => {
    const term = search.value.trim().toLowerCase();
    let visible = 0;

    for (const row of rows) {
        const matches = row.dataset.merchant.toLowerCase().includes(term)
            && (!category.value || row.dataset.category === category.value)
            && (!card.value || row.dataset.card === card.value);

        row.hidden = !matches;
        visible += matches ? 1 : 0;
    }

    document.getElementById('movements-count').textContent = visible;
    document.getElementById('movements-empty').hidden = visible > 0 || rows.length === 0;
};

for (const control of [search, category, card]) {
    control?.addEventListener('input', filterMovements);
}
