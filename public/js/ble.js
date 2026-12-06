/**
 * Germina Web Bluetooth (BLE) Module (public/js/ble.js)
 *
 * Connects the smartphone PWA directly to the ESP32 (`GERMINA-GER-001`) over
 * Bluetooth Low Energy. Requires an HTTPS URL (provided by Cloudflare Tunnel)
 * and a Web Bluetooth-capable browser (Chrome or Edge on Android).
 */

const GERMINA_SERVICE_UUID = '4fafc201-1fb5-459e-8fcc-c5c9c331914b';
const GERMINA_CHAR_UUID    = 'beb5483e-36e1-4688-b7f5-ea07361b26a8';

let activeBleDevice = null;

/**
 * Open the browser's Bluetooth device picker, connect to GERMINA-GER-001,
 * read the initial sensor packet, and subscribe to live BLE notifications.
 *
 * @param {Function} onReading - Callback invoked with parsed sensor JSON
 * @param {Function} [onStatus] - Callback invoked with human-readable status text
 */
export async function connectGerminaBluetooth(onReading, onStatus = () => {}) {
    if (!('bluetooth' in navigator)) {
        throw new Error('Web Bluetooth requires Chrome on Android over HTTPS.');
    }

    onStatus('Scanning...');

    const device = await navigator.bluetooth.requestDevice({
        filters: [
            { services: [GERMINA_SERVICE_UUID] },
            { namePrefix: 'GERMINA' },
        ],
        optionalServices: [GERMINA_SERVICE_UUID],
    });

    activeBleDevice = device;

    device.addEventListener('gattserverdisconnected', () => {
        onStatus('Connect Bluetooth');
    });

    onStatus('Pairing...');
    const server = await device.gatt.connect();
    const service = await server.getPrimaryService(GERMINA_SERVICE_UUID);
    const characteristic = await service.getCharacteristic(GERMINA_CHAR_UUID);

    const decodeAndEmit = (dataView) => {
        const rawText = new TextDecoder('utf-8').decode(dataView);
        try {
            const parsed = JSON.parse(rawText);
            onReading(parsed);
        } catch (err) {
            console.warn('[Germina BLE] Could not parse JSON:', rawText, err);
        }
    };

    // 1. Read immediate sensor snapshot
    const initialData = await characteristic.readValue();
    decodeAndEmit(initialData);

    // 2. Listen for continuous live updates from the ESP32
    await characteristic.startNotifications();
    characteristic.addEventListener('characteristicvaluechanged', (event) => {
        decodeAndEmit(event.target.value);
    });

    onStatus(`BLE: ${device.name || 'GER-001'}`);
}

/**
 * Disconnect cleanly from the active BLE device if connected.
 */
export function disconnectGerminaBluetooth() {
    if (activeBleDevice && activeBleDevice.gatt.connected) {
        activeBleDevice.gatt.disconnect();
    }
}