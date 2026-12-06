/**
 * Germina ESP32-C3 Hardware Demo Simulator (mock-sensor.js)
 *
 * PURPOSE:
 * Simulates the physical ESP32-C3 greenhouse node (GER-001) by posting realistic
 * La Trinidad / Tublay microclimate telemetry to the Laravel backend every
 * 5 minutes. This allows the student team to test threshold alerts, Telegram
 * notifications, and live dashboard updates without physical sensors attached.
 *
 * HOW TO RUN:
 *   1. npm install axios
 *   2. node mock-sensor.js
 */

const axios = require('axios');

const API_ENDPOINT = process.env.GERMINA_API_URL || 'http://localhost:8000/api/sensor-data';
const INTERVAL_MS = 5 * 60 * 1000; // 5 minutes (300,000 ms)

/**
 * Generate a random floating-point number between min and max.
 */
function randomFloat(min, max, decimals = 1) {
    const val = Math.random() * (max - min) + min;
    return Number(val.toFixed(decimals));
}

/**
 * Build a realistic Benguet greenhouse telemetry packet.
 * Includes a 20% probability of an afternoon humidity spike (87–92%) and a
 * 10% probability of high EC (> 1.50 mS/cm) so alert evaluation can be demoed.
 */
function generateBenguetReading() {
    const spikeHumidity = Math.random() < 0.20;
    const spikeEc = Math.random() < 0.10;

    return {
        nursery_id: 'la_trinidad_01',
        node_id: 'GER-001',
        temperature_c: randomFloat(18.0, 26.0, 1),
        humidity_pct: spikeHumidity ? randomFloat(87.0, 92.0, 1) : randomFloat(65.0, 84.5, 1),
        soil_moisture_pct: randomFloat(50.0, 80.0, 1),
        ec_ms_cm: spikeEc ? randomFloat(1.55, 1.95, 2) : randomFloat(0.30, 0.80, 2),
    };
}

/**
 * Send one POST packet to Laravel and print the result to the terminal.
 */
async function sendReading() {
    const payload = generateBenguetReading();
    const timestamp = new Date().toLocaleTimeString();

    try {
        const response = await axios.post(API_ENDPOINT, payload, {
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            timeout: 10000,
        });

        const alertStatus = response.data.alert_triggered
            ? `⚠️ ALERT TRIGGERED: ${response.data.alert_message}`
            : '✅ Normal';

        console.log(
            `[${timestamp}] Sent -> Temp: ${payload.temperature_c}°C | Humidity: ${payload.humidity_pct}% | Moisture: ${payload.soil_moisture_pct}% | EC: ${payload.ec_ms_cm} mS/cm | ${alertStatus}`
        );
    } catch (error) {
        console.error(`[${timestamp}] ❌ Failed to POST sensor data:`, error.message);
    }
}

console.log('🌱 Starting Germina ESP32-C3 Demo Simulator...');
console.log(`📡 Target API: ${API_ENDPOINT} (posting every 5 minutes)\n`);

// Send an immediate reading on startup so you don't have to wait 5 minutes during a demo
sendReading();

// Continue sending telemetry every 5 minutes
setInterval(sendReading, INTERVAL_MS);