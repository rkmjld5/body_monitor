
<?php
/*
  BODY MONITOR - ESP8266 DATA RECEIVING API

  URL:
  https://ravi4-monitor.onrender.com/api_body_monitor.php

  Required Render environment variable:
  BODY_MONITOR_API_TOKEN
*/

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function sendResponse($success, $message, $extra = [])
{
    http_response_code($success ? 200 : 400);

    echo json_encode(array_merge([
        'success' => $success,
        'message' => $message
    ], $extra));

    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    sendResponse(false, 'POST method required.');
}

$expectedToken = getenv('BODY_MONITOR_API_TOKEN');
$receivedToken = $_SERVER['HTTP_X_API_TOKEN'] ?? '';

if (!$expectedToken || !hash_equals($expectedToken, $receivedToken)) {
    http_response_code(401);
    sendResponse(false, 'Invalid API token.');
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    sendResponse(false, 'Invalid JSON data.');
}

function getNumber($data, $key, $minimum, $maximum)
{
    if (!isset($data[$key]) || !is_numeric($data[$key])) {
        throw new Exception('Missing or invalid value: ' . $key);
    }

    $value = (float) $data[$key];

    if ($value < $minimum || $value > $maximum) {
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
        VALUES
        (1, ?, ?, ?, ?, ?, ?, ?, ?)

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

    $stmt->execute();

    $stmt->close();
    $db->close();

    sendResponse(true, 'Sensor readings saved successfully.', [
        'device_id' => $deviceId,
        'esp_ip' => $espIp
    ]);

} catch (Throwable $e) {
    error_log('BODY MONITOR API: ' . $e->getMessage());

    sendResponse(false, 'Could not save sensor readings. Check Render logs.');
}
