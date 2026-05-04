<?php
session_start();
require_once __DIR__ . '/db_connect.php';

$rt_conn = null;

foreach (['conn', 'mysqli', 'db', 'connection', 'link'] as $varName) {
    if (isset($GLOBALS[$varName]) && $GLOBALS[$varName] instanceof mysqli) {
        $rt_conn = $GLOBALS[$varName];
        break;
    }
}

if (!$rt_conn && function_exists('db_connect')) {
    $tmp = @db_connect();
    if ($tmp instanceof mysqli) {
        $rt_conn = $tmp;
    }
}

if (!$rt_conn && function_exists('connectDB')) {
    $tmp = @connectDB();
    if ($tmp instanceof mysqli) {
        $rt_conn = $tmp;
    }
}

if (!$rt_conn && function_exists('getDBConnection')) {
    $tmp = @getDBConnection();
    if ($tmp instanceof mysqli) {
        $rt_conn = $tmp;
    }
}

if (!$rt_conn && isset($conn) && $conn instanceof mysqli) {
    $rt_conn = $conn;
}

if (!$rt_conn instanceof mysqli) {
    die('تعذر الاتصال بقاعدة البيانات.');
}

@$rt_conn->set_charset('utf8mb4');

if (!function_exists('rt_h')) {
    function rt_h($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('rt_table_exists')) {
    function rt_table_exists(mysqli $conn, string $table): bool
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

if (!function_exists('rt_column_exists')) {
    function rt_column_exists(mysqli $conn, string $table, string $column): bool
    {
        if ($table === '' || $column === '') {
            return false;
        }

        $safeTable  = $conn->real_escape_string($table);
        $safeColumn = $conn->real_escape_string($column);
        $result = $conn->query("SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeColumn}'");

        return $result instanceof mysqli_result && $result->num_rows > 0;
    }
}

if (!function_exists('rt_first_existing_table')) {
    function rt_first_existing_table(mysqli $conn, array $tables): string
    {
        foreach ($tables as $table) {
            if (rt_table_exists($conn, $table)) {
                return $table;
            }
        }
        return '';
    }
}

if (!function_exists('rt_first_existing_column')) {
    function rt_first_existing_column(mysqli $conn, string $table, array $columns): string
    {
        foreach ($columns as $column) {
            if (rt_column_exists($conn, $table, $column)) {
                return $column;
            }
        }
        return '';
    }
}

if (!function_exists('rt_get_session_user_id')) {
    function rt_get_session_user_id(): int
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

if (!function_exists('rt_set_flash')) {
    function rt_set_flash(string $type, string $message): void
    {
        $_SESSION['rt_flash'] = [
            'type' => $type,
            'message' => $message,
        ];
    }
}

if (!function_exists('rt_get_flash')) {
    function rt_get_flash(): ?array
    {
        if (!isset($_SESSION['rt_flash']) || !is_array($_SESSION['rt_flash'])) {
            return null;
        }

        $flash = $_SESSION['rt_flash'];
        unset($_SESSION['rt_flash']);

        return $flash;
    }
}

if (!function_exists('rt_redirect')) {
    function rt_redirect(string $url): void
    {
        header('Location: ' . $url);
        exit();
    }
}

if (!function_exists('rt_redirect_self')) {
    function rt_redirect_self(int $bookingId = 0): void
    {
        $url = basename($_SERVER['PHP_SELF']);
        if ($bookingId > 0) {
            $url .= '?booking_id=' . $bookingId;
        }
        rt_redirect($url);
    }
}

if (!function_exists('rt_format_value')) {
    function rt_format_value($value, string $fallback = '—'): string
    {
        $value = trim((string) $value);
        return $value !== '' ? $value : $fallback;
    }
}

if (!function_exists('rt_pick_existing_file')) {
    function rt_pick_existing_file(array $candidates, string $fallback): string
    {
        foreach ($candidates as $file) {
            if (file_exists(__DIR__ . '/' . $file)) {
                return $file;
            }
        }
        return $fallback;
    }
}

if (!function_exists('rt_stmt_bind_params')) {
    function rt_stmt_bind_params(mysqli_stmt $stmt, string $types, array &$values): bool
    {
        if ($types === '' || empty($values)) {
            return true;
        }

        $refs = [];
        $refs[] = &$types;

        foreach ($values as $key => $value) {
            $refs[] = &$values[$key];
        }

        return call_user_func_array([$stmt, 'bind_param'], $refs);
    }
}

if (!function_exists('rt_normalize_status')) {
    function rt_normalize_status($status): string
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

if (!function_exists('rt_is_driver_role')) {
    function rt_is_driver_role($role): bool
    {
        $role = trim(mb_strtolower((string) $role, 'UTF-8'));
        if ($role === '') {
            return false;
        }

        $known = ['driver', 'captain', 'pilot', 'سائق', 'سائقة', 'كابتن', 'قائد', 'قائدة', 'موصل', 'موصلة'];
        if (in_array($role, $known, true)) {
            return true;
        }

        foreach (['driver', 'captain', 'سائق', 'سائقة', 'كابتن', 'قائد', 'قائدة'] as $needle) {
            if (mb_strpos($role, $needle, 0, 'UTF-8') !== false) {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('rt_ensure_ratings_table')) {
    function rt_ensure_ratings_table(mysqli $conn, string $table = 'ratings'): bool
    {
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

$rt_currentUserId = rt_get_session_user_id();
if ($rt_currentUserId <= 0) {
    rt_redirect('login.php');
}

$usersTable    = rt_first_existing_table($rt_conn, ['users', 'user', 'accounts', 'members']);
$ridesTable    = rt_first_existing_table($rt_conn, ['rides', 'trip_offers', 'ride_posts']);
$bookingsTable = rt_first_existing_table($rt_conn, ['bookings', 'reservations', 'ride_bookings', 'booking_requests']);

$ratingsTable = 'ratings';
if (!rt_table_exists($rt_conn, $ratingsTable)) {
    rt_ensure_ratings_table($rt_conn, $ratingsTable);
}

if ($ridesTable === '' || $bookingsTable === '') {
    die('الجداول الأساسية المطلوبة غير متوفرة.');
}

$rt_userIdCol   = $usersTable ? rt_first_existing_column($rt_conn, $usersTable, ['id', 'user_id', 'uid']) : '';
$rt_userNameCol = $usersTable ? rt_first_existing_column($rt_conn, $usersTable, ['full_name', 'name', 'username', 'display_name', 'first_name']) : '';
$rt_userRoleCol = $usersTable ? rt_first_existing_column($rt_conn, $usersTable, ['role', 'user_type', 'account_type', 'type']) : '';

$rt_rideIdCol         = rt_first_existing_column($rt_conn, $ridesTable, ['id', 'ride_id']);
$rt_rideDriverCol     = rt_first_existing_column($rt_conn, $ridesTable, ['driver_id', 'captain_id', 'user_id', 'owner_id', 'created_by']);
$rt_rideFromCol       = rt_first_existing_column($rt_conn, $ridesTable, ['from_location', 'pickup_location', 'from_city', 'origin', 'source', 'start_location', 'from']);
$rt_rideToCol         = rt_first_existing_column($rt_conn, $ridesTable, ['to_location', 'destination', 'to_city', 'arrival', 'end_location', 'to']);
$rt_rideDateCol       = rt_first_existing_column($rt_conn, $ridesTable, ['ride_date', 'date', 'trip_date', 'departure_date']);
$rt_rideTimeCol       = rt_first_existing_column($rt_conn, $ridesTable, ['ride_time', 'time', 'departure_time']);
$rt_ridePriceCol      = rt_first_existing_column($rt_conn, $ridesTable, ['price', 'fare', 'cost', 'amount']);
$rt_rideNotesCol      = rt_first_existing_column($rt_conn, $ridesTable, ['notes', 'ride_notes', 'details', 'description']);

$rt_bookingIdCol        = rt_first_existing_column($rt_conn, $bookingsTable, ['id', 'booking_id', 'reservation_id']);
$rt_bookingRideCol      = rt_first_existing_column($rt_conn, $bookingsTable, ['ride_id', 'trip_id']);
$rt_bookingPassengerCol = rt_first_existing_column($rt_conn, $bookingsTable, ['passenger_id', 'user_id', 'rider_id', 'customer_id', 'booked_by']);
$rt_bookingStatusCol    = rt_first_existing_column($rt_conn, $bookingsTable, ['status', 'booking_status', 'state']);
$rt_bookingSeatsCol     = rt_first_existing_column($rt_conn, $bookingsTable, ['seats_booked', 'seats', 'requested_seats', 'passengers_count', 'qty']);
$rt_bookingPriceCol     = rt_first_existing_column($rt_conn, $bookingsTable, ['price', 'total_price', 'amount']);
$rt_bookingNotesCol     = rt_first_existing_column($rt_conn, $bookingsTable, ['notes', 'message', 'booking_notes', 'comment']);
$rt_bookingCreatedCol   = rt_first_existing_column($rt_conn, $bookingsTable, ['created_at', 'booking_date', 'reserved_at', 'created_on']);
$rt_bookingRatedCol     = rt_first_existing_column($rt_conn, $bookingsTable, ['rated', 'is_rated']);

$rt_ratingIdCol        = rt_first_existing_column($rt_conn, $ratingsTable, ['id', 'rating_id']);
$rt_ratingBookingCol   = rt_first_existing_column($rt_conn, $ratingsTable, ['booking_id']);
$rt_ratingRideCol      = rt_first_existing_column($rt_conn, $ratingsTable, ['ride_id']);
$rt_ratingRaterCol     = rt_first_existing_column($rt_conn, $ratingsTable, ['rater_id', 'reviewer_id', 'from_user_id', 'user_id']);
$rt_ratingRatedCol     = rt_first_existing_column($rt_conn, $ratingsTable, ['rated_user_id', 'rated_id', 'ratee_id', 'target_user_id', 'driver_id', 'passenger_id']);
$rt_ratingRoleCol      = rt_first_existing_column($rt_conn, $ratingsTable, ['rater_role']);
$rt_ratingValueCol     = rt_first_existing_column($rt_conn, $ratingsTable, ['rating', 'stars', 'rate', 'score']);
$rt_ratingCommentCol   = rt_first_existing_column($rt_conn, $ratingsTable, ['comment', 'review', 'notes', 'feedback']);
$rt_ratingCreatedAtCol = rt_first_existing_column($rt_conn, $ratingsTable, ['created_at', 'reviewed_at', 'date_added']);

$requiredColumns = [
    $rt_rideIdCol,
    $rt_rideDriverCol,
    $rt_bookingIdCol,
    $rt_bookingRideCol,
    $rt_bookingPassengerCol,
    $rt_bookingStatusCol,
    $rt_ratingBookingCol,
    $rt_ratingRaterCol,
    $rt_ratingRatedCol,
    $rt_ratingValueCol,
];

foreach ($requiredColumns as $col) {
    if ($col === '') {
        die('تعذر تحديد أعمدة قاعدة البيانات المطلوبة لصفحة التقييم.');
    }
}

$rt_fullName = (string) ($_SESSION['full_name'] ?? $_SESSION['name'] ?? $_SESSION['username'] ?? 'المستخدم');
$rt_roleText = (string) ($_SESSION['role'] ?? ($_SESSION['user']['role'] ?? ''));

if ($usersTable !== '' && $rt_userIdCol !== '') {
    $parts = [];

    if ($rt_userNameCol !== '') {
        $parts[] = "`{$rt_userNameCol}` AS full_name";
    }

    if ($rt_userRoleCol !== '') {
        $parts[] = "`{$rt_userRoleCol}` AS role_name";
    }

    if (!empty($parts)) {
        $sql = "SELECT " . implode(', ', $parts) . " FROM `{$usersTable}` WHERE `{$rt_userIdCol}` = ? LIMIT 1";
        $stmt = $rt_conn->prepare($sql);

        if ($stmt) {
            $stmt->bind_param('i', $rt_currentUserId);
            $stmt->execute();
            $res = $stmt->get_result();

            if ($res instanceof mysqli_result && $user = $res->fetch_assoc()) {
                if (!empty($user['full_name'])) {
                    $rt_fullName = (string) $user['full_name'];
                }
                if (!empty($user['role_name'])) {
                    $rt_roleText = (string) $user['role_name'];
                }
            }

            $stmt->close();
        }
    }
}

$rt_profileIsDriver = rt_is_driver_role($rt_roleText);

if (!$rt_profileIsDriver && $rt_rideDriverCol !== '') {
    $sql = "SELECT COUNT(*) AS total FROM `{$ridesTable}` WHERE `{$rt_rideDriverCol}` = ? LIMIT 1";
    $stmt = $rt_conn->prepare($sql);

    if ($stmt) {
        $stmt->bind_param('i', $rt_currentUserId);
        $stmt->execute();
        $res = $stmt->get_result();

        if ($res instanceof mysqli_result) {
            $row = $res->fetch_assoc();
            $rt_profileIsDriver = ((int) ($row['total'] ?? 0) > 0);
        }

        $stmt->close();
    }
}

$rt_logoPath              = file_exists(__DIR__ . '/images/logo.png') ? 'images/logo.png' : '';
$rt_passengerDashboard    = rt_pick_existing_file(['dashboard.php'], 'dashboard.php');
$rt_passengerSearchLink   = rt_pick_existing_file(['search_rides.php'], 'search_rides.php');
$rt_passengerBookingsLink = rt_pick_existing_file(['my_bookings.php'], 'my_bookings.php');
$rt_passengerRecoLink     = rt_pick_existing_file(['recommendations.php'], 'recommendations.php');

$rt_driverDashboardLink       = rt_pick_existing_file(['dashboard.php', 'driver_dashboard.php'], 'dashboard.php');
$rt_driverAddRideLink         = rt_pick_existing_file(['add_ride.php', 'create_ride.php'], 'add_ride.php');
$rt_driverMyRidesLink         = rt_pick_existing_file(['my_rides.php', 'rides.php'], 'my_rides.php');
$rt_driverBookingRequestsLink = rt_pick_existing_file(['booking_requests.php'], 'booking_requests.php');

$rt_messagesLink = rt_pick_existing_file(['messages.php', 'chat.php'], 'messages.php');
$rt_logoutLink   = rt_pick_existing_file(['logout.php'], 'logout.php');

$rt_bookingId  = (int) ($_GET['booking_id'] ?? $_POST['booking_id'] ?? 0);
$rt_flash      = rt_get_flash();
$rt_pageError  = '';
$rt_successBox = '';

$passengerJoin = '';
$driverJoin    = '';
$userSelectPassenger = "NULL AS passenger_name";
$userSelectDriver    = "NULL AS driver_name";

if ($usersTable !== '' && $rt_userIdCol !== '') {
    $passengerJoin = "LEFT JOIN `{$usersTable}` up ON up.`{$rt_userIdCol}` = b.`{$rt_bookingPassengerCol}`";
    $driverJoin    = "LEFT JOIN `{$usersTable}` ud ON ud.`{$rt_userIdCol}` = r.`{$rt_rideDriverCol}`";

    $passengerNameExpr = $rt_userNameCol !== '' ? "up.`{$rt_userNameCol}`" : "NULL";
    $driverNameExpr    = $rt_userNameCol !== '' ? "ud.`{$rt_userNameCol}`" : "NULL";

    $userSelectPassenger = "{$passengerNameExpr} AS passenger_name";
    $userSelectDriver    = "{$driverNameExpr} AS driver_name";
}

$rt_fetchBookingContext = function (int $bookingId, bool $forUpdate = false) use (
    $rt_conn,
    $bookingsTable,
    $ridesTable,
    $rt_bookingIdCol,
    $rt_bookingRideCol,
    $rt_bookingPassengerCol,
    $rt_bookingStatusCol,
    $rt_bookingSeatsCol,
    $rt_bookingPriceCol,
    $rt_bookingNotesCol,
    $rt_bookingCreatedCol,
    $rt_rideIdCol,
    $rt_rideDriverCol,
    $rt_rideFromCol,
    $rt_rideToCol,
    $rt_rideDateCol,
    $rt_rideTimeCol,
    $rt_ridePriceCol,
    $rt_rideNotesCol,
    $rt_currentUserId,
    $passengerJoin,
    $driverJoin,
    $userSelectPassenger,
    $userSelectDriver
): ?array {
    $bookingSeatsExpr   = $rt_bookingSeatsCol !== '' ? "b.`{$rt_bookingSeatsCol}`" : "1";
    $bookingPriceExpr   = $rt_bookingPriceCol !== '' ? "b.`{$rt_bookingPriceCol}`" : "NULL";
    $bookingNotesExpr   = $rt_bookingNotesCol !== '' ? "b.`{$rt_bookingNotesCol}`" : "''";
    $bookingCreatedExpr = $rt_bookingCreatedCol !== '' ? "b.`{$rt_bookingCreatedCol}`" : "NULL";

    $rideFromExpr  = $rt_rideFromCol !== '' ? "r.`{$rt_rideFromCol}`" : "''";
    $rideToExpr    = $rt_rideToCol !== '' ? "r.`{$rt_rideToCol}`" : "''";
    $rideDateExpr  = $rt_rideDateCol !== '' ? "r.`{$rt_rideDateCol}`" : "NULL";
    $rideTimeExpr  = $rt_rideTimeCol !== '' ? "r.`{$rt_rideTimeCol}`" : "NULL";
    $ridePriceExpr = $rt_ridePriceCol !== '' ? "r.`{$rt_ridePriceCol}`" : "NULL";
    $rideNotesExpr = $rt_rideNotesCol !== '' ? "r.`{$rt_rideNotesCol}`" : "''";

    $sql = "
        SELECT
            b.`{$rt_bookingIdCol}` AS booking_id,
            b.`{$rt_bookingPassengerCol}` AS passenger_id,
            b.`{$rt_bookingStatusCol}` AS booking_status,
            {$bookingSeatsExpr} AS booked_seats,
            {$bookingPriceExpr} AS booking_price,
            {$bookingNotesExpr} AS booking_notes,
            {$bookingCreatedExpr} AS booking_created_at,

            r.`{$rt_rideIdCol}` AS ride_id,
            r.`{$rt_rideDriverCol}` AS driver_id,
            {$rideFromExpr} AS route_from,
            {$rideToExpr} AS route_to,
            {$rideDateExpr} AS ride_date,
            {$rideTimeExpr} AS ride_time,
            {$ridePriceExpr} AS ride_price,
            {$rideNotesExpr} AS ride_notes,

            {$userSelectPassenger},
            {$userSelectDriver}
        FROM `{$bookingsTable}` b
        INNER JOIN `{$ridesTable}` r
            ON r.`{$rt_rideIdCol}` = b.`{$rt_bookingRideCol}`
        {$passengerJoin}
        {$driverJoin}
        WHERE b.`{$rt_bookingIdCol}` = ?
          AND (
                b.`{$rt_bookingPassengerCol}` = ?
                OR r.`{$rt_rideDriverCol}` = ?
          )
        LIMIT 1
    ";

    if ($forUpdate) {
        $sql .= " FOR UPDATE";
    }

    $stmt = $rt_conn->prepare($sql);
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('iii', $bookingId, $rt_currentUserId, $rt_currentUserId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = ($res instanceof mysqli_result) ? $res->fetch_assoc() : null;
    $stmt->close();

    if (!$row) {
        return null;
    }

    $row['passenger_name'] = trim((string) ($row['passenger_name'] ?? '')) !== ''
        ? (string) $row['passenger_name']
        : ('راكبة #' . (int) ($row['passenger_id'] ?? 0));

    $row['driver_name'] = trim((string) ($row['driver_name'] ?? '')) !== ''
        ? (string) $row['driver_name']
        : ('سائقة #' . (int) ($row['driver_id'] ?? 0));

    $row['status_normalized'] = rt_normalize_status($row['booking_status'] ?? '');

    $row['viewer_side'] = '';
    if ((int) ($row['passenger_id'] ?? 0) === $rt_currentUserId) {
        $row['viewer_side'] = 'passenger';
        $row['target_user_id'] = (int) ($row['driver_id'] ?? 0);
        $row['target_user_name'] = (string) ($row['driver_name'] ?? 'السائقة');
        $row['target_role_label'] = 'السائقة';
        $row['rater_role_value'] = 'passenger';
        $row['hero_badge_text'] = 'تقييم السائقة';
        $row['back_link'] = 'my_bookings.php';
    } elseif ((int) ($row['driver_id'] ?? 0) === $rt_currentUserId) {
        $row['viewer_side'] = 'driver';
        $row['target_user_id'] = (int) ($row['passenger_id'] ?? 0);
        $row['target_user_name'] = (string) ($row['passenger_name'] ?? 'الراكبة');
        $row['target_role_label'] = 'الراكبة';
        $row['rater_role_value'] = 'driver';
        $row['hero_badge_text'] = 'تقييم الراكبة';
        $row['back_link'] = 'booking_requests.php';
    }

    if ($row['viewer_side'] === '') {
        return null;
    }

    return $row;
};

$rt_fetchExistingRating = function (int $bookingId, int $raterId, int $ratedId) use (
    $rt_conn,
    $ratingsTable,
    $rt_ratingIdCol,
    $rt_ratingBookingCol,
    $rt_ratingRaterCol,
    $rt_ratingRatedCol,
    $rt_ratingValueCol,
    $rt_ratingCommentCol,
    $rt_ratingCreatedAtCol
): ?array {
    $idExpr        = $rt_ratingIdCol !== '' ? "`{$rt_ratingIdCol}`" : "NULL";
    $commentExpr   = $rt_ratingCommentCol !== '' ? "`{$rt_ratingCommentCol}`" : "''";
    $createdAtExpr = $rt_ratingCreatedAtCol !== '' ? "`{$rt_ratingCreatedAtCol}`" : "NULL";

    $sql = "
        SELECT
            {$idExpr} AS rating_id,
            `{$rt_ratingValueCol}` AS rating_value,
            {$commentExpr} AS rating_comment,
            {$createdAtExpr} AS rating_created_at
        FROM `{$ratingsTable}`
        WHERE `{$rt_ratingBookingCol}` = ?
          AND `{$rt_ratingRaterCol}` = ?
          AND `{$rt_ratingRatedCol}` = ?
        LIMIT 1
    ";

    $stmt = $rt_conn->prepare($sql);
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('iii', $bookingId, $raterId, $ratedId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = ($res instanceof mysqli_result) ? $res->fetch_assoc() : null;
    $stmt->close();

    return $row ?: null;
};

$rt_booking = null;
$rt_existingRating = null;

if ($rt_bookingId > 0) {
    $rt_booking = $rt_fetchBookingContext($rt_bookingId, false);

    if (!$rt_booking) {
        $rt_pageError = 'لم يتم العثور على الطلب المطلوب أو لا تملكين/تملكين صلاحية الوصول إليه.';
    } else {
        if ($rt_booking['status_normalized'] !== 'completed') {
            $rt_pageError = 'لا يمكن إضافة تقييم إلا بعد اكتمال الرحلة.';
        } else {
            $rt_existingRating = $rt_fetchExistingRating(
                (int) $rt_booking['booking_id'],
                $rt_currentUserId,
                (int) ($rt_booking['target_user_id'] ?? 0)
            );
        }
    }
} else {
    $rt_pageError = 'رقم الطلب غير صالح.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_rating') {
    $rt_bookingId = (int) ($_POST['booking_id'] ?? 0);
    $ratingValue  = (int) ($_POST['rating'] ?? 0);
    $comment      = trim((string) ($_POST['comment'] ?? ''));

    if ($rt_bookingId <= 0) {
        rt_set_flash('error', 'رقم الطلب غير صالح.');
        rt_redirect_self();
    }

    if ($ratingValue < 1 || $ratingValue > 5) {
        rt_set_flash('error', 'اختاري تقييم من 1 إلى 5 نجوم.');
        rt_redirect_self($rt_bookingId);
    }

    try {
        $rt_conn->begin_transaction();

        $lockedBooking = $rt_fetchBookingContext($rt_bookingId, true);
        if (!$lockedBooking) {
            throw new RuntimeException('تعذر العثور على بيانات الطلب.');
        }

        if ($lockedBooking['status_normalized'] !== 'completed') {
            throw new RuntimeException('لا يمكن إضافة تقييم إلا بعد اكتمال الرحلة.');
        }

        $targetUserId = (int) ($lockedBooking['target_user_id'] ?? 0);
        $rideId       = (int) ($lockedBooking['ride_id'] ?? 0);
        $raterRole    = (string) ($lockedBooking['rater_role_value'] ?? '');

        if ($targetUserId <= 0) {
            throw new RuntimeException('تعذر تحديد المستخدم المراد تقييمه.');
        }

        $alreadyRated = $rt_fetchExistingRating($rt_bookingId, $rt_currentUserId, $targetUserId);
        if ($alreadyRated) {
            throw new RuntimeException('تم إرسال التقييم مسبقًا لهذا الطلب.');
        }

        $insertColumns = [];
        $insertMarks   = [];
        $insertTypes   = '';
        $insertValues  = [];

        $pushInsert = function (string $column, string $type, $value) use (&$insertColumns, &$insertMarks, &$insertTypes, &$insertValues): void {
            $insertColumns[] = "`{$column}`";
            $insertMarks[]   = '?';
            $insertTypes    .= $type;
            $insertValues[]  = $value;
        };

        $pushInsert($rt_ratingBookingCol, 'i', $rt_bookingId);

        if ($rt_ratingRideCol !== '' && $rideId > 0) {
            $pushInsert($rt_ratingRideCol, 'i', $rideId);
        }

        $pushInsert($rt_ratingRaterCol, 'i', $rt_currentUserId);
        $pushInsert($rt_ratingRatedCol, 'i', $targetUserId);

        if ($rt_ratingRoleCol !== '' && $raterRole !== '') {
            $pushInsert($rt_ratingRoleCol, 's', $raterRole);
        }

        $pushInsert($rt_ratingValueCol, 'i', $ratingValue);

        if ($rt_ratingCommentCol !== '') {
            $pushInsert($rt_ratingCommentCol, 's', $comment);
        }

        $insertSql = "
            INSERT INTO `{$ratingsTable}` (" . implode(', ', $insertColumns) . ")
            VALUES (" . implode(', ', $insertMarks) . ")
        ";

        $insertStmt = $rt_conn->prepare($insertSql);
        if (!$insertStmt) {
            throw new RuntimeException('تعذر حفظ التقييم.');
        }

        if (!rt_stmt_bind_params($insertStmt, $insertTypes, $insertValues)) {
            $insertStmt->close();
            throw new RuntimeException('تعذر تجهيز بيانات التقييم.');
        }

        if (!$insertStmt->execute()) {
            $errorText = $insertStmt->error ?: 'فشل حفظ التقييم.';
            $insertStmt->close();
            throw new RuntimeException($errorText);
        }

        $insertStmt->close();

        if ($rt_bookingRatedCol !== '') {
            $flagSql = "
                UPDATE `{$bookingsTable}`
                SET `{$rt_bookingRatedCol}` = 1
                WHERE `{$rt_bookingIdCol}` = ?
            ";
            $flagStmt = $rt_conn->prepare($flagSql);
            if ($flagStmt) {
                $flagStmt->bind_param('i', $rt_bookingId);
                $flagStmt->execute();
                $flagStmt->close();
            }
        }

        $rt_conn->commit();
        rt_set_flash('success', 'تم إرسال التقييم بنجاح.');
        rt_redirect_self($rt_bookingId);
    } catch (Throwable $e) {
        @$rt_conn->rollback();
        rt_set_flash('error', $e->getMessage() !== '' ? $e->getMessage() : 'حدث خطأ غير متوقع أثناء حفظ التقييم.');
        rt_redirect_self($rt_bookingId);
    }
}

if ($rt_flash && $rt_flash['type'] === 'success') {
    $rt_successBox = (string) ($rt_flash['message'] ?? '');
}

if ($rt_bookingId > 0 && !$rt_booking && $rt_pageError === '') {
    $rt_booking = $rt_fetchBookingContext($rt_bookingId, false);
    if ($rt_booking && $rt_booking['status_normalized'] === 'completed') {
        $rt_existingRating = $rt_fetchExistingRating(
            (int) $rt_booking['booking_id'],
            $rt_currentUserId,
            (int) ($rt_booking['target_user_id'] ?? 0)
        );
    }
}

$rt_navMode = $rt_profileIsDriver ? 'driver' : 'passenger';
if ($rt_booking && ($rt_booking['viewer_side'] ?? '') === 'driver') {
    $rt_navMode = 'driver';
} elseif ($rt_booking && ($rt_booking['viewer_side'] ?? '') === 'passenger') {
    $rt_navMode = 'passenger';
}

$rt_backLink = $rt_navMode === 'driver' ? $rt_driverBookingRequestsLink : $rt_passengerBookingsLink;
$rt_backLabel = $rt_navMode === 'driver' ? 'العودة إلى طلبات الحجز' : 'العودة إلى حجوزاتي';

$rt_heroBadge = 'التقييم';
$rt_targetRoleLabel = 'المستخدم';
$rt_targetName = '—';
$rt_targetNameLabel = 'اسم المستخدم';
$rt_formTitle = 'أضيفي تقييمك الآن';
$rt_formSubtitle = 'اختاري عدد النجوم، ثم اكتبي تعليقك. التقييم يُرسل مرة واحدة فقط لهذا الطلب.';
$routeTitle = 'التقييم بعد اكتمال الرحلة';

if ($rt_booking) {
    $rt_heroBadge = (string) ($rt_booking['hero_badge_text'] ?? 'التقييم');
    $rt_targetRoleLabel = (string) ($rt_booking['target_role_label'] ?? 'المستخدم');
    $rt_targetName = (string) ($rt_booking['target_user_name'] ?? '—');
    $rt_targetNameLabel = 'اسم ' . $rt_targetRoleLabel;
    $rt_formTitle = 'أضيفي تقييمك لـ ' . $rt_targetRoleLabel;
    $rt_formSubtitle = 'اختاري عدد النجوم، ثم اكتبي تعليقك. التقييم يُرسل مرة واحدة فقط لهذا الطلب.';
    $routeTitle = rt_format_value($rt_booking['route_from']) . ' ← ' . rt_format_value($rt_booking['route_to']);
    $rt_backLink = ($rt_booking['viewer_side'] ?? '') === 'driver' ? $rt_driverBookingRequestsLink : $rt_passengerBookingsLink;
    $rt_backLabel = ($rt_booking['viewer_side'] ?? '') === 'driver' ? 'العودة إلى طلبات الحجز' : 'العودة إلى حجوزاتي';
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>التقييم - دربنا واحد</title>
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
                radial-gradient(circle at top left,rgba(244,114,182,.16),transparent 28%),
                radial-gradient(circle at top right,rgba(196,181,253,.18),transparent 30%),
                linear-gradient(180deg,#fffafb 0%,#fffefe 100%);
        }

        a{text-decoration:none;color:inherit}
        button,input,textarea{font-family:"Cairo",sans-serif}

        .container{width:min(1180px,94%);margin:0 auto}
        .page-container{width:min(920px,92%);margin:0 auto}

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
            overflow:hidden;
            font-size:22px;
            flex-shrink:0;
        }

        .brand-mark img{
            width:60px;
            height:60px;
            display:block;
            border-radius:12px;
            object-fit:cover;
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

        .page{padding:24px 0 34px}

        .hero-card{
            position:relative;
            padding:18px 20px;
            border-radius:24px;
            background:linear-gradient(180deg,rgba(255,255,255,.72) 0%,rgba(255,247,252,.86) 100%);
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
            background:linear-gradient(180deg,rgba(253,242,248,.96),rgba(245,243,255,.96));
            border:1px solid #f2d7e8;
            color:#c026d3;
            font-size:12px;
            font-weight:700;
            margin-bottom:8px;
        }

        .hero-title{
            margin:0;
            font-size:22px;
            font-weight:700;
            color:#374151;
            line-height:1.4;
        }

        .hero-text{
            margin:8px 0 0;
            color:#7b8190;
            font-size:13px;
            font-weight:500;
            line-height:1.8;
        }

        .section-head{
            margin:18px 0 12px;
            display:flex;
            flex-direction:column;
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
            line-height:1.8;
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

        .content-card,
        .form-card{
            border-radius:24px;
            background:rgba(255,255,255,.82);
            border:1px solid rgba(255,255,255,.72);
            box-shadow:var(--shadow-soft);
            padding:18px;
            backdrop-filter:blur(12px);
            -webkit-backdrop-filter:blur(12px);
        }

        .form-card{margin-top:16px}

        .trip-header{
            display:flex;
            align-items:flex-start;
            justify-content:space-between;
            gap:12px;
            flex-wrap:wrap;
            margin-bottom:14px;
        }

        .route-badge{
            display:inline-flex;
            align-items:center;
            gap:8px;
            width:max-content;
            padding:6px 12px;
            border-radius:999px;
            background:linear-gradient(180deg,rgba(253,242,248,.96),rgba(245,243,255,.96));
            border:1px solid #f2d7e8;
            color:#c026d3;
            font-size:12px;
            font-weight:700;
            margin-bottom:8px;
        }

        .route-title{
            margin:0;
            font-size:22px;
            font-weight:700;
            line-height:1.45;
            color:#374151;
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
            color:#4338ca;
            background:rgba(99,102,241,.12);
            border-color:rgba(99,102,241,.18);
        }

        .details-grid{
            display:grid;
            grid-template-columns:repeat(2,minmax(0,1fr));
            gap:10px;
            margin-top:12px;
        }

        .detail-row{
            min-height:54px;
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

        .form-title{
            margin:0 0 6px;
            font-size:18px;
            font-weight:700;
            color:#374151;
        }

        .form-subtitle{
            margin:0 0 14px;
            font-size:13px;
            color:#7b8190;
            line-height:1.8;
        }

        .rating-stars{
            display:flex;
            flex-direction:row-reverse;
            justify-content:flex-end;
            gap:8px;
            margin:8px 0 16px;
        }

        .rating-stars input{display:none}

        .rating-stars label{
            width:52px;
            height:52px;
            border-radius:16px;
            display:flex;
            align-items:center;
            justify-content:center;
            background:rgba(255,255,255,.72);
            border:1px solid rgba(236,72,153,.10);
            box-shadow:var(--shadow-soft);
            cursor:pointer;
            font-size:24px;
            color:#d1d5db;
            transition:all .2s ease;
        }

        .rating-stars label:hover,
        .rating-stars label:hover ~ label{
            color:#f59e0b;
            transform:translateY(-2px);
        }

        .rating-stars input:checked ~ label{
            color:#d1d5db;
        }

        .rating-stars input:checked + label,
        .rating-stars input:checked + label ~ label{
            color:#f59e0b;
            background:rgba(255,251,235,.95);
            border-color:rgba(245,158,11,.28);
        }

        .field{margin-bottom:14px}

        .field label{
            display:block;
            margin-bottom:8px;
            font-size:13px;
            font-weight:700;
            color:#374151;
        }

        .field textarea{
            width:100%;
            min-height:130px;
            resize:vertical;
            border:none;
            outline:none;
            border-radius:18px;
            background:rgba(255,255,255,.72);
            border:1px solid rgba(236,72,153,.10);
            box-shadow:var(--shadow-soft);
            padding:14px 16px;
            font-size:14px;
            color:#374151;
            line-height:1.9;
        }

        .field textarea::placeholder{color:#98a2b3}

        .actions-bar{
            display:flex;
            flex-wrap:wrap;
            gap:10px;
            margin-top:8px;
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
            font-size:13px;
            font-weight:700;
            cursor:pointer;
            transition:all .22s ease;
        }

        .btn:hover{transform:translateY(-2px)}

        .btn-primary{
            color:#fff;
            background:linear-gradient(90deg,#ec4899 0%,#d946ef 100%);
            box-shadow:0 12px 24px rgba(236,72,153,.18);
        }

        .btn-primary:hover{
            background:linear-gradient(90deg,#db2777 0%,#c026d3 100%);
            box-shadow:0 12px 24px rgba(217,70,239,.20);
        }

        .btn-outline{
            color:#7c3aed;
            background:rgba(255,255,255,.72);
            border:1px solid rgba(236,72,153,.10);
            box-shadow:var(--shadow-soft);
        }

        .btn-outline:hover{background:rgba(255,255,255,.92)}

        .existing-rating{
            padding:14px 16px;
            border-radius:18px;
            background:rgba(255,255,255,.62);
            border:1px solid rgba(236,72,153,.10);
            box-shadow:var(--shadow-soft);
        }

        .existing-stars{
            font-size:22px;
            line-height:1;
            letter-spacing:2px;
            color:#f59e0b;
            margin-bottom:10px;
        }

        .existing-meta{
            color:#8b95a7;
            font-size:12px;
            font-weight:600;
            margin-bottom:8px;
        }

        .existing-comment{
            color:#374151;
            font-size:14px;
            line-height:1.9;
            white-space:pre-wrap;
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
            margin-top:12px;
        }

        .notes-title{
            margin:0 0 6px;
            color:#374151;
            font-size:13px;
            font-weight:700;
        }

        .empty-state{
            border-radius:24px;
            background:rgba(255,255,255,.82);
            border:1px solid rgba(255,255,255,.72);
            box-shadow:var(--shadow-soft);
            padding:28px 20px;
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
            background:linear-gradient(180deg,#d946ef 0%,#ec4899 100%);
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

        @media (max-width:900px){
            .details-grid{grid-template-columns:1fr}
        }

        @media (max-width:700px){
            .page{padding:22px 0 40px}
            .topbar-inner{justify-content:center}
            .brand{width:100%;justify-content:center}
            .nav-links{justify-content:center}
            .hero-card{padding:16px}
            .hero-title{font-size:20px}
            .route-title{font-size:19px}
            .actions-bar .btn{width:100%}
            .rating-stars{gap:6px}
            .rating-stars label{
                width:46px;
                height:46px;
                font-size:22px;
            }
        }
    </style>
</head>
<body>

<header class="topbar">
    <div class="container topbar-inner">
        <div class="brand">
            <div class="brand-mark">
                <?php if ($rt_logoPath !== ''): ?>
                    <img src="<?= rt_h($rt_logoPath) ?>" alt="شعار الشركة">
                <?php else: ?>
                    <img src="images/logo.png" alt="شعار الشركة">
                <?php endif; ?>
            </div>
            <div>دربنا واحد</div>
        </div>

        <nav class="nav-links">
            <?php if ($rt_navMode === 'driver'): ?>
                <a class="nav-link" href="<?= rt_h($rt_driverDashboardLink) ?>">الرئيسية</a>
                <a class="nav-link" href="<?= rt_h($rt_driverAddRideLink) ?>">إضافة رحلة</a>
                <a class="nav-link" href="<?= rt_h($rt_driverMyRidesLink) ?>">رحلاتي</a>
                <a class="nav-link active" href="<?= rt_h($rt_driverBookingRequestsLink) ?>">طلبات الحجز</a>
                <a class="nav-link" href="<?= rt_h($rt_messagesLink) ?>">الدردشة</a>
                <a class="nav-link" href="<?= rt_h($rt_logoutLink) ?>">تسجيل الخروج</a>
            <?php else: ?>
                <a class="nav-link" href="<?= rt_h($rt_passengerDashboard) ?>">الرئيسية</a>
                <a class="nav-link" href="<?= rt_h($rt_passengerSearchLink) ?>">استعراض الرحلات</a>
                <a class="nav-link active" href="<?= rt_h($rt_passengerBookingsLink) ?>">حجوزاتي</a>
                <a class="nav-link" href="<?= rt_h($rt_passengerRecoLink) ?>">التوصيات</a>
                <a class="nav-link" href="<?= rt_h($rt_messagesLink) ?>">الدردشة</a>
                <a class="nav-link" href="<?= rt_h($rt_logoutLink) ?>">خروج</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<main class="page">
    <div class="page-container">
        <section class="hero-card">
            <div class="hero-badge"><?= rt_h($rt_heroBadge) ?></div>
            <h2 class="hero-title">التقييم بعد اكتمال الرحلة</h2>
            <p class="hero-text">يمكنك من هنا إرسال تقييمك مرة واحدة فقط بعد اكتمال الرحلة.</p>
        </section>

        <?php if ($rt_flash && $rt_flash['type'] === 'error'): ?>
            <div class="flash flash-error"><?= rt_h($rt_flash['message'] ?? 'حدث خطأ غير متوقع.') ?></div>
        <?php endif; ?>

        <?php if ($rt_successBox !== ''): ?>
            <div class="flash flash-success"><?= rt_h($rt_successBox) ?></div>
        <?php endif; ?>

        <?php if ($rt_pageError !== ''): ?>
            <section class="section-head">
                <h2 class="section-title">حالة الصفحة</h2>
                <p class="section-subtitle">تم إيقاف العملية لأن الطلب غير صالح أو لا يمكن تقييمه الآن.</p>
            </section>

            <div class="empty-state">
                <div class="icon">!</div>
                <h3>لا يمكن فتح صفحة التقييم</h3>
                <p><?= rt_h($rt_pageError) ?></p>

                <div class="actions-bar" style="justify-content:center; margin-top:16px;">
                    <a class="btn btn-outline" href="<?= rt_h($rt_backLink) ?>"><?= rt_h($rt_backLabel) ?></a>
                </div>
            </div>
        <?php elseif ($rt_booking): ?>
            <section class="section-head">
                <h2 class="section-title">بيانات الطلب</h2>
            </section>

            <section class="content-card">
                <div class="trip-header">
                    <div>
                        <div class="route-badge">رحلة مكتملة</div>
                        <h2 class="route-title"><?= rt_h($routeTitle) ?></h2>
                    </div>
                    <div class="status-badge">مكتملة</div>
                </div>

                <div class="details-grid">
                    <div class="detail-row">
                        <div class="detail-label"><?= rt_h($rt_targetNameLabel) ?></div>
                        <div class="detail-value"><?= rt_h($rt_targetName) ?></div>
                    </div>

                    <div class="detail-row">
                        <div class="detail-label">رقم الطلب</div>
                        <div class="detail-value">#<?= (int) ($rt_booking['booking_id'] ?? 0) ?></div>
                    </div>

                    <div class="detail-row">
                        <div class="detail-label">تاريخ الرحلة</div>
                        <div class="detail-value"><?= rt_h(rt_format_value($rt_booking['ride_date'] ?? null)) ?></div>
                    </div>

                    <div class="detail-row">
                        <div class="detail-label">وقت الرحلة</div>
                        <div class="detail-value"><?= rt_h(rt_format_value($rt_booking['ride_time'] ?? null)) ?></div>
                    </div>

                    <div class="detail-row">
                        <div class="detail-label">عدد المقاعد</div>
                        <div class="detail-value"><?= (int) ($rt_booking['booked_seats'] ?? 1) ?></div>
                    </div>

                    <div class="detail-row">
                        <div class="detail-label">السعر</div>
                        <div class="detail-value">
                            <?php
                            $displayPrice = $rt_booking['booking_price'] ?? $rt_booking['ride_price'] ?? '';
                            echo rt_h(rt_format_value($displayPrice));
                            ?>
                        </div>
                    </div>
                </div>

                <?php
                $notesText = trim((string) ($rt_booking['booking_notes'] ?? ''));
                if ($notesText === '') {
                    $notesText = trim((string) ($rt_booking['ride_notes'] ?? ''));
                }
                ?>
                <?php if ($notesText !== ''): ?>
                    <div class="notes-box">
                        <div class="notes-title">ملاحظات</div>
                        <?= nl2br(rt_h($notesText)) ?>
                    </div>
                <?php endif; ?>
            </section>

            <section class="form-card">
                <?php if ($rt_existingRating): ?>
                    <h3 class="form-title">تم إرسال التقييم مسبقًا</h3>
                    <p class="form-subtitle">هذا التقييم محفوظ بالفعل لنفس الطلب.</p>

                    <div class="existing-rating">
                        <div class="existing-stars">
                            <?php
                            $savedStars = max(1, min(5, (int) ($rt_existingRating['rating_value'] ?? 0)));
                            echo str_repeat('★', $savedStars) . str_repeat('☆', 5 - $savedStars);
                            ?>
                        </div>

                        <?php if (!empty($rt_existingRating['rating_created_at'])): ?>
                            <div class="existing-meta">
                                تاريخ الإرسال: <?= rt_h($rt_existingRating['rating_created_at']) ?>
                            </div>
                        <?php endif; ?>

                        <div class="existing-comment">
                            <?= nl2br(rt_h(trim((string) ($rt_existingRating['rating_comment'] ?? '')) !== '' ? $rt_existingRating['rating_comment'] : 'لا يوجد تعليق مكتوب.')) ?>
                        </div>
                    </div>

                    <div class="actions-bar">
                        <a class="btn btn-outline" href="<?= rt_h($rt_backLink) ?>"><?= rt_h($rt_backLabel) ?></a>
                    </div>
                <?php else: ?>
                    <h3 class="form-title"><?= rt_h($rt_formTitle) ?></h3>
                    <p class="form-subtitle"><?= rt_h($rt_formSubtitle) ?></p>

                    <form method="post" action="">
                        <input type="hidden" name="action" value="save_rating">
                        <input type="hidden" name="booking_id" value="<?= (int) ($rt_booking['booking_id'] ?? 0) ?>">

                        <div class="field">
                            <label>عدد النجوم</label>
                            <div class="rating-stars">
                                <input type="radio" id="star5" name="rating" value="5">
                                <label for="star5" title="5 نجوم">★</label>

                                <input type="radio" id="star4" name="rating" value="4">
                                <label for="star4" title="4 نجوم">★</label>

                                <input type="radio" id="star3" name="rating" value="3">
                                <label for="star3" title="3 نجوم">★</label>

                                <input type="radio" id="star2" name="rating" value="2">
                                <label for="star2" title="نجمتان">★</label>

                                <input type="radio" id="star1" name="rating" value="1">
                                <label for="star1" title="نجمة واحدة">★</label>
                            </div>
                        </div>

                        <div class="field">
                            <label for="comment">تعليقك</label>
                            <textarea
                                id="comment"
                                name="comment"
                                placeholder="اكتبي رأيك عن الالتزام أو التعامل أو أي ملاحظة مفيدة..."
                            ></textarea>
                        </div>

                        <div class="actions-bar">
                            <button type="submit" class="btn btn-primary">إرسال التقييم</button>
                            <a class="btn btn-outline" href="<?= rt_h($rt_backLink) ?>">رجوع</a>
                        </div>
                    </form>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </div>
</main>

</body>
</html>
