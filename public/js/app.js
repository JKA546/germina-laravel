/**
 * Germina Main Application Controller (public/js/app.js)
 *
 * Detects which HTML screen is active (`data-page` attribute on <body>) and
 * orchestrates API requests, DOM rendering, offline caching, and user events.
 */

import {
    acknowledgeAlert,
    createBatch,
    fetchAlerts,
    fetchBatchDetails,
    fetchBatches,
    fetchLatestReadings,
    fetchSettings,
    sendTestAlert,
    updateChecklist,
    updateTelegramSettings,
    updateThresholds,
} from './api.js';
import { renderMicroclimateChart } from './charts.js';
import {
    cacheLatestSensorData,
    getCachedLatestSensorData,
    getLastSyncedLabel,
    initConnectivityListeners,
    queueOfflineChecklistUpdate,
    registerServiceWorker,
    syncPendingChecklistUpdates,
} from './offline.js';

/**
 * Bootstrap the active PWA page once the DOM is ready.
 */
document.addEventListener('DOMContentLoaded', async () => {
    await registerServiceWorker();

    const page = document.body.dataset.page;

    initConnectivityListeners((syncedCount) => {
        showToast(`Synced ${syncedCount} offline checklist update(s)!`);
        if (page === 'checklist') {
            initChecklist();
        }
    });

    // Attempt to flush any leftover offline checklist drafts on startup
    if (navigator.onLine) {
        await syncPendingChecklistUpdates();
    }

    switch (page) {
        case 'dashboard':
            await initDashboard();
            break;
        case 'batches':
            await initBatches();
            break;
        case 'checklist':
            await initChecklist();
            break;
        case 'alerts':
            await initAlerts();
            break;
    }
});

/* ==========================================================================
   1. DASHBOARD PAGE CONTROLLER (`index.html`)
   ========================================================================== */

/**
 * Fetches the latest sensor readings from the Laravel backend.
 *
 * Called on dashboard load and every 60 seconds thereafter.
 * Updates the DOM sensor cards and triggers the status banner
 * color change based on threshold comparison.
 *
 * If the request fails (offline or server error), falls back to
 * cached readings from localStorage.
 */
async function initDashboard() {
    const refreshDashboard = async () => {
        let sensorPayload = null;
        let syncedAt = null;

        try {
            const response = await fetchLatestReadings();
            sensorPayload = response.data;
            syncedAt = Date.now();
            cacheLatestSensorData(sensorPayload);
        } catch {
            const cached = getCachedLatestSensorData();
            if (cached) {
                sensorPayload = cached.payload;
                syncedAt = cached.savedAt;
            }
        }

        renderSensorCardsAndBanner(sensorPayload, syncedAt);
        await renderActiveBatchSummary();
        await renderMicroclimateChart('microclimate-chart', 7);
    };

    await refreshDashboard();

    // Auto-refresh telemetry every 60 seconds while the dashboard stays open
    setInterval(refreshDashboard, 60000);
}

/**
 * Populate the 4 sensor cards and update the color-coded status banner.
 *
 * @param {object|null} data - `{ reading, thresholds }`
 * @param {number|null} syncedAt - Epoch ms timestamp
 */
