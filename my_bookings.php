<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include 'db_connect.php';

/* =========================
   DB CONNECTION
========================= */
$mb_conn = null;

foreach (['conn', 'con', 'mysqli', 'db', 'connection', 'connect'] as $mb_varName) {
    if (isset($$mb_varName) && $$mb_varName instanceof mysqli) {
        $mb_conn = $$mb_varName;
        break;
    }
}

if (!$mb_conn && function_exists('db_connect')) {
    $mb_tmp = db_connect();
    if ($mb_tmp instanceof mysqli) {
        $mb_conn = $mb_tmp;
    }
}
if (!$mb_conn && function_exists('connectDB')) {
    $mb_tmp = connectDB();
    if ($mb_tmp instanceof mysqli) {
        $mb_conn = $mb_tmp;
    }
}
if (!$mb_conn && function_exists('getDBConnection')) {
    $mb_tmp = getDBConnection();
    if ($mb_tmp instanceof mysqli) {
        $mb_conn = $mb_tmp;
    }
}

if (!$mb_conn instanceof mysqli) {
    die('تعذر الاتصال بقاعدة البيانات.');
}

$mb_conn->set_charset('utf8mb4');

/* =========================
   HELPERS
========================= */
if (!function_exists('mb_h')) {
    function mb_h($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('mb_table_exists')) {
    function mb_table_exists(mysqli $conn, string $table): bool
    {
        $table = $conn->real_escape_string($table);
        $result = $conn->query("SHOW TABLES LIKE '{$table}'");
        return $result instanceof mysqli_result && $result->num_rows > 0;
    }
}

if (!function_exists('mb_column_exists')) {
    function mb_column_exists(mysqli $conn, string $table, string $column): bool
    {
        $table = $conn->real_escape_string($table);
        $column = $conn->real_escape_string($column);
        $result = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
        return $result instanceof mysqli_result && $result->num_rows > 0;
    }
}

if (!function_exists('mb_first_existing_column')) {
    function mb_first_existing_column(mysqli $conn, string $table, array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            if (mb_column_exists($conn, $table, $candidate)) {
                return $candidate;
            }
        }
        return null;
    }
}

if (!function_exists('mb_get_session_user_id')) {
    function mb_get_session_user_id(): int
    {
        foreach (['user_id', 'id', 'passenger_id', 'driver_id'] as $key) {
            if (isset($_SESSION[$key]) && is_numeric($_SESSION[$key])) {
                return (int)$_SESSION[$key];
            }
        }

        if (isset($_SESSION['user']) && is_array($_SESSION['user'])) {
            foreach (['user_id', 'id', 'passenger_id', 'driver_id'] as $key) {
                if (isset($_SESSION['user'][$key]) && is_numeric($_SESSION['user'][$key])) {
                    return (int)$_SESSION['user'][$key];
                }
            }
        }

        return 0;
    }
}

if (!function_exists('mb_set_flash')) {
    function mb_set_flash(string $type, string $message): void
    {
        $_SESSION['mb_flash_' . $type] = $message;
    }
}

if (!function_exists('mb_get_flash')) {
    function mb_get_flash(string $type): string
    {
        $key = 'mb_flash_' . $type;
        if (!isset($_SESSION[$key])) {
            return '';
        }
        $message = (string)$_SESSION[$key];
        unset($_SESSION[$key]);
        return $message;
    }
}

if (!function_exists('mb_booking_status_meta')) {
    function mb_booking_status_meta(string $status): array
    {
        $status = strtolower(trim($status));

        switch ($status) {
            case 'accepted':
                return ['label' => 'مقبول', 'class' => 'accepted'];
            case 'completed':
                return ['label' => 'مكتمل', 'class' => 'completed'];
            case 'rejected':
                return ['label' => 'مرفوض', 'class' => 'rejected'];
            case 'cancelled':
            case 'canceled':
                return ['label' => 'ملغي', 'class' => 'cancelled'];
            default:
                return ['label' => 'قيد الانتظار', 'class' => 'pending'];
        }
    }
}

