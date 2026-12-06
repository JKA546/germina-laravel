/**
 * Germina Offline Support & localStorage Sync Module (public/js/offline.js)
 *
 * HOW SERVICE WORKERS & LOCALSTORAGE WORK TOGETHER:
 * 1. Service Worker (`sw.js`) caches the HTML/CSS/JS app shell so the farmer can
 *    open Germina inside a greenhouse even when cellular signal drops.
 * 2. `localStorage` is a synchronous key-value store (~5MB limit per origin)
 *    used here for two lightweight jobs:
 *    - Caching the latest sensor reading so the dashboard still displays numbers offline.
 *    - Queuing checklist step updates made while offline and flushing them to
 *      Laravel as soon as the browser fires the `online` event.
 */

import { updateChecklist } from './api.js';

const CACHE_KEY_LATEST_SENSOR = 'germina_cached_latest_sensor';
const CACHE_KEY_PENDING_CHECKLIST = 'germina_pending_checklist_queue';

/**
 * Register the PWA Service Worker (`/sw.js`) if supported by the browser.
 *
 * @returns {Promise<void>}
 */
export async function registerServiceWorker() {
    if (!('serviceWorker' in navigator)) {
        return;
    }

    try {
        await navigator.serviceWorker.register('/sw.js');
    } catch (error) {
        console.warn('[Germina Offline] Service Worker registration failed:', error);
    }
}

/**
 * Monitor browser online/offline transitions, toggle the offline banner,
 * and automatically sync queued checklist updates when connectivity returns.
 *
 * @param {Function} [onSyncComplete] - Optional callback invoked after offline queue syncs
 */
export function initConnectivityListeners(onSyncComplete) {
    const updateBanner = () => {
        const banner = document.getElementById('offline-banner');
        if (!banner) return;

        if (navigator.onLine) {
            banner.classList.add('hidden');
        } else {
            banner.classList.remove('hidden');
        }
    };

    // Set initial banner state on load
    updateBanner();

    window.addEventListener('online', async () => {
        updateBanner();
        const syncedCount = await syncPendingChecklistUpdates();
        if (syncedCount > 0 && typeof onSyncComplete === 'function') {
            onSyncComplete(syncedCount);
        }
    });

    window.addEventListener('offline', () => {
        updateBanner();
    });
}

/**
 * Save the latest fetched sensor payload + sync timestamp in localStorage.
 *
 * @param {object} payload - Response data from GET /api/sensor-data/latest
 */
export function cacheLatestSensorData(payload) {
    try {
        const record = {
            savedAt: Date.now(),
            payload,
        };
        localStorage.setItem(CACHE_KEY_LATEST_SENSOR, JSON.stringify(record));
    } catch (error) {
        console.warn('[Germina Offline] Failed to write sensor cache:', error);
    }
}

/**
 * Retrieve cached sensor readings from localStorage when offline or on fetch error.
 *
 * @returns {{savedAt: number, payload: object}|null}
 */
export function getCachedLatestSensorData() {
    try {
        const raw = localStorage.getItem(CACHE_KEY_LATEST_SENSOR);
        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
}

/**
 * Format how long ago data was synced (e.g., "Last synced: 2 minutes ago").
 *
 * @param {number|null} timestampMs - Epoch milliseconds when data was synced
 * @returns {string}
 */
export function getLastSyncedLabel(timestampMs) {
    if (!timestampMs) {
        return 'Last synced: Never';
    }

    const diffSeconds = Math.max(0, Math.floor((Date.now() - timestampMs) / 1000));
    if (diffSeconds < 60) {
        return 'Last synced: Just now';
    }

    const diffMinutes = Math.floor(diffSeconds / 60);
    if (diffMinutes < 60) {
        return `Last synced: ${diffMinutes} minute${diffMinutes === 1 ? '' : 's'} ago`;
    }

    const diffHours = Math.floor(diffMinutes / 60);
    return `Last synced: ${diffHours} hour${diffHours === 1 ? '' : 's'} ago`;
}

/**
 * Queue a checklist update in localStorage while offline.
 * Overwrites any older queued update for the same (batchId + step_number) pair
 * so only the final state is sent when reconnected.
 *
 * @param {number|string} batchId
 * @param {object} stepPayload
 */
export function queueOfflineChecklistUpdate(batchId, stepPayload) {
    const queue = getPendingChecklistQueue();
    const key = `${batchId}_${stepPayload.step_number}`;
    queue[key] = {
        batchId,
        stepPayload,
        queuedAt: Date.now(),
    };
    localStorage.setItem(CACHE_KEY_PENDING_CHECKLIST, JSON.stringify(queue));
}

/**
 * Read pending checklist updates from localStorage.
 *
 * @returns {Record<string, {batchId: number|string, stepPayload: object, queuedAt: number}>}
 */
function getPendingChecklistQueue() {
    try {
        const raw = localStorage.getItem(CACHE_KEY_PENDING_CHECKLIST);
        return raw ? JSON.parse(raw) : {};
    } catch {
        return {};
    }
}

/**
 * Flush all queued checklist updates to the Laravel backend when back online.
 *
 * @returns {Promise<number>} Number of successfully synced updates
 */
export async function syncPendingChecklistUpdates() {
    if (!navigator.onLine) {
        return 0;
    }

    const queue = getPendingChecklistQueue();
    const keys = Object.keys(queue);
    if (keys.length === 0) {
        return 0;
    }

    let syncedCount = 0;

    for (const key of keys) {
        const entry = queue[key];
        try {
            await updateChecklist(entry.batchId, entry.stepPayload);
            delete queue[key];
            syncedCount++;
        } catch (error) {
            console.warn(`[Germina Offline] Sync failed for ${key}, keeping in queue:`, error);
        }
    }

    localStorage.setItem(CACHE_KEY_PENDING_CHECKLIST, JSON.stringify(queue));
    return syncedCount;
}