function renderSensorCardsAndBanner(data, syncedAt) {
    const syncEl = document.getElementById('last-synced');
    if (syncEl) {
        syncEl.textContent = getLastSyncedLabel(syncedAt);
    }

    const reading = data?.reading;
    const thresholds = data?.thresholds || {
        humidity_threshold_max: 85,
        temperature_threshold_max: 27,
        soil_moisture_threshold_min: 35,
        ec_threshold_max: 1.5,
    };

    if (!reading) {
        updateStatusBanner('amber', '⏳', 'Waiting for Sensor Data', 'Start mock-sensor.js or power on ESP32 node GER-001.');
        return;
    }

    document.getElementById('val-temperature').textContent = Number(reading.temperature_c).toFixed(1);
    document.getElementById('val-humidity').textContent = Number(reading.humidity_pct).toFixed(1);
    document.getElementById('val-moisture').textContent = Number(reading.soil_moisture_pct).toFixed(1);
    document.getElementById('val-ec').textContent = Number(reading.ec_ms_cm).toFixed(2);

    document.getElementById('target-temperature').textContent = `Target: < ${thresholds.temperature_threshold_max}°C`;
    document.getElementById('target-humidity').textContent = `Target: < ${thresholds.humidity_threshold_max}%`;
    document.getElementById('target-moisture').textContent = `Target: > ${thresholds.soil_moisture_threshold_min}%`;

    // Evaluate threshold breaches for visual card highlighting and status banner color
    const issues = [];
    let isCritical = false;

    const humidityHigh = reading.humidity_pct > thresholds.humidity_threshold_max;
    const tempHigh = reading.temperature_c > thresholds.temperature_threshold_max;
    const moistureLow = reading.soil_moisture_pct < thresholds.soil_moisture_threshold_min;
    const ecHigh = reading.ec_ms_cm > (thresholds.ec_threshold_max || 1.5);

    document.getElementById('card-humidity').classList.toggle('card-alert', humidityHigh);
    document.getElementById('card-temp').classList.toggle('card-alert', tempHigh);
    document.getElementById('card-moisture').classList.toggle('card-alert', moistureLow);
    document.getElementById('card-ec').classList.toggle('card-alert', ecHigh);

    if (humidityHigh) {
        issues.push(`Humidity at ${reading.humidity_pct}% — open side vents`);
        if (reading.humidity_pct >= thresholds.humidity_threshold_max + 7) isCritical = true;
    }
    if (tempHigh) {
        issues.push(`Temp at ${reading.temperature_c}°C — increase ventilation`);
        if (reading.temperature_c >= thresholds.temperature_threshold_max + 4) isCritical = true;
    }
    if (moistureLow) {
        issues.push(`Tray moisture low (${reading.soil_moisture_pct}%) — mist trays`);
    }
    if (ecHigh) {
        issues.push(`High EC (${reading.ec_ms_cm} mS/cm) — flush cocopeat`);
    }

    if (issues.length === 0) {
        updateStatusBanner(
            'green',
            '✅',
            'Optimal Microclimate',
            'Temperature, humidity, and tray moisture are within safe ranges for romaine seedlings.'
        );
    } else if (isCritical || issues.length >= 2) {
        updateStatusBanner('red', '🚨', 'Critical Nursery Attention Needed', issues.join(' • '));
    } else {
        updateStatusBanner('amber', '⚠️', 'Microclimate Warning', issues[0]);
    }
}

/**
 * Helper to switch status banner color class (.status-green / .status-amber / .status-red).
 */
function updateStatusBanner(level, icon, title, message) {
    const banner = document.getElementById('status-banner');
    if (!banner) return;

    banner.classList.remove('status-green', 'status-amber', 'status-red');
    banner.classList.add(`status-${level}`);

    document.getElementById('status-icon').textContent = icon;
    document.getElementById('status-title').textContent = title;
    document.getElementById('status-message').textContent = message;
}

/**
 * Fetch the primary active batch and render its summary card on the Dashboard.
 */
async function renderActiveBatchSummary() {
    const container = document.getElementById('active-batch-card');
    if (!container) return;

    try {
        const response = await fetchBatches();
        const batches = response.data || [];
        const activeBatch = batches.find((b) => b.status === 'active') || batches[0];

        if (!activeBatch) {
            container.innerHTML = `
                <p class="muted-text">No active seedling batches yet.</p>
                <a href="/batches.html" class="btn btn-primary btn-sm" style="margin-top: 10px;">+ Start First Batch</a>
            `;
            return;
        }

        container.innerHTML = `
            <div class="batch-card-top">
                <div>
                    <h4 class="batch-name">${escapeHtml(activeBatch.name)}</h4>
                    <span class="muted-text">${escapeHtml(activeBatch.variety)} • ${activeBatch.tray_count} Trays</span>
                </div>
                <span class="phase-badge">${escapeHtml(activeBatch.current_phase)}</span>
            </div>
            <div class="batch-meta">
                <span>📅 Day ${activeBatch.days_since_sowing} of 18</span>
                <span>🌱 Transplant in ${activeBatch.days_until_transplant}d (${formatDate(activeBatch.expected_transplant_date)})</span>
            </div>
            <div class="progress-label-row">
                <span>Media Prep Progress</span>
                <span>${activeBatch.progress_percentage}%</span>
            </div>
            <div class="progress-track track-light">
                <div class="progress-fill fill-green" style="width: ${activeBatch.progress_percentage}%;"></div>
            </div>
            <div style="margin-top: 12px;">
                <a href="/checklist.html?batch_id=${activeBatch.id}" class="btn btn-secondary btn-sm btn-full">
                    Open Cocopeat Prep Checklist →
                </a>
            </div>
        `;
    } catch {
        container.innerHTML = `<p class="muted-text">Unable to load active batch while offline.</p>`;
    }
}