if (!function_exists('mb_is_driver_role')) {
    function mb_is_driver_role(?string $role): bool
    {
        $role = trim((string)$role);
        if ($role === '') {
            return false;
        }

        $normalized = mb_strtolower($role, 'UTF-8');
        $normalized = str_replace(
            ['أ', 'إ', 'آ', 'ة', '_', '-', '  '],
            ['ا', 'ا', 'ا', 'ه', ' ', ' ', ' '],
            $normalized
        );
        $normalized = preg_replace('/\s+/u', ' ', $normalized);

        $accepted = [
            'driver',
            'captain',
            'female driver',
            'driver female',
            'female_driver',
            'driver_female',
            'driver account',
            'driver role',
            'سائق',
            'سائقه',
            'سائقة',
            'كابتن',
            'كابتنه',
            'كابتنة',
            'قائده',
            'قائدة',
        ];

        if (in_array($normalized, $accepted, true)) {
            return true;
        }

        if (strpos($normalized, 'driver') !== false || strpos($normalized, 'captain') !== false) {
            return true;
        }

        if (
            strpos($normalized, 'سائق') !== false ||
            strpos($normalized, 'سائقه') !== false ||
            strpos($normalized, 'سائقة') !== false ||
            strpos($normalized, 'كابتن') !== false ||
            strpos($normalized, 'قائده') !== false ||
            strpos($normalized, 'قائدة') !== false
        ) {
            return true;
        }

        return false;
    }
}

if (!function_exists('mb_ensure_ratings_table')) {
    function mb_ensure_ratings_table(mysqli $conn): bool
    {
        $sql = "
            CREATE TABLE IF NOT EXISTS `ratings` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `booking_id` INT NOT NULL,
                `ride_id` INT NOT NULL,
                `rater_id` INT NOT NULL,
                `rated_user_id` INT NOT NULL,
                `rating` TINYINT NOT NULL,
                `comment` TEXT NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_booking_rater` (`booking_id`, `rater_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ";
        return $conn->query($sql) === true;
    }
}

if (!function_exists('mb_redirect_self')) {
    function mb_redirect_self(): void
    {
        header('Location: my_bookings.php');
        exit;
    }
}

/* =========================
   AUTH
========================= */
$mb_currentUserId = mb_get_session_user_id();
if ($mb_currentUserId <= 0) {
    header("Location: login.php");
    exit();
}

$mb_fullName = trim((string)($_SESSION['full_name'] ?? $_SESSION['name'] ?? ($_SESSION['user']['full_name'] ?? $_SESSION['user']['name'] ?? 'الراكبة')));
$mb_role = trim((string)($_SESSION['role'] ?? ($_SESSION['user']['role'] ?? 'passenger')));
$mb_isDriver = mb_is_driver_role($mb_role);
$mb_pageTitle = 'حجوزاتي';

/* =========================
   TABLES
========================= */
$mb_bookingsTableExists = mb_table_exists($mb_conn, 'bookings');
$mb_ridesTableExists    = mb_table_exists($mb_conn, 'rides');
$mb_usersTableExists    = mb_table_exists($mb_conn, 'users');

if (!$mb_bookingsTableExists || !$mb_ridesTableExists || !$mb_usersTableExists) {
    die('الجداول الأساسية غير مكتملة في قاعدة البيانات.');
}

$mb_ratingsTableReady = mb_table_exists($mb_conn, 'ratings');
if (!$mb_ratingsTableReady) {
    $mb_ratingsTableReady = mb_ensure_ratings_table($mb_conn);
}
$mb_ratingsTableReady = $mb_ratingsTableReady && mb_table_exists($mb_conn, 'ratings');

/* =========================
   COLUMN DETECTION
========================= */
$mb_usersIdCol   = mb_first_existing_column($mb_conn, 'users', ['id', 'user_id']);
$mb_usersNameCol = mb_first_existing_column($mb_conn, 'users', ['full_name', 'name', 'username']);
$mb_usersRoleCol = mb_first_existing_column($mb_conn, 'users', ['role', 'user_type', 'account_type']);

$mb_ridesIdCol     = mb_first_existing_column($mb_conn, 'rides', ['id', 'ride_id']);
$mb_ridesDriverCol = mb_first_existing_column($mb_conn, 'rides', ['driver_id', 'user_id']);
$mb_ridesFromCol   = mb_first_existing_column($mb_conn, 'rides', ['from_location', 'from_area', 'pickup_location', 'start_location']);
$mb_ridesToCol     = mb_first_existing_column($mb_conn, 'rides', ['to_location', 'to_area', 'destination', 'dropoff_location']);
$mb_ridesDateCol   = mb_first_existing_column($mb_conn, 'rides', ['departure_date', 'ride_date', 'date']);
$mb_ridesTimeCol   = mb_first_existing_column($mb_conn, 'rides', ['departure_time', 'ride_time', 'time']);
$mb_ridesSeatsCol  = mb_first_existing_column($mb_conn, 'rides', ['available_seats', 'seats_available', 'remaining_seats', 'seats']);
$mb_ridesPriceCol  = mb_first_existing_column($mb_conn, 'rides', ['price_per_seat', 'price', 'seat_price', 'fare', 'cost']);
$mb_ridesNotesCol  = mb_first_existing_column($mb_conn, 'rides', ['notes', 'details', 'description']);

