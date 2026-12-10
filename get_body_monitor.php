
<?php
/*
  BODY MONITOR - LATEST READING API
  Returns the single current record from body_monitor.
*/

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

try {
    require_once __DIR__ . '/body_monitor_db.php';

    $db = bodyMonitorDatabase();

    $sql = "
        SELECT
            device_id,
            esp_ip,
            room_temperature,
            humidity,
            bpm,
            spo2,
            finger_detected,
            body_temperature,
            updated_at
        FROM body_monitor
        WHERE id = 1
        LIMIT 1
    ";

    $result = $db->query($sql);

    $row = $result->fetch_assoc();

    $db->close();

    if (!$row) {
        throw new Exception('No body monitor record found.');
    }

    echo json_encode([
        'success' => true,
        'device_id' => $row['device_id'],
        'esp_ip' => $row['esp_ip'],
        'room_temperature' => (float) $row['room_temperature'],
        'humidity' => (float) $row['humidity'],
        'bpm' => (float) $row['bpm'],
        'spo2' => (float) $row['spo2'],
        'finger_detected' => (int) $row['finger_detected'],
        'body_temperature' => (float) $row['body_temperature'],
        'updated_at' => $row['updated_at']
    ]);

} catch (Throwable $e) {
    error_log('BODY MONITOR READ API: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Unable to read body monitor data.'
    ]);
}