/* ==========================================================================
   2. BATCHES PAGE CONTROLLER (`batches.html`)
   ========================================================================== */

/**
 * Load all seedling batches and wire up the "Create New Batch" modal form.
 */
async function initBatches() {
    const modal = document.getElementById('batch-modal');
    const openBtn = document.getElementById('btn-open-batch-modal');
    const closeBtn = document.getElementById('btn-close-batch-modal');
    const cancelBtn = document.getElementById('btn-cancel-batch');
    const form = document.getElementById('create-batch-form');
    const sowingDateInput = document.getElementById('batch-sowing-date');

    // Default sowing date to today
    if (sowingDateInput && !sowingDateInput.value) {
        sowingDateInput.value = new Date().toISOString().split('T')[0];
    }

    const openModal = () => modal.classList.remove('hidden');
    const closeModal = () => modal.classList.add('hidden');

    openBtn?.addEventListener('click', openModal);
    closeBtn?.addEventListener('click', closeModal);
    cancelBtn?.addEventListener('click', closeModal);

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const formData = new FormData(form);
        const payload = {
            name: String(formData.get('name')).trim(),
            variety: String(formData.get('variety')),
            tray_count: Number(formData.get('tray_count')),
            sowing_date: String(formData.get('sowing_date')),
        };

        try {
            await createBatch(payload);
            showToast(`Created ${payload.name} (${payload.variety})!`);
            form.reset();
            sowingDateInput.value = new Date().toISOString().split('T')[0];
            closeModal();
            await loadBatchesList();
        } catch (error) {
            showToast(`Error: ${error.message}`);
        }
    });

    await loadBatchesList();
}

/**
 * Fetch and render all batch cards into `#batches-list`.
 */
async function loadBatchesList() {
    const listContainer = document.getElementById('batches-list');
    if (!listContainer) return;

    try {
        const response = await fetchBatches();
        const batches = response.data || [];

        if (batches.length === 0) {
            listContainer.innerHTML = `
                <div class="card">
                    <p class="muted-text">No batches found. Tap "+ New Batch" to start tracking.</p>
                </div>
            `;
            return;
        }

        listContainer.innerHTML = batches.map((batch) => `
            <article class="batch-card status-${escapeHtml(batch.status)}">
                <div class="batch-card-top">
                    <div>
                        <h3 class="batch-name">${escapeHtml(batch.name)}</h3>
                        <span class="muted-text">${escapeHtml(batch.variety)} • ${batch.tray_count} Trays (${batch.tray_count * 200} cells)</span>
                    </div>
                    <span class="badge-pill">${escapeHtml(batch.status.toUpperCase())}</span>
                </div>

                <div class="batch-meta">
                    <span>Sown: ${formatDate(batch.sowing_date)}</span>
                    <span>Transplant: ${formatDate(batch.expected_transplant_date)}</span>
                    <span>Day ${batch.days_since_sowing} (${batch.days_until_transplant}d left)</span>
                </div>

                <div class="phase-badge">${escapeHtml(batch.current_phase)}</div>

                <div class="progress-label-row">
                    <span>Media Prep Checklist</span>
                    <span>${batch.progress_percentage}%</span>
                </div>
                <div class="progress-track track-light">
                    <div class="progress-fill fill-green" style="width: ${batch.progress_percentage}%;"></div>
                </div>

                <div style="margin-top: 12px;">
                    <a href="/checklist.html?batch_id=${batch.id}" class="btn btn-secondary btn-sm btn-full">
                        View Media Checklist →
                    </a>
                </div>
            </article>
        `).join('');
    } catch {
        listContainer.innerHTML = `<div class="card"><p class="muted-text">Could not load batches.</p></div>`;
    }
}

/* ==========================================================================
   3. MEDIA PREPARATION CHECKLIST CONTROLLER (`checklist.html`)
   ========================================================================== */

/**
 * Load the selected batch's 9 media preparation steps, render grouped sections,
 * and handle interactive completion, EC validation, notes saving, and offline queue.
 */