$mb_bookingsIdCol        = mb_first_existing_column($mb_conn, 'bookings', ['id', 'booking_id']);
$mb_bookingsRideCol      = mb_first_existing_column($mb_conn, 'bookings', ['ride_id']);
$mb_bookingsPassengerCol = mb_first_existing_column($mb_conn, 'bookings', ['passenger_id', 'user_id']);
$mb_bookingsSeatsCol     = mb_first_existing_column($mb_conn, 'bookings', ['seats', 'booked_seats', 'seat_count', 'seats_booked']);
$mb_bookingsStatusCol    = mb_first_existing_column($mb_conn, 'bookings', ['status', 'booking_status']);
$mb_bookingsNoteCol      = mb_first_existing_column($mb_conn, 'bookings', ['notes', 'note', 'message']);
$mb_bookingsCreatedCol   = mb_first_existing_column($mb_conn, 'bookings', ['created_at', 'booking_date', 'created_on']);

$mb_ratingsBookingCol = $mb_ratingsTableReady ? mb_first_existing_column($mb_conn, 'ratings', ['booking_id']) : null;
$mb_ratingsRaterCol   = $mb_ratingsTableReady ? mb_first_existing_column($mb_conn, 'ratings', ['rater_id']) : null;

$mb_requiredCols = [
    $mb_usersIdCol,
    $mb_ridesIdCol,
    $mb_ridesDriverCol,
    $mb_ridesFromCol,
    $mb_ridesToCol,
    $mb_ridesDateCol,
    $mb_ridesTimeCol,
    $mb_ridesSeatsCol,
    $mb_bookingsIdCol,
    $mb_bookingsRideCol,
    $mb_bookingsPassengerCol,
    $mb_bookingsStatusCol,
];

foreach ($mb_requiredCols as $mb_requiredCol) {
    if (!$mb_requiredCol) {
        die('هناك أعمدة أساسية ناقصة في قاعدة البيانات.');
    }
}

/* =========================
   CURRENT USER DATA
========================= */
if ($mb_usersIdCol && $mb_usersTableExists) {
    $mb_select = [];
    if ($mb_usersNameCol) {
        $mb_select[] = "`{$mb_usersNameCol}` AS display_name";
    }
    if ($mb_usersRoleCol) {
        $mb_select[] = "`{$mb_usersRoleCol}` AS role_name";
    }
    if (empty($mb_select)) {
        $mb_select[] = "'' AS display_name";
        $mb_select[] = "'' AS role_name";
    }

    $mb_sqlUser = "SELECT " . implode(', ', $mb_select) . " FROM `users` WHERE `{$mb_usersIdCol}` = ? LIMIT 1";
    if ($mb_stmtUser = $mb_conn->prepare($mb_sqlUser)) {
        $mb_stmtUser->bind_param('i', $mb_currentUserId);
        $mb_stmtUser->execute();
        $mb_userRes = $mb_stmtUser->get_result();
        if ($mb_userRes && $mb_userRes->num_rows > 0) {
            $mb_userRow = $mb_userRes->fetch_assoc();
            if (!empty($mb_userRow['display_name'])) {
                $mb_fullName = trim((string)$mb_userRow['display_name']);
            }
            if (!empty($mb_userRow['role_name'])) {
                $mb_role = trim((string)$mb_userRow['role_name']);
                $mb_isDriver = mb_is_driver_role($mb_role);
            }
        }
        $mb_stmtUser->close();
    }
}

/* =========================
   DRIVER FALLBACK + REDIRECT
========================= */
if (!$mb_isDriver && $mb_ridesTableExists && $mb_ridesIdCol && $mb_ridesDriverCol) {
    $mb_fallbackSql = "SELECT `{$mb_ridesIdCol}` FROM `rides` WHERE `{$mb_ridesDriverCol}` = ? LIMIT 1";
    if ($mb_fallbackStmt = $mb_conn->prepare($mb_fallbackSql)) {
        $mb_fallbackStmt->bind_param('i', $mb_currentUserId);
        $mb_fallbackStmt->execute();
        $mb_fallbackRes = $mb_fallbackStmt->get_result();
        if ($mb_fallbackRes instanceof mysqli_result && $mb_fallbackRes->num_rows > 0) {
            $mb_isDriver = true;
        }
        $mb_fallbackStmt->close();
    }
}

if ($mb_isDriver) {
    header('Location: booking_requests.php');
    exit;
}

