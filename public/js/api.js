/**
 * Germina API Communication Layer (public/js/api.js)
 *
 * WHY CENTRALIZING API CALLS IS GOOD ARCHITECTURE:
 * Keeping all `fetch()` calls inside one module gives the team a single point
 * of change if route paths, headers, or error handling evolve. Every HTML page
 * imports clean domain functions (e.g., `fetchLatestReadings()`) rather than
 * scattering raw URL strings across UI event listeners.
 */

const API_BASE_URL = `${window.location.origin}/api`;

/**
 * Internal helper that wraps `fetch()` with JSON headers and consistent error handling.
 *
 * @param {string} path - API route relative to `/api` (e.g., '/batches')
 * @param {RequestInit} [options={}] - Fetch configuration (method, body, etc.)
 * @returns {Promise<any>} Parsed JSON response from Laravel
 */
async function request(path, options = {}) {
    const config = {
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            ...(options.headers || {}),
        },
        ...options,
    };

    try {
        const response = await fetch(`${API_BASE_URL}${path}`, config);
        const rawText = await response.text();

        let payload;
        try {
            payload = JSON.parse(rawText);
        } catch {
            throw new Error(`Server returned HTML instead of JSON (HTTP ${response.status}) for ${path}`);
        }

        if (!response.ok) {
            throw new Error(payload?.message || `HTTP ${response.status}`);
        }

        return payload;
    } catch (error) {
        console.error(`[Germina API Error] ${options.method || 'GET'} ${path}:`, error);
        throw error;
    }
}

/**
 * Fetch the latest greenhouse telemetry packet and active thresholds.
 * @returns {Promise<any>}
 */
export async function fetchLatestReadings() {
    return request('/sensor-data/latest');
}

/**
 * Fetch historical temperature & humidity data for Chart.js.
 * @param {number} [days=7] - Number of trailing days to fetch
 * @returns {Promise<any>}
 */
export async function fetchHistory(days = 7) {
    return request(`/sensor-data/history?days=${encodeURIComponent(days)}`);
}

/**
 * Fetch all seedling batches for the nursery.
 * @returns {Promise<any>}
 */
export async function fetchBatches() {
    return request('/batches');
}

/**
 * Fetch a single seedling batch along with its 9 ordered checklist items.
 * @param {number|string} batchId
 * @returns {Promise<any>}
 */
export async function fetchBatchDetails(batchId) {
    return request(`/batches/${encodeURIComponent(batchId)}`);
}

/**
 * Create a new romaine lettuce seedling batch.
 * @param {{name: string, variety: string, tray_count: number, sowing_date: string}} data
 * @returns {Promise<any>}
 */
export async function createBatch(data) {
    return request('/batches', {
        method: 'POST',
        body: JSON.stringify(data),
    });
}

/**
 * Update completion status, notes, or EC reading for a checklist step (1–9).
 * @param {number|string} batchId
 * @param {{step_number: number, completed: boolean, notes?: string|null, ec_reading?: number|null}} data
 * @returns {Promise<any>}
 */
export async function updateChecklist(batchId, data) {
    return request(`/batches/${encodeURIComponent(batchId)}/checklist`, {
        method: 'POST',
        body: JSON.stringify(data),
    });
}

/**
 * Fetch recent nursery alerts and unacknowledged count.
 * @returns {Promise<any>}
 */
export async function fetchAlerts() {
    return request('/alerts');
}

/**
 * Mark an alert as acknowledged by the farmer.
 * @param {number|string} alertId
 * @returns {Promise<any>}
 */
export async function acknowledgeAlert(alertId) {
    return request(`/alerts/${encodeURIComponent(alertId)}/acknowledge`, {
        method: 'POST',
    });
}

/**
 * Fetch nursery thresholds and masked Telegram configuration.
 * @returns {Promise<any>}
 */
export async function fetchSettings() {
    return request('/settings');
}

/**
 * Save Telegram Bot Token, Chat ID, and active status.
 * @param {{bot_token?: string, chat_id?: string, enabled: boolean}} data
 * @returns {Promise<any>}
 */
export async function updateTelegramSettings(data) {
    return request('/settings/telegram', {
        method: 'POST',
        body: JSON.stringify(data),
    });
}

/**
 * Save microclimate alert thresholds.
 * @param {{humidity_threshold_max: number, temperature_threshold_max: number, soil_moisture_threshold_min: number}} data
 * @returns {Promise<any>}
 */
export async function updateThresholds(data) {
    return request('/settings/thresholds', {
        method: 'POST',
        body: JSON.stringify(data),
    });
}

/**
 * Trigger a test Telegram alert to verify Bot configuration.
 * @param {string} message
 * @returns {Promise<any>}
 */
export async function sendTestAlert(message) {
    return request('/test-alert', {
        method: 'POST',
        body: JSON.stringify({ message }),
    });
}