async function initChecklist() {
    const params = new URLSearchParams(window.location.search);
    let selectedBatchId = params.get('batch_id');

    try {
        const batchesRes = await fetchBatches();
        const batches = batchesRes.data || [];

        if (batches.length === 0) {
            document.getElementById('batch-info-pill').textContent = 'No Batches';
            return;
        }

        // Default to active batch if no batch_id query param was passed
        if (!selectedBatchId) {
            const active = batches.find((b) => b.status === 'active') || batches[0];
            selectedBatchId = active.id;
        }

        // Show dropdown switcher if operator has multiple batches
        const selectorWrapper = document.getElementById('batch-selector-wrapper');
        const selector = document.getElementById('checklist-batch-select');
        if (batches.length > 1 && selectorWrapper && selector) {
            selectorWrapper.classList.remove('hidden');
            selector.innerHTML = batches.map((b) => `
                <option value="${b.id}" ${String(b.id) === String(selectedBatchId) ? 'selected' : ''}>
                    ${escapeHtml(b.name)} — ${escapeHtml(b.variety)} (${b.progress_percentage}%)
                </option>
            `).join('');

            selector.addEventListener('change', async (e) => {
                await renderBatchChecklist(e.target.value);
            });
        }

        await renderBatchChecklist(selectedBatchId);
    } catch {
        showToast('Unable to load checklist from server.');
    }
}

/**
 * Fetch a single batch's checklist items and render them into Washing, Mixing, and Sowing groups.
 */
async function renderBatchChecklist(batchId) {
    const response = await fetchBatchDetails(batchId);
    const batch = response.data;
    if (!batch) return;

    document.getElementById('batch-info-pill').textContent = `${batch.name} · ${batch.variety}`;
    updateChecklistProgressUI(batch.checklist_items || []);

    const containers = {
        washing: document.getElementById('steps-washing'),
        mixing: document.getElementById('steps-mixing'),
        sowing: document.getElementById('steps-sowing'),
    };

    Object.values(containers).forEach((el) => {
        if (el) el.innerHTML = '';
    });

    (batch.checklist_items || []).forEach((item) => {
        const targetContainer = containers[item.category] || containers.washing;
        const card = document.createElement('div');
        card.className = `checklist-item-card ${item.completed ? 'completed' : ''}`;

        // Step 3 includes the mandatory Cocopeat EC (mS/cm) input box
        const ecFieldHtml = item.step_number === 3
            ? `
                <div class="ec-input-box">
                    <label for="ec-step-3" class="small-label" style="margin:0;">EC (mS/cm):</label>
                    <input type="number" step="0.01" min="0" max="15" id="ec-step-3"
                           value="${item.ec_reading ?? ''}" placeholder="e.g. 0.42">
                    <span class="muted-text">Target &lt; 0.50</span>
                </div>
              `
            : '';

        const completedStamp = item.completed && item.completed_at
            ? `<div class="step-timestamp">✓ Completed ${formatTimeAgo(item.completed_at)}</div>`
            : '';

        card.innerHTML = `
            <div class="checklist-row">
                <input type="checkbox" class="step-checkbox" id="step-chk-${item.step_number}" ${item.completed ? 'checked' : ''}>
                <div class="step-body">
                    <label for="step-chk-${item.step_number}" class="step-title">
                        Step ${item.step_number}: ${escapeHtml(item.step_name)}
                    </label>
                    ${completedStamp}
                    ${ecFieldHtml}
                    <textarea class="step-notes" placeholder="Add field notes (optional)..." rows="1">${escapeHtml(item.notes || '')}</textarea>
                </div>
            </div>
        `;

        const checkbox = card.querySelector('.step-checkbox');
        const notesInput = card.querySelector('.step-notes');
        const ecInput = card.querySelector('#ec-step-3');

        // Save when checkbox is toggled
        checkbox.addEventListener('change', async () => {
            const isChecked = checkbox.checked;
            const ecValue = ecInput && ecInput.value !== '' ? Number(ecInput.value) : null;

            // Enforce EC reading entry on Step 3 before checking off
            if (item.step_number === 3 && isChecked && (ecValue === null || Number.isNaN(ecValue))) {
                checkbox.checked = false;
                showToast('Enter the cocopeat EC reading (mS/cm) first!');
                ecInput?.focus();
                return;
            }

            const payload = {
                step_number: item.step_number,
                completed: isChecked,
                notes: notesInput.value.trim() || null,
                ...(item.step_number === 3 ? { ec_reading: ecValue } : {}),
            };

            await submitChecklistStep(batch.id, payload, card);
        });

        // Save notes automatically when user finishes typing (on blur)
        notesInput.addEventListener('blur', async () => {
            if ((notesInput.value.trim() || '') === (item.notes || '')) {
                return;
            }
            const ecValue = ecInput && ecInput.value !== '' ? Number(ecInput.value) : null;
            const payload = {
                step_number: item.step_number,
                completed: checkbox.checked,
                notes: notesInput.value.trim() || null,
                ...(item.step_number === 3 ? { ec_reading: ecValue } : {}),
            };
            await submitChecklistStep(batch.id, payload, card);
        });

        targetContainer.appendChild(card);
    });
}