/* =========================
   PASSENGER ONLY ACTIONS
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mb_bookingId = isset($_POST['booking_id']) ? (int)$_POST['booking_id'] : 0;

    if ($mb_bookingId <= 0) {
        mb_set_flash('error', 'معرف الحجز غير صالح.');
        mb_redirect_self();
    }

    $mb_bookingSeatsExpr = $mb_bookingsSeatsCol
        ? "b.`{$mb_bookingsSeatsCol}` AS booked_seats"
        : "1 AS booked_seats";

    $mb_sqlBooking = "
        SELECT
            b.`{$mb_bookingsIdCol}` AS booking_id,
            b.`{$mb_bookingsRideCol}` AS ride_id,
            b.`{$mb_bookingsPassengerCol}` AS passenger_id,
            {$mb_bookingSeatsExpr},
            b.`{$mb_bookingsStatusCol}` AS booking_status
        FROM `bookings` b
        WHERE b.`{$mb_bookingsIdCol}` = ?
        LIMIT 1
    ";

    $mb_stmt = $mb_conn->prepare($mb_sqlBooking);
    $mb_stmt->bind_param('i', $mb_bookingId);
    $mb_stmt->execute();
    $mb_bookingRes = $mb_stmt->get_result();
    $mb_booking = $mb_bookingRes ? $mb_bookingRes->fetch_assoc() : null;
    $mb_stmt->close();

    if (!$mb_booking) {
        mb_set_flash('error', 'الحجز غير موجود.');
        mb_redirect_self();
    }

    $mb_rideId      = (int)$mb_booking['ride_id'];
    $mb_passengerId = (int)$mb_booking['passenger_id'];
    $mb_bookedSeats = max(1, (int)($mb_booking['booked_seats'] ?? 1));
    $mb_status      = strtolower(trim((string)$mb_booking['booking_status']));

    try {
        $mb_conn->begin_transaction();

        if (isset($_POST['cancel_booking'])) {
            if ($mb_passengerId !== $mb_currentUserId) {
                throw new Exception('غير مسموح لك بإلغاء هذا الحجز.');
            }
            if (!in_array($mb_status, ['pending', 'accepted'], true)) {
                throw new Exception('لا يمكن إلغاء هذا الحجز في حالته الحالية.');
            }

            $mb_sql = "UPDATE `bookings` SET `{$mb_bookingsStatusCol}` = 'cancelled' WHERE `{$mb_bookingsIdCol}` = ?";
            $mb_stmt = $mb_conn->prepare($mb_sql);
            $mb_stmt->bind_param('i', $mb_bookingId);
            $mb_stmt->execute();
            $mb_stmt->close();

            $mb_sql = "UPDATE `rides` SET `{$mb_ridesSeatsCol}` = `{$mb_ridesSeatsCol}` + ? WHERE `{$mb_ridesIdCol}` = ?";
            $mb_stmt = $mb_conn->prepare($mb_sql);
            $mb_stmt->bind_param('ii', $mb_bookedSeats, $mb_rideId);
            $mb_stmt->execute();
            $mb_stmt->close();

            mb_set_flash('success', 'تم إلغاء الحجز بنجاح.');
        } else {
            throw new Exception('الإجراء المطلوب غير معروف.');
        }

        $mb_conn->commit();
    } catch (Throwable $e) {
        $mb_conn->rollback();
        mb_set_flash('error', $e->getMessage());
    }

    mb_redirect_self();
}

/* =========================
   FETCH BOOKINGS FOR PASSENGER
========================= */
$mb_bookingSeatsExpr   = $mb_bookingsSeatsCol ? "b.`{$mb_bookingsSeatsCol}` AS booked_seats" : "1 AS booked_seats";
$mb_bookingNoteExpr    = $mb_bookingsNoteCol ? "b.`{$mb_bookingsNoteCol}` AS booking_note" : "NULL AS booking_note";
$mb_bookingCreatedExpr = $mb_bookingsCreatedCol ? "b.`{$mb_bookingsCreatedCol}` AS booking_created_at" : "NULL AS booking_created_at";
$mb_rideNotesExpr      = $mb_ridesNotesCol ? "r.`{$mb_ridesNotesCol}` AS ride_notes" : "NULL AS ride_notes";
$mb_ridePriceExpr      = $mb_ridesPriceCol ? "r.`{$mb_ridesPriceCol}` AS price_per_seat" : "NULL AS price_per_seat";

$mb_driverNameExpr = $mb_usersNameCol
    ? "d.`{$mb_usersNameCol}` AS driver_name"
    : "CONCAT('User #', d.`{$mb_usersIdCol}`) AS driver_name";

$mb_bookings = [];

