<?php
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$host = "localhost";
$user = "root";
$pass = "";
$dbname = "unicarpool_db";

try {
    $conn = new mysqli($host, $user, $pass, $dbname);
    $conn->set_charset("utf8mb4");
} catch (Exception $e) {
    die("فشل الاتصال بقاعدة البيانات");
}


function table_exists($conn, $table) {
    $table = $conn->real_escape_string($table);
    $sql = "SHOW TABLES LIKE '$table'";
    $result = $conn->query($sql);
    return $result && $result->num_rows > 0;
}

function table_columns($conn, $table) {
    $cols = [];
    if (!table_exists($conn, $table)) return $cols;
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $result = $conn->query("SHOW COLUMNS FROM `$table`");
    while ($row = $result->fetch_assoc()) {
        $cols[] = $row['Field'];
    }
    return $cols;
}
?>