/**
 * Send checklist update to Laravel or queue in localStorage if offline.
 */
async function submitChecklistStep(batchId, payload, cardElement) {
    cardElement.classList.toggle('completed', payload.completed);

    if (!navigator.onLine) {
        queueOfflineChecklistUpdate(batchId, payload);
        showToast('Saved offline — will sync automatically when connected.');
        return;
    }

    try {
        const res = await updateChecklist(batchId, payload);
        if (res.data?.alert) {
            showToast(res.data.alert.message);
        } else {
            showToast(`Step ${payload.step_number} saved.`);
        }
        await renderBatchChecklist(batchId);
    } catch {
        queueOfflineChecklistUpdate(batchId, payload);
        showToast('Connection unstable — queued checklist update offline.');
    }
}

/**
 * Update the top progress bar on `checklist.html`.
 */
function updateChecklistProgressUI(items) {
    const total = items.length || 9;
    const done = items.filter((i) => i.completed).length;
    const pct = Math.round((done / total) * 100);

    document.getElementById('checklist-progress-text').textContent = `${done} / ${total} Steps Completed`;
    document.getElementById('checklist-progress-pct').textContent = `${pct}%`;
    document.getElementById('checklist-progress-bar').style.width = `${pct}%`;
}

/* ==========================================================================
   4. ALERTS & SETTINGS CONTROLLER (`alerts.html`)
   ========================================================================== */

/**
 * Load alert history, populate threshold & Telegram settings forms, and wire handlers.
 */
async function initAlerts() {
    await loadAlertsHistory();
    await loadSettingsForms();

    // Thresholds Form Submit
    document.getElementById('thresholds-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const payload = {
            humidity_threshold_max: Number(document.getElementById('input-humidity-max').value),
            temperature_threshold_max: Number(document.getElementById('input-temp-max').value),
            soil_moisture_threshold_min: Number(document.getElementById('input-moisture-min').value),
        };

        try {
            await updateThresholds(payload);
            showToast('Microclimate alert thresholds saved!');
        } catch (error) {
            showToast(`Failed to save thresholds: ${error.message}`);
        }
    });

    // Telegram Configuration Form Submit
    document.getElementById('telegram-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const payload = {
            bot_token: document.getElementById('input-bot-token').value.trim(),
            chat_id: document.getElementById('input-chat-id').value.trim(),
            enabled: document.getElementById('toggle-telegram-channel').checked,
        };

        try {
            const res = await updateTelegramSettings(payload);
            showToast('Telegram Bot configuration saved!');
            if (res.data?.telegram_bot_token) {
                document.getElementById('input-bot-token').value = res.data.telegram_bot_token;
            }
        } catch (error) {
            showToast(`Telegram save error: ${error.message}`);
        }
    });

    // Telegram Channel Quick Toggle
    document.getElementById('toggle-telegram-channel')?.addEventListener('change', async (e) => {
        const enabled = e.target.checked;
        try {
            await updateTelegramSettings({
                bot_token: document.getElementById('input-bot-token').value.trim(),
                chat_id: document.getElementById('input-chat-id').value.trim(),
                enabled,
            });
            showToast(`Telegram alerts ${enabled ? 'enabled' : 'disabled'}.`);
        } catch (error) {
            showToast(`Error: ${error.message}`);
        }
    });

    // Send Test Alert Button
    document.getElementById('btn-test-alert')?.addEventListener('click', async () => {
        try {
            const res = await sendTestAlert('Hello from Germina! Your La Trinidad nursery Telegram alerts are working.');
            showToast(res.message || 'Test alert dispatched!');
            await loadAlertsHistory();
        } catch (error) {
            showToast(error.message);
        }
    });
}

/**
 * Fetch and render all nursery alerts with severity styling and Acknowledge buttons.
 */
