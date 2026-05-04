<?php
session_start();
require_once __DIR__ . '/db_connect.php';

$br_conn = null;

foreach (['conn', 'mysqli', 'db', 'connection', 'link'] as $varName) {
    if (isset($GLOBALS[$varName]) && $GLOBALS[$varName] instanceof mysqli) {
        $br_conn = $GLOBALS[$varName];
        break;
    }
}

if (!$br_conn && function_exists('db_connect')) {
    $tmp = @db_connect();
    if ($tmp instanceof mysqli) {
        $br_conn = $tmp;
    }
}

if (!$br_conn && function_exists('connectDB')) {
    $tmp = @connectDB();
    if ($tmp instanceof mysqli) {
        $br_conn = $tmp;
    }
}

if (!$br_conn && function_exists('getDBConnection')) {
    $tmp = @getDBConnection();
    if ($tmp instanceof mysqli) {
        $br_conn = $tmp;
    }
}

if (!$br_conn && isset($conn) && $conn instanceof mysqli) {
    $br_conn = $conn;
}

if (!$br_conn instanceof mysqli) {
    die('تعذر الاتصال بقاعدة البيانات.');
}

@$br_conn->set_charset('utf8mb4');

if (!function_exists('br_h')) {
    function br_h($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('br_table_exists')) {
    function br_table_exists(mysqli $conn, string $table): bool
    {
        $table = trim($table);
        if ($table === '') {
            return false;
        }

        $safe = $conn->real_escape_string($table);
        $result = $conn->query("SHOW TABLES LIKE '{$safe}'");

        return $result instanceof mysqli_result && $result->num_rows > 0;
    }
}

if (!function_exists('br_first_existing_table')) {
    function br_first_existing_table(mysqli $conn, array $tables): string
    {
        foreach ($tables as $table) {
            if (br_table_exists($conn, $table)) {
                return $table;
            }
        }
        return '';
    }
}

if (!function_exists('br_column_exists')) {
    function br_column_exists(mysqli $conn, string $table, string $column): bool
    {
        if ($table === '' || $column === '') {
            return false;
        }

        $safeTable = $conn->real_escape_string($table);
        $safeColumn = $conn->real_escape_string($column);
        $result = $conn->query("SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeColumn}'");

        return $result instanceof mysqli_result && $result->num_rows > 0;
    }
}

if (!function_exists('br_first_existing_column')) {
    function br_first_existing_column(mysqli $conn, string $table, array $columns): string
    {
        foreach ($columns as $column) {
            if (br_column_exists($conn, $table, $column)) {
                return $column;
            }
        }
        return '';
    }
}

if (!function_exists('br_get_session_user_id')) {
    function br_get_session_user_id(): int
    {
        $candidates = [
            $_SESSION['user_id'] ?? null,
            $_SESSION['id'] ?? null,
            $_SESSION['uid'] ?? null,
            $_SESSION['user']['id'] ?? null,
            $_SESSION['user']['user_id'] ?? null,
            $_SESSION['user']['uid'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if ($candidate !== null && $candidate !== '' && is_numeric($candidate)) {
                return (int) $candidate;
            }
        }

        return 0;
    }
}

if (!function_exists('br_set_flash')) {
    function br_set_flash(string $type, string $message): void
    {
        $_SESSION['br_flash'] = [
            'type' => $type,
            'message' => $message,
        ];
    }
}

if (!function_exists('br_get_flash')) {
    function br_get_flash(): ?array
    {
        if (!isset($_SESSION['br_flash']) || !is_array($_SESSION['br_flash'])) {
            return null;
        }

        $flash = $_SESSION['br_flash'];
        unset($_SESSION['br_flash']);
        return $flash;
    }
}

if (!function_exists('br_redirect_self')) {
    function br_redirect_self(): void
    {
        header('Location: booking_requests.php');
        exit();
    }
}

if (!function_exists('br_normalize_status')) {
    function br_normalize_status($status): string
    {
        $status = trim(mb_strtolower((string) $status, 'UTF-8'));

        $map = [
            'pending' => 'pending',
            'awaiting' => 'pending',
            'requested' => 'pending',
            'under_review' => 'pending',
            'قيد الانتظار' => 'pending',
            'معلق' => 'pending',
            'بانتظار الموافقة' => 'pending',

            'accepted' => 'accepted',
            'approved' => 'accepted',
            'confirmed' => 'accepted',
            'مقبول' => 'accepted',
            'تم القبول' => 'accepted',
            'مؤكد' => 'accepted',

            'rejected' => 'rejected',
            'declined' => 'rejected',
            'refused' => 'rejected',
            'مرفوض' => 'rejected',
            'تم الرفض' => 'rejected',

            'completed' => 'completed',
            'done' => 'completed',
            'finished' => 'completed',
            'مكتمل' => 'completed',
            'مكتملة' => 'completed',
            'تمت الرحلة' => 'completed',

            'cancelled' => 'cancelled',
            'canceled' => 'cancelled',
            'ملغي' => 'cancelled',
            'ملغية' => 'cancelled',
            'تم الإلغاء' => 'cancelled',
        ];

        return $map[$status] ?? $status;
    }
}

if (!function_exists('br_booking_status_meta')) {
    function br_booking_status_meta($status): array
    {
        $normalized = br_normalize_status($status);

        switch ($normalized) {
            case 'pending':
                return ['label' => 'قيد الانتظار', 'class' => 'status-pending'];
            case 'accepted':
                return ['label' => 'مقبولة', 'class' => 'status-accepted'];
            case 'rejected':
                return ['label' => 'مرفوضة', 'class' => 'status-rejected'];
            case 'completed':
                return ['label' => 'مكتملة', 'class' => 'status-completed'];
            case 'cancelled':
                return ['label' => 'ملغية', 'class' => 'status-cancelled'];
            default:
                return ['label' => ((string) $status !== '' ? (string) $status : 'غير محدد'), 'class' => 'status-default'];
        }
    }
}

if (!function_exists('br_is_driver_role')) {
    function br_is_driver_role($role): bool
    {
        $role = trim(mb_strtolower((string) $role, 'UTF-8'));
        if ($role === '') {
            return false;
        }

        $known = [
            'driver',
            'captain',
            'pilot',
            'سائق',
            'سائقة',
            'كابتن',
            'قائد',
            'قائدة',
            'موصل',
            'موصلة',
        ];

        if (in_array($role, $known, true)) {
            return true;
        }

        $needles = ['driver', 'captain', 'سائق', 'سائقة', 'كابتن', 'قائد', 'قائدة'];
        foreach ($needles as $needle) {
            if (mb_strpos($role, $needle, 0, 'UTF-8') !== false) {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('br_ensure_ratings_table')) {
    function br_ensure_ratings_table(mysqli $conn, string $table = 'ratings'): bool
    {
        if (br_table_exists($conn, $table)) {
            return true;
        }

        $sql = "
            CREATE TABLE IF NOT EXISTS `{$table}` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `booking_id` INT UNSIGNED DEFAULT NULL,
                `ride_id` INT UNSIGNED DEFAULT NULL,
                `rater_id` INT UNSIGNED DEFAULT NULL,
                `rated_user_id` INT UNSIGNED DEFAULT NULL,
                `rater_role` VARCHAR(50) DEFAULT NULL,
                `rating` TINYINT UNSIGNED DEFAULT NULL,
                `comment` TEXT DEFAULT NULL,
                `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ";

        return (bool) $conn->query($sql);
    }
}

if (!function_exists('br_pick_existing_file')) {
    function br_pick_existing_file(array $candidates, string $fallback): string
    {
        foreach ($candidates as $file) {
            if (file_exists(__DIR__ . '/' . $file)) {
                return $file;
            }
        }
        return $fallback;
    }
}

if (!function_exists('br_format_value')) {
    function br_format_value($value, string $fallback = '—'): string
    {
        $value = trim((string) $value);
        return $value !== '' ? $value : $fallback;
    }
}

$br_currentUserId = br_get_session_user_id();
if ($br_currentUserId <= 0) {
    header('Location: login.php');
    exit();
}

$usersTable    = br_first_existing_table($br_conn, ['users', 'user', 'accounts', 'members']);
$ridesTable    = br_first_existing_table($br_conn, ['rides', 'trip_offers', 'ride_posts']);
$bookingsTable = br_first_existing_table($br_conn, ['bookings', 'reservations', 'ride_bookings', 'booking_requests']);
$ratingsTable  = br_first_existing_table($br_conn, ['ratings', 'reviews', 'driver_ratings']);

if ($ratingsTable === '') {
    $ratingsTable = 'ratings';
}

$br_ratingsTableReady = br_ensure_ratings_table($br_conn, $ratingsTable);

if ($ridesTable === '' || $bookingsTable === '') {
    die('الجداول الأساسية المطلوبة غير متوفرة.');
}

$br_userIdCol   = $usersTable ? br_first_existing_column($br_conn, $usersTable, ['id', 'user_id', 'uid']) : '';
$br_userNameCol = $usersTable ? br_first_existing_column($br_conn, $usersTable, ['full_name', 'name', 'username', 'display_name', 'first_name']) : '';
$br_userRoleCol = $usersTable ? br_first_existing_column($br_conn, $usersTable, ['role', 'user_type', 'account_type', 'type']) : '';

$br_rideIdCol             = br_first_existing_column($br_conn, $ridesTable, ['id', 'ride_id']);
$br_rideDriverCol         = br_first_existing_column($br_conn, $ridesTable, ['driver_id', 'captain_id', 'user_id', 'owner_id', 'created_by']);
$br_rideFromCol           = br_first_existing_column($br_conn, $ridesTable, ['from_location', 'pickup_location', 'from_city', 'origin', 'source', 'start_location', 'from']);
$br_rideToCol             = br_first_existing_column($br_conn, $ridesTable, ['to_location', 'destination', 'to_city', 'arrival', 'end_location', 'to']);
$br_rideDateCol           = br_first_existing_column($br_conn, $ridesTable, ['ride_date', 'date', 'trip_date', 'departure_date']);
$br_rideTimeCol           = br_first_existing_column($br_conn, $ridesTable, ['ride_time', 'time', 'departure_time']);
$br_rideAvailableSeatsCol = br_first_existing_column($br_conn, $ridesTable, ['available_seats', 'seats_available', 'remaining_seats', 'available', 'free_seats']);
$br_rideTotalSeatsCol     = br_first_existing_column($br_conn, $ridesTable, ['total_seats', 'seats', 'capacity', 'seat_count']);
$br_ridePriceCol          = br_first_existing_column($br_conn, $ridesTable, ['price', 'fare', 'cost', 'amount']);
$br_rideNotesCol          = br_first_existing_column($br_conn, $ridesTable, ['notes', 'ride_notes', 'details', 'description']);

$br_bookingIdCol        = br_first_existing_column($br_conn, $bookingsTable, ['id', 'booking_id', 'reservation_id']);
$br_bookingRideCol      = br_first_existing_column($br_conn, $bookingsTable, ['ride_id', 'trip_id']);
$br_bookingPassengerCol = br_first_existing_column($br_conn, $bookingsTable, ['passenger_id', 'user_id', 'rider_id', 'customer_id', 'booked_by']);
$br_bookingStatusCol    = br_first_existing_column($br_conn, $bookingsTable, ['status', 'booking_status', 'state']);
$br_bookingSeatsCol     = br_first_existing_column($br_conn, $bookingsTable, ['seats_booked', 'seats', 'requested_seats', 'passengers_count', 'qty']);
$br_bookingCreatedCol   = br_first_existing_column($br_conn, $bookingsTable, ['created_at', 'booking_date', 'reserved_at', 'created_on']);
$br_bookingNotesCol     = br_first_existing_column($br_conn, $bookingsTable, ['notes', 'message', 'booking_notes', 'comment']);
$br_bookingPriceCol     = br_first_existing_column($br_conn, $bookingsTable, ['price', 'total_price', 'amount']);
$br_bookingRatedCol     = br_first_existing_column($br_conn, $bookingsTable, ['rated', 'is_rated']);

$br_ratingBookingCol = $br_ratingsTableReady ? br_first_existing_column($br_conn, $ratingsTable, ['booking_id', 'reservation_id']) : '';
$br_ratingRaterCol   = $br_ratingsTableReady ? br_first_existing_column($br_conn, $ratingsTable, ['rater_id', 'reviewer_id', 'from_user_id', 'user_id']) : '';
$br_ratingRatedCol   = $br_ratingsTableReady ? br_first_existing_column($br_conn, $ratingsTable, ['rated_user_id', 'rated_id', 'ratee_id', 'target_user_id', 'driver_id']) : '';
$br_ratingRoleCol    = $br_ratingsTableReady ? br_first_existing_column($br_conn, $ratingsTable, ['rater_role']) : '';

$requiredColumns = [
    $br_rideIdCol,
    $br_rideDriverCol,
    $br_bookingIdCol,
    $br_bookingRideCol,
    $br_bookingPassengerCol,
    $br_bookingStatusCol,
];

foreach ($requiredColumns as $col) {
    if ($col === '') {
        die('تعذر تحديد بنية قاعدة البيانات المطلوبة لصفحة طلبات الحجز.');
    }
}

$br_fullName = (string) ($_SESSION['full_name'] ?? $_SESSION['name'] ?? $_SESSION['username'] ?? 'المستخدمة');
$br_roleText = (string) ($_SESSION['role'] ?? ($_SESSION['user']['role'] ?? ''));

if ($usersTable !== '' && $br_userIdCol !== '') {
    $parts = [];
    if ($br_userNameCol !== '') {
        $parts[] = "`{$br_userNameCol}` AS full_name";
    }
    if ($br_userRoleCol !== '') {
        $parts[] = "`{$br_userRoleCol}` AS role_name";
    }

    if (!empty($parts)) {
        $sql = "SELECT " . implode(', ', $parts) . " FROM `{$usersTable}` WHERE `{$br_userIdCol}` = ? LIMIT 1";
        $stmt = $br_conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param('i', $br_currentUserId);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res instanceof mysqli_result && $user = $res->fetch_assoc()) {
                if (!empty($user['full_name'])) {
                    $br_fullName = (string) $user['full_name'];
                }
                if (!empty($user['role_name'])) {
                    $br_roleText = (string) $user['role_name'];
                }
            }
            $stmt->close();
        }
    }
}

$br_isDriver = br_is_driver_role($br_roleText);

if (!$br_isDriver && $br_rideDriverCol !== '') {
    $sql = "SELECT COUNT(*) AS total FROM `{$ridesTable}` WHERE `{$br_rideDriverCol}` = ? LIMIT 1";
    $stmt = $br_conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('i', $br_currentUserId);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res instanceof mysqli_result) {
            $row = $res->fetch_assoc();
            $br_isDriver = ((int) ($row['total'] ?? 0) > 0);
        }
        $stmt->close();
    }
}

if (!$br_isDriver) {
    header('Location: my_bookings.php');
    exit();
}

$br_currentPage   = basename($_SERVER['PHP_SELF']);
$br_dashboardLink = br_pick_existing_file(['dashboard.php', 'driver_dashboard.php'], 'dashboard.php');
$br_addRideLink   = br_pick_existing_file(['add_ride.php', 'create_ride.php'], 'add_ride.php');
$br_myRidesLink   = br_pick_existing_file(['my_rides.php', 'rides.php'], 'my_rides.php');
$br_chatLink      = br_pick_existing_file(['messages.php', 'chat.php'], 'messages.php');
$br_logoutLink    = br_pick_existing_file(['logout.php'], 'logout.php');
$br_ratingPage    = br_pick_existing_file(['rate_trip.php', 'rate_user.php', 'rating.php', 'add_rating.php'], 'rate_trip.php');

$br_getDriverBooking = function (int $bookingId, bool $forUpdate = false) use (
    $br_conn,
    $bookingsTable,
    $ridesTable,
    $br_bookingIdCol,
    $br_bookingRideCol,
    $br_bookingPassengerCol,
    $br_bookingStatusCol,
    $br_bookingSeatsCol,
    $br_rideIdCol,
    $br_rideDriverCol,
    $br_rideAvailableSeatsCol,
    $br_currentUserId
): ?array {
    $bookingSeatsExpr   = $br_bookingSeatsCol !== '' ? "b.`{$br_bookingSeatsCol}`" : "1";
    $availableSeatsExpr = $br_rideAvailableSeatsCol !== '' ? "r.`{$br_rideAvailableSeatsCol}`" : "NULL";

    $sql = "
        SELECT
            b.`{$br_bookingIdCol}` AS booking_id,
            b.`{$br_bookingStatusCol}` AS booking_status,
            {$bookingSeatsExpr} AS booked_seats,
            b.`{$br_bookingPassengerCol}` AS passenger_id,
            r.`{$br_rideIdCol}` AS ride_id,
            {$availableSeatsExpr} AS available_seats
        FROM `{$bookingsTable}` b
        INNER JOIN `{$ridesTable}` r
            ON r.`{$br_rideIdCol}` = b.`{$br_bookingRideCol}`
        WHERE b.`{$br_bookingIdCol}` = ?
          AND r.`{$br_rideDriverCol}` = ?
        LIMIT 1
    ";

    if ($forUpdate) {
        $sql .= " FOR UPDATE";
    }

    $stmt = $br_conn->prepare($sql);
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('ii', $bookingId, $br_currentUserId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = ($res instanceof mysqli_result) ? $res->fetch_assoc() : null;
    $stmt->close();

    return $row ?: null;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action    = trim((string) ($_POST['action'] ?? ''));
    $bookingId = (int) ($_POST['booking_id'] ?? 0);

    if ($bookingId <= 0) {
        br_set_flash('error', 'الطلب غير صالح.');
        br_redirect_self();
    }

    try {
        if ($action === 'approve_booking') {
            $br_conn->begin_transaction();

            $booking = $br_getDriverBooking($bookingId, true);
            if (!$booking) {
                throw new RuntimeException('تعذر العثور على الطلب.');
            }

            $statusNormalized = br_normalize_status($booking['booking_status'] ?? '');
            $requestedSeats   = max(1, (int) ($booking['booked_seats'] ?? 1));

            if ($statusNormalized === 'accepted') {
                throw new RuntimeException('تم قبول هذا الطلب مسبقًا.');
            }

            if (in_array($statusNormalized, ['rejected', 'cancelled', 'completed'], true)) {
                throw new RuntimeException('لا يمكن قبول هذا الطلب بحالته الحالية.');
            }

            if ($br_rideAvailableSeatsCol !== '') {
                $availableSeats = (int) ($booking['available_seats'] ?? 0);
                if ($availableSeats < $requestedSeats) {
                    throw new RuntimeException('عدد المقاعد المتاحة لا يكفي لقبول هذا الطلب.');
                }

                $rideId = (int) $booking['ride_id'];
                $rideUpdate = $br_conn->prepare("
                    UPDATE `{$ridesTable}`
                    SET `{$br_rideAvailableSeatsCol}` = `{$br_rideAvailableSeatsCol}` - ?
                    WHERE `{$br_rideIdCol}` = ?
                ");
                if (!$rideUpdate) {
                    throw new RuntimeException('تعذر تحديث المقاعد المتاحة.');
                }
                $rideUpdate->bind_param('ii', $requestedSeats, $rideId);
                $rideUpdate->execute();
                $rideUpdate->close();
            }

            $newStatus = 'accepted';
            $stmt = $br_conn->prepare("
                UPDATE `{$bookingsTable}`
                SET `{$br_bookingStatusCol}` = ?
                WHERE `{$br_bookingIdCol}` = ?
            ");
            if (!$stmt) {
                throw new RuntimeException('تعذر تحديث حالة الطلب.');
            }
            $stmt->bind_param('si', $newStatus, $bookingId);
            $stmt->execute();
            $stmt->close();

            $br_conn->commit();
            br_set_flash('success', 'تم قبول الطلب بنجاح.');
            br_redirect_self();
        }

        if ($action === 'reject_booking') {
            $br_conn->begin_transaction();

            $booking = $br_getDriverBooking($bookingId, true);
            if (!$booking) {
                throw new RuntimeException('تعذر العثور على الطلب.');
            }

            $statusNormalized = br_normalize_status($booking['booking_status'] ?? '');
            $requestedSeats   = max(1, (int) ($booking['booked_seats'] ?? 1));

            if (in_array($statusNormalized, ['rejected', 'cancelled'], true)) {
                throw new RuntimeException('تم رفض أو إلغاء هذا الطلب مسبقًا.');
            }

            if ($statusNormalized === 'accepted' && $br_rideAvailableSeatsCol !== '') {
                $rideId = (int) $booking['ride_id'];
                $rideUpdate = $br_conn->prepare("
                    UPDATE `{$ridesTable}`
                    SET `{$br_rideAvailableSeatsCol}` = `{$br_rideAvailableSeatsCol}` + ?
                    WHERE `{$br_rideIdCol}` = ?
                ");
                if (!$rideUpdate) {
                    throw new RuntimeException('تعذر استعادة المقاعد.');
                }
                $rideUpdate->bind_param('ii', $requestedSeats, $rideId);
                $rideUpdate->execute();
                $rideUpdate->close();
            }

            $newStatus = 'rejected';
            $stmt = $br_conn->prepare("
                UPDATE `{$bookingsTable}`
                SET `{$br_bookingStatusCol}` = ?
                WHERE `{$br_bookingIdCol}` = ?
            ");
            if (!$stmt) {
                throw new RuntimeException('تعذر تحديث حالة الطلب.');
            }
            $stmt->bind_param('si', $newStatus, $bookingId);
            $stmt->execute();
            $stmt->close();

            $br_conn->commit();
            br_set_flash('success', 'تم رفض الطلب بنجاح.');
            br_redirect_self();
        }

        if ($action === 'complete_trip') {
            $booking = $br_getDriverBooking($bookingId, false);
            if (!$booking) {
                throw new RuntimeException('تعذر العثور على الطلب.');
            }

            $statusNormalized = br_normalize_status($booking['booking_status'] ?? '');
            if ($statusNormalized !== 'accepted') {
                throw new RuntimeException('لا يمكن إنهاء الرحلة إلا بعد قبول الطلب.');
            }

            $newStatus = 'completed';
            $stmt = $br_conn->prepare("
                UPDATE `{$bookingsTable}`
                SET `{$br_bookingStatusCol}` = ?
                WHERE `{$br_bookingIdCol}` = ?
            ");
            if (!$stmt) {
                throw new RuntimeException('تعذر تحديث حالة الطلب.');
            }
            $stmt->bind_param('si', $newStatus, $bookingId);
            $stmt->execute();
            $stmt->close();

            br_set_flash('success', 'تم إنهاء الرحلة بنجاح.');
            br_redirect_self();
        }

        br_set_flash('error', 'الإجراء غير معروف.');
        br_redirect_self();
    } catch (Throwable $e) {
        @ $br_conn->rollback();
        br_set_flash('error', $e->getMessage() !== '' ? $e->getMessage() : 'حدث خطأ غير متوقع.');
        br_redirect_self();
    }
}

$br_flash = br_get_flash();

$bookingNotesExpr   = $br_bookingNotesCol !== '' ? "b.`{$br_bookingNotesCol}`" : "''";
$bookingPriceExpr   = $br_bookingPriceCol !== '' ? "b.`{$br_bookingPriceCol}`" : "NULL";
$bookingCreatedExpr = $br_bookingCreatedCol !== '' ? "b.`{$br_bookingCreatedCol}`" : "NULL";
$bookingSeatsExpr   = $br_bookingSeatsCol !== '' ? "b.`{$br_bookingSeatsCol}`" : "1";

$rideFromExpr           = $br_rideFromCol !== '' ? "r.`{$br_rideFromCol}`" : "''";
$rideToExpr             = $br_rideToCol !== '' ? "r.`{$br_rideToCol}`" : "''";
$rideDateExpr           = $br_rideDateCol !== '' ? "r.`{$br_rideDateCol}`" : "NULL";
$rideTimeExpr           = $br_rideTimeCol !== '' ? "r.`{$br_rideTimeCol}`" : "NULL";
$rideAvailableSeatsExpr = $br_rideAvailableSeatsCol !== '' ? "r.`{$br_rideAvailableSeatsCol}`" : "NULL";
$rideTotalSeatsExpr     = $br_rideTotalSeatsCol !== '' ? "r.`{$br_rideTotalSeatsCol}`" : "NULL";
$ridePriceExpr          = $br_ridePriceCol !== '' ? "r.`{$br_ridePriceCol}`" : "NULL";
$rideNotesExpr          = $br_rideNotesCol !== '' ? "r.`{$br_rideNotesCol}`" : "''";

$userJoin   = '';
$userSelect = "NULL AS passenger_name, 'راكبة' AS passenger_role";

if ($usersTable !== '' && $br_userIdCol !== '') {
    $userJoin = "LEFT JOIN `{$usersTable}` u ON u.`{$br_userIdCol}` = b.`{$br_bookingPassengerCol}`";
    $nameExpr = $br_userNameCol !== '' ? "u.`{$br_userNameCol}`" : "NULL";
    $roleExpr = $br_userRoleCol !== '' ? "u.`{$br_userRoleCol}`" : "'راكبة'";
    $userSelect = "{$nameExpr} AS passenger_name, {$roleExpr} AS passenger_role";
}

$orderByExpr = $br_bookingCreatedCol !== ''
    ? "b.`{$br_bookingCreatedCol}` DESC, b.`{$br_bookingIdCol}` DESC"
    : "b.`{$br_bookingIdCol}` DESC";

$br_bookings = [];

$listSql = "
    SELECT
        b.`{$br_bookingIdCol}` AS booking_id,
        b.`{$br_bookingPassengerCol}` AS passenger_id,
        b.`{$br_bookingStatusCol}` AS booking_status,
        {$bookingSeatsExpr} AS booked_seats,
        {$bookingNotesExpr} AS booking_notes,
        {$bookingPriceExpr} AS booking_price,
        {$bookingCreatedExpr} AS created_at,
        r.`{$br_rideIdCol}` AS ride_id,
        {$rideFromExpr} AS route_from,
        {$rideToExpr} AS route_to,
        {$rideDateExpr} AS ride_date,
        {$rideTimeExpr} AS ride_time,
        {$rideAvailableSeatsExpr} AS available_seats,
        {$rideTotalSeatsExpr} AS total_seats,
        {$ridePriceExpr} AS ride_price,
        {$rideNotesExpr} AS ride_notes,
        {$userSelect}
    FROM `{$bookingsTable}` b
    INNER JOIN `{$ridesTable}` r
        ON r.`{$br_rideIdCol}` = b.`{$br_bookingRideCol}`
    {$userJoin}
    WHERE r.`{$br_rideDriverCol}` = ?
    ORDER BY {$orderByExpr}
";

$listStmt = $br_conn->prepare($listSql);
if ($listStmt) {
    $listStmt->bind_param('i', $br_currentUserId);
    $listStmt->execute();
    $result = $listStmt->get_result();

    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $row['passenger_name'] = trim((string) ($row['passenger_name'] ?? '')) !== ''
                ? (string) $row['passenger_name']
                : ('راكبة #' . (int) ($row['passenger_id'] ?? 0));

            $row['passenger_role'] = trim((string) ($row['passenger_role'] ?? '')) !== ''
                ? (string) $row['passenger_role']
                : 'راكبة';

            $row['booking_status_normalized'] = br_normalize_status($row['booking_status'] ?? '');
            $br_bookings[] = $row;
        }
    }

    $listStmt->close();
}

$br_ratingMap = [];
if (
    $br_ratingsTableReady &&
    br_table_exists($br_conn, $ratingsTable) &&
    $br_ratingBookingCol !== '' &&
    $br_ratingRaterCol !== ''
) {
    $ratingSql = "
        SELECT `{$br_ratingBookingCol}` AS booking_id, COUNT(*) AS total_ratings
        FROM `{$ratingsTable}`
        WHERE `{$br_ratingRaterCol}` = ?
    ";

    if ($br_ratingRoleCol !== '') {
        $ratingSql .= " AND `{$br_ratingRoleCol}` = 'driver' ";
    }

    $ratingSql .= " GROUP BY `{$br_ratingBookingCol}` ";

    $ratingStmt = $br_conn->prepare($ratingSql);
    if ($ratingStmt) {
        $ratingStmt->bind_param('i', $br_currentUserId);
        $ratingStmt->execute();
        $ratingRes = $ratingStmt->get_result();
        if ($ratingRes instanceof mysqli_result) {
            while ($r = $ratingRes->fetch_assoc()) {
                $br_ratingMap[(int) $r['booking_id']] = (int) $r['total_ratings'];
            }
        }
        $ratingStmt->close();
    }
}

$br_totalCount = count($br_bookings);
$br_pendingCount = 0;
$br_acceptedCount = 0;
$br_completedCount = 0;

foreach ($br_bookings as &$bookingRef) {
    $meta = br_booking_status_meta($bookingRef['booking_status'] ?? '');
    $bookingRef['status_label'] = $meta['label'];
    $bookingRef['status_class'] = $meta['class'];
    $bookingRef['has_rating']   = !empty($br_ratingMap[(int) ($bookingRef['booking_id'] ?? 0)]);

    switch ($bookingRef['booking_status_normalized']) {
        case 'pending':
            $br_pendingCount++;
            break;
        case 'accepted':
            $br_acceptedCount++;
            break;
        case 'completed':
            $br_completedCount++;
            break;
    }
}
unset($bookingRef);

$br_logoPath = file_exists(__DIR__ . '/images/logo.png') ? 'images/logo.png' : '';

$hero_badge = 'حساب سائقة';
$hero_text  = 'من هنا تقدري تتابعي طلبات الحجز على رحلاتك، وتقبلي أو ترفضي الطلبات، وتنهي الرحلة وتفتحي الدردشة من نفس الواجهة.';
$summary_items = [
    ['label' => 'إجمالي الطلبات', 'value' => $br_totalCount],
    ['label' => 'قيد الانتظار', 'value' => $br_pendingCount],
    ['label' => 'المقبولة', 'value' => $br_acceptedCount],
    ['label' => 'المكتملة', 'value' => $br_completedCount],
];
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>طلبات الحجز - دربنا واحد</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap">
    <style>
        :root{
            --pink:#ec4899;
            --pink2:#f472b6;
            --purple:#8b5cf6;
            --purple2:#7c3aed;
            --text:#374151;
            --muted:#7b8190;
            --white:rgba(255,255,255,.74);
            --card:rgba(255,255,255,.84);
            --border:rgba(236,72,153,.10);
            --shadow:0 12px 32px rgba(236,72,153,.08);
            --shadow-soft:0 8px 24px rgba(31,41,55,.05);
            --success:#10b981;
            --danger:#ef4444;
            --warning:#f59e0b;
            --info:#6366f1;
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

        a{text-decoration:none;color:inherit}
        button{font-family:"Cairo",sans-serif}

        .container{
            width:min(1220px, 94%);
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

        .brand{
            display:flex;
            align-items:center;
            gap:12px;
            font-size:20px;
            font-weight:700;
            color:#374151;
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
            font-size:22px;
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

        .nav-link:active{
            transform:scale(.97);
        }

        .page{
            padding:24px 0 40px;
        }

        .hero-card{
            position:relative;
            padding:18px 20px;
            border-radius:24px;
            background:linear-gradient(180deg, rgba(255,255,255,.72) 0%, rgba(255,247,252,.86) 100%);
            border:1px solid rgba(255,255,255,.65);
            box-shadow:var(--shadow);
            backdrop-filter:blur(14px);
            -webkit-backdrop-filter:blur(14px);
            overflow:hidden;
        }

        .hero-card::before{
            content:"";
            position:absolute;
            top:0;
            right:18px;
            left:18px;
            height:4px;
            border-radius:999px;
            background:linear-gradient(90deg,#ff4db8,#d946ef,#8b5cf6);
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
            font-size:22px;
            font-weight:700;
            color:#374151;
            line-height:1.35;
        }

        .hero-title .wave{
            margin-right:6px;
        }

        .hero-text{
            margin:8px 0 0;
            color:#7b8190;
            font-size:13px;
            font-weight:500;
            line-height:1.8;
        }

        .hero-stats{
            margin-top:14px;
            display:grid;
            grid-template-columns:repeat(2,minmax(0,1fr));
            gap:10px;
        }

        .hero-pill{
            min-width:auto;
            padding:10px 14px;
            border-radius:16px;
            background:rgba(255,255,255,.72);
            border:1px solid rgba(236,72,153,.10);
            box-shadow:var(--shadow-soft);
            transition:all .22s ease;
        }

        .hero-pill:hover{
            transform:translateY(-3px);
            box-shadow:0 12px 28px rgba(236,72,153,.10);
        }

        .hero-pill .value{
            font-size:17px;
            font-weight:700;
            color:#7c3aed;
            line-height:1;
            margin-bottom:4px;
        }

        .hero-pill .label{
            font-size:12px;
            font-weight:500;
            color:#7b8190;
            line-height:1.5;
        }

        .section-head{
            margin:18px 0 12px;
            display:flex;
            flex-direction:column;
            align-items:flex-start;
            gap:4px;
        }

        .section-title{
            margin:0;
            font-size:20px;
            font-weight:700;
            color:#374151;
            line-height:1.2;
        }

        .section-subtitle{
            margin:0;
            color:#8b95a7;
            font-size:13px;
            font-weight:500;
            line-height:1.9;
        }

        .flash{
            margin-top:16px;
            padding:14px 16px;
            border-radius:18px;
            font-size:13px;
            font-weight:700;
            border:1px solid transparent;
            box-shadow:var(--shadow-soft);
        }

        .flash-success{
            background:rgba(16,185,129,.10);
            color:#0f766e;
            border-color:rgba(16,185,129,.18);
        }

        .flash-error{
            background:rgba(239,68,68,.10);
            color:#b42318;
            border-color:rgba(239,68,68,.18);
        }

        .bookings-grid{
            display:grid;
            grid-template-columns:1fr;
            gap:16px;
            margin-top:14px;
        }

        .booking-card{
            border-radius:24px;
            background:rgba(255,255,255,.82);
            border:1px solid rgba(255,255,255,.72);
            box-shadow:var(--shadow-soft);
            padding:16px;
            display:flex;
            flex-direction:column;
            gap:14px;
            backdrop-filter:blur(12px);
            -webkit-backdrop-filter:blur(12px);
            transition:all .22s ease;
        }

        .booking-card:hover{
            transform:translateY(-6px);
            box-shadow:0 18px 30px rgba(236,72,153,.12);
        }

        .booking-head{
            display:flex;
            align-items:flex-start;
            justify-content:space-between;
            gap:12px;
            flex-wrap:wrap;
        }

        .route-line{
            display:flex;
            flex-direction:column;
            gap:6px;
        }

        .route-badge{
            display:inline-flex;
            align-items:center;
            gap:8px;
            width:max-content;
            padding:6px 12px;
            border-radius:999px;
            background:linear-gradient(180deg, rgba(253,242,248,.96), rgba(245,243,255,.96));
            border:1px solid #f2d7e8;
            color:#c026d3;
            font-size:12px;
            font-weight:700;
        }

        .route-line h3{
            margin:0;
            font-size:20px;
            font-weight:700;
            line-height:1.45;
            color:#374151;
        }

        .passenger-chip{
            display:inline-flex;
            align-items:center;
            gap:8px;
            padding:8px 12px;
            border-radius:999px;
            background:rgba(255,255,255,.72);
            border:1px solid rgba(236,72,153,.10);
            color:#7b8190;
            font-size:13px;
            font-weight:600;
            width:max-content;
        }

        .status-badge{
            display:inline-flex;
            align-items:center;
            justify-content:center;
            min-width:110px;
            padding:8px 14px;
            border-radius:999px;
            font-size:12px;
            font-weight:700;
            border:1px solid transparent;
            white-space:nowrap;
        }

        .status-pending{
            color:#9a6700;
            background:rgba(245,158,11,.12);
            border-color:rgba(245,158,11,.18);
        }

        .status-accepted{
            color:#047857;
            background:rgba(16,185,129,.12);
            border-color:rgba(16,185,129,.18);
        }

        .status-rejected{
            color:#b42318;
            background:rgba(239,68,68,.12);
            border-color:rgba(239,68,68,.18);
        }

        .status-completed{
            color:#4338ca;
            background:rgba(99,102,241,.12);
            border-color:rgba(99,102,241,.18);
        }

        .status-cancelled,
        .status-default{
            color:#6b7280;
            background:rgba(107,114,128,.10);
            border-color:rgba(107,114,128,.14);
        }

        .details-grid{
            display:grid;
            grid-template-columns:repeat(2, minmax(0, 1fr));
            gap:10px;
        }

        .detail-row{
            min-height:52px;
            padding:10px 12px;
            border-radius:16px;
            background:rgba(255,255,255,.62);
            border:1px solid rgba(236,72,153,.10);
            display:flex;
            flex-direction:column;
            justify-content:center;
        }

        .detail-label{
            font-size:12px;
            font-weight:600;
            color:#8b95a7;
            line-height:1.5;
        }

        .detail-value{
            font-size:13px;
            font-weight:700;
            color:#374151;
            line-height:1.7;
            word-break:break-word;
        }

        .notes-box{
            padding:14px 16px;
            border-radius:20px;
            background:rgba(255,255,255,.60);
            border:1px solid rgba(236,72,153,.10);
            color:#7b8190;
            font-size:13px;
            font-weight:500;
            line-height:1.9;
        }

        .notes-title{
            margin:0 0 6px;
            color:#374151;
            font-size:13px;
            font-weight:700;
        }

        .actions-bar{
            display:flex;
            flex-wrap:wrap;
            gap:10px;
            margin-top:2px;
        }

        .btn{
            min-width:136px;
            height:42px;
            border:none;
            border-radius:14px;
            display:inline-flex;
            align-items:center;
            justify-content:center;
            padding:0 18px;
            font-family:"Cairo", sans-serif;
            font-size:13px;
            font-weight:700;
            cursor:pointer;
            transition:all .22s ease;
        }

        .btn:hover{
            transform:translateY(-2px);
        }

        .btn-primary{
            color:#fff;
            background:linear-gradient(90deg,#ec4899 0%, #d946ef 100%);
            box-shadow:0 12px 24px rgba(236,72,153,.18);
        }

        .btn-primary:hover{
            background:linear-gradient(90deg,#db2777 0%,#c026d3 100%);
            box-shadow:0 12px 24px rgba(217,70,239,.20);
        }

        .btn-success{
            color:#fff;
            background:linear-gradient(90deg,#10b981 0%, #059669 100%);
            box-shadow:0 12px 24px rgba(16,185,129,.18);
        }

        .btn-danger{
            color:#fff;
            background:linear-gradient(90deg,#ef4444 0%, #dc2626 100%);
            box-shadow:0 12px 24px rgba(239,68,68,.18);
        }

        .btn-outline{
            color:#7c3aed;
            background:rgba(255,255,255,.72);
            border:1px solid rgba(236,72,153,.10);
            box-shadow:var(--shadow-soft);
        }

        .btn-muted{
            color:#7b8190;
            background:rgba(255,255,255,.56);
            border:1px solid rgba(236,72,153,.10);
            box-shadow:none;
            cursor:default;
        }

        .empty-state{
            border-radius:24px;
            background:rgba(255,255,255,.82);
            border:1px solid rgba(255,255,255,.72);
            box-shadow:var(--shadow-soft);
            padding:26px 18px;
            text-align:center;
            color:#7b8190;
        }

        .empty-state .icon{
            width:52px;
            height:52px;
            margin:0 auto 12px;
            border-radius:18px;
            display:flex;
            align-items:center;
            justify-content:center;
            background:linear-gradient(180deg,#d946ef 0%, #ec4899 100%);
            color:#fff;
            font-size:22px;
            box-shadow:0 12px 22px rgba(236,72,153,.20);
        }

        .empty-state h3{
            margin:0 0 8px;
            font-size:18px;
            font-weight:700;
            color:#374151;
            line-height:1.5;
        }

        .empty-state p{
            margin:0;
            font-size:13px;
            font-weight:500;
            color:#7b8190;
            line-height:1.9;
        }

        @media (max-width:700px){
            .page{
                padding:22px 0 40px;
            }

            .page-container{
                width:min(94%,94%);
            }

            .topbar-inner{
                justify-content:center;
            }

            .brand{
                width:100%;
                justify-content:center;
            }

            .nav-links{
                justify-content:center;
            }

            .hero-card{
                padding:16px 14px;
                border-radius:24px;
            }

            .hero-title{
                font-size:20px;
            }

            .hero-stats{
                grid-template-columns:1fr;
            }

            .section-title{
                font-size:19px;
            }

            .details-grid{
                grid-template-columns:1fr;
            }

            .booking-card{
                padding:16px 14px;
            }

            .route-line h3{
                font-size:18px;
            }

            .actions-bar{
                flex-direction:column;
                align-items:stretch;
            }

            .actions-bar .btn{
                width:100%;
            }

            .nav-link{
                width:100%;
                text-align:center;
            }
        }
    </style>
</head>
<body>

<header class="topbar">
    <div class="container topbar-inner">
        <div class="brand">
            <div class="brand-mark">
                <?php if ($br_logoPath !== ''): ?>
                    <img src="<?= br_h($br_logoPath) ?>" alt="شعار الشركة">
                <?php else: ?>
                    <img src="images/logo.png" alt="شعار الشركة">
                <?php endif; ?>
            </div>
        </div>

        <nav class="nav-links">
            <a class="nav-link <?= $br_currentPage === basename($br_dashboardLink) ? 'active' : '' ?>" href="<?= br_h($br_dashboardLink) ?>">الرئيسية</a>
            <a class="nav-link <?= $br_currentPage === basename($br_addRideLink) ? 'active' : '' ?>" href="<?= br_h($br_addRideLink) ?>">إضافة رحلة</a>
            <a class="nav-link <?= $br_currentPage === basename($br_myRidesLink) ? 'active' : '' ?>" href="<?= br_h($br_myRidesLink) ?>">رحلاتي</a>
            <a class="nav-link active" href="booking_requests.php">طلبات الحجز</a>
            <a class="nav-link <?= $br_currentPage === basename($br_chatLink) ? 'active' : '' ?>" href="<?= br_h($br_chatLink) ?>">الدردشة</a>
            <a class="nav-link" href="<?= br_h($br_logoutLink) ?>">خروج</a>
        </nav>
    </div>
</header>

<main class="page">
    <div class="container">
        <div class="page-container">

            <section class="hero-card">
                <div class="hero-badge"><?php echo br_h($hero_badge); ?></div>

                <h1 class="hero-title">
                    أهلًا <?php echo br_h($br_fullName); ?>
                    <span class="wave">👋</span>
                </h1>

                <p class="hero-text"><?php echo br_h($hero_text); ?></p>

                <div class="hero-stats">
                    <?php foreach ($summary_items as $item): ?>
                        <div class="hero-pill">
                            <div class="value"><?php echo (int) $item['value']; ?></div>
                            <div class="label"><?php echo br_h($item['label']); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <?php if ($br_flash): ?>
                <div class="flash <?php echo ($br_flash['type'] ?? '') === 'success' ? 'flash-success' : 'flash-error'; ?>">
                    <?php echo br_h($br_flash['message'] ?? ''); ?>
                </div>
            <?php endif; ?>

            <section class="section-head">
                <h2 class="section-title">طلبات الحجز الواردة</h2>
                <p class="section-subtitle">تابعي الطلبات الجديدة، واديري حالة كل طلب بسهولة من نفس الواجهة.</p>
            </section>

            <?php if (empty($br_bookings)): ?>
                <section class="empty-state">
                    <div class="icon">📥</div>
                    <h3>لا توجد طلبات حجز حاليًا</h3>
                    <p>عند وصول أي طلب جديد على رحلاتك سيظهر هنا مباشرة بنفس التنسيق الموحّد.</p>
                </section>
            <?php else: ?>
                <section class="bookings-grid">
                    <?php foreach ($br_bookings as $booking): ?>
                        <?php
                            $bookingId        = (int) ($booking['booking_id'] ?? 0);
                            $rideId           = (int) ($booking['ride_id'] ?? 0);
                            $passengerId      = (int) ($booking['passenger_id'] ?? 0);
                            $statusNormalized = (string) ($booking['booking_status_normalized'] ?? '');
                            $bookedSeats      = max(1, (int) ($booking['booked_seats'] ?? 1));
                            $availableSeats   = $booking['available_seats'] ?? null;
                            $totalSeats       = $booking['total_seats'] ?? null;
                            $ridePrice        = $booking['ride_price'] ?? null;
                            $bookingPrice     = $booking['booking_price'] ?? null;
                            $showPrice        = ($bookingPrice !== null && $bookingPrice !== '') ? $bookingPrice : $ridePrice;
                            $rideNotesText    = trim((string) ($booking['ride_notes'] ?? ''));
                            $bookingNotesText = trim((string) ($booking['booking_notes'] ?? ''));
                            $finalNotes       = $bookingNotesText !== '' ? $bookingNotesText : $rideNotesText;
                            $chatUrl          = $br_chatLink . '?booking_id=' . $bookingId . '&ride_id=' . $rideId . '&user_id=' . $passengerId;
                            $ratingUrl        = $br_ratingPage . '?booking_id=' . $bookingId . '&ride_id=' . $rideId . '&user_id=' . $passengerId;
                        ?>
                        <article class="booking-card">
                            <div class="booking-head">
                                <div class="route-line">
                                    <span class="route-badge">📍 <?= br_h(br_format_value($booking['route_from'] ?? 'غير محدد')) ?> ←→ <?= br_h(br_format_value($booking['route_to'] ?? 'غير محدد')) ?></span>
                                    <h3><?= br_h(br_format_value($booking['route_from'] ?? 'غير محدد')) ?> إلى <?= br_h(br_format_value($booking['route_to'] ?? 'غير محدد')) ?></h3>
                                    <span class="passenger-chip">👤 <?= br_h($booking['passenger_name'] ?? 'راكبة') ?> — <?= br_h(br_format_value($booking['passenger_role'] ?? 'راكبة')) ?></span>
                                </div>

                                <span class="status-badge <?= br_h($booking['status_class'] ?? 'status-default') ?>">
                                    <?= br_h($booking['status_label'] ?? 'غير محدد') ?>
                                </span>
                            </div>

                            <div class="details-grid">
                                <div class="detail-row">
                                    <span class="detail-label">تاريخ الرحلة</span>
                                    <span class="detail-value"><?= br_h(br_format_value($booking['ride_date'] ?? null)) ?></span>
                                </div>

                                <div class="detail-row">
                                    <span class="detail-label">وقت الرحلة</span>
                                    <span class="detail-value"><?= br_h(br_format_value($booking['ride_time'] ?? null)) ?></span>
                                </div>

                                <div class="detail-row">
                                    <span class="detail-label">المقاعد المطلوبة</span>
                                    <span class="detail-value"><?= (int) $bookedSeats ?></span>
                                </div>

                                <div class="detail-row">
                                    <span class="detail-label">المقاعد المتاحة الآن</span>
                                    <span class="detail-value"><?= br_h(br_format_value($availableSeats, '—')) ?></span>
                                </div>

                                <div class="detail-row">
                                    <span class="detail-label">إجمالي المقاعد</span>
                                    <span class="detail-value"><?= br_h(br_format_value($totalSeats, '—')) ?></span>
                                </div>

                                <div class="detail-row">
                                    <span class="detail-label">السعر</span>
                                    <span class="detail-value">
                                        <?= ($showPrice !== null && $showPrice !== '' && is_numeric($showPrice)) ? br_h(number_format((float) $showPrice, 2)) . ' ر.س' : '—' ?>
                                    </span>
                                </div>

                                <div class="detail-row">
                                    <span class="detail-label">تاريخ إنشاء الطلب</span>
                                    <span class="detail-value"><?= br_h(br_format_value($booking['created_at'] ?? null)) ?></span>
                                </div>

                                <div class="detail-row">
                                    <span class="detail-label">رقم الطلب</span>
                                    <span class="detail-value">#<?= (int) $bookingId ?></span>
                                </div>
                            </div>

                            <?php if ($finalNotes !== ''): ?>
                                <div class="notes-box">
                                    <div class="notes-title">ملاحظات</div>
                                    <div><?= nl2br(br_h($finalNotes)) ?></div>
                                </div>
                            <?php endif; ?>

                            <div class="actions-bar">
                                <a class="btn btn-outline" href="<?= br_h($chatUrl) ?>">الدردشة</a>

                                <?php if ($statusNormalized === 'pending'): ?>
                                    <form method="post" style="margin:0;">
                                        <input type="hidden" name="action" value="approve_booking">
                                        <input type="hidden" name="booking_id" value="<?= (int) $bookingId ?>">
                                        <button type="submit" class="btn btn-success">قبول</button>
                                    </form>

                                    <form method="post" style="margin:0;">
                                        <input type="hidden" name="action" value="reject_booking">
                                        <input type="hidden" name="booking_id" value="<?= (int) $bookingId ?>">
                                        <button type="submit" class="btn btn-danger" onclick="return confirm('هل أنتِ متأكدة من رفض هذا الطلب؟');">رفض</button>
                                    </form>
                                <?php elseif ($statusNormalized === 'accepted'): ?>
                                    <form method="post" style="margin:0;">
                                        <input type="hidden" name="action" value="complete_trip">
                                        <input type="hidden" name="booking_id" value="<?= (int) $bookingId ?>">
                                        <button type="submit" class="btn btn-primary" onclick="return confirm('هل تريدين إنهاء الرحلة لهذا الطلب؟');">إنهاء الرحلة</button>
                                    </form>

                                    <form method="post" style="margin:0;">
                                        <input type="hidden" name="action" value="reject_booking">
                                        <input type="hidden" name="booking_id" value="<?= (int) $bookingId ?>">
                                        <button type="submit" class="btn btn-danger" onclick="return confirm('سيتم رفض الطلب واسترجاع المقاعد، هل المتابعة؟');">رفض</button>
                                    </form>
                                <?php elseif ($statusNormalized === 'completed'): ?>
                                    <?php if (!$booking['has_rating']): ?>
                                        <a class="btn btn-primary" href="<?= br_h($ratingUrl) ?>">تقييم</a>
                                    <?php else: ?>
                                        <span class="btn btn-muted">تم التقييم</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="btn btn-muted">لا توجد إجراءات</span>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>

        </div>
    </div>
</main>

</body>
</html>