$mb_sqlList = "
    SELECT
        b.`{$mb_bookingsIdCol}` AS booking_id,
        b.`{$mb_bookingsRideCol}` AS ride_id,
        b.`{$mb_bookingsPassengerCol}` AS passenger_id,
        {$mb_bookingSeatsExpr},
        b.`{$mb_bookingsStatusCol}` AS booking_status,
        {$mb_bookingNoteExpr},
        {$mb_bookingCreatedExpr},

        r.`{$mb_ridesDriverCol}` AS driver_id,
        r.`{$mb_ridesFromCol}` AS from_location,
        r.`{$mb_ridesToCol}` AS to_location,
        r.`{$mb_ridesDateCol}` AS departure_date,
        r.`{$mb_ridesTimeCol}` AS departure_time,
        r.`{$mb_ridesSeatsCol}` AS available_seats,
        {$mb_ridePriceExpr},
        {$mb_rideNotesExpr},

        {$mb_driverNameExpr}
    FROM `bookings` b
    INNER JOIN `rides` r ON r.`{$mb_ridesIdCol}` = b.`{$mb_bookingsRideCol}`
    LEFT JOIN `users` d ON d.`{$mb_usersIdCol}` = r.`{$mb_ridesDriverCol}`
    WHERE b.`{$mb_bookingsPassengerCol}` = ?
    ORDER BY
        r.`{$mb_ridesDateCol}` DESC,
        r.`{$mb_ridesTimeCol}` DESC,
        b.`{$mb_bookingsIdCol}` DESC
";

if ($mb_stmt = $mb_conn->prepare($mb_sqlList)) {
    $mb_stmt->bind_param('i', $mb_currentUserId);
    $mb_stmt->execute();
    $mb_result = $mb_stmt->get_result();
    while ($mb_row = $mb_result->fetch_assoc()) {
        $mb_bookings[] = $mb_row;
    }
    $mb_stmt->close();
}

/* =========================
   RATING COUNTS
========================= */
$mb_ratingCounts = [];
if ($mb_ratingsTableReady && $mb_ratingsBookingCol && $mb_ratingsRaterCol) {
    $mb_sqlRatings = "
        SELECT `{$mb_ratingsBookingCol}` AS booking_id, COUNT(*) AS cnt
        FROM `ratings`
        WHERE `{$mb_ratingsRaterCol}` = ?
        GROUP BY `{$mb_ratingsBookingCol}`
    ";
    if ($mb_stmt = $mb_conn->prepare($mb_sqlRatings)) {
        $mb_stmt->bind_param('i', $mb_currentUserId);
        $mb_stmt->execute();
        $mb_ratingRes = $mb_stmt->get_result();
        while ($mb_r = $mb_ratingRes->fetch_assoc()) {
            $mb_ratingCounts[(int)$mb_r['booking_id']] = (int)$mb_r['cnt'];
        }
        $mb_stmt->close();
    }
}

/* =========================
   STATS
========================= */
$mb_totalBookings = count($mb_bookings);
$mb_pendingCount = 0;
$mb_acceptedCount = 0;
$mb_completedCount = 0;

foreach ($mb_bookings as $mb_item) {
    $mb_status = strtolower(trim((string)$mb_item['booking_status']));
    if ($mb_status === 'pending') {
        $mb_pendingCount++;
    } elseif ($mb_status === 'accepted') {
        $mb_acceptedCount++;
    } elseif ($mb_status === 'completed') {
        $mb_completedCount++;
    }
}

$mb_success = mb_get_flash('success');
$mb_error   = mb_get_flash('error');

