<?php
/*
============================================================
BODY MONITOR - DASHBOARD DATA READING API
File: get_body_monitor.php

Dashboard -> GET request -> Render PHP -> TiDB

Database: patient_monitor
Table: body_monitor
Current record ID: 1

This file is separate from api_body_monitor.php.
It does not require an API token.
============================================================
*/

header("Content-Type: application/json; charset=UTF-8");
header("Cache-Control: no-store, no-cache, must-revalidate");

function readResponse($success, $message, $extra = [], $httpCode = 200)
{
    http_response_code($httpCode);

    echo json_encode(
        array_merge([
            "success" => $success,
            "message" => $message
        ], $extra)
    );

    exit;
}

// ----------------------------------------------------------
// 1. ACCEPT GET REQUESTS
// ----------------------------------------------------------

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    readResponse(false, "GET method required.", [], 405);
}

// ----------------------------------------------------------
// 2. DATABASE CONNECTION
// ----------------------------------------------------------

try {

    require_once __DIR__ . "/body_monitor_db.php";

    $db = bodyMonitorDatabase();

    $db->set_charset("utf8mb4");

    // ------------------------------------------------------
    // 3. CHECK TABLE COLUMNS
    // ------------------------------------------------------

    $columns = [];

    $columnResult = $db->query("SHOW COLUMNS FROM body_monitor");

    while ($column = $columnResult->fetch_assoc()) {
        $columns[] = $column["Field"];
    }

    $columnResult->free();

    // ------------------------------------------------------
    // 4. FIND OPTIONAL UPDATE TIME COLUMN
    // ------------------------------------------------------

    $timeColumn = null;

    $possibleTimeColumns = [
        "updated_at",
        "created_at",
        "last_updated",
        "timestamp"
    ];

    foreach ($possibleTimeColumns as $candidate) {
        if (in_array($candidate, $columns, true)) {
            $timeColumn = $candidate;
            break;
        }
    }

    // ------------------------------------------------------
    // 5. READ CURRENT SENSOR RECORD
    // ------------------------------------------------------

    $sql = "
        SELECT
            id,
            device_id,
            esp_ip,
            room_temperature,
            humidity,
            bpm,
            spo2,
            finger_detected,
            body_temperature
    ";

    if ($timeColumn !== null) {
        $sql .= ", `$timeColumn` AS updated_at";
    }

    $sql .= "
        FROM body_monitor
        WHERE id = 1
        LIMIT 1
    ";

    $result = $db->query($sql);

    if (!$result) {
        throw new Exception("Could not read monitoring data.");
    }

    $record = $result->fetch_assoc();

    $result->free();

    if (!$record) {
        $db->close();

        readResponse(
            false,
            "No monitoring record found. Please check ESP8266 upload."
        );
    }

    // ------------------------------------------------------
    // 6. FORMAT VALUES
    // ------------------------------------------------------

    $updatedAt = null;

    if (
        isset($record["updated_at"]) &&
        $record["updated_at"] !== null &&
        $record["updated_at"] !== ""
    ) {
        $updatedAt = $record["updated_at"];
    }

    $responseData = [
        "device_id" => $record["device_id"],
        "esp_ip" => $record["esp_ip"],
        "room_temperature" => (float)$record["room_temperature"],
        "humidity" => (float)$record["humidity"],
        "bpm" => (float)$record["bpm"],
        "spo2" => (float)$record["spo2"],
        "finger_detected" => (int)$record["finger_detected"],
        "body_temperature" => (float)$record["body_temperature"],
        "updated_at" => $updatedAt
    ];

    $db->close();

    // ------------------------------------------------------
    // 7. RETURN JSON TO DASHBOARD
    // ------------------------------------------------------

    readResponse(
        true,
        "Latest monitoring data received successfully.",
        $responseData
    );

} catch (Throwable $e) {

    error_log(
        "BODY MONITOR READ API ERROR: " . $e->getMessage()
    );

    readResponse(
        false,
        "Database reading error. Check Render logs.",
        [],
        500
    );
}
?>
