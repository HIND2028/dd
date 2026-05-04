<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include 'db_connect.php';

/* =========================
   DB CONNECTION
========================= */
$msg_conn = null;

foreach (['conn', 'con', 'mysqli', 'db', 'connection', 'connect'] as $msg_varName) {
    if (isset($$msg_varName) && $$msg_varName instanceof mysqli) {
        $msg_conn = $$msg_varName;
        break;
    }
}

if (!$msg_conn && function_exists('db_connect')) {
    $tmp = db_connect();
    if ($tmp instanceof mysqli) {
        $msg_conn = $tmp;
    }
}
if (!$msg_conn && function_exists('connectDB')) {
    $tmp = connectDB();
    if ($tmp instanceof mysqli) {
        $msg_conn = $tmp;
    }
}
if (!$msg_conn && function_exists('getDBConnection')) {
    $tmp = getDBConnection();
    if ($tmp instanceof mysqli) {
        $msg_conn = $tmp;
    }
}

if (!$msg_conn instanceof mysqli) {
    die('تعذر الاتصال بقاعدة البيانات.');
}

$msg_conn->set_charset('utf8mb4');

/* =========================
   HELPERS - SAFE
========================= */
if (!function_exists('msg_h')) {
    function msg_h($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('msg_table_exists')) {
    function msg_table_exists(mysqli $conn, string $table): bool
    {
        try {
            $table = $conn->real_escape_string($table);
            $result = $conn->query("SHOW TABLES LIKE '{$table}'");
            return $result instanceof mysqli_result && $result->num_rows > 0;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('msg_table_exists_and_readable')) {
    function msg_table_exists_and_readable(mysqli $conn, string $table): bool
    {
        try {
            if (!msg_table_exists($conn, $table)) {
                return false;
            }
            $table = $conn->real_escape_string($table);
            $result = $conn->query("SELECT 1 FROM `{$table}` LIMIT 1");
            return $result !== false;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('msg_column_exists')) {
    function msg_column_exists(mysqli $conn, string $table, string $column): bool
    {
        try {
            if (!msg_table_exists($conn, $table)) {
                return false;
            }
            $table  = $conn->real_escape_string($table);
            $column = $conn->real_escape_string($column);
            $result = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
            return $result instanceof mysqli_result && $result->num_rows > 0;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('msg_first_existing_column')) {
    function msg_first_existing_column(mysqli $conn, string $table, array $columns): ?string
    {
        foreach ($columns as $column) {
            if (msg_column_exists($conn, $table, $column)) {
                return $column;
            }
        }
        return null;
    }
}

if (!function_exists('msg_ensure_messages_table_structure')) {
    function msg_ensure_messages_table_structure(mysqli $conn): bool
    {
        try {
            if (!msg_table_exists($conn, 'messages')) {
                $sql = "CREATE TABLE `messages` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `sender_id` INT UNSIGNED NOT NULL,
                    `receiver_id` INT UNSIGNED NOT NULL,
                    `booking_id` INT UNSIGNED DEFAULT NULL,
                    `ride_id` INT UNSIGNED DEFAULT NULL,
                    `message_text` TEXT NOT NULL,
                    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_messages_sender (`sender_id`),
                    INDEX idx_messages_receiver (`receiver_id`),
                    INDEX idx_messages_booking (`booking_id`),
                    INDEX idx_messages_ride (`ride_id`),
                    INDEX idx_messages_read (`is_read`),
                    INDEX idx_messages_created (`created_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
                return (bool)$conn->query($sql);
            }

            if (!msg_table_exists_and_readable($conn, 'messages')) {
                return false;
            }

            $alterQueries = [];

            if (!msg_column_exists($conn, 'messages', 'sender_id')) {
                $alterQueries[] = "ALTER TABLE `messages` ADD COLUMN `sender_id` INT UNSIGNED NOT NULL AFTER `id`";
            }
            if (!msg_column_exists($conn, 'messages', 'receiver_id')) {
                $alterQueries[] = "ALTER TABLE `messages` ADD COLUMN `receiver_id` INT UNSIGNED NOT NULL AFTER `sender_id`";
            }
            if (!msg_column_exists($conn, 'messages', 'booking_id')) {
                $alterQueries[] = "ALTER TABLE `messages` ADD COLUMN `booking_id` INT UNSIGNED DEFAULT NULL AFTER `receiver_id`";
            }
            if (!msg_column_exists($conn, 'messages', 'ride_id')) {
                $alterQueries[] = "ALTER TABLE `messages` ADD COLUMN `ride_id` INT UNSIGNED DEFAULT NULL AFTER `booking_id`";
            }
            if (!msg_column_exists($conn, 'messages', 'message_text')) {
                $alterQueries[] = "ALTER TABLE `messages` ADD COLUMN `message_text` TEXT NOT NULL AFTER `ride_id`";
            }
            if (!msg_column_exists($conn, 'messages', 'is_read')) {
                $alterQueries[] = "ALTER TABLE `messages` ADD COLUMN `is_read` TINYINT(1) NOT NULL DEFAULT 0 AFTER `message_text`";
            }
            if (!msg_column_exists($conn, 'messages', 'created_at')) {
                $alterQueries[] = "ALTER TABLE `messages` ADD COLUMN `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP AFTER `is_read`";
            }

            foreach ($alterQueries as $sql) {
                if (!$conn->query($sql)) {
                    return false;
                }
            }

            return true;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('msg_safe_preview')) {
    function msg_safe_preview(string $text, int $len = 70): string
    {
        $text = trim((string)preg_replace('/\s+/u', ' ', $text));
        if ($text === '') {
            return 'بدون محتوى';
        }
        if (mb_strlen($text, 'UTF-8') <= $len) {
            return $text;
        }
        return mb_substr($text, 0, $len, 'UTF-8') . '...';
    }
}

if (!function_exists('msg_format_time')) {
    function msg_format_time($datetime): string
    {
        if (!$datetime) {
            return '';
        }

        $ts = strtotime((string)$datetime);
        if (!$ts) {
            return (string)$datetime;
        }

        return date('Y-m-d h:i A', $ts);
    }
}

if (!function_exists('msg_get_session_user_id')) {
    function msg_get_session_user_id(): int
    {
        foreach (['user_id', 'id', 'passenger_id', 'driver_id'] as $key) {
            if (isset($_SESSION[$key]) && is_numeric($_SESSION[$key])) {
                return (int)$_SESSION[$key];
            }
        }
        return 0;
    }
}

if (!function_exists('msg_is_driver_role')) {
    function msg_is_driver_role(?string $role): bool
    {
        $role = trim((string)$role);
        return in_array($role, ['driver', 'captain', 'سائق', 'سائقة', 'driver_female'], true);
    }
}

/* =========================
   AUTH
========================= */
$msg_currentUserId = msg_get_session_user_id();
if ($msg_currentUserId <= 0) {
    header("Location: login.php");
    exit;
}

$msg_fullName = trim((string)($_SESSION['full_name'] ?? $_SESSION['name'] ?? 'المستخدمة'));
$msg_role = trim((string)($_SESSION['role'] ?? 'passenger'));
$msg_isDriver = msg_is_driver_role($msg_role);

/* =========================
   INIT
========================= */
$msg_success = '';
$msg_error = '';
$msg_notice = '';
$msg_draftMessage = '';

$msg_messagesStructureOk = msg_ensure_messages_table_structure($msg_conn);

$msg_messagesTableReady = msg_table_exists_and_readable($msg_conn, 'messages');
$msg_usersTableReady    = msg_table_exists_and_readable($msg_conn, 'users');
$msg_bookingsTableReady = msg_table_exists_and_readable($msg_conn, 'bookings');
$msg_ridesTableReady    = msg_table_exists_and_readable($msg_conn, 'rides');

if (!$msg_messagesStructureOk || !$msg_messagesTableReady) {
    $msg_notice = 'نظام الرسائل غير جاهز حاليًا. تأكدي من جدول messages في قاعدة البيانات.';
}

$msg_usersIdCol   = $msg_usersTableReady ? msg_first_existing_column($msg_conn, 'users', ['id', 'user_id']) : null;
$msg_usersNameCol = $msg_usersTableReady ? msg_first_existing_column($msg_conn, 'users', ['full_name', 'name', 'username']) : null;

$msg_bookingsIdCol        = $msg_bookingsTableReady ? msg_first_existing_column($msg_conn, 'bookings', ['id', 'booking_id']) : null;
$msg_bookingPassengerCol  = $msg_bookingsTableReady ? msg_first_existing_column($msg_conn, 'bookings', ['passenger_id', 'user_id']) : null;
$msg_bookingDriverCol     = $msg_bookingsTableReady ? msg_first_existing_column($msg_conn, 'bookings', ['driver_id']) : null;
$msg_bookingRideCol       = $msg_bookingsTableReady ? msg_first_existing_column($msg_conn, 'bookings', ['ride_id']) : null;
$msg_bookingsStatusCol    = $msg_bookingsTableReady ? msg_first_existing_column($msg_conn, 'bookings', ['status', 'booking_status']) : null;

$msg_ridesIdCol     = $msg_ridesTableReady ? msg_first_existing_column($msg_conn, 'rides', ['id', 'ride_id']) : null;
$msg_rideDriverCol  = $msg_ridesTableReady ? msg_first_existing_column($msg_conn, 'rides', ['driver_id', 'user_id']) : null;

/* =========================
   REQUESTED CONTEXT
========================= */
$msg_requestedUserId    = (int)($_GET['user_id'] ?? 0);
$msg_requestedBookingId = (int)($_GET['booking_id'] ?? 0);
$msg_requestedRideId    = (int)($_GET['ride_id'] ?? 0);

$msg_activePartnerId   = 0;
$msg_activePartnerName = '';
$msg_activeBookingId   = $msg_requestedBookingId > 0 ? $msg_requestedBookingId : 0;
$msg_activeRideId      = $msg_requestedRideId > 0 ? $msg_requestedRideId : 0;

/* =========================
   SUCCESS AFTER REDIRECT
========================= */
if (isset($_GET['sent']) && $_GET['sent'] === '1') {
    $msg_success = 'تم إرسال الرسالة بنجاح.';
}

/* =========================
   RESOLVE ACTIVE PARTNER
========================= */
if ($msg_requestedUserId > 0 && $msg_requestedUserId !== $msg_currentUserId) {
    $msg_activePartnerId = $msg_requestedUserId;
}

if (
    $msg_activePartnerId <= 0 &&
    $msg_requestedBookingId > 0 &&
    $msg_bookingsTableReady &&
    $msg_ridesTableReady &&
    $msg_bookingsIdCol &&
    $msg_bookingPassengerCol &&
    $msg_bookingRideCol &&
    $msg_ridesIdCol
) {
    try {
        $driverExpr = ($msg_bookingDriverCol && $msg_rideDriverCol)
            ? "COALESCE(b.`{$msg_bookingDriverCol}`, r.`{$msg_rideDriverCol}`)"
            : ($msg_rideDriverCol ? "r.`{$msg_rideDriverCol}`" : "0");

        $sql = "SELECT
                    b.`{$msg_bookingsIdCol}` AS booking_id,
                    b.`{$msg_bookingRideCol}` AS ride_id,
                    b.`{$msg_bookingPassengerCol}` AS passenger_id,
                    {$driverExpr} AS driver_id
                FROM `bookings` b
                INNER JOIN `rides` r ON r.`{$msg_ridesIdCol}` = b.`{$msg_bookingRideCol}`
                WHERE b.`{$msg_bookingsIdCol}` = ?
                LIMIT 1";

        $stmt = $msg_conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("i", $msg_requestedBookingId);
            $stmt->execute();
            $res = $stmt->get_result();
            $ctx = $res ? $res->fetch_assoc() : null;
            $stmt->close();

            if ($ctx) {
                $ctxPassengerId = (int)($ctx['passenger_id'] ?? 0);
                $ctxDriverId    = (int)($ctx['driver_id'] ?? 0);
                $ctxRideId      = (int)($ctx['ride_id'] ?? 0);

                if ($msg_currentUserId === $ctxDriverId) {
                    $msg_activePartnerId = $ctxPassengerId;
                } elseif ($msg_currentUserId === $ctxPassengerId) {
                    $msg_activePartnerId = $ctxDriverId;
                }

                if ($msg_activeRideId <= 0) {
                    $msg_activeRideId = $ctxRideId;
                }
            }
        }
    } catch (Throwable $e) {
    }
}

if (
    $msg_activePartnerId <= 0 &&
    $msg_requestedRideId > 0 &&
    $msg_ridesTableReady &&
    $msg_ridesIdCol
) {
    try {
        if ($msg_isDriver && $msg_bookingsTableReady && $msg_bookingPassengerCol && $msg_bookingRideCol && $msg_bookingsIdCol) {
            $orderSql = ($msg_bookingsStatusCol)
                ? "CASE
                        WHEN `{$msg_bookingsStatusCol}` = 'accepted' THEN 1
                        WHEN `{$msg_bookingsStatusCol}` = 'completed' THEN 2
                        WHEN `{$msg_bookingsStatusCol}` = 'pending' THEN 3
                        ELSE 4
                   END, `{$msg_bookingsIdCol}` DESC"
                : "`{$msg_bookingsIdCol}` DESC";

            $sql = "SELECT `{$msg_bookingPassengerCol}` AS passenger_id
                    FROM `bookings`
                    WHERE `{$msg_bookingRideCol}` = ?
                      AND `{$msg_bookingPassengerCol}` IS NOT NULL
                    ORDER BY {$orderSql}
                    LIMIT 1";

            $stmt = $msg_conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param("i", $msg_requestedRideId);
                $stmt->execute();
                $res = $stmt->get_result();
                $row = $res ? $res->fetch_assoc() : null;
                $stmt->close();

                if ($row) {
                    $msg_activePartnerId = (int)($row['passenger_id'] ?? 0);
                }
            }
        } elseif (!$msg_isDriver && $msg_rideDriverCol) {
            $sql = "SELECT `{$msg_rideDriverCol}` AS driver_id FROM `rides` WHERE `{$msg_ridesIdCol}` = ? LIMIT 1";
            $stmt = $msg_conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param("i", $msg_requestedRideId);
                $stmt->execute();
                $res = $stmt->get_result();
                $row = $res ? $res->fetch_assoc() : null;
                $stmt->close();

                if ($row) {
                    $msg_activePartnerId = (int)($row['driver_id'] ?? 0);
                }
            }
        }
    } catch (Throwable $e) {
    }
}

/* =========================
   SEND MESSAGE
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $msg_messagesTableReady) {
    $action = $_POST['action'] ?? '';

    if ($action === 'send_message') {
        $partner_id   = (int)($_POST['partner_id'] ?? 0);
        $booking_id   = (int)($_POST['booking_id'] ?? 0);
        $ride_id      = (int)($_POST['ride_id'] ?? 0);
        $message_text = trim((string)($_POST['message_text'] ?? ''));
        $msg_draftMessage = $message_text;

        if ($partner_id <= 0 || $partner_id === $msg_currentUserId) {
            $msg_error = 'تعذر تحديد الطرف الآخر في المحادثة.';
        } elseif ($message_text === '') {
            $msg_error = 'اكتبي الرسالة أولًا.';
        } elseif (mb_strlen($message_text, 'UTF-8') > 3000) {
            $msg_error = 'الرسالة طويلة جدًا. الحد الأقصى 3000 حرف.';
        } else {
            try {
                $sql = "INSERT INTO `messages`
                        (`sender_id`, `receiver_id`, `booking_id`, `ride_id`, `message_text`, `is_read`)
                        VALUES (?, ?, NULLIF(?, 0), NULLIF(?, 0), ?, 0)";
                $stmt = $msg_conn->prepare($sql);

                if (!$stmt) {
                    throw new Exception('تعذر حفظ الرسالة.');
                }

                $stmt->bind_param("iiiis", $msg_currentUserId, $partner_id, $booking_id, $ride_id, $message_text);
                $stmt->execute();
                $stmt->close();

                $redirect = "messages.php?user_id=" . (int)$partner_id;
                if ($booking_id > 0) {
                    $redirect .= "&booking_id=" . (int)$booking_id;
                }
                if ($ride_id > 0) {
                    $redirect .= "&ride_id=" . (int)$ride_id;
                }
                $redirect .= "&sent=1";

                header("Location: " . $redirect);
                exit;
            } catch (Throwable $e) {
                $msg_error = 'حدث خطأ أثناء إرسال الرسالة: ' . $e->getMessage();
            }
        }
    }
}

/* =========================
   CONVERSATIONS LIST
========================= */
$msg_conversations = [];
$msg_totalConversations = 0;
$msg_totalUnread = 0;

if ($msg_messagesTableReady) {
    try {
        $unreadStmt = $msg_conn->prepare("SELECT COUNT(*) AS unread_total FROM `messages` WHERE `receiver_id` = ? AND `is_read` = 0");
        if ($unreadStmt) {
            $unreadStmt->bind_param("i", $msg_currentUserId);
            $unreadStmt->execute();
            $unreadRes = $unreadStmt->get_result();
            $unreadRow = $unreadRes ? $unreadRes->fetch_assoc() : null;
            $msg_totalUnread = (int)($unreadRow['unread_total'] ?? 0);
            $unreadStmt->close();
        }

        $nameExpr = ($msg_usersTableReady && $msg_usersIdCol)
            ? ($msg_usersNameCol
                ? "COALESCE(u.`{$msg_usersNameCol}`, CONCAT('مستخدم #', t.partner_id))"
                : "CONCAT('مستخدم #', t.partner_id)")
            : "CONCAT('مستخدم #', t.partner_id)";

        $sql = "SELECT
                    t.partner_id,
                    {$nameExpr} AS partner_name,
                    (
                        SELECT m2.`message_text`
                        FROM `messages` m2
                        WHERE ((m2.`sender_id` = ? AND m2.`receiver_id` = t.partner_id)
                            OR (m2.`sender_id` = t.partner_id AND m2.`receiver_id` = ?))
                        ORDER BY m2.`created_at` DESC, m2.`id` DESC
                        LIMIT 1
                    ) AS last_message,
                    (
                        SELECT m2.`created_at`
                        FROM `messages` m2
                        WHERE ((m2.`sender_id` = ? AND m2.`receiver_id` = t.partner_id)
                            OR (m2.`sender_id` = t.partner_id AND m2.`receiver_id` = ?))
                        ORDER BY m2.`created_at` DESC, m2.`id` DESC
                        LIMIT 1
                    ) AS last_message_time,
                    (
                        SELECT COUNT(*)
                        FROM `messages` mu
                        WHERE mu.`sender_id` = t.partner_id
                          AND mu.`receiver_id` = ?
                          AND mu.`is_read` = 0
                    ) AS unread_count
                FROM (
                    SELECT CASE
                        WHEN `sender_id` = ? THEN `receiver_id`
                        ELSE `sender_id`
                    END AS partner_id
                    FROM `messages`
                    WHERE `sender_id` = ? OR `receiver_id` = ?
                    GROUP BY partner_id
                ) t
                " . (($msg_usersTableReady && $msg_usersIdCol) ? "LEFT JOIN `users` u ON u.`{$msg_usersIdCol}` = t.partner_id" : "") . "
                ORDER BY last_message_time DESC, t.partner_id DESC";

        $stmt = $msg_conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param(
                "iiiiiiii",
                $msg_currentUserId,
                $msg_currentUserId,
                $msg_currentUserId,
                $msg_currentUserId,
                $msg_currentUserId,
                $msg_currentUserId,
                $msg_currentUserId,
                $msg_currentUserId
            );
            $stmt->execute();
            $res = $stmt->get_result();

            while ($row = $res->fetch_assoc()) {
                $msg_conversations[] = [
                    'partner_id'        => (int)($row['partner_id'] ?? 0),
                    'partner_name'      => trim((string)($row['partner_name'] ?? '')),
                    'last_message'      => (string)($row['last_message'] ?? ''),
                    'last_message_time' => (string)($row['last_message_time'] ?? ''),
                    'unread_count'      => (int)($row['unread_count'] ?? 0),
                ];
            }

            $stmt->close();
        }
    } catch (Throwable $e) {
        if ($msg_notice === '') {
            $msg_notice = 'تعذر تحميل قائمة المحادثات حاليًا.';
        }
    }
}

/* =========================
   OPEN FIRST CONVERSATION IF NO user_id
========================= */
if ($msg_activePartnerId <= 0 && !empty($msg_conversations)) {
    $msg_activePartnerId = (int)$msg_conversations[0]['partner_id'];
    $msg_activePartnerName = (string)$msg_conversations[0]['partner_name'];
}

$msg_totalConversations = count($msg_conversations);

/* =========================
   LOAD ACTIVE PARTNER NAME
========================= */
if ($msg_activePartnerId > 0 && $msg_activePartnerName === '') {
    if ($msg_usersTableReady && $msg_usersIdCol) {
        try {
            $nameSql = $msg_usersNameCol
                ? "SELECT `{$msg_usersNameCol}` AS display_name FROM `users` WHERE `{$msg_usersIdCol}` = ? LIMIT 1"
                : "SELECT CONCAT('مستخدم #', `{$msg_usersIdCol}`) AS display_name FROM `users` WHERE `{$msg_usersIdCol}` = ? LIMIT 1";

            $stmt = $msg_conn->prepare($nameSql);
            if ($stmt) {
                $stmt->bind_param("i", $msg_activePartnerId);
                $stmt->execute();
                $res = $stmt->get_result();
                $row = $res ? $res->fetch_assoc() : null;
                $stmt->close();

                if ($row) {
                    $msg_activePartnerName = trim((string)($row['display_name'] ?? ''));
                }
            }
        } catch (Throwable $e) {
        }
    }

    if ($msg_activePartnerName === '') {
        $msg_activePartnerName = 'مستخدم #' . $msg_activePartnerId;
    }
}

/* =========================
   ADD ACTIVE CONVERSATION IF MISSING
========================= */
if ($msg_activePartnerId > 0) {
    $found = false;
    foreach ($msg_conversations as $conv) {
        if ((int)$conv['partner_id'] === $msg_activePartnerId) {
            $found = true;
            break;
        }
    }

    if (!$found) {
        array_unshift($msg_conversations, [
            'partner_id'        => $msg_activePartnerId,
            'partner_name'      => $msg_activePartnerName !== '' ? $msg_activePartnerName : ('مستخدم #' . $msg_activePartnerId),
            'last_message'      => '',
            'last_message_time' => '',
            'unread_count'      => 0,
        ]);
        $msg_totalConversations = count($msg_conversations);
    }
}

/* =========================
   MARK AS READ
========================= */
if ($msg_messagesTableReady && $msg_activePartnerId > 0) {
    try {
        $stmt = $msg_conn->prepare("UPDATE `messages` SET `is_read` = 1 WHERE `sender_id` = ? AND `receiver_id` = ? AND `is_read` = 0");
        if ($stmt) {
            $stmt->bind_param("ii", $msg_activePartnerId, $msg_currentUserId);
            $stmt->execute();
            $stmt->close();
        }
    } catch (Throwable $e) {
    }
}

/* =========================
   LOAD THREAD
========================= */
$msg_threadMessages = [];

if ($msg_messagesTableReady && $msg_activePartnerId > 0) {
    try {
        $senderNameExpr = ($msg_usersTableReady && $msg_usersIdCol)
            ? ($msg_usersNameCol
                ? "COALESCE(us.`{$msg_usersNameCol}`, CONCAT('مستخدم #', m.`sender_id`))"
                : "CONCAT('مستخدم #', m.`sender_id`)")
            : "CONCAT('مستخدم #', m.`sender_id`)";

        $sql = "SELECT
                    m.`id`,
                    m.`sender_id`,
                    m.`receiver_id`,
                    m.`booking_id`,
                    m.`ride_id`,
                    m.`message_text`,
                    m.`is_read`,
                    m.`created_at`,
                    {$senderNameExpr} AS sender_name
                FROM `messages` m
                " . (($msg_usersTableReady && $msg_usersIdCol) ? "LEFT JOIN `users` us ON us.`{$msg_usersIdCol}` = m.`sender_id`" : "") . "
                WHERE ((m.`sender_id` = ? AND m.`receiver_id` = ?)
                    OR (m.`sender_id` = ? AND m.`receiver_id` = ?))
                ORDER BY m.`created_at` ASC, m.`id` ASC";

        $stmt = $msg_conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("iiii", $msg_currentUserId, $msg_activePartnerId, $msg_activePartnerId, $msg_currentUserId);
            $stmt->execute();
            $res = $stmt->get_result();

            while ($row = $res->fetch_assoc()) {
                $msg_threadMessages[] = $row;
            }

            $stmt->close();
        }
    } catch (Throwable $e) {
        if ($msg_error === '') {
            $msg_error = 'تعذر تحميل المحادثة الحالية.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>الدردشة - دربنا واحد</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap">
    <style>
        :root{
            --pink:#ec4899;
            --pink2:#f472b6;
            --purple:#8b5cf6;
            --purple2:#7c3aed;
            --text:#374151;
            --muted:#7b8190;
            --line:rgba(236,72,153,.10);
            --glass:rgba(255,255,255,.78);
            --glass-strong:rgba(255,255,255,.86);
            --shadow:0 12px 32px rgba(236,72,153,.08);
            --shadow-soft:0 8px 24px rgba(31,41,55,.05);
        }

        *{box-sizing:border-box}
        html,body{margin:0;padding:0}

        body{
            font-family:"Cairo",sans-serif;
            min-height:100vh;
            color:var(--text);
            background:
                radial-gradient(circle at top left, rgba(244,114,182,.16), transparent 28%),
                radial-gradient(circle at top right, rgba(196,181,253,.18), transparent 30%),
                linear-gradient(180deg,#fffafb 0%, #fffefe 100%);
        }

        a{text-decoration:none}

        .container{
            width:min(1220px,94%);
            margin:0 auto;
        }

        .page-container{
            width:min(1080px,100%);
            margin:0 auto;
        }

        .topbar{
            position:sticky;
            top:0;
            z-index:50;
            backdrop-filter:blur(12px);
            -webkit-backdrop-filter:blur(12px);
            background:rgba(255,255,255,.52);
            border-bottom:1px solid rgba(236,72,153,.08);
        }

        .topbar-inner{
            min-height:78px;
            display:flex;
            align-items:center;
            justify-content:space-between;
            gap:16px;
            flex-wrap:wrap;
            padding:14px 0;
        }

        .brand-mark{
            width:48px;
            height:48px;
            border-radius:16px;
            display:flex;
            align-items:center;
            justify-content:center;
            background:linear-gradient(135deg,#fce7f3 0%,#ede9fe 100%);
            box-shadow:var(--shadow-soft);
            overflow:hidden;
        }

        .brand-mark img{
            width:60px;
            height:60px;
            display:block;
            border-radius:12px;
        }

        .nav-links{
            display:flex;
            align-items:center;
            gap:10px;
            flex-wrap:wrap;
        }

        .nav-link{
            padding:10px 16px;
            border-radius:999px;
            color:#667085;
            font-size:14px;
            font-weight:700;
            background:rgba(255,255,255,.56);
            border:1px solid rgba(236,72,153,.08);
            transition:all .22s ease;
        }

        .nav-link:hover,
        .nav-link.active{
            color:#fff;
            background:linear-gradient(90deg,#8b5cf6 0%,#d946ef 50%,#ec4899 100%);
            border-color:transparent;
            box-shadow:0 10px 22px rgba(217,70,239,.18);
            transform:translateY(-2px);
        }

        .page{
            padding:22px 0 34px;
        }

        .hero-card,
        .side-card,
        .chat-card,
        .empty-state{
            position:relative;
            border-radius:24px;
            background:linear-gradient(180deg, rgba(255,255,255,.72) 0%, rgba(255,247,252,.86) 100%);
            border:1px solid rgba(255,255,255,.65);
            box-shadow:var(--shadow);
            backdrop-filter:blur(14px);
            -webkit-backdrop-filter:blur(14px);
            overflow:hidden;
        }

        .hero-card::before,
        .side-card::before,
        .chat-card::before,
        .empty-state::before{
            content:"";
            position:absolute;
            top:0;
            right:18px;
            left:18px;
            height:4px;
            border-radius:999px;
            background:linear-gradient(90deg,#ff4db8,#d946ef,#8b5cf6);
        }

        .hero-card{
            padding:20px 22px;
        }

        .hero-grid{
            display:grid;
            grid-template-columns:1.2fr .9fr;
            gap:16px;
            align-items:center;
        }

        .hero-badge{
            display:inline-flex;
            align-items:center;
            gap:8px;
            padding:6px 12px;
            border-radius:999px;
            background:linear-gradient(180deg, rgba(253,242,248,.96), rgba(245,243,255,.96));
            border:1px solid #f2d7e8;
            color:#c026d3;
            font-size:12px;
            font-weight:700;
            margin-bottom:10px;
        }

        .hero-title{
            margin:0;
            font-size:24px;
            line-height:1.35;
            font-weight:700;
            color:#374151;
        }

        .hero-text{
            margin:8px 0 0;
            font-size:13px;
            font-weight:500;
            line-height:1.75;
            color:#7b8190;
        }

        .hero-pills{
            margin-top:14px;
            display:grid;
            grid-template-columns:repeat(2, minmax(0,1fr));
            gap:10px;
        }

        .hero-pill{
            min-width:128px;
            padding:10px 14px;
            border-radius:16px;
            background:rgba(255,255,255,.72);
            border:1px solid rgba(236,72,153,.10);
            box-shadow:var(--shadow-soft);
            text-align:center;
        }

        .hero-pill .value{
            font-size:17px;
            margin-bottom:4px;
            font-weight:800;
            color:#7c3aed;
            line-height:1;
        }

        .hero-pill .label{
            font-size:12px;
            font-weight:600;
            color:#7b8190;
        }

        .alerts{
            margin-top:16px;
            display:grid;
            gap:10px;
        }

        .alert{
            padding:14px 16px;
            border-radius:16px;
            font-size:13px;
            font-weight:700;
        }

        .alert.success{
            background:#ecfdf5;
            color:#065f46;
            border:1px solid #a7f3d0;
        }

        .alert.error{
            background:#fff1f2;
            color:#9f1239;
            border:1px solid #fecdd3;
        }

        .alert.warning{
            background:#fffbeb;
            color:#92400e;
            border:1px solid #fcd34d;
        }

        .chat-layout{
            display:grid;
            grid-template-columns:300px minmax(0,1fr);
            gap:16px;
            margin-top:18px;
        }

        .side-head,
        .chat-head{
            padding:18px 18px 14px;
            border-bottom:1px solid rgba(236,72,153,.08);
        }

        .section-title{
            margin:0;
            font-size:21px;
            font-weight:700;
            color:#374151;
        }

        .section-subtitle{
            margin:4px 0 0;
            color:#8b95a7;
            font-size:13px;
            font-weight:500;
        }

        .conversation-list{
            padding:10px;
            max-height:620px;
            overflow:auto;
        }

        .conversation-item{
            display:block;
            padding:12px;
            border-radius:16px;
            background:rgba(255,255,255,.72);
            border:1px solid rgba(236,72,153,.08);
            margin-bottom:10px;
            transition:all .2s ease;
        }

        .conversation-item:hover{
            transform:translateY(-1px);
            box-shadow:var(--shadow-soft);
        }

        .conversation-item.active{
            background:linear-gradient(180deg, rgba(253,242,248,.96), rgba(245,243,255,.96));
            border-color:rgba(217,70,239,.18);
        }

        .conversation-top{
            display:flex;
            align-items:flex-start;
            justify-content:space-between;
            gap:10px;
            margin-bottom:6px;
        }

        .conversation-name{
            font-size:14px;
            font-weight:700;
            color:#374151;
            line-height:1.6;
        }

        .conversation-side{
            display:flex;
            align-items:center;
            gap:8px;
            flex-shrink:0;
        }

        .conversation-time{
            color:#8d95a7;
            font-size:11px;
            font-weight:600;
            white-space:nowrap;
        }

        .conversation-preview{
            color:#7d8799;
            font-size:13px;
            line-height:1.8;
            font-weight:500;
        }

        .conversation-badge{
            display:inline-flex;
            min-width:22px;
            height:22px;
            align-items:center;
            justify-content:center;
            padding:0 7px;
            border-radius:999px;
            background:#ffebf8;
            color:#d735aa;
            font-size:11px;
            font-weight:800;
        }

        .chat-main{
            display:flex;
            flex-direction:column;
            min-height:620px;
        }

        .chat-head h3{
            margin:0;
            font-size:21px;
            font-weight:700;
            color:#374151;
            line-height:1.4;
        }

        .chat-head p{
            margin:6px 0 0;
            color:#8b95a7;
            font-size:13px;
            font-weight:500;
            line-height:1.8;
        }

        .context-badges{
            display:flex;
            flex-wrap:wrap;
            gap:8px;
            margin-top:12px;
        }

        .context-badge{
            display:inline-flex;
            align-items:center;
            gap:6px;
            padding:8px 12px;
            border-radius:999px;
            background:rgba(255,255,255,.78);
            border:1px solid rgba(236,72,153,.10);
            color:#7c3aed;
            font-size:12px;
            font-weight:700;
        }

        .chat-body{
            flex:1;
            padding:14px;
            overflow:auto;
            max-height:430px;
            display:flex;
            flex-direction:column;
            gap:8px;
            background:
                radial-gradient(circle at top left, rgba(244,114,182,.08), transparent 24%),
                linear-gradient(180deg, rgba(255,255,255,.28) 0%, rgba(255,255,255,.14) 100%);
        }

        .message-row{
            display:flex;
        }

        .message-row.mine{
            justify-content:flex-end;
        }

        .message-row.theirs{
            justify-content:flex-start;
        }

        .message-bubble{
          display:inline-block;
          width:auto;
         max-width:240px;
         padding:8px 10px 5px;
         border-radius:14px;
         font-size:12px;
         line-height:1.4;
         font-weight:600;
         box-shadow:var(--shadow-soft);
         white-space:pre-wrap;
         word-break:break-word;
}

        .message-row.mine .message-bubble{
            background:linear-gradient(90deg,#8b5cf6 0%,#d946ef 50%,#ec4899 100%);
            color:#fff;
            border-bottom-left-radius:16px;
            border-bottom-right-radius:6px;
        }

        .message-row.theirs .message-bubble{
            background:rgba(255,255,255,.92);
            border:1px solid rgba(236,72,153,.08);
            color:#374151;
            border-bottom-right-radius:16px;
            border-bottom-left-radius:6px;
        }

       

    .message-meta{
    margin-top:2px;
    font-size:7px;}
        .message-row.mine .message-meta{
            color:rgba(255,255,255,.92);
        }

        .message-row.theirs .message-meta{
            color:#8b93a6;
        }

        .composer{
            padding:12px 14px;
            border-top:1px solid rgba(236,72,153,.08);
            background:rgba(255,255,255,.48);
        }

        .composer form{
            display:flex;
            flex-direction:column;
            gap:10px;
        }

        .composer textarea{
            width:100%;
            min-height:52px;
            max-height:88px;
            resize:vertical;
            border:1px solid rgba(236,72,153,.10);
            border-radius:14px;
            padding:10px 12px;
            font-family:"Cairo",sans-serif;
            font-size:12px;
            font-weight:600;
            line-height:1.7;
            color:#374151;
            outline:none;
            background:rgba(255,255,255,.86);
        }

        .composer textarea:focus{
            border-color:#d2bcff;
            box-shadow:0 0 0 4px rgba(139, 92, 246, .08);
        }

        .composer-actions{
            display:flex;
            justify-content:space-between;
            align-items:center;
            gap:10px;
            flex-wrap:wrap;
        }

        .composer-note{
            color:#8b93a6;
            font-size:12px;
            font-weight:600;
        }

        .btn,
        .btn-outline,
        .btn-soft,
        .btn-disabled{
            min-height:42px;
            border:none;
            border-radius:16px;
            padding:0 18px;
            font-family:"Cairo",sans-serif;
            font-size:13px;
            font-weight:700;
            cursor:pointer;
            transition:all .22s ease;
            display:inline-flex;
            align-items:center;
            justify-content:center;
            white-space:nowrap;
        }

        .btn{
            color:#fff;
            background:linear-gradient(90deg,#ec4899 0%, #d946ef 100%);
            box-shadow:0 12px 24px rgba(236,72,153,.18);
        }

        .btn:hover{
            transform:translateY(-2px);
        }

        .btn-outline{
            color:#7c3aed;
            background:rgba(255,255,255,.78);
            border:1px solid rgba(167,139,250,.26);
        }

        .btn-soft{
            color:#7c3aed;
            background:linear-gradient(180deg,#faf5ff 0%, #fff 100%);
            border:1px solid rgba(167,139,250,.26);
        }

        .btn-disabled{
            color:#9ca3af;
            background:#f3f4f6;
            border:1px solid #e5e7eb;
            cursor:not-allowed;
            pointer-events:none;
        }

        .empty-state{
            padding:30px 20px;
            text-align:center;
            margin:12px;
        }

        .empty-state h3{
            margin:14px 0 8px;
            font-size:21px;
            font-weight:700;
            color:#374151;
        }

        .empty-state p{
            margin:0;
            font-size:13px;
            font-weight:500;
            color:#7b8190;
            line-height:1.9;
        }

        @media (max-width:1100px){
            .hero-grid,
            .chat-layout{
                grid-template-columns:1fr;
            }

            .conversation-list{
                max-height:320px;
            }

            .chat-body{
                max-height:400px;
            }
        }

        @media (max-width:700px){
            .topbar-inner{
                justify-content:center;
            }

            .brand-mark{
                width:52px;
                height:52px;
            }

            .nav-links{
                justify-content:center;
            }

            .page{
                padding:20px 0 36px;
            }

            .hero-card,
            .side-card,
            .chat-card,
            .empty-state{
                border-radius:22px;
            }

            .hero-card{
                padding:18px 16px;
            }

            .hero-title,
            .section-title,
            .chat-head h3{
                font-size:20px;
            }

            .hero-pills{
                grid-template-columns:1fr;
            }

            .conversation-top,
            .composer-actions{
                flex-direction:column;
                align-items:flex-start;
            }

            .message-bubble{
                max-width:88%;
            }

            .btn,
            .btn-outline,
            .btn-soft,
            .btn-disabled{
                width:100%;
            }

            .composer textarea{
                min-height:48px;
                max-height:80px;
                font-size:12px;
            }
        }
    </style>
</head>
<body>

<header class="topbar">
    <div class="container topbar-inner">
        <div class="brand-mark">
            <img src="images/logo.png" alt="شعار الشركة">
        </div>

        <nav class="nav-links">
            <a class="nav-link" href="dashboard.php">الرئيسية</a>

            <?php if ($msg_isDriver): ?>
                <a class="nav-link" href="add_ride.php">إضافة رحلة</a>
                <a class="nav-link" href="my_rides.php">رحلاتي</a>
                <a class="nav-link" href="my_bookings.php">طلبات الحجز</a>
                <a class="nav-link active" href="messages.php">الدردشة</a>
            <?php else: ?>
                <a class="nav-link" href="search_rides.php">استعراض الرحلات</a>
                <a class="nav-link" href="my_bookings.php">حجوزاتي</a>
                <a class="nav-link" href="recommendations.php">التوصيات</a>
                <a class="nav-link active" href="messages.php">الدردشة</a>
            <?php endif; ?>

            <a class="nav-link" href="logout.php">خروج</a>
        </nav>
    </div>
</header>

<main class="page">
    <div class="container">
        <div class="page-container">

            <section class="hero-card">
                <div class="hero-grid">
                    <div>
                        <div class="hero-badge"><?php echo $msg_isDriver ? 'لوحة السائقة' : 'حساب راكبة'; ?></div>
                        <h1 class="hero-title">الدردشة</h1>
                        <p class="hero-text">
                            من هنا يمكنكِ تبادل الرسائل بين السائقة والراكبة بخصوص الحجز والرحلة والمواعيد، داخل نفس هوية منصة دربنا واحد.
                        </p>
                    </div>

                    <div class="hero-pills">
                        <div class="hero-pill">
                            <div class="value"><?php echo (int)$msg_totalConversations; ?></div>
                            <div class="label">إجمالي المحادثات</div>
                        </div>

                        <div class="hero-pill">
                            <div class="value"><?php echo (int)$msg_totalUnread; ?></div>
                            <div class="label">رسائل غير مقروءة</div>
                        </div>
                    </div>
                </div>

                <?php if ($msg_success !== '' || $msg_error !== '' || $msg_notice !== ''): ?>
                    <div class="alerts">
                        <?php if ($msg_success !== ''): ?>
                            <div class="alert success"><?php echo msg_h($msg_success); ?></div>
                        <?php endif; ?>

                        <?php if ($msg_error !== ''): ?>
                            <div class="alert error"><?php echo msg_h($msg_error); ?></div>
                        <?php endif; ?>

                        <?php if ($msg_notice !== ''): ?>
                            <div class="alert warning"><?php echo msg_h($msg_notice); ?></div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </section>

            <section class="chat-layout">

                <aside class="side-card">
                    <div class="side-head">
                        <h2 class="section-title">المحادثات</h2>
                        <p class="section-subtitle">كل الأطراف الذين تم التواصل معهم</p>
                    </div>

                    <div class="conversation-list">
                        <?php if (empty($msg_conversations)): ?>
                            <div class="empty-state">
                                <h3>لا توجد محادثات بعد</h3>
                                <p>ابدئي المحادثة من صفحة الحجوزات أو من صفحة الرحلات.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($msg_conversations as $conv): ?>
                                <?php
                                    $convPartnerId = (int)($conv['partner_id'] ?? 0);
                                    $convActive = ($convPartnerId === $msg_activePartnerId);
                                    $convLink = "messages.php?user_id=" . $convPartnerId;

                                    if ($msg_activeBookingId > 0 && $convActive) {
                                        $convLink .= "&booking_id=" . $msg_activeBookingId;
                                    }
                                    if ($msg_activeRideId > 0 && $convActive) {
                                        $convLink .= "&ride_id=" . $msg_activeRideId;
                                    }
                                ?>
                                <a class="conversation-item <?php echo $convActive ? 'active' : ''; ?>" href="<?php echo msg_h($convLink); ?>">
                                    <div class="conversation-top">
                                        <div class="conversation-name">
                                            <?php echo msg_h($conv['partner_name'] ?: ('مستخدم #' . $convPartnerId)); ?>
                                        </div>

                                        <div class="conversation-side">
                                            <?php if ((int)($conv['unread_count'] ?? 0) > 0): ?>
                                                <span class="conversation-badge"><?php echo (int)$conv['unread_count']; ?></span>
                                            <?php endif; ?>

                                            <span class="conversation-time">
                                                <?php echo msg_h(msg_format_time($conv['last_message_time'] ?? '')); ?>
                                            </span>
                                        </div>
                                    </div>

                                    <div class="conversation-preview">
                                        <?php echo msg_h(msg_safe_preview((string)($conv['last_message'] ?? ''))); ?>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </aside>

                <section class="chat-card chat-main">
                    <div class="chat-head">
                        <?php if ($msg_activePartnerId > 0): ?>
                            <h3>المحادثة مع <?php echo msg_h($msg_activePartnerName !== '' ? $msg_activePartnerName : ('مستخدم #' . $msg_activePartnerId)); ?></h3>
                            <p>يمكنكِ إرسال الرسائل بشكل مباشر وسريع من هنا.</p>

                            <?php if ($msg_activeBookingId > 0 || $msg_activeRideId > 0): ?>
                                <div class="context-badges">
                                    <?php if ($msg_activeBookingId > 0): ?>
                                        <span class="context-badge">📄 الحجز #<?php echo (int)$msg_activeBookingId; ?></span>
                                    <?php endif; ?>

                                    <?php if ($msg_activeRideId > 0): ?>
                                        <span class="context-badge">🚗 الرحلة #<?php echo (int)$msg_activeRideId; ?></span>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <h3>اختاري محادثة</h3>
                            <p>افتحي أي محادثة من القائمة الجانبية أو من زر الدردشة الموجود داخل الحجوزات أو الرحلات.</p>
                        <?php endif; ?>
                    </div>

                    <div class="chat-body" id="chatBody">
                        <?php if (!$msg_messagesTableReady): ?>
                            <div class="empty-state">
                                <h3>نظام الرسائل غير جاهز حاليًا</h3>
                                <p>تأكدي من وجود جدول messages بشكل صحيح في قاعدة البيانات.</p>
                            </div>

                        <?php elseif ($msg_activePartnerId <= 0): ?>
                            <div class="empty-state">
                                <h3>ابدئي أو افتحي محادثة</h3>
                                <p>اختاري محادثة من القائمة أو ادخلي من زر الدردشة داخل الحجز.</p>
                            </div>

                        <?php elseif (empty($msg_threadMessages)): ?>
                            <div class="empty-state">
                                <h3>لا توجد رسائل بعد</h3>
                                <p>ابدئي أول رسالة الآن، وستظهر مباشرة هنا.</p>
                            </div>

                        <?php else: ?>
                            <?php foreach ($msg_threadMessages as $msg): ?>
                                <?php $isMine = ((int)$msg['sender_id'] === $msg_currentUserId); ?>
                               <div class="message-row <?php echo $isMine ? 'mine' : 'theirs'; ?>">

                                <div class="message-wrap">

                                <div class="message-bubble">
                                       <?php echo nl2br(msg_h((string)($msg['message_text'] ?? ''))); ?>
                                  </div>

                                  <div class="message-meta">
                              <span><?php echo msg_h((string)($msg['sender_name'] ?? '')); ?></span>

                              <span>
                               <?php echo msg_h(msg_format_time($msg['created_at'] ?? '')); ?>
                                </span>

                           <?php if ($isMine): ?>
                     <span>
                    <?php echo ((int)($msg['is_read'] ?? 0) === 1) ? 'تمت القراءة' : 'تم الإرسال'; ?>
                  </span>
            <?php endif; ?>
        </div>

    </div>

</div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <div class="composer">
                        <?php if ($msg_messagesTableReady && $msg_activePartnerId > 0): ?>
                            <form method="post">
                                <input type="hidden" name="action" value="send_message">
                                <input type="hidden" name="partner_id" value="<?php echo (int)$msg_activePartnerId; ?>">
                                <input type="hidden" name="booking_id" value="<?php echo (int)$msg_activeBookingId; ?>">
                                <input type="hidden" name="ride_id" value="<?php echo (int)$msg_activeRideId; ?>">

                                <textarea name="message_text" rows="1" placeholder="اكتبي رسالتك هنا..." required><?php echo msg_h($msg_draftMessage); ?></textarea>

                                <div class="composer-actions">
                                    <div class="composer-note">الحد الأقصى للرسالة 3000 حرف</div>
                                    <button type="submit" class="btn">إرسال الرسالة</button>
                                </div>
                            </form>
                        <?php else: ?>
                            <button type="button" class="btn-disabled">الإرسال غير متاح الآن</button>
                        <?php endif; ?>
                    </div>
                </section>

            </section>

        </div>
    </div>
</main>

<script>
(function () {
    var chatBody = document.getElementById('chatBody');
    if (chatBody) {
        chatBody.scrollTop = chatBody.scrollHeight;
    }
})();
</script>

</body>
</html>
