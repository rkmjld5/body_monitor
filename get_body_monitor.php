<?php
/*
============================================================
BODY MONITORING API
File: api_body_monitor.php

ESP8266 NodeMCU -> Render PHP API -> MySQL Database

API URL:
https://body-monitor.onrender.com/api_body_monitor.php

Device ID:
ESP32-01

API TOKEN:
Read from Render environment variable:
BODY_MONITOR_API_TOKEN

IMPORTANT:
The expected token is EspSwitch52026
(without the final E).

DHT11 and DS18B20 may be disconnected.
In that case, their readings can be sent as 0.
============================================================
*/

// ----------------------------------------------------------
// 1. RESPONSE HEADERS
// ----------------------------------------------------------

header("Content-Type: application/json; charset=UTF-8");
header("Cache-Control: no-store, no-cache, must-revalidate");

// ----------------------------------------------------------
// 2. COMMON JSON RESPONSE FUNCTION
// ----------------------------------------------------------

function sendResponse($success, $message, $extra = [], $httpCode = 200)
{
    http_response_code($httpCode);

    $response = array_merge(
        [
            "success" => $success,
            "message" => $message
        ],
        $extra
    );

    echo json_encode($response);
    exit;
}

// ----------------------------------------------------------
// 3. ACCEPT POST REQUESTS ONLY
// ----------------------------------------------------------

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    sendResponse(
        false,
        "Only POST requests are allowed.",
        [],
        405
    );
}

// ----------------------------------------------------------
// 4. API TOKEN VALIDATION
// ----------------------------------------------------------

$expectedToken = getenv("BODY_MONITOR_API_TOKEN");

$receivedToken = $_SERVER["HTTP_X_API_TOKEN"] ?? "";

// Remove accidental spaces or line breaks.
$expectedToken = trim((string)$expectedToken);
$receivedToken = trim((string)$receivedToken);

// Diagnostic information.
// Actual token is NEVER written to the log.

error_log("BODY API TOKEN CHECK:");
error_log("Expected token length: " . strlen($expectedToken));
error_log("Received token length: " . strlen($receivedToken));

$tokenMatch = (
    $expectedToken !== "" &&
    $receivedToken !== "" &&
    hash_equals($expectedToken, $receivedToken)
);

error_log("Token match: " . ($tokenMatch ? "YES" : "NO"));

if (!$tokenMatch) {
    sendResponse(
        false,
        "Invalid API token.",
        [],
        401
    );
}

// ----------------------------------------------------------
// 5. READ JSON DATA
// ----------------------------------------------------------

$rawInput = file_get_contents("php://input");

if ($rawInput === false || trim($rawInput) === "") {
    sendResponse(
        false,
        "Empty request body.",
        [],
        400
    );
}

$data = json_decode($rawInput, true);

if (!is_array($data)) {
    sendResponse(
        false,
        "Invalid JSON data.",
        [],
        400
    );
}

// ----------------------------------------------------------
// 6. NUMERIC VALUE VALIDATION FUNCTION
// ----------------------------------------------------------

function getNumber($data, $key, $minimum, $maximum)
{
    if (!isset($data[$key]) || !is_numeric($data[$key])) {
        sendResponse(
            false,
            "Missing or invalid value: " . $key,
            [],
            400
        );
    }

    $value = (float)$data[$key];

    if ($value < $minimum || $value > $maximum) {
        sendResponse(
            false,
            "Value out of permitted range: " . $key,
            [
                "received_value" => $value
            ],
            400
        );
    }

    return $value;
}

// ----------------------------------------------------------
// 7. READ DEVICE INFORMATION
// ----------------------------------------------------------

$deviceId = trim((string)($data["device_id"] ?? ""));

$espIp = trim((string)($data["esp_ip"] ?? ""));

if ($deviceId === "") {
    sendResponse(
        false,
        "Device ID is required.",
        [],
        400
    );
}

if (strlen($deviceId) > 32) {
    sendResponse(
        false,
        "Device ID is too long.",
        [],
        400
    );
}

if (strlen($espIp) > 45) {
    sendResponse(
        false,
        "ESP IP address is too long.",
        [],
        400
    );
}

// ----------------------------------------------------------
// 8. READ SENSOR VALUES
// ----------------------------------------------------------

