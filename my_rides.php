<?php
session_start();
include 'db_connect.php';

/* =========================
   Helpers - Safe
========================= */
if (!function_exists('h')) {
    function h($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('table_exists')) {
    function table_exists(mysqli $conn, string $table): bool
    {
        try {
            $table = $conn->real_escape_string($table);
            $result = $conn->query("SHOW TABLES LIKE '{$table}'");
            return $result && $result->num_rows > 0;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('table_exists_and_readable')) {
    function table_exists_and_readable(mysqli $conn, string $table): bool
    {
        try {
            if (!table_exists($conn, $table)) {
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

if (!function_exists('column_exists')) {
    function column_exists(mysqli $conn, string $table, string $column): bool
    {
        try {
            if (!table_exists($conn, $table)) {
                return false;
            }
            $table = $conn->real_escape_string($table);
            $column = $conn->real_escape_string($column);
            $result = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
            return $result && $result->num_rows > 0;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('first_existing_column')) {
    function first_existing_column(mysqli $conn, string $table, array $columns): ?string
    {
        foreach ($columns as $column) {
            if (column_exists($conn, $table, $column)) {
                return $column;
            }
        }
        return null;
    }
}

if (!function_exists('ride_time_passed_for_driver')) {
    function ride_time_passed_for_driver(?string $date, ?string $time, int $grace_minutes = 30): bool
    {
        $date = trim((string)$date);
        $time = trim((string)$time);

        if ($date === '') {
            return false;
        }

        try {
            if ($time !== '') {
                $ride_datetime = new DateTime($date . ' ' . $time);
                $grace_minutes = max(0, (int)$grace_minutes);

                if ($grace_minutes > 0) {
                    $ride_datetime->modify('+' . $grace_minutes . ' minutes');
                }
            } else {
                $ride_datetime = new DateTime($date . ' 23:59:59');
            }

            $now = new DateTime();
            return $ride_datetime < $now;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('ride_display_status')) {
    function ride_display_status(string $db_status, ?string $date, ?string $time, int $grace_minutes = 30): string
    {
        $db_status = strtolower(trim($db_status));

        if ($db_status === 'cancelled' || $db_status === 'canceled') {
            return 'cancelled';
        }

        if ($db_status === 'completed') {
            return 'completed';
        }

        if (ride_time_passed_for_driver($date, $time, $grace_minutes)) {
            return 'overdue';
        }

        return 'active';
    }
}

if (!function_exists('ride_status_meta')) {
    function ride_status_meta(string $status): array
    {
        $status = strtolower(trim($status));

        $map = [
            'active'    => ['label' => 'نشطة', 'class' => 'badge-active'],
            'overdue'   => ['label' => 'انتهى وقت الانطلاق', 'class' => 'badge-overdue'],
            'cancelled' => ['label' => 'ملغية', 'class' => 'badge-cancelled'],
            'completed' => ['label' => 'مكتملة', 'class' => 'badge-completed'],
        ];

        return $map[$status] ?? ['label' => ($status !== '' ? $status : 'غير محددة'), 'class' => 'badge-muted'];
    }
}

/* =========================
   Auth
========================= */
$user_id   = (int)($_SESSION['user_id'] ?? 0);
$full_name = $_SESSION['full_name'] ?? 'السائقة';
$role      = $_SESSION['role'] ?? 'passenger';
$is_driver = ($role === 'driver');

if ($user_id <= 0) {
    header("Location: login.php");
    exit;
}

$success = '';
$error   = '';

/* =========================
   Config
========================= */
$trip_status_grace_minutes = 30;

/* =========================
   Table checks
========================= */
$rides_table_ready    = table_exists_and_readable($conn, 'rides');
$bookings_table_ready = table_exists_and_readable($conn, 'bookings');
$users_table_ready    = table_exists_and_readable($conn, 'users');

$rides_required_columns = ['id', 'driver_id', 'from_location', 'to_location', 'departure_date', 'departure_time'];

if ($rides_table_ready) {
    foreach ($rides_required_columns as $required_col) {
        if (!column_exists($conn, 'rides', $required_col)) {
            $rides_table_ready = false;
            $error = "جدول rides ينقصه العمود: {$required_col}";
            break;
        }
    }
}

$rides_has_status          = $rides_table_ready && column_exists($conn, 'rides', 'status');
$rides_has_available_seats = $rides_table_ready && column_exists($conn, 'rides', 'available_seats');
$rides_has_price           = $rides_table_ready && column_exists($conn, 'rides', 'price_per_seat');
$rides_has_notes           = $rides_table_ready && column_exists($conn, 'rides', 'notes');
$rides_has_car_name        = $rides_table_ready && column_exists($conn, 'rides', 'car_name');
$rides_has_plate_number    = $rides_table_ready && column_exists($conn, 'rides', 'plate_number');
$rides_has_car_color       = $rides_table_ready && column_exists($conn, 'rides', 'car_color');
$rides_has_car_seats       = $rides_table_ready && column_exists($conn, 'rides', 'car_seats');
$rides_has_car_model_year  = $rides_table_ready && column_exists($conn, 'rides', 'car_model_year');
$rides_has_car_image       = $rides_table_ready && column_exists($conn, 'rides', 'car_image');
$rides_has_created_at      = $rides_table_ready && column_exists($conn, 'rides', 'created_at');

$bookings_has_ride_id     = $bookings_table_ready && column_exists($conn, 'bookings', 'ride_id');
$bookings_has_status      = $bookings_table_ready && column_exists($conn, 'bookings', 'status');
$booking_passenger_column = $bookings_table_ready ? first_existing_column($conn, 'bookings', ['passenger_id', 'user_id']) : null;

$users_name_column = $users_table_ready ? first_existing_column($conn, 'users', ['full_name', 'name', 'username']) : null;

if (!$is_driver && $error === '') {
    $error = 'هذه الصفحة مخصصة للسائقة فقط.';
}

/* =========================
   POST actions
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $is_driver && $rides_table_ready) {
    $action  = $_POST['action'] ?? '';
    $ride_id = (int)($_POST['ride_id'] ?? 0);

    if ($ride_id <= 0) {
        $error = 'معرّف الرحلة غير صالح.';
    } else {
        try {
            $stmt = $conn->prepare("SELECT id FROM rides WHERE id = ? AND driver_id = ? LIMIT 1");
            if (!$stmt) {
                throw new Exception('تعذر التحقق من الرحلة.');
            }

            $stmt->bind_param("ii", $ride_id, $user_id);
            $stmt->execute();
            $owner_result = $stmt->get_result();
            $owned = $owner_result && $owner_result->num_rows > 0;
            $stmt->close();

            if (!$owned) {
                throw new Exception('لا يمكنك تعديل هذه الرحلة.');
            }

            if ($action === 'cancel_ride') {
                if (!$rides_has_status) {
                    throw new Exception('لا يمكن إلغاء الرحلة لأن عمود الحالة غير موجود.');
                }

                $stmt = $conn->prepare("UPDATE rides SET status = 'cancelled' WHERE id = ? AND driver_id = ?");
                if (!$stmt) {
                    throw new Exception('تعذر تحديث حالة الرحلة.');
                }

                $stmt->bind_param("ii", $ride_id, $user_id);
                $stmt->execute();
                $stmt->close();

                $success = 'تم إلغاء الرحلة بنجاح.';
            } elseif ($action === 'activate_ride') {
                if (!$rides_has_status) {
                    throw new Exception('لا يمكن تفعيل الرحلة لأن عمود الحالة غير موجود.');
                }

                $stmt = $conn->prepare("UPDATE rides SET status = 'active' WHERE id = ? AND driver_id = ?");
                if (!$stmt) {
                    throw new Exception('تعذر تحديث حالة الرحلة.');
                }

                $stmt->bind_param("ii", $ride_id, $user_id);
                $stmt->execute();
                $stmt->close();

                $success = 'تمت إعادة تفعيل الرحلة بنجاح.';
            } elseif ($action === 'delete_ride') {
                $conn->begin_transaction();

                if ($bookings_table_ready && $bookings_has_ride_id) {
                    $stmt = $conn->prepare("DELETE FROM bookings WHERE ride_id = ?");
                    if (!$stmt) {
                        throw new Exception('تعذر حذف الحجوزات المرتبطة.');
                    }
                    $stmt->bind_param("i", $ride_id);
                    $stmt->execute();
                    $stmt->close();
                }

                $stmt = $conn->prepare("DELETE FROM rides WHERE id = ? AND driver_id = ?");
                if (!$stmt) {
                    throw new Exception('تعذر حذف الرحلة.');
                }

                $stmt->bind_param("ii", $ride_id, $user_id);
                $stmt->execute();
                $affected = $stmt->affected_rows;
                $stmt->close();

                if ($affected <= 0) {
                    throw new Exception('لم يتم حذف الرحلة.');
                }

                $conn->commit();
                $success = 'تم حذف الرحلة بنجاح.';
            }
        } catch (Throwable $e) {
            try {
                $conn->rollback();
            } catch (Throwable $rollbackError) {
            }
            $error = $e->getMessage();
        }
    }
}

/* =========================
   Load rides
========================= */
$rides = [];
$total_rides = 0;
$active_rides = 0;
$overdue_rides = 0;
$cancelled_rides = 0;
$completed_rides = 0;

if ($is_driver && $rides_table_ready) {
    try {
        $select_fields = [
            "r.id",
            "r.from_location",
            "r.to_location",
            "r.departure_date",
            "r.departure_time",
            ($rides_has_status ? "r.status" : "'active' AS status"),
            ($rides_has_available_seats ? "r.available_seats" : "NULL AS available_seats"),
            ($rides_has_price ? "r.price_per_seat" : "NULL AS price_per_seat"),
            ($rides_has_notes ? "r.notes" : "NULL AS notes"),
            ($rides_has_car_name ? "r.car_name" : "NULL AS car_name"),
            ($rides_has_plate_number ? "r.plate_number" : "NULL AS plate_number"),
            ($rides_has_car_color ? "r.car_color" : "NULL AS car_color"),
            ($rides_has_car_seats ? "r.car_seats" : "NULL AS car_seats"),
            ($rides_has_car_model_year ? "r.car_model_year" : "NULL AS car_model_year"),
            ($rides_has_car_image ? "r.car_image" : "NULL AS car_image"),
            ($rides_has_created_at ? "r.created_at" : "NULL AS created_at"),
        ];

        if ($bookings_table_ready && $bookings_has_ride_id) {
            if ($bookings_has_status) {
                $select_fields[] = "(SELECT COUNT(*) FROM bookings b WHERE b.ride_id = r.id) AS total_bookings_count";
                $select_fields[] = "(SELECT COUNT(*) FROM bookings b WHERE b.ride_id = r.id AND b.status = 'pending') AS pending_bookings_count";
                $select_fields[] = "(SELECT COUNT(*) FROM bookings b WHERE b.ride_id = r.id AND b.status = 'accepted') AS accepted_bookings_count";
                $select_fields[] = "(SELECT COUNT(*) FROM bookings b WHERE b.ride_id = r.id AND b.status = 'completed') AS completed_bookings_count";
            } else {
                $select_fields[] = "(SELECT COUNT(*) FROM bookings b WHERE b.ride_id = r.id) AS total_bookings_count";
                $select_fields[] = "0 AS pending_bookings_count";
                $select_fields[] = "0 AS accepted_bookings_count";
                $select_fields[] = "0 AS completed_bookings_count";
            }
        } else {
            $select_fields[] = "0 AS total_bookings_count";
            $select_fields[] = "0 AS pending_bookings_count";
            $select_fields[] = "0 AS accepted_bookings_count";
            $select_fields[] = "0 AS completed_bookings_count";
        }

        if ($bookings_table_ready && $bookings_has_ride_id && $booking_passenger_column) {
            $order_sql = $bookings_has_status
                ? "CASE
                        WHEN b.status = 'accepted' THEN 1
                        WHEN b.status = 'completed' THEN 2
                        WHEN b.status = 'pending' THEN 3
                        ELSE 4
                   END, b.id DESC"
                : "b.id DESC";

            $select_fields[] = "(SELECT b.`{$booking_passenger_column}`
                                 FROM bookings b
                                 WHERE b.ride_id = r.id
                                   AND b.`{$booking_passenger_column}` IS NOT NULL
                                 ORDER BY {$order_sql}
                                 LIMIT 1) AS chat_passenger_id";

            if ($users_table_ready) {
                $name_expr = $users_name_column
                    ? "u.`{$users_name_column}`"
                    : "CONCAT('مستخدم #', u.id)";

                $select_fields[] = "(SELECT {$name_expr}
                                     FROM bookings b
                                     INNER JOIN users u ON u.id = b.`{$booking_passenger_column}`
                                     WHERE b.ride_id = r.id
                                     ORDER BY {$order_sql}
                                     LIMIT 1) AS chat_passenger_name";
            } else {
                $select_fields[] = "'' AS chat_passenger_name";
            }
        } else {
            $select_fields[] = "0 AS chat_passenger_id";
            $select_fields[] = "'' AS chat_passenger_name";
        }

        $sql = "SELECT
                    " . implode(",\n                    ", $select_fields) . "
                FROM rides r
                WHERE r.driver_id = ?
                ORDER BY r.departure_date DESC, r.departure_time DESC, r.id DESC";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception('تعذر تحميل الرحلات.');
        }

        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $display_status = ride_display_status(
                (string)($row['status'] ?? 'active'),
                $row['departure_date'] ?? '',
                $row['departure_time'] ?? '',
                $trip_status_grace_minutes
            );

            $row['display_status'] = $display_status;
            $row['is_overdue'] = ($display_status === 'overdue') ? 1 : 0;

            $rides[] = $row;

            $total_rides++;

            if ($display_status === 'cancelled') {
                $cancelled_rides++;
            } elseif ($display_status === 'completed') {
                $completed_rides++;
            } elseif ($display_status === 'overdue') {
                $overdue_rides++;
            } else {
                $active_rides++;
            }
        }

        $stmt->close();
    } catch (Throwable $e) {
        if ($error === '') {
            $error = 'حدث خطأ أثناء تحميل الرحلات: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>رحلاتي | دربنا واحد</title>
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

            --success:#0f9f6e;
            --success-bg:#ecfdf5;
            --success-line:#b7ebd2;

            --danger:#d13d72;
            --danger-bg:#fff1f5;
            --danger-line:#f7c7d6;

            --info:#4f46e5;
            --info-bg:#eef2ff;
            --info-line:#cfd7ff;

            --warning:#a16207;
            --warning-bg:#fff8e8;
            --warning-line:#f4d596;

            --active:#0f9f6e;
            --active-bg:#eafaf2;

            --cancelled:#8b95a7;
            --cancelled-bg:#f5f7fb;

            --completed:#6d5df6;
            --completed-bg:#f0eeff;

            --overdue:#b45309;
            --overdue-bg:#fff7ed;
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
            width:min(1080px,92%);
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

        .brand-badge{
            width:50px;
            height:50px;
            border-radius:16px;
            display:flex;
            align-items:center;
            justify-content:center;
            background:linear-gradient(135deg,#fce7f3 0%,#ede9fe 100%);
            box-shadow:var(--shadow-soft);
            color:#7c3aed;
            font-size:22px;
            font-weight:800;
            flex-shrink:0;
        }

        .brand-text{
            display:flex;
            flex-direction:column;
            gap:2px;
        }

        .brand-title{
            font-size:18px;
            line-height:1.2;
            font-weight:800;
            color:#374151;
        }

        .brand-subtitle{
            font-size:12px;
            color:#8b95a7;
            font-weight:600;
        }

        .nav{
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
        .section-card,
        .ride-card,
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
        .section-card::before,
        .ride-card::before,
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
            padding:18px 20px;
        }

        .hero-grid{
            display:grid;
            grid-template-columns:1fr;
            gap:16px;
            align-items:center;
        }

        .hero-kicker{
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
            line-height:1.35;
            font-weight:700;
            color:#374151;
        }

        .hero-text{
            margin:8px 0 0;
            font-size:13px;
            font-weight:500;
            line-height:1.75;
            color:var(--muted);
        }

        .hero-actions{
            margin-top:16px;
            display:flex;
            gap:10px;
            flex-wrap:wrap;
        }

        .hero-stats{
            display:grid;
            grid-template-columns:repeat(5,minmax(0,1fr));
            gap:10px;
        }

        .stat{
            min-width:auto;
            padding:10px 12px;
            border-radius:16px;
            background:rgba(255,255,255,.72);
            border:1px solid rgba(236,72,153,.10);
            box-shadow:var(--shadow-soft);
            text-align:center;
        }

        .stat-value{
            font-size:18px;
            margin-bottom:4px;
            font-weight:800;
            color:#7c3aed;
            line-height:1;
        }

        .stat-label{
            font-size:12px;
            font-weight:600;
            color:var(--muted);
        }

        .notice{
            margin-top:16px;
            padding:14px 16px;
            border-radius:16px;
            font-size:13px;
            font-weight:700;
            border:1px solid transparent;
        }

        .notice-success{
            background:var(--success-bg);
            color:var(--success);
            border-color:var(--success-line);
        }

        .notice-error{
            background:var(--danger-bg);
            color:var(--danger);
            border-color:var(--danger-line);
        }

        .section-card{
            margin-top:16px;
            padding:16px;
        }

        .section-head{
            display:flex;
            align-items:flex-end;
            justify-content:space-between;
            gap:12px;
            flex-wrap:wrap;
            margin-bottom:14px;
        }

        .section-title{
            margin:0;
            font-size:20px;
            font-weight:700;
            color:#374151;
        }

        .section-subtitle{
            margin:4px 0 0;
            color:#8b95a7;
            font-size:13px;
            font-weight:500;
        }

        .cards{
            display:grid;
            gap:14px;
        }

        .ride-card{
            padding:16px;
        }

        .ride-top{
            display:flex;
            align-items:flex-start;
            justify-content:space-between;
            gap:12px;
            flex-wrap:wrap;
            margin-bottom:12px;
        }

        .route-title{
            margin:0;
            font-size:20px;
            font-weight:800;
            color:#374151;
            line-height:1.5;
        }

        .route-meta{
            margin-top:6px;
            display:flex;
            flex-wrap:wrap;
            gap:12px;
            color:var(--muted);
            font-size:12px;
            font-weight:600;
        }

        .route-meta span{
            display:inline-flex;
            align-items:center;
            gap:6px;
        }

        .ride-status{
            display:inline-flex;
            align-items:center;
            justify-content:center;
            min-width:88px;
            min-height:38px;
            padding:8px 14px;
            border-radius:999px;
            font-size:12px;
            font-weight:800;
            white-space:nowrap;
            box-shadow:var(--shadow-soft);
            text-align:center;
        }

        .badge-active{
            color:var(--active);
            background:var(--active-bg);
        }

        .badge-overdue{
            color:var(--overdue);
            background:var(--overdue-bg);
        }

        .badge-cancelled{
            color:#7f8797;
            background:var(--cancelled-bg);
        }

        .badge-completed{
            color:var(--completed);
            background:var(--completed-bg);
        }

        .badge-muted{
            color:#7f8797;
            background:#f5f7fb;
        }

        .status-note{
            margin-bottom:12px;
            padding:12px 14px;
            border-radius:14px;
            background:var(--warning-bg);
            border:1px solid var(--warning-line);
            color:var(--warning);
            font-size:13px;
            font-weight:700;
            line-height:1.8;
        }

        .info-grid{
            display:grid;
            grid-template-columns:repeat(2,minmax(0,1fr));
            gap:10px;
            margin-bottom:12px;
        }

        .info-card{
            padding:10px 12px;
            border-radius:14px;
            background:rgba(255,255,255,.78);
            border:1px solid rgba(236,72,153,.08);
            box-shadow:var(--shadow-soft);
        }

        .info-card .label{
            display:block;
            font-size:11px;
            color:#8b95a7;
            font-weight:700;
            margin-bottom:4px;
        }

        .info-card .value{
            font-size:13px;
            color:#374151;
            font-weight:800;
            line-height:1.5;
        }

        .sub-card{
            margin-top:12px;
            padding:14px;
            border-radius:18px;
            background:rgba(255,255,255,.78);
            border:1px solid rgba(236,72,153,.08);
            box-shadow:var(--shadow-soft);
        }

        .sub-card h3{
            margin:0 0 10px;
            font-size:14px;
            font-weight:800;
            color:#374151;
        }

        .sub-card p{
            margin:0;
            color:var(--muted);
            font-size:13px;
            font-weight:500;
            line-height:1.9;
        }

        .details-grid{
            display:grid;
            grid-template-columns:repeat(2,minmax(0,1fr));
            gap:10px;
        }

        .detail-item{
            padding:12px 14px;
            border-radius:14px;
            background:#fff;
            border:1px solid rgba(236,72,153,.08);
            color:#5d677d;
            font-size:13px;
            font-weight:600;
            line-height:1.7;
        }

        .detail-item strong{
            color:#374151;
        }

        .actions{
            display:flex;
            flex-wrap:wrap;
            gap:10px;
            margin-top:14px;
        }

        .inline-form{
            display:inline-flex;
        }

        .btn{
            appearance:none;
            min-height:42px;
            border:none;
            border-radius:14px;
            padding:0 18px;
            font-family:"Cairo",sans-serif;
            font-size:13px;
            font-weight:800;
            cursor:pointer;
            transition:all .22s ease;
            display:inline-flex;
            align-items:center;
            justify-content:center;
            white-space:nowrap;
        }

        .btn:hover{
            transform:translateY(-2px);
        }

        .btn-primary{
            color:#fff;
            background:linear-gradient(90deg,#ec4899 0%, #d946ef 100%);
            box-shadow:0 12px 24px rgba(236,72,153,.18);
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

        .btn-success{
            color:var(--success);
            background:var(--success-bg);
            border:1px solid var(--success-line);
        }

        .btn-danger{
            color:var(--danger);
            background:var(--danger-bg);
            border:1px solid var(--danger-line);
        }

        .btn-info{
            color:var(--info);
            background:var(--info-bg);
            border:1px solid var(--info-line);
        }

        .btn-disabled,
        .btn[disabled]{
            color:#9ca3af;
            background:#f3f4f6;
            border:1px solid #e5e7eb;
            cursor:not-allowed;
            pointer-events:none;
            box-shadow:none;
        }

        .empty-state{
            padding:26px 18px;
            text-align:center;
            margin-top:16px;
        }

        .empty-emoji{
            width:64px;
            height:64px;
            margin:0 auto 12px;
            border-radius:18px;
            display:flex;
            align-items:center;
            justify-content:center;
            font-size:28px;
            background:linear-gradient(135deg,#fce7f3 0%,#ede9fe 100%);
            box-shadow:var(--shadow-soft);
        }

        .empty-state h3{
            margin:14px 0 8px;
            font-size:20px;
            font-weight:700;
            color:#374151;
        }

        .empty-state p{
            margin:0 auto 18px;
            max-width:700px;
            font-size:13px;
            font-weight:500;
            color:var(--muted);
            line-height:1.9;
        }

        .brand-mark{
            width:48px;
            height:48px;
            border-radius:16px;
            display:flex;
            align-items:center;
            justify-content:center;
            background:linear-gradient(135deg,#fce7f3 0%,#ede9fe 100%);
            box-shadow:0 8px 24px rgba(31,41,55,.05);
            overflow:hidden;
            flex-shrink:0;
        }

        .brand-mark img{
            width:60px;
            height:60px;
            display:block;
            border-radius:12px;
        }

        @media (max-width:1100px){
            .hero-grid{
                grid-template-columns:1fr;
            }

            .hero-stats{
                grid-template-columns:repeat(2,minmax(0,1fr));
            }

            .info-grid,
            .details-grid{
                grid-template-columns:repeat(2,minmax(0,1fr));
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

            .nav{
                justify-content:center;
            }

            .page{
                padding:22px 0 40px;
            }

            .page-container{
                width:min(94%,94%);
            }

            .hero-card,
            .section-card,
            .ride-card,
            .empty-state{
                border-radius:24px;
            }

            .hero-card,
            .section-card,
            .ride-card{
                padding:16px 14px;
            }

            .hero-title,
            .section-title,
            .route-title{
                font-size:19px;
            }

            .hero-stats,
            .info-grid,
            .details-grid{
                grid-template-columns:1fr;
            }

            .ride-top,
            .actions,
            .hero-actions{
                flex-direction:column;
                align-items:stretch;
            }

            .inline-form{
                display:flex;
                width:100%;
            }

            .btn,
            .nav-link{
                width:100%;
            }

            .ride-status{
                width:100%;
                min-width:100%;
            }
        }
    </style>
</head>
<body>

<div class="topbar">
    <div class="container topbar-inner">
        <div class="brand">
            <div class="brand-mark">
                <img src="images/logo.png" alt="شعار الشركة">
            </div>
        </div>

        <div class="nav">
            <a class="nav-link" href="dashboard.php">الرئيسية</a>
            <a class="nav-link" href="add_ride.php">إضافة رحلة</a>
            <a class="nav-link active" href="my_rides.php">رحلاتي</a>
            <a class="nav-link" href="my_bookings.php">طلبات الحجز</a>
            <a class="nav-link" href="messages.php">الدردشة</a>
            <a class="nav-link" href="logout.php">خروج</a>
        </div>
    </div>
</div>

<div class="container page">
    <div class="page-container">

        <section class="hero-card">
            <div class="hero-grid">
                <div>
                    <div class="hero-kicker">إدارة الرحلات</div>
                    <h1 class="hero-title">أهلًا <?= h($full_name); ?> 👋</h1>
                    <p class="hero-text">
                        من هنا تقدري تتابعي كل الرحلات اللي أضفتيها، وتشوفي الفرق بين الرحلات النشطة والرحلات التي انتهى وقت انطلاقها، مع بقاء كل الرحلات ظاهرة لكِ للإدارة والمتابعة.
                    </p>

                    <div class="hero-actions">
                        <a class="btn btn-primary" href="add_ride.php">إضافة رحلة جديدة</a>
                        <a class="btn btn-outline" href="my_bookings.php">طلبات الحجز</a>
                    </div>
                </div>

                <div class="hero-stats">
                    <div class="stat">
                        <div class="stat-value"><?= (int)$total_rides; ?></div>
                        <div class="stat-label">إجمالي الرحلات</div>
                    </div>
                    <div class="stat">
                        <div class="stat-value"><?= (int)$active_rides; ?></div>
                        <div class="stat-label">الرحلات النشطة</div>
                    </div>
                    <div class="stat">
                        <div class="stat-value"><?= (int)$overdue_rides; ?></div>
                        <div class="stat-label">انتهى وقتها</div>
                    </div>
                    <div class="stat">
                        <div class="stat-value"><?= (int)$cancelled_rides; ?></div>
                        <div class="stat-label">الرحلات الملغية</div>
                    </div>
                    <div class="stat">
                        <div class="stat-value"><?= (int)$completed_rides; ?></div>
                        <div class="stat-label">الرحلات المكتملة</div>
                    </div>
                </div>
            </div>
        </section>

        <?php if ($success !== ''): ?>
            <div class="notice notice-success"><?= h($success); ?></div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="notice notice-error"><?= h($error); ?></div>
        <?php endif; ?>

        <?php if (!$is_driver): ?>
            <div class="empty-state">
                <div class="empty-emoji">⛔</div>
                <h3>هذه الصفحة مخصصة للسائقة فقط</h3>
                <p>إذا كان حسابك راكبة، استخدمي صفحة حجوزاتي أو استعراض الرحلات.</p>
                <a class="btn btn-primary" href="my_bookings.php">الانتقال إلى حجوزاتي</a>
            </div>

        <?php elseif (!$rides_table_ready): ?>
            <div class="empty-state">
                <div class="empty-emoji">🛠️</div>
                <h3>جدول الرحلات غير جاهز</h3>
                <p>تأكدي من وجود جدول <strong>rides</strong> والأعمدة الأساسية فيه بشكل صحيح داخل قاعدة البيانات.</p>
            </div>

        <?php elseif (empty($rides)): ?>
            <div class="empty-state">
                <div class="empty-emoji">🚘</div>
                <h3>لا توجد رحلات مضافة حتى الآن</h3>
                <p>ابدئي الآن بإضافة أول رحلة، وبعدها ستظهر هنا مع أدوات الإدارة والرسائل وطلبات الحجز.</p>
                <a class="btn btn-primary" href="add_ride.php">إضافة أول رحلة</a>
            </div>

        <?php else: ?>
            <section class="section-card">
                <div class="section-head">
                    <div>
                        <h2 class="section-title">رحلاتي</h2>
                        <p class="section-subtitle">كل الرحلات المضافة من حساب السائقة مع حالة عرض محسوبة حسب الوقت وحالة الرحلة</p>
                    </div>
                </div>

                <div class="cards">
                    <?php foreach ($rides as $ride): ?>
                        <?php
                            $ride_id = (int)($ride['id'] ?? 0);
                            $display_status = (string)($ride['display_status'] ?? ($ride['status'] ?? 'active'));
                            $status_meta = ride_status_meta($display_status);
                            $chat_passenger_id = (int)($ride['chat_passenger_id'] ?? 0);
                            $chat_passenger_name = trim((string)($ride['chat_passenger_name'] ?? ''));
                            $has_car_details =
                                !empty($ride['car_name']) ||
                                !empty($ride['plate_number']) ||
                                !empty($ride['car_color']) ||
                                !empty($ride['car_seats']) ||
                                !empty($ride['car_model_year']);
                        ?>

                        <div class="ride-card">
                            <div class="ride-top">
                                <div>
                                    <h3 class="route-title">
                                        <?= h($ride['from_location'] ?? ''); ?>
                                        ←
                                        <?= h($ride['to_location'] ?? ''); ?>
                                    </h3>

                                    <div class="route-meta">
                                        <span>📅 <?= h($ride['departure_date'] ?? ''); ?></span>
                                        <span>🕒 <?= h($ride['departure_time'] ?? ''); ?></span>
                                    </div>
                                </div>

                                <div class="ride-status <?= h($status_meta['class']); ?>">
                                    <?= h($status_meta['label']); ?>
                                </div>
                            </div>

                            <div class="info-grid">
                                <div class="info-card">
                                    <span class="label">المقاعد المتاحة</span>
                                    <div class="value">
                                        <?= $ride['available_seats'] !== null ? (int)$ride['available_seats'] : '—'; ?>
                                    </div>
                                </div>

                                <div class="info-card">
                                    <span class="label">السعر لكل مقعد</span>
                                    <div class="value">
                                        <?= $ride['price_per_seat'] !== null ? h($ride['price_per_seat']) . ' ر.س' : '—'; ?>
                                    </div>
                                </div>

                                <div class="info-card">
                                    <span class="label">إجمالي الطلبات</span>
                                    <div class="value"><?= (int)($ride['total_bookings_count'] ?? 0); ?></div>
                                </div>

                                <div class="info-card">
                                    <span class="label">معلّقة / مقبولة</span>
                                    <div class="value">
                                        <?= (int)($ride['pending_bookings_count'] ?? 0); ?>
                                        /
                                        <?= (int)($ride['accepted_bookings_count'] ?? 0); ?>
                                    </div>
                                </div>
                            </div>

                            <?php if ($has_car_details): ?>
                                <div class="sub-card">
                                    <h3>بيانات السيارة</h3>
                                    <div class="details-grid">
                                        <?php if (!empty($ride['car_name'])): ?>
                                            <div class="detail-item"><strong>السيارة:</strong> <?= h($ride['car_name']); ?></div>
                                        <?php endif; ?>

                                        <?php if (!empty($ride['plate_number'])): ?>
                                            <div class="detail-item"><strong>اللوحة:</strong> <?= h($ride['plate_number']); ?></div>
                                        <?php endif; ?>

                                        <?php if (!empty($ride['car_color'])): ?>
                                            <div class="detail-item"><strong>اللون:</strong> <?= h($ride['car_color']); ?></div>
                                        <?php endif; ?>

                                        <?php if (!empty($ride['car_seats'])): ?>
                                            <div class="detail-item"><strong>مقاعد السيارة:</strong> <?= h($ride['car_seats']); ?></div>
                                        <?php endif; ?>

                                        <?php if (!empty($ride['car_model_year'])): ?>
                                            <div class="detail-item"><strong>موديل السنة:</strong> <?= h($ride['car_model_year']); ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($ride['notes'])): ?>
                                <div class="sub-card">
                                    <h3>ملاحظات الرحلة</h3>
                                    <p><?= nl2br(h($ride['notes'])); ?></p>
                                </div>
                            <?php endif; ?>

                            <div class="actions">
                                <a class="btn btn-outline" href="my_bookings.php?ride_id=<?= $ride_id; ?>">
                                    طلبات الحجز
                                </a>

                                <?php if ($chat_passenger_id > 0): ?>
                                    <a class="btn btn-info" href="messages.php?user_id=<?= (int)$chat_passenger_id; ?>&ride_id=<?= $ride_id; ?>">
                                        مراسلة <?= h($chat_passenger_name !== '' ? $chat_passenger_name : 'الراكبة'); ?>
                                    </a>
                                <?php else: ?>
                                    <button class="btn btn-disabled" type="button">لا توجد راكبة للمراسلة بعد</button>
                                <?php endif; ?>

                                <?php if (strtolower((string)($ride['status'] ?? 'active')) !== 'cancelled'): ?>
                                    <form method="post" class="inline-form">
                                        <input type="hidden" name="action" value="cancel_ride">
                                        <input type="hidden" name="ride_id" value="<?= $ride_id; ?>">
                                        <button class="btn btn-danger" type="submit">إلغاء الرحلة</button>
                                    </form>
                                <?php else: ?>
                                    <form method="post" class="inline-form">
                                        <input type="hidden" name="action" value="activate_ride">
                                        <input type="hidden" name="ride_id" value="<?= $ride_id; ?>">
                                        <button class="btn btn-success" type="submit">إعادة التفعيل</button>
                                    </form>
                                <?php endif; ?>

                                <form method="post" class="inline-form" onsubmit="return confirm('هل أنتِ متأكدة من حذف هذه الرحلة؟ سيتم حذف الطلبات المرتبطة بها أيضًا.');">
                                    <input type="hidden" name="action" value="delete_ride">
                                    <input type="hidden" name="ride_id" value="<?= $ride_id; ?>">
                                    <button class="btn btn-soft" type="submit">حذف الرحلة</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

    </div>
</div>
</body>
</html>
