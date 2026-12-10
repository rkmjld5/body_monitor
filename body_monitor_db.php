
<?php
/*
  BODY MONITOR - DATABASE CONNECTION
  Database: patient_monitor
  Table: body_monitor

  Required Render environment variables:
  DB_HOST
  DB_PORT
  DB_NAME
  DB_USER
  DB_PASSWORD
  DB_SSL=true

  Optional:
  DB_SSL_CA = path to TiDB CA certificate
*/

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function bodyMonitorEnv($name, $default = '')
{
    $value = getenv($name);
    return ($value === false) ? $default : $value;
}

function bodyMonitorDatabase()
{
    $host = bodyMonitorEnv('DB_HOST');
    $port = (int) bodyMonitorEnv('DB_PORT', '4000');
    $name = bodyMonitorEnv('DB_NAME', 'patient_monitor');
    $user = bodyMonitorEnv('DB_USER');
    $pass = bodyMonitorEnv('DB_PASSWORD');

    if ($host === '' || $user === '' || $pass === '') {
        throw new Exception('Database environment variables are missing.');
    }

    $db = mysqli_init();

    if (!$db) {
        throw new Exception('Could not initialize MySQLi.');
    }

    $db->options(MYSQLI_OPT_CONNECT_TIMEOUT, 15);

    $ssl = strtolower(bodyMonitorEnv('DB_SSL', 'true'));
    $sslCa = bodyMonitorEnv('DB_SSL_CA', '');

    if ($ssl === 'true' || $ssl === '1' || $ssl === 'yes') {
        $ca = ($sslCa !== '') ? $sslCa : null;

        $db->ssl_set(
            null,
            null,
            $ca,
            null,
            null
        );

        $db->real_connect(
            $host,
            $user,
            $pass,
            $name,
            $port,
            null,
            MYSQLI_CLIENT_SSL
        );
    } else {
        $db->real_connect(
            $host,
            $user,
            $pass,
            $name,
            $port
        );
    }

    $db->set_charset('utf8mb4');

    return $db;
}
