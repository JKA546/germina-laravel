/**
 * Germina Chart.js Visualization Module (public/js/charts.js)
 *
 * Renders the 7-day microclimate trend graph on the Dashboard screen (`index.html`),
 * plotting Relative Humidity (%) in blue and Air Temperature (°C) in red so
 * nursery operators can spot afternoon fog spikes at a glance.
 */

import { fetchHistory } from './api.js';

// Keep a module-scoped reference so we can destroy the existing chart before re-rendering
let trendChartInstance = null;

/**
 * Fetch 7-day sensor history from Laravel and render/update the Chart.js line chart.
 *
 * @param {string} [canvasId='microclimate-chart'] - Target <canvas> element ID
 * @param {number} [days=7] - Trailing day window
 * @returns {Promise<void>}
 */
export async function renderMicroclimateChart(canvasId = 'microclimate-chart', days = 7) {
    const canvas = document.getElementById(canvasId);
    if (!canvas || typeof window.Chart === 'undefined') {
        return;
    }

    try {
        const response = await fetchHistory(days);
        const historyData = response.data || {};
        const labels = historyData.labels || [];
        const humiditySeries = historyData.humidity || [];
        const temperatureSeries = historyData.temperature || [];

        // Chart.js throws an error if a new chart is attached to a canvas that
        // already owns an active instance. Destroy the old chart on data refresh.
        if (trendChartInstance) {
            trendChartInstance.destroy();
            trendChartInstance = null;
        }

        const ctx = canvas.getContext('2d');

        trendChartInstance = new window.Chart(ctx, {
            type: 'line',
            data: {
                labels,
                datasets: [
                    {
                        label: 'Humidity (%)',
                        data: humiditySeries,
                        borderColor: '#1976d2',
                        backgroundColor: 'rgba(25, 118, 210, 0.12)',
                        borderWidth: 2,
                        tension: 0.35,
                        pointRadius: 2,
                        fill: true,
                    },
                    {
                        label: 'Temperature (°C)',
                        data: temperatureSeries,
                        borderColor: '#e53935',
                        backgroundColor: 'rgba(229, 57, 53, 0.08)',
                        borderWidth: 2,
                        tension: 0.35,
                        pointRadius: 2,
                        fill: false,
                    },
                ],
            },
            options: {
                // Responsive sizing ensures the chart fits cleanly on 360px mobile screens
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    mode: 'index',
                    intersect: false,
                },
                plugins: {
                    legend: {
                        position: 'top',
                        labels: {
                            boxWidth: 12,
                            font: { size: 11, weight: '600' },
                        },
                    },
                },
                scales: {
                    x: {
                        ticks: {
                            maxTicksLimit: 7,
                            font: { size: 10 },
                        },
                        grid: { display: false },
                    },
                    y: {
                        beginAtZero: false,
                        ticks: { font: { size: 10 } },
                    },
                },
            },
        });
    } catch (error) {
        console.warn('[Germina Charts] Unable to load 7-day trend chart:', error.message);
    }
}