$currentPage = basename($_SERVER['PHP_SELF']);
$bookingsLink = $mb_isDriver ? 'booking_requests.php' : 'my_bookings.php';
$bookingsLabel = $mb_isDriver ? 'طلبات الحجز' : 'حجوزاتي';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= mb_h($mb_pageTitle); ?> - دربنا واحد</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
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

        a{text-decoration:none;color:inherit}
        button,input,select,textarea{font-family:"Cairo",sans-serif}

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

        .brand{
            display:flex;
            align-items:center;
            gap:12px;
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
            flex-shrink:0;
        }

        .brand-mark img{
            width:60px;
            height:60px;
            display:block;
            border-radius:12px;
        }

        .brand-copy h1{
            margin:0;
            font-size:18px;
            line-height:1.2;
            font-weight:800;
            color:#374151;
        }

        .brand-copy p{
            margin:2px 0 0;
            font-size:12px;
            color:#8b95a7;
            font-weight:600;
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
        .empty-state,
        .booking-card{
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
        .empty-state::before,
        .booking-card::before{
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
            padding:22px 24px;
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
            font-weight:700;
            color:#374151;
            line-height:1.35;
        }

        .hero-text{
            margin:8px 0 0;
            color:#7b8190;
            font-size:13px;
            font-weight:500;
            line-height:1.75;
            max-width:760px;
        }

        .hero-pills{
            margin-top:14px;
            display:grid;
            grid-template-columns:repeat(4, minmax(0,1fr));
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
            font-weight:800;
            color:#7c3aed;
            line-height:1;
            margin-bottom:4px;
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

        .results-head{
            margin:20px 0 14px;
            display:flex;
            align-items:flex-end;
            justify-content:space-between;
            gap:14px;
            flex-wrap:wrap;
        }

        .results-title{
            margin:0;
            font-size:22px;
            font-weight:700;
            color:#374151;
            line-height:1.3;
        }

        .results-subtitle{
            margin:4px 0 0;
            color:#8b95a7;
            font-size:13px;
            font-weight:500;
            line-height:1.8;
        }

        .results-count{
            padding:10px 16px;
            border-radius:999px;
            background:rgba(255,255,255,.78);
            border:1px solid rgba(236,72,153,.10);
            color:#7c3aed;
            font-size:13px;
            font-weight:700;
        }

        .bookings-grid{
            display:grid;
            grid-template-columns:1fr;
            gap:16px;
            margin-top:14px;
        }

        .booking-card{
            padding:18px 18px 16px;
        }

        .booking-top{
            display:flex;
            align-items:flex-start;
            justify-content:space-between;
            gap:12px;
            margin-bottom:16px;
        }

        .route-line h3{
            margin:0 0 4px;
            font-size:22px;
            font-weight:700;
            color:#374151;
            line-height:1.45;
        }

        .route-line p{
            margin:0;
            color:#7b8190;
            font-size:13px;
            font-weight:500;
            line-height:1.8;
        }

        .status-badge{
            display:inline-flex;
            align-items:center;
            justify-content:center;
            padding:8px 14px;
            border-radius:999px;
            font-size:12px;
            font-weight:700;
            white-space:nowrap;
            border:1px solid transparent;
        }

        .status-badge.pending{
            background:#fff7ed;
            color:#c2410c;
            border-color:#fed7aa;
        }

        .status-badge.accepted{
            background:#eff6ff;
            color:#1d4ed8;
            border-color:#bfdbfe;
        }

        .status-badge.completed{
            background:#ecfdf5;
            color:#047857;
            border-color:#a7f3d0;
        }

        .status-badge.rejected{
            background:#fff1f2;
            color:#be123c;
            border-color:#fecdd3;
        }

        .status-badge.cancelled{
            background:#f3f4f6;
            color:#4b5563;
            border-color:#e5e7eb;
        }

        .booking-grid{
            display:grid;
            grid-template-columns:repeat(2, minmax(0,1fr));
            gap:12px;
            margin-top:14px;
        }

        .detail-row{
            display:flex;
            align-items:center;
            justify-content:space-between;
            gap:10px;
            padding:10px 12px;
            border-radius:14px;
            background:rgba(255,255,255,.78);
            border:1px solid rgba(236,72,153,.08);
            min-height:52px;
        }

        .detail-label{
            color:#7b8190;
            font-size:13px;
            font-weight:600;
        }

        .detail-value{
            color:#374151;
            font-size:13px;
            font-weight:700;
            text-align:left;
            line-height:1.8;
        }

        .notes-box{
            margin-top:12px;
            padding:14px 16px;
            border-radius:18px;
            background:rgba(255,255,255,.78);
            border:1px solid rgba(236,72,153,.08);
        }

        .notes-title{
            margin:0 0 6px;
            font-size:13px;
            font-weight:700;
            color:#7c3aed;
        }

        .notes-text{
            margin:0;
            font-size:13px;
            font-weight:500;
            color:#7b8190;
            line-height:1.9;
        }

        .booking-actions{
            display:flex;
            flex-wrap:wrap;
            gap:10px;
            margin-top:16px;
        }

        .booking-actions form{
            margin:0;
        }

        .btn,
        .btn-outline,
        .btn-soft,
        .btn-danger,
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

        .btn-danger{
            color:#be123c;
            background:#fff1f2;
            border:1px solid #fecdd3;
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
        }

        .empty-state h3{
            margin:14px 0 8px;
            font-size:21px;
            font-weight:700;
            color:#374151;
        }

        .empty-state p{
            margin:0 auto;
            max-width:700px;
            font-size:13px;
            font-weight:500;
            color:#7b8190;
            line-height:1.9;
        }

        @media (max-width:1100px){
            .hero-pills{
                grid-template-columns:repeat(2, minmax(0,1fr));
            }

            .booking-grid{
                grid-template-columns:1fr;
            }
        }

        @media (max-width:700px){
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

            .page{
                padding:22px 0 40px;
            }

            .hero-card,
            .empty-state,
            .booking-card{
                border-radius:22px;
            }

            .hero-card{
                padding:18px 16px;
            }

            .hero-title{
                font-size:22px;
            }

            .hero-pills{
                grid-template-columns:1fr;
            }

            .results-title{
                font-size:20px;
            }

            .route-line h3{
                font-size:19px;
            }

            .booking-top{
                flex-direction:column;
                align-items:flex-start;
            }

            .booking-actions{
                flex-direction:column;
                align-items:stretch;
            }

            .booking-actions form,
            .booking-actions a,
            .booking-actions button{
                width:100%;
            }
        }
    </style>
</head>
<body>

<header class="topbar">
    <div class="container topbar-inner">
        <div class="brand">
            <div class="brand-mark">
                <img src="images/logo.png" alt="شعار دربنا واحد">
            </div>
        </div>

        <nav class="nav-links">
            <a class="nav-link <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>" href="dashboard.php">الرئيسية</a>
            <a class="nav-link <?= $currentPage === 'search_rides.php' ? 'active' : '' ?>" href="search_rides.php">استعراض الرحلات</a>
            <a class="nav-link <?= in_array($currentPage, ['my_bookings.php', 'booking_requests.php'], true) ? 'active' : '' ?>" href="<?= mb_h($bookingsLink) ?>"><?= mb_h($bookingsLabel) ?></a>
            <a class="nav-link <?= $currentPage === 'recommendations.php' ? 'active' : '' ?>" href="recommendations.php">التوصيات</a>
            <a class="nav-link <?= $currentPage === 'messages.php' ? 'active' : '' ?>" href="messages.php">الدردشة</a>
            <a class="nav-link" href="logout.php">خروج</a>
        </nav>
    </div>
</header>

<main class="page">
    <div class="container">
        <div class="page-container">

            <section class="hero-card">
                <div class="hero-badge">حساب راكبة</div>
                <h1 class="hero-title"><?= mb_h($mb_pageTitle); ?></h1>
                <p class="hero-text">
                    من هنا يمكنك متابعة حجوزاتك، مراسلة السائقة، إلغاء الحجز عند الحاجة، والانتقال إلى التقييم بعد اكتمال الرحلة.
                </p>

                <div class="hero-pills">
                    <div class="hero-pill">
                        <div class="value"><?= (int)$mb_totalBookings; ?></div>
                        <div class="label">إجمالي الحجوزات</div>
                    </div>

                    <div class="hero-pill">
                        <div class="value"><?= (int)$mb_pendingCount; ?></div>
                        <div class="label">قيد الانتظار</div>
                    </div>

                    <div class="hero-pill">
                        <div class="value"><?= (int)$mb_acceptedCount; ?></div>
                        <div class="label">المقبولة</div>
                    </div>

                    <div class="hero-pill">
                        <div class="value"><?= (int)$mb_completedCount; ?></div>
                        <div class="label">المكتملة</div>
                    </div>
                </div>

                <?php if ($mb_success !== '' || $mb_error !== ''): ?>
                    <div class="alerts">
                        <?php if ($mb_success !== ''): ?>
                            <div class="alert success"><?= mb_h($mb_success); ?></div>
                        <?php endif; ?>

                        <?php if ($mb_error !== ''): ?>
                            <div class="alert error"><?= mb_h($mb_error); ?></div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </section>

            <section class="results-head">
                <div>
                    <h2 class="results-title">قائمة الحجوزات</h2>
                    <p class="results-subtitle">كل بطاقة تعرض حالة الحجز وبيانات الرحلة والسائقة والأزرار المتاحة.</p>
                </div>
                <div class="results-count"><?= (int)$mb_totalBookings; ?> حجز</div>
            </section>

            <?php if (empty($mb_bookings)): ?>
                <section class="empty-state">
                    <h3>لا توجد حجوزات لعرضها الآن</h3>
                    <p>لا توجد حجوزات حالية في حسابك. يمكنك الذهاب إلى صفحة استعراض الرحلات والبدء بالحجز.</p>
                </section>
            <?php else: ?>
                <section class="bookings-grid">
                    <?php foreach ($mb_bookings as $mb_booking): ?>
                        <?php
                            $mb_bookingId = (int)$mb_booking['booking_id'];
                            $mb_status = strtolower(trim((string)$mb_booking['booking_status']));
                            $mb_meta = mb_booking_status_meta($mb_status);
                            $mb_myRatingCount = (int)($mb_ratingCounts[$mb_bookingId] ?? 0);

                            $mb_from = trim((string)($mb_booking['from_location'] ?? 'غير محدد'));
                            $mb_to = trim((string)($mb_booking['to_location'] ?? 'غير محدد'));
                            $mb_date = trim((string)($mb_booking['departure_date'] ?? 'غير محدد'));
                            $mb_time = trim((string)($mb_booking['departure_time'] ?? 'غير محدد'));
                            $mb_driverName = trim((string)($mb_booking['driver_name'] ?? 'السائقة'));
                            $mb_bookedSeats = max(1, (int)($mb_booking['booked_seats'] ?? 1));
                            $mb_availableSeats = max(0, (int)($mb_booking['available_seats'] ?? 0));
                            $mb_price = $mb_booking['price_per_seat'] ?? '';
                            $mb_rideNotes = trim((string)($mb_booking['ride_notes'] ?? ''));
                            $mb_driverId = (int)($mb_booking['driver_id'] ?? 0);
                        ?>
                        <article class="booking-card">
                            <div class="booking-top">
                                <div class="route-line">
                                    <h3><?= mb_h($mb_from); ?> ← <?= mb_h($mb_to); ?></h3>
                                    <p>السائقة: <?= mb_h($mb_driverName); ?></p>
                                </div>

                                <span class="status-badge <?= mb_h($mb_meta['class']); ?>">
                                    <?= mb_h($mb_meta['label']); ?>
                                </span>
                            </div>

                            <div class="booking-grid">
                                <div class="detail-row">
                                    <span class="detail-label">تاريخ الرحلة</span>
                                    <span class="detail-value"><?= mb_h($mb_date); ?></span>
                                </div>

                                <div class="detail-row">
                                    <span class="detail-label">وقت الانطلاق</span>
                                    <span class="detail-value"><?= mb_h($mb_time); ?></span>
                                </div>

                                <div class="detail-row">
                                    <span class="detail-label">عدد المقاعد المحجوزة</span>
                                    <span class="detail-value"><?= (int)$mb_bookedSeats; ?></span>
                                </div>

                                <div class="detail-row">
                                    <span class="detail-label">المقاعد المتاحة الآن</span>
                                    <span class="detail-value"><?= (int)$mb_availableSeats; ?></span>
                                </div>

                                <div class="detail-row">
                                    <span class="detail-label">السعر لكل مقعد</span>
                                    <span class="detail-value">
                                        <?= ($mb_price !== '' && $mb_price !== null) ? mb_h((string)$mb_price) . ' ر.س' : 'غير محدد'; ?>
                                    </span>
                                </div>

                                <div class="detail-row">
                                    <span class="detail-label">نوع الحساب</span>
                                    <span class="detail-value">راكبة</span>
                                </div>
                            </div>

                            <?php if ($mb_rideNotes !== ''): ?>
                                <div class="notes-box">
                                    <div class="notes-title">ملاحظات الرحلة</div>
                                    <p class="notes-text"><?= nl2br(mb_h($mb_rideNotes)); ?></p>
                                </div>
                            <?php endif; ?>

                            <div class="booking-actions">
                                <a class="btn-outline" href="messages.php?booking_id=<?= $mb_bookingId; ?>&user_id=<?= $mb_driverId; ?>">
                                    مراسلة السائقة
                                </a>

                                <?php if (in_array($mb_status, ['pending', 'accepted'], true)): ?>
                                    <form method="post">
                                        <input type="hidden" name="booking_id" value="<?= $mb_bookingId; ?>">
                                        <button class="btn-outline" type="submit" name="cancel_booking">إلغاء الحجز</button>
                                    </form>
                                <?php endif; ?>

                                <?php if (!$mb_ratingsTableReady): ?>
                                    <button class="btn-disabled" type="button" disabled>التقييم غير متاح حاليًا</button>
                                <?php elseif ($mb_myRatingCount > 0): ?>
                                    <button class="btn-disabled" type="button" disabled>تم إرسال التقييم</button>
                                <?php else: ?>
                                    <a
                                        class="<?= $mb_status === 'completed' ? 'btn-soft' : 'btn-outline'; ?>"
                                        href="rate_trip.php?booking_id=<?= $mb_bookingId; ?>"
                                        title="<?= $mb_status === 'completed' ? 'تقييم السائقة' : 'سيتم السماح بالتقييم بعد اكتمال الرحلة'; ?>"
                                    >
                                        <?= $mb_status === 'completed' ? 'تقييم السائقة' : 'التقييم بعد اكتمال الرحلة'; ?>
                                    </a>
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