// Room temperature: -20 to 80 degrees C
$roomTemperature = getNumber(
    $data,
    "room_temperature",
    -20,
    80
);

// Humidity: 0 to 100 percent
$humidity = getNumber(
    $data,
    "humidity",
    0,
    100
);

// Heart rate: 0 to 250 BPM
$bpm = getNumber(
    $data,
    "bpm",
    0,
    250
);

// SpO2: 0 to 100 percent
$spo2 = getNumber(
    $data,
    "spo2",
    0,
    100
);

// Body temperature: 0 to 60 degrees C
$bodyTemperature = getNumber(
    $data,
    "body_temperature",
    0,
    60
);

// ----------------------------------------------------------
// 9. FINGER DETECTION VALIDATION
// ----------------------------------------------------------

if (
    !isset($data["finger_detected"]) ||
    !is_numeric($data["finger_detected"])
) {
    sendResponse(
        false,
        "Missing or invalid finger_detected value.",
        [],
        400
    );
}

$fingerDetected = (int)$data["finger_detected"];

if ($fingerDetected !== 0 && $fingerDetected !== 1) {
    sendResponse(
        false,
        "finger_detected must be 0 or 1.",
        [],
        400
    );
}

// No finger means no valid BPM or SpO2 reading.
if ($fingerDetected === 0) {
    $bpm = 0;
    $spo2 = 0;
}

// ----------------------------------------------------------
// 10. DATABASE CONNECTION
// ----------------------------------------------------------

require_once __DIR__ . "/body_monitor_db.php";

try {

    $db = bodyMonitorDatabase();

    if (!$db instanceof mysqli) {
        sendResponse(
            false,
            "Database connection failed.",
            [],
            500
        );
    }

    $db->set_charset("utf8mb4");

    // ------------------------------------------------------
    // 11. SAVE CURRENT SENSOR READINGS
    // ------------------------------------------------------

    /*
       IMPORTANT:

       This SQL uses id = 1.

       Therefore, it maintains ONE CURRENT READING ROW.
       Each new upload updates that same row.

       It does NOT create a separate history record
       for every five-second upload.
    */

    $sql = "
        INSERT INTO body_monitor
        (
            id,
            device_id,
            esp_ip,
            room_temperature,
            humidity,
            bpm,
            spo2,
            finger_detected,
            body_temperature
        )
        VALUES
        (
            1,
            ?, ?, ?, ?, ?, ?, ?, ?
        )
        ON DUPLICATE KEY UPDATE
            device_id = VALUES(device_id),
            esp_ip = VALUES(esp_ip),
            room_temperature = VALUES(room_temperature),
            humidity = VALUES(humidity),
            bpm = VALUES(bpm),
            spo2 = VALUES(spo2),
            finger_detected = VALUES(finger_detected),
            body_temperature = VALUES(body_temperature)
    ";

    $stmt = $db->prepare($sql);

    if (!$stmt) {
        throw new Exception(
            "SQL prepare failed: " . $db->error
        );
    }

    $stmt->bind_param(
        "ssddddid",
        $deviceId,
        $espIp,
        $roomTemperature,
        $humidity,
        $bpm,
        $spo2,
        $fingerDetected,
        $bodyTemperature
    );

    if (!$stmt->execute()) {
        throw new Exception(
            "SQL execute failed: " . $stmt->error
        );
    }

    $affectedRows = $stmt->affected_rows;

    $stmt->close();

    // ------------------------------------------------------
    // 12. SUCCESS RESPONSE
    // ------------------------------------------------------

    sendResponse(
        true,
        "Body monitoring data saved successfully.",
        [
            "device_id" => $deviceId,
            "esp_ip" => $espIp,
            "room_temperature" => $roomTemperature,
            "humidity" => $humidity,
            "bpm" => $bpm,
            "spo2" => $spo2,
            "finger_detected" => $fingerDetected,
            "body_temperature" => $bodyTemperature,
            "affected_rows" => $affectedRows,
            "storage" => "current_reading_row_id_1"
        ],
        200
    );

} catch (Throwable $e) {

    // Detailed error goes to Render logs.
    error_log("BODY MONITOR DATABASE ERROR: " . $e->getMessage());

    // Do not expose database details to the ESP8266.
    sendResponse(
        false,
        "Server database error. Check Render logs.",
        [],
        500
    );
}
?>