async function loadAlertsHistory() {
    const container = document.getElementById('alerts-list');
    const badge = document.getElementById('unacked-badge');
    if (!container) return;

    try {
        const res = await fetchAlerts();
        const alerts = res.data || [];
        const unacked = res.meta?.unacknowledged_count ?? 0;

        if (badge) {
            badge.textContent = `${unacked} Unread`;
        }

        if (alerts.length === 0) {
            container.innerHTML = `<div class="card"><p class="muted-text">No alerts recorded yet.</p></div>`;
            return;
        }

        container.innerHTML = alerts.map((alert) => `
            <article class="alert-card severity-${escapeHtml(alert.severity)} ${alert.acknowledged ? 'acknowledged' : ''}">
                <div class="alert-card-top">
                    <span class="alert-type-tag">${escapeHtml(alert.alert_type.replace('_', ' '))}</span>
                    <span class="sync-timestamp">${formatTimeAgo(alert.triggered_at)}</span>
                </div>
                <p class="alert-message">${escapeHtml(alert.message)}</p>
                <div class="alert-footer">
                    <span class="muted-text">${alert.telegram_sent ? '✈️ Sent to Telegram' : '📱 In-app log'}</span>
                    ${
                        alert.acknowledged
                            ? '<span class="muted-text">✓ Acknowledged</span>'
                            : `<button type="button" class="btn btn-secondary btn-sm btn-ack" data-id="${alert.id}">Acknowledge</button>`
                    }
                </div>
            </article>
        `).join('');

        container.querySelectorAll('.btn-ack').forEach((btn) => {
            btn.addEventListener('click', async () => {
                try {
                    await acknowledgeAlert(btn.dataset.id);
                    showToast('Alert acknowledged.');
                    await loadAlertsHistory();
                } catch (error) {
                    showToast(`Error: ${error.message}`);
                }
            });
        });
    } catch {
        container.innerHTML = `<div class="card"><p class="muted-text">Unable to load alerts.</p></div>`;
    }
}

/**
 * Populate threshold and Telegram settings inputs from GET /api/settings.
 */
async function loadSettingsForms() {
    try {
        const res = await fetchSettings();
        const s = res.data;
        if (!s) return;

        document.getElementById('input-humidity-max').value = s.humidity_threshold_max;
        document.getElementById('input-temp-max').value = s.temperature_threshold_max;
        document.getElementById('input-moisture-min').value = s.soil_moisture_threshold_min;

        document.getElementById('toggle-telegram-channel').checked = Boolean(s.telegram_enabled);
        document.getElementById('input-chat-id').value = s.telegram_chat_id || '';

        if (s.telegram_bot_token) {
            document.getElementById('input-bot-token').value = s.telegram_bot_token;
            document.getElementById('token-status-hint').textContent = 'Token configured (masked for security).';
        }
    } catch {
        console.warn('[Germina] Could not load settings.');
    }
}

/* ==========================================================================
   5. SHARED UI & FORMATTING HELPERS
   ========================================================================== */

/**
 * Display a brief floating toast notification at the bottom of the screen.
 */
function showToast(message) {
    const toast = document.getElementById('toast');
    if (!toast) return;

    toast.textContent = message;
    toast.classList.remove('hidden');

    clearTimeout(window.__germinaToastTimer);
    window.__germinaToastTimer = setTimeout(() => {
        toast.classList.add('hidden');
    }, 3400);
}

/**
 * Format an ISO date string into a clean readable date (e.g., "Nov 14, 2026").
 */
function formatDate(dateStr) {
    if (!dateStr) return '--';
    const d = new Date(dateStr);
    if (Number.isNaN(d.getTime())) return dateStr;
    return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
}

/**
 * Convert an ISO timestamp into relative human time (e.g., "12m ago", "2h ago").
 */
function formatTimeAgo(isoString) {
    if (!isoString) return '';
    const diffSec = Math.max(0, Math.floor((Date.now() - new Date(isoString).getTime()) / 1000));
    if (diffSec < 60) return 'just now';
    const diffMin = Math.floor(diffSec / 60);
    if (diffMin < 60) return `${diffMin}m ago`;
    const diffHr = Math.floor(diffMin / 60);
    if (diffHr < 24) return `${diffHr}h ago`;
    return `${Math.floor(diffHr / 24)}d ago`;
}

/**
 * Escape HTML special characters before injecting database text into innerHTML.
 */
function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}