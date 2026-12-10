<?php
/*
  BODY MONITOR - ESP8266 DATA RECEIVING API

  URL:
  https://body-monitor.onrender.com/api_body_monitor.php

  Required Render environment variable:
  BODY_MONITOR_API_TOKEN

  Requires body_monitor_db.php to define bodyMonitorDatabase().
*/

header("Content-Type: application/json; charset=UTF-8");
header("Cache-Control: no-cache, no-store, must-revalidate");

function sendResponse($success, $message, $extra = [], $httpCode = 200)
{
    http_response_code($httpCode);
    echo json_encode(array_merge([
        'success' => $success,
        'message' => $message
    ], $extra));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'POST method required.', [], 405);
}

$expectedToken = getenv('BODY_MONITOR_API_TOKEN');
$receivedToken = $_SERVER['HTTP_X_API_TOKEN'] ?? '';

if (!$expectedToken || !hash_equals($expectedToken, $receivedToken)) {
    sendResponse(false, 'Invalid API token.', [], 401);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    sendResponse(false, 'Invalid JSON data.', [], 400);
}

function getNumber($data, $key, $minimum, $maximum)
{
    if (!isset($data[$key]) || !is_numeric($data[$key])) {
        throw new Exception('Missing or invalid value: ' . $key);
    }

    $value = (float) $data[$key];

    if (!is_finite($value) || $value < $minimum || $value > $maximum) {
        throw new Exception('Value out of range: ' . $key);
    }

    return $value;
}

try {
    $deviceId = trim($input['device_id'] ?? 'ESP32-01');

    if ($deviceId === '' || strlen($deviceId) > 32) {
        throw new Exception('Invalid device_id.');
    }

    $espIp = trim($input['esp_ip'] ?? '');

    if ($espIp !== '' && filter_var($espIp, FILTER_VALIDATE_IP) === false) {
        throw new Exception('Invalid ESP8266 IP address.');
    }

    $room = getNumber($input, 'room_temperature', -20, 80);
    $humidity = getNumber($input, 'humidity', 0, 100);
    $bpm = getNumber($input, 'bpm', 0, 250);
    $spo2 = getNumber($input, 'spo2', 0, 100);
    $body = getNumber($input, 'body_temperature', 0, 60);

    $finger = isset($input['finger_detected'])
        ? (int) $input['finger_detected']
        : 0;
    $finger = ($finger === 1) ? 1 : 0;

    if ($finger === 0) {
        $bpm = 0;
        $spo2 = 0;
    }

    require_once __DIR__ . '/body_monitor_db.php';
    $db = bodyMonitorDatabase();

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
        VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?)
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
        throw new Exception('Database prepare failed: ' . $db->error);
    }

    $stmt->bind_param(
        'ssddddid',
        $deviceId,
        $espIp,
        $room,
        $humidity,
        $bpm,
        $spo2,
        $finger,
        $body
    );

    if (!$stmt->execute()) {
        throw new Exception('Database execute failed: ' . $stmt->error);
    }

    $stmt->close();
    $db->close();

    sendResponse(true, 'Sensor readings saved successfully.', [
        'device_id' => $deviceId,
        'esp_ip' => $espIp,
        'finger_detected' => $finger,
        'bpm' => $bpm,
        'spo2' => $spo2
    ], 200);

} catch (Throwable $e) {
    error_log('BODY MONITOR API: ' . $e->getMessage());
    sendResponse(false, 'Could not save sensor readings. Check Render logs.', [], 500);
}
