

import Alpine from 'alpinejs';

import '../img/logo-bps.png';
import '../img/laut-1.png';
import '../img/laut-2.png';
import '../img/laut-3.png';

window.Alpine = Alpine;

Alpine.data('sopTrendChart', (dataset = []) => ({
    mode: 'tahun',
    dataset: dataset,
    width: 900,
    height: 320,
    observer: null,
    year: dataset.length ? Math.max(...dataset.map((row) => row.year)) : new Date().getFullYear(),
    observeChart(element) {
        if (!element || typeof ResizeObserver === 'undefined') {
            return;
        }
        this.observer = new ResizeObserver((entries) => {
            const nextWidth = Math.round(entries[0].contentRect.width);
            if (nextWidth > 0 && nextWidth !== this.width) {
                this.width = nextWidth;
            }
        });
        this.observer.observe(element);
    },
    destroy() {
        if (this.observer) {
            this.observer.disconnect();
            this.observer = null;
        }
    },
    get series() {
        if (this.mode === 'tahun') {
            return this.dataset.map((row) => ({ label: String(row.year), value: row.total }));
        }
        const row = this.dataset.find((item) => item.year === this.year);
        const quarters = row ? row.quarters : [0, 0, 0, 0];
        return ['TW I', 'TW II', 'TW III', 'TW IV'].map((label, index) => ({
            label: label,
            value: quarters[index] || 0,
        }));
    },
    get maxValue() {
        return Math.max(1, ...this.series.map((item) => Number(item.value) || 0));
    },
    get chart() {
        const W = Math.max(360, Math.round(this.width || 780));
        const H = this.height || 320;
        const padL = 54;
        const padR = 26;
        const padT = 26;
        const padB = 48;
        const innerW = W - padL - padR;
        const innerH = H - padT - padB;
        const list = this.series;
        const n = list.length;
        const step = n > 1 ? innerW / (n - 1) : 0;
        const points = list.map((item, index) => {
            const x = padL + (n > 1 ? step * index : innerW / 2);
            const y = padT + innerH - innerH * ((Number(item.value) || 0) / this.maxValue);
            return { label: item.label, value: Number(item.value) || 0, x: x, y: y };
        });
        const baseY = padT + innerH;
        let line = '';
        if (points.length) {
            line = `M ${points[0].x} ${points[0].y}`;
            for (let i = 0; i < points.length - 1; i++) {
                const p0 = points[i - 1] || points[i];
                const p1 = points[i];
                const p2 = points[i + 1];
                const p3 = points[i + 2] || p2;
                const c1x = p1.x + (p2.x - p0.x) / 6;
                const c1y = p1.y + (p2.y - p0.y) / 6;
                const c2x = p2.x - (p3.x - p1.x) / 6;
                const c2y = p2.y - (p3.y - p1.y) / 6;
                line += ` C ${c1x} ${c1y}, ${c2x} ${c2y}, ${p2.x} ${p2.y}`;
            }
        }
        const area = points.length
            ? `${line} L ${points[points.length - 1].x} ${baseY} L ${points[0].x} ${baseY} Z`
            : '';
        const ticks = [0, 0.25, 0.5, 0.75, 1].map((ratio) => ({
            value: Math.round(this.maxValue * ratio),
            y: padT + innerH - innerH * ratio,
        }));
        return { W, H, padL, padR, padT, padB, innerW, innerH, baseY, points, line, area, ticks };
    },
    get svg() {
        const chart = this.chart;
        const grid = chart.ticks
            .map(
                (tick) =>
                    `<line x1="${chart.padL}" x2="${chart.padL + chart.innerW}" y1="${tick.y}" y2="${tick.y}" stroke="#e2e8f0" stroke-width="1" />` +
                    `<text x="${chart.padL - 12}" y="${tick.y + 4}" text-anchor="end" font-size="11" fill="#94a3b8">${tick.value}</text>`
            )
            .join('');
        const dots = chart.points
            .map(
                (point) =>
                    `<circle cx="${point.x}" cy="${point.y}" r="5" fill="#ffffff" stroke="#2563eb" stroke-width="3" />` +
                    `<text x="${point.x}" y="${chart.baseY + 24}" text-anchor="middle" font-size="12" fill="#64748b">${point.label}</text>` +
                    `<text x="${point.x}" y="${point.y - 16}" text-anchor="middle" font-size="12" font-weight="700" fill="#1e293b">${point.value}</text>`
            )
            .join('');
        return (
            `<svg viewBox="0 0 ${chart.W} ${chart.H}" class="block w-full">` +
            `<defs><linearGradient id="soperaTrendFill" x1="0" y1="0" x2="0" y2="1">` +
            `<stop offset="0%" stop-color="#2563eb" stop-opacity="0.26" />` +
            `<stop offset="100%" stop-color="#2563eb" stop-opacity="0" />` +
            `</linearGradient></defs>` +
            grid +
            `<path d="${chart.area}" fill="url(#soperaTrendFill)" />` +
            `<path d="${chart.line}" fill="none" stroke="#2563eb" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />` +
            dots +
            `</svg>`
        );
    },
}));

Alpine.start();
