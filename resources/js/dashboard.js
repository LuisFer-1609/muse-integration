import { ArcElement, BarController, BarElement, CategoryScale, Chart, DoughnutController, Legend, LinearScale, Tooltip } from 'chart.js';
import './github-qa';

Chart.register(ArcElement, BarController, BarElement, CategoryScale, DoughnutController, Legend, LinearScale, Tooltip);

const source = document.getElementById('chart-data');

if (source) {
    const data = JSON.parse(source.textContent);
    const money = (value) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value);

    Chart.defaults.color = '#64748b';
    Chart.defaults.font.family = "'Instrument Sans', ui-sans-serif, system-ui, sans-serif";
    Chart.defaults.font.size = 12;
    Chart.defaults.animation.duration = 450;
    Chart.defaults.animation.easing = 'easeOutCubic';
    Object.assign(Chart.defaults.plugins.tooltip, {
        backgroundColor: '#0f172a',
        borderColor: '#1e293b',
        borderWidth: 1,
        padding: 10,
        cornerRadius: 8,
        titleColor: '#f8fafc',
        bodyColor: '#e2e8f0',
        boxPadding: 5,
        usePointStyle: true,
    });

    const bars = (id, labels, datasets) => {
        const canvas = document.getElementById(id);

        if (!canvas) {
            return;
        }

        new Chart(canvas, {
            type: 'bar',
            data: {
                labels,
                datasets: datasets.map((set) => ({
                    borderRadius: 6,
                    borderSkipped: 'bottom',
                    maxBarThickness: 40,
                    categoryPercentage: 0.68,
                    barPercentage: 0.84,
                    ...set,
                })),
            },
            options: {
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: {
                        display: datasets.length > 1,
                        align: 'end',
                        labels: {
                            usePointStyle: true,
                            pointStyle: 'circle',
                            boxWidth: 8,
                            boxHeight: 8,
                            padding: 16,
                            color: '#334155',
                        },
                    },
                    tooltip: {
                        callbacks: {
                            label: (item) => ` ${item.dataset.label}: ${money(item.raw)}`,
                        },
                    },
                },
                scales: {
                    x: {
                        grid: { display: false },
                        border: { color: '#e2e8f0' },
                        ticks: { padding: 8, color: '#475569' },
                    },
                    y: {
                        beginAtZero: true,
                        border: { display: false },
                        grid: { color: '#f1f5f9' },
                        ticks: { callback: money, padding: 10, maxTicksLimit: 6, color: '#64748b' },
                    },
                },
            },
        });
    };

    bars('weeks-chart', data.weeks.map((_, index) => `Semana ${index + 1}`), [
        {
            label: 'Gasto',
            data: data.weeks,
            backgroundColor: '#2563eb',
            hoverBackgroundColor: '#1d4ed8',
        },
    ]);

    bars('months-chart', data.months.labels, [
        {
            label: 'Ingresos',
            data: data.months.income,
            backgroundColor: '#2563eb',
            hoverBackgroundColor: '#1d4ed8',
            pointStyle: 'circle',
        },
        {
            label: 'Gastos',
            data: data.months.expenses,
            backgroundColor: '#94a3b8',
            hoverBackgroundColor: '#64748b',
            pointStyle: 'circle',
        },
    ]);

    const categories = document.getElementById('categories-chart');

    if (categories) {
        new Chart(categories, {
            type: 'doughnut',
            data: {
                labels: data.categories.labels,
                datasets: [{
                    data: data.categories.values,
                    backgroundColor: data.categories.colors,
                    borderWidth: 2,
                    borderColor: '#ffffff',
                    hoverOffset: 6,
                }],
            },
            options: {
                maintainAspectRatio: false,
                cutout: '70%',
                layout: { padding: 8 },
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
