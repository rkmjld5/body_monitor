
<?php
/*
  BODY MONITOR - LIVE DASHBOARD
  Reads latest values from Render database through get_body_monitor.php.
*/
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Patient Body Monitor</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 20px;
    background: #0f172a;
    color: #e2e8f0;
    font-family: Arial, sans-serif;
}

.container {
    max-width: 950px;
    margin: auto;
}

h1 {
    text-align: center;
    color: #38bdf8;
    margin-bottom: 8px;
}

.subtitle {
    text-align: center;
    color: #94a3b8;
    margin-bottom: 28px;
}

.grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    gap: 16px;
}

.card {
    background: #1e293b;
    border-radius: 14px;
    padding: 22px 12px;
    text-align: center;
    box-shadow: 0 4px 12px rgba(0,0,0,0.3);
}

.label {
    color: #94a3b8;
    font-size: 13px;
    text-transform: uppercase;
    margin-bottom: 12px;
}

.value {
    font-size: 34px;
    font-weight: bold;
    color: #f8fafc;
}

.unit {
    color: #94a3b8;
    font-size: 13px;
    margin-top: 5px;
}

.status {
    text-align: center;
    margin-top: 25px;
    padding: 14px;
    border-radius: 12px;
    background: #334155;
}

.connected {
    background: #166534;
    color: #bbf7d0;
}

.disconnected {
    background: #7f1d1d;
    color: #fecaca;
}

.info {
    text-align: center;
    color: #94a3b8;
    font-size: 13px;
    margin-top: 20px;
    line-height: 1.8;
}

.error {
    text-align: center;
    color: #fca5a5;
    margin-top: 15px;
}

</style>
</head>

<body>

<div class="container">

    <h1>Patient Body Monitor</h1>

    <div class="subtitle">
        ESP8266 Live Sensor Monitoring
    </div>

    <div class="grid">

        <div class="card">
            <div class="label">Room Temperature</div>
            <div class="value" id="room">--</div>
            <div class="unit">°C</div>
        </div>

        <div class="card">
            <div class="label">Humidity</div>
            <div class="value" id="humidity">--</div>
            <div class="unit">%</div>
        </div>

        <div class="card">
            <div class="label">Heart Rate</div>
            <div class="value" id="bpm">--</div>
            <div class="unit">BPM</div>
        </div>

        <div class="card">
            <div class="label">SpO2</div>
            <div class="value" id="spo2">--</div>
            <div class="unit">%</div>
        </div>

        <div class="card">
            <div class="label">Body Temperature</div>
            <div class="value" id="body">--</div>
            <div class="unit">°C</div>
        </div>

    </div>

    <div id="finger" class="status disconnected">
        Finger: Not Detected
    </div>

    <div id="connection" class="status disconnected">
        Waiting for ESP8266 data...
    </div>

    <div class="info">
        Device ID: <strong id="device">--</strong><br>
        ESP8266 Local IP: <strong id="espip">--</strong><br>
        Last Database Update: <strong id="updated">--</strong><br>
        Dashboard refresh: Every 1.5 seconds
    </div>

    <div id="error" class="error"></div>

</div>

<script>
const READ_URL = "get_body_monitor.php";

function showValue(id, value, decimals) {
    const number = Number(value);

    document.getElementById(id).textContent =
        Number.isFinite(number) ? number.toFixed(decimals) : "--";
}

async function updateDashboard() {
    try {
        const response = await fetch(
            READ_URL + "?t=" + Date.now(),
            { cache: "no-store" }
        );

        if (!response.ok) {
            throw new Error("Server returned HTTP " + response.status);
        }

        const data = await response.json();

        if (!data.success) {
            throw new Error(data.message || "No data available");
        }

        showValue("room", data.room_temperature, 1);
        showValue("humidity", data.humidity, 1);
        showValue("bpm", data.bpm, 0);
        showValue("spo2", data.spo2, 0);
        showValue("body", data.body_temperature, 2);

        document.getElementById("device").textContent =
            data.device_id || "--";

        document.getElementById("espip").textContent =
            data.esp_ip || "Not received yet";

        document.getElementById("updated").textContent =
            data.updated_at || "--";

        const finger = document.getElementById("finger");

        if (Number(data.finger_detected) === 1) {
            finger.textContent = "Finger: Detected";
            finger.className = "status connected";
        } else {
            finger.textContent = "Finger: Not Detected";
            finger.className = "status disconnected";
        }

        const connection = document.getElementById("connection");

        connection.textContent = "Connected to Render database";
        connection.className = "status connected";

        document.getElementById("error").textContent = "";

    } catch (error) {
        const connection = document.getElementById("connection");

        connection.textContent = "Unable to receive latest data";
        connection.className = "status disconnected";

        document.getElementById("error").textContent =
            error.message;
    }
}

updateDashboard();
setInterval(updateDashboard, 1500);
</script>

</body>
</html>
