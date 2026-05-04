<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

if (!function_exists('h')) {
    function h($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('table_exists')) {
    function table_exists($conn, $table_name) {
        $safe_name = $conn->real_escape_string($table_name);
        $result = $conn->query("SHOW TABLES LIKE '{$safe_name}'");
        return $result && $result->num_rows > 0;
    }
}

if (!function_exists('column_exists')) {
    function column_exists($conn, $table_name, $column_name) {
        $table_name = $conn->real_escape_string($table_name);
        $column_name = $conn->real_escape_string($column_name);
        $result = $conn->query("SHOW COLUMNS FROM `{$table_name}` LIKE '{$column_name}'");
        return $result && $result->num_rows > 0;
    }
}

if (!function_exists('get_row_value')) {
    function get_row_value($row, $keys, $default = '') {
        foreach ($keys as $key) {
            if (isset($row[$key]) && $row[$key] !== '' && $row[$key] !== null) {
                return $row[$key];
            }
        }
        return $default;
    }
}

if (!function_exists('ride_has_expired_for_passenger')) {
    function ride_has_expired_for_passenger($ride, $grace_minutes = 30) {
        $date = trim((string)get_row_value($ride, ['departure_date', 'ride_date', 'date'], ''));

        if ($date === '') {
            return false;
        }

        $time = trim((string)get_row_value($ride, ['departure_time', 'ride_time', 'time'], ''));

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

$user_id   = (int)($_SESSION['user_id'] ?? 0);
$full_name = $_SESSION['full_name'] ?? 'المستخدمة';
$role      = $_SESSION['role'] ?? 'passenger';

if (!in_array($role, ['driver', 'passenger'])) {
    $role = 'passenger';
}

$is_passenger = ($role === 'passenger');

/*
|--------------------------------------------------------------------------
| مدة السماح بعد وقت الانطلاق قبل إخفاء الرحلة من صفحات الراكبات
| 0  = تختفي مباشرة وقت الانطلاق
| 30 = تختفي بعد نصف ساعة
| 60 = تختفي بعد ساعة
|--------------------------------------------------------------------------
*/
$trip_visibility_grace_minutes = 30;

$success = '';
$error = '';
$rides = [];
$empty_message = 'لا توجد رحلات متاحة الآن. الرحلات التي انتهى وقت انطلاقها لا تظهر للراكبات.';

$from_location  = trim($_GET['from_location'] ?? '');
$to_location    = trim($_GET['to_location'] ?? '');
$departure_date = trim($_GET['departure_date'] ?? '');

$rides_table_exists = table_exists($conn, 'rides');
$bookings_table_exists = table_exists($conn, 'bookings');
$users_table_exists = table_exists($conn, 'users');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'book') {
    if (!$is_passenger) {
        $error = 'هذه الصفحة مخصصة للراكبة فقط، ولا يمكن لحساب السائقة إجراء حجز.';
    } elseif (!$rides_table_exists || !$bookings_table_exists) {
        $error = 'ميزة الحجز غير جاهزة حاليًا حتى يكتمل إعداد الجداول.';
    } else {
        $ride_id = (int)($_POST['ride_id'] ?? 0);

        if ($ride_id <= 0) {
            $error = 'الرحلة غير صحيحة.';
        } else {
            $transaction_started = false;

            try {
                $stmt = $conn->prepare("SELECT * FROM rides WHERE id = ? LIMIT 1");
                $stmt->bind_param("i", $ride_id);
                $stmt->execute();
                $ride_result = $stmt->get_result();
                $ride = $ride_result ? $ride_result->fetch_assoc() : null;
                $stmt->close();

                if (!$ride) {
                    $error = 'الرحلة غير موجودة.';
                } elseif ($is_passenger && ride_has_expired_for_passenger($ride, $trip_visibility_grace_minutes)) {
                    $error = 'انتهى وقت هذه الرحلة ولم تعد متاحة للحجز.';
                } else {
                    $available_seats = (int)get_row_value($ride, ['available_seats', 'seats_available', 'seats'], 0);

                    if ((column_exists($conn, 'rides', 'available_seats') || column_exists($conn, 'rides', 'seats_available')) && $available_seats <= 0) {
                        $error = 'لا توجد مقاعد متاحة في هذه الرحلة.';
                    } else {
                        $booking_ride_col = column_exists($conn, 'bookings', 'ride_id') ? 'ride_id' : null;
                        $booking_passenger_col = column_exists($conn, 'bookings', 'passenger_id') ? 'passenger_id' : (column_exists($conn, 'bookings', 'user_id') ? 'user_id' : null);

                        if (!$booking_ride_col || !$booking_passenger_col) {
                            $error = 'هيكل جدول الحجوزات غير متوافق.';
                        } else {
                            $check_sql = "SELECT id FROM bookings WHERE {$booking_ride_col} = ? AND {$booking_passenger_col} = ? LIMIT 1";
                            $check_stmt = $conn->prepare($check_sql);
                            $check_stmt->bind_param("ii", $ride_id, $user_id);
                            $check_stmt->execute();
                            $already = $check_stmt->get_result()->fetch_assoc();
                            $check_stmt->close();

                            if ($already) {
                                $error = 'تم حجز هذه الرحلة مسبقًا.';
                            } else {
                                $conn->begin_transaction();
                                $transaction_started = true;

                                $columns = [];
                                $placeholders = [];
                                $types = '';
                                $params = [];

                                if (column_exists($conn, 'bookings', 'ride_id')) {
                                    $columns[] = 'ride_id';
                                    $placeholders[] = '?';
                                    $types .= 'i';
                                    $params[] = $ride_id;
                                }

                                if (column_exists($conn, 'bookings', 'passenger_id')) {
                                    $columns[] = 'passenger_id';
                                    $placeholders[] = '?';
                                    $types .= 'i';
                                    $params[] = $user_id;
                                } elseif (column_exists($conn, 'bookings', 'user_id')) {
                                    $columns[] = 'user_id';
                                    $placeholders[] = '?';
                                    $types .= 'i';
                                    $params[] = $user_id;
                                }

                                if (column_exists($conn, 'bookings', 'driver_id') && isset($ride['driver_id'])) {
                                    $columns[] = 'driver_id';
                                    $placeholders[] = '?';
                                    $types .= 'i';
                                    $params[] = (int)$ride['driver_id'];
                                }

                                if (column_exists($conn, 'bookings', 'seats_booked')) {
                                    $columns[] = 'seats_booked';
                                    $placeholders[] = '?';
                                    $types .= 'i';
                                    $params[] = 1;
                                }

                                if (column_exists($conn, 'bookings', 'status')) {
                                    $columns[] = 'status';
                                    $placeholders[] = '?';
                                    $types .= 's';
                                    $params[] = 'pending';
                                }

                                if (empty($columns)) {
                                    throw new Exception('تعذر تجهيز بيانات الحجز.');
                                }

                                $insert_sql = "INSERT INTO bookings (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $placeholders) . ")";
                                $insert_stmt = $conn->prepare($insert_sql);
                                $insert_stmt->bind_param($types, ...$params);

                                if (!$insert_stmt->execute()) {
                                    throw new Exception('فشل في إنشاء الحجز.');
                                }

                                $insert_stmt->close();

                                if (column_exists($conn, 'rides', 'available_seats')) {
                                    $update_stmt = $conn->prepare("UPDATE rides SET available_seats = available_seats - 1 WHERE id = ? AND available_seats > 0");
                                    $update_stmt->bind_param("i", $ride_id);
                                    $update_stmt->execute();
                                    $update_stmt->close();
                                } elseif (column_exists($conn, 'rides', 'seats_available')) {
                                    $update_stmt = $conn->prepare("UPDATE rides SET seats_available = seats_available - 1 WHERE id = ? AND seats_available > 0");
                                    $update_stmt->bind_param("i", $ride_id);
                                    $update_stmt->execute();
                                    $update_stmt->close();
                                }

                                $conn->commit();
                                $success = 'تم إرسال طلب الحجز بنجاح.';
                            }
                        }
                    }
                }
            } catch (Throwable $e) {
                if ($transaction_started) {
                    try {
                        $conn->rollback();
                    } catch (Throwable $rollbackError) {
                    }
                }

                if ($error === '') {
                    $error = 'حدث خطأ أثناء تنفيذ الحجز.';
                }
            }
        }
    }
}

if ($rides_table_exists) {
    try {
        $select_parts = ["r.*"];

        $can_join_users = $users_table_exists && column_exists($conn, 'rides', 'driver_id');
        if ($can_join_users) {
            if (column_exists($conn, 'users', 'full_name')) {
                $select_parts[] = "u.full_name AS driver_name";
            }
            if (column_exists($conn, 'users', 'phone')) {
                $select_parts[] = "u.phone AS driver_phone";
            }
        }

        $sql = "SELECT " . implode(', ', $select_parts) . " FROM rides r";
        if ($can_join_users) {
            $sql .= " LEFT JOIN users u ON u.id = r.driver_id";
        }

        $where = ["1=1"];
        $types = '';
        $params = [];

        if (column_exists($conn, 'rides', 'available_seats')) {
            $where[] = "r.available_seats > 0";
        } elseif (column_exists($conn, 'rides', 'seats_available')) {
            $where[] = "r.seats_available > 0";
        }

        /*
        |--------------------------------------------------------------------------
        | إخفاء الرحلات المنتهية من صفحة الراكبات فقط
        | - لو عندنا تاريخ + وقت: تختفي بعد وقت الانطلاق + مدة السماح
        | - لو عندنا تاريخ فقط: تختفي بعد انتهاء اليوم
        |--------------------------------------------------------------------------
        */
        if ($is_passenger && column_exists($conn, 'rides', 'departure_date')) {
            if (column_exists($conn, 'rides', 'departure_time')) {
                $where[] = "DATE_ADD(TIMESTAMP(r.departure_date, r.departure_time), INTERVAL {$trip_visibility_grace_minutes} MINUTE) >= NOW()";
            } else {
                $where[] = "r.departure_date >= CURDATE()";
            }
        }

        if ($from_location !== '' && column_exists($conn, 'rides', 'from_location')) {
            $where[] = "r.from_location LIKE ?";
            $types .= 's';
            $params[] = '%' . $from_location . '%';
        }

        if ($to_location !== '' && column_exists($conn, 'rides', 'to_location')) {
            $where[] = "r.to_location LIKE ?";
            $types .= 's';
            $params[] = '%' . $to_location . '%';
        }

        if ($departure_date !== '' && column_exists($conn, 'rides', 'departure_date')) {
            $where[] = "r.departure_date = ?";
            $types .= 's';
            $params[] = $departure_date;
        }

        $sql .= " WHERE " . implode(' AND ', $where);

        if (column_exists($conn, 'rides', 'departure_date') && column_exists($conn, 'rides', 'departure_time')) {
            $sql .= " ORDER BY r.departure_date ASC, r.departure_time ASC";
        } elseif (column_exists($conn, 'rides', 'departure_date')) {
            $sql .= " ORDER BY r.departure_date ASC";
        } else {
            $sql .= " ORDER BY r.id DESC";
        }

        $stmt = $conn->prepare($sql);
        if ($stmt) {
            if ($types !== '' && !empty($params)) {
                $stmt->bind_param($types, ...$params);
            }

            $stmt->execute();
            $result = $stmt->get_result();

            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    if ($is_passenger && ride_has_expired_for_passenger($row, $trip_visibility_grace_minutes)) {
                        continue;
                    }
                    $rides[] = $row;
                }
            }

            $stmt->close();
        }
    } catch (Throwable $e) {
        if ($error === '') {
            $error = 'حدث خطأ أثناء تحميل الرحلات.';
        }
    }
} else {
    $rides = [];
}

$result_count = count($rides);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>استعراض الرحلات - دربنا واحد</title>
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
            flex-shrink:0;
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
        .filter-card,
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
        .filter-card::before,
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
        }

        .hero-pills{
            margin-top:14px;
            display:grid;
            grid-template-columns:repeat(3, minmax(0,1fr));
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
            transition:all .22s ease;
        }

        .hero-pill:hover{
            transform:translateY(-2px);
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

        .blocked-box{
            margin-top:16px;
            padding:16px 18px;
            border-radius:18px;
            background:rgba(255,255,255,.72);
            border:1px solid rgba(236,72,153,.10);
            color:#7b8190;
            font-size:13px;
            font-weight:500;
            line-height:1.9;
        }

        .filter-card{
            margin-top:16px;
            padding:20px;
        }

        .section-title{
            margin:0 0 6px;
            font-size:22px;
            font-weight:700;
            color:#374151;
            line-height:1.3;
        }

        .section-subtitle{
            margin:0;
            color:#8b95a7;
            font-size:13px;
            font-weight:500;
            line-height:1.8;
        }

        .filter-grid{
            display:grid;
            grid-template-columns:repeat(4, minmax(0,1fr));
            gap:14px;
            margin-top:14px;
        }

        .field{
            display:flex;
            flex-direction:column;
            gap:6px;
        }

        .field label{
            font-size:13px;
            font-weight:600;
            color:#7b8190;
        }

        .input{
            height:46px;
            border:none;
            outline:none;
            border-radius:14px;
            padding:0 14px;
            background:rgba(255,255,255,.82);
            border:1px solid rgba(236,72,153,.10);
            font-family:"Cairo",sans-serif;
            font-size:13px;
            font-weight:500;
            color:#374151;
            transition:all .22s ease;
        }

        .input:focus{
            background:#fff;
            box-shadow:0 0 0 4px rgba(244,114,182,.10);
            border-color:#f9a8d4;
        }

        .filter-actions{
            display:flex;
            align-items:flex-end;
            gap:10px;
        }

        .btn,
        .btn-outline{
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
            background:linear-gradient(90deg,#db2777 0%,#c026d3 100%);
            box-shadow:0 12px 24px rgba(217,70,239,.20);
        }

        .btn-outline{
            color:#7c3aed;
            background:rgba(255,255,255,.78);
            border:1px solid rgba(167,139,250,.26);
        }

        .btn-outline:hover{
            transform:translateY(-2px);
            background:linear-gradient(180deg,#faf5ff 0%, #fff 100%);
            box-shadow:0 10px 20px rgba(167,139,250,.14);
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

        .rides-grid{
            display:grid;
            grid-template-columns:repeat(3, minmax(0,1fr));
            gap:16px;
            margin-top:14px;
        }

        .ride-card{
            min-height:285px;
            padding:18px 18px 16px;
            display:flex;
            flex-direction:column;
            justify-content:space-between;
            transition:all .22s ease;
        }

        .ride-card:hover{
            transform:translateY(-4px);
            box-shadow:0 18px 30px rgba(236,72,153,.12);
        }

        .ride-top{
            display:flex;
            align-items:flex-start;
            justify-content:space-between;
            gap:12px;
            margin-bottom:14px;
        }

        .ride-icon{
            width:42px;
            height:42px;
            border-radius:14px;
            display:flex;
            align-items:center;
            justify-content:center;
            font-size:20px;
            color:#fff;
            background:linear-gradient(180deg,#d946ef 0%, #ec4899 100%);
            box-shadow:0 12px 22px rgba(236,72,153,.20);
            flex-shrink:0;
            transition:all .22s ease;
        }

        .ride-card:hover .ride-icon{
            transform:translateY(-2px) scale(1.04);
        }

        .route-line{
            flex:1;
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

        .ride-pills{
            display:flex;
            flex-wrap:wrap;
            gap:8px;
            margin:12px 0 14px;
        }

        .pill{
            padding:8px 12px;
            border-radius:999px;
            background:rgba(255,255,255,.86);
            border:1px solid rgba(236,72,153,.10);
            color:#7b8190;
            font-size:12px;
            font-weight:600;
        }

        .ride-details{
            display:grid;
            gap:10px;
            margin-bottom:16px;
        }

        .detail-row{
            min-height:52px;
            display:flex;
            align-items:center;
            justify-content:space-between;
            gap:10px;
            padding:10px 12px;
            border-radius:14px;
            background:rgba(255,255,255,.64);
            border:1px solid rgba(236,72,153,.08);
        }

        .detail-label{
            color:#7b8190;
            font-size:13px;
            font-weight:600;
        }

        .detail-value{
            color:#7b8190;
            font-size:13px;
            font-weight:500;
            text-align:left;
            line-height:1.8;
        }

        .ride-actions{
            display:flex;
            gap:10px;
            margin-top:6px;
        }

        .ride-actions form{
            width:100%;
        }

        .ride-actions .btn,
        .ride-actions .btn-outline{
            width:100%;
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
            margin:0;
            font-size:13px;
            font-weight:500;
            color:#7b8190;
            line-height:1.9;
        }

        @media (max-width:1100px){
            .hero-pills{
                grid-template-columns:repeat(2, minmax(0,1fr));
            }

            .filter-grid{
                grid-template-columns:repeat(2, minmax(0,1fr));
            }

            .rides-grid{
                grid-template-columns:repeat(2, minmax(0,1fr));
            }
        }

        @media (max-width:700px){
            .topbar-inner{
                justify-content:center;
            }

            .nav-links{
                justify-content:center;
            }

            .page{
                padding:22px 0 40px;
            }

            .hero-card,
            .filter-card,
            .ride-card,
            .empty-state{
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

            .hero-pill{
                min-width:110px;
                padding:9px 12px;
            }

            .filter-grid{
                grid-template-columns:1fr;
            }

            .filter-actions{
                flex-direction:column;
                align-items:stretch;
            }

            .rides-grid{
                grid-template-columns:1fr;
            }

            .ride-card{
                padding:16px 14px;
            }

            .route-line h3{
                font-size:19px;
            }

            .results-title,
            .section-title{
                font-size:20px;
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

            <?php if ($role === 'driver'): ?>
                <a class="nav-link" href="add_ride.php">إضافة رحلة</a>
                <a class="nav-link" href="my_rides.php">رحلاتي</a>
                <a class="nav-link" href="my_bookings.php">طلبات الحجز</a>
                <a class="nav-link" href="messages.php">الدردشة</a>
            <?php else: ?>
                <a class="nav-link active" href="search_rides.php">استعراض الرحلات</a>
                <a class="nav-link" href="my_bookings.php">حجوزاتي</a>
                <a class="nav-link" href="recommendations.php">التوصيات</a>
                <a class="nav-link" href="messages.php">الدردشة</a>
            <?php endif; ?>

            <a class="nav-link" href="logout.php">خروج</a>
        </nav>
    </div>
</header>

<main class="page">
    <div class="container">
        <div class="page-container">

            <section class="hero-card">
                <div class="hero-badge"><?php echo $is_passenger ? 'حساب راكبة' : 'تنبيه'; ?></div>
                <h1 class="hero-title">استعراض الرحلات المناسبة لك</h1>
                <p class="hero-text">
                    <?php if ($is_passenger): ?>
                        ابحثي عن الرحلة المناسبة حسب الوجهة والتاريخ، ثم أرسلي طلب الحجز مباشرة من نفس الصفحة.
                    <?php else: ?>
                        هذه الصفحة مخصصة للراكبة فقط. حساب السائقة لا يستخدم استعراض الرحلات للحجز.
                    <?php endif; ?>
                </p>

                <div class="hero-pills">
                    <div class="hero-pill">
                        <div class="value"><?php echo $result_count; ?></div>
                        <div class="label">عدد الرحلات الظاهرة</div>
                    </div>

                    <div class="hero-pill">
                        <div class="value"><?php echo h($full_name); ?></div>
                        <div class="label">الحساب الحالي</div>
                    </div>

                    <div class="hero-pill">
                        <div class="value"><?php echo $is_passenger ? 'راكبة' : 'سائقة'; ?></div>
                        <div class="label">نوع الحساب</div>
                    </div>
                </div>

                <?php if (!$is_passenger): ?>
                    <div class="blocked-box">
                        لا يمكن لحساب السائقة حجز الرحلات من هذه الصفحة. يمكنك الرجوع إلى لوحة التحكم أو صفحة رحلاتي الحالية.
                    </div>
                <?php endif; ?>
            </section>

            <?php if ($is_passenger): ?>
                <section class="filter-card">
                    <h2 class="section-title">فلترة الرحلات</h2>
                    <p class="section-subtitle">حددي المدينة أو الوجهة أو التاريخ للعثور على أنسب رحلة.</p>

                    <form method="GET">
                        <div class="filter-grid">
                            <div class="field">
                                <label>من</label>
                                <input type="text" name="from_location" class="input" placeholder="مثال: الجامعة" value="<?php echo h($from_location); ?>">
                            </div>

                            <div class="field">
                                <label>إلى</label>
                                <input type="text" name="to_location" class="input" placeholder="مثال: وسط المدينة" value="<?php echo h($to_location); ?>">
                            </div>

                            <div class="field">
                                <label>تاريخ الرحلة</label>
                                <input type="date" name="departure_date" class="input" value="<?php echo h($departure_date); ?>">
                            </div>

                            <div class="filter-actions">
                                <button type="submit" class="btn">بحث</button>
                                <a href="search_rides.php" class="btn-outline">إعادة تعيين</a>
                            </div>
                        </div>
                    </form>

                    <?php if ($success !== '' || $error !== ''): ?>
                        <div class="alerts">
                            <?php if ($success !== ''): ?>
                                <div class="alert success"><?php echo h($success); ?></div>
                            <?php endif; ?>

                            <?php if ($error !== ''): ?>
                                <div class="alert error"><?php echo h($error); ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <section class="results-head">
                <div>
                    <h2 class="results-title">الرحلات المتاحة</h2>
                    <p class="results-subtitle">قائمة الرحلات الظاهرة حاليًا داخل المنصة.</p>
                </div>
                <div class="results-count"><?php echo $result_count; ?> رحلة</div>
            </section>

            <?php if (!$is_passenger): ?>
                <section class="empty-state">
                    <h3>هذه الصفحة غير متاحة لحساب السائقة</h3>
                    <p>يمكنك الرجوع إلى لوحة التحكم أو صفحة رحلاتي بدلًا من استعراض الرحلات كراكبة.</p>
                </section>

            <?php elseif (empty($rides)): ?>
                <section class="empty-state">
                    <h3>لا توجد رحلات متاحة الآن</h3>
                    <p><?php echo h($empty_message); ?></p>
                </section>

            <?php else: ?>
                <section class="rides-grid">
                    <?php foreach ($rides as $ride): ?>
                        <?php
                            $from = get_row_value($ride, ['from_location', 'pickup_location', 'origin'], 'غير محدد');
                            $to = get_row_value($ride, ['to_location', 'dropoff_location', 'destination'], 'غير محدد');
                            $date = get_row_value($ride, ['departure_date', 'ride_date', 'date'], 'غير محدد');
                            $time = get_row_value($ride, ['departure_time', 'ride_time', 'time'], 'غير محدد');
                            $seats = get_row_value($ride, ['available_seats', 'seats_available', 'seats'], 'غير محدد');
                            $price = get_row_value($ride, ['price', 'fare', 'cost'], 'غير محدد');
                            $notes = get_row_value($ride, ['notes', 'details', 'description'], 'لا توجد ملاحظات');
                            $driver_name = get_row_value($ride, ['driver_name'], 'غير معروف');
                            $driver_phone = get_row_value($ride, ['driver_phone'], 'غير متوفر');
                        ?>
                        <div class="ride-card">
                            <div>
                                <div class="ride-top">
                                    <div class="route-line">
                                        <h3><?php echo h($from); ?> ← <?php echo h($to); ?></h3>
                                        <p>السائقة: <?php echo h($driver_name); ?></p>
                                    </div>
                                    <div class="ride-icon">🚘</div>
                                </div>

                                <div class="ride-pills">
                                    <span class="pill">المقاعد: <?php echo h($seats); ?></span>
                                    <span class="pill">السعر: <?php echo h($price); ?></span>
                                </div>

                                <div class="ride-details">
                                    <div class="detail-row">
                                        <span class="detail-label">تاريخ الرحلة</span>
                                        <span class="detail-value"><?php echo h($date); ?></span>
                                    </div>

                                    <div class="detail-row">
                                        <span class="detail-label">وقت الانطلاق</span>
                                        <span class="detail-value"><?php echo h($time); ?></span>
                                    </div>

                                    <div class="detail-row">
                                        <span class="detail-label">رقم التواصل</span>
                                        <span class="detail-value"><?php echo h($driver_phone); ?></span>
                                    </div>

                                    <div class="detail-row">
                                        <span class="detail-label">ملاحظات</span>
                                        <span class="detail-value"><?php echo h($notes); ?></span>
                                    </div>
                                </div>
                            </div>

                            <div class="ride-actions">
                                <form method="POST">
                                    <input type="hidden" name="action" value="book">
                                    <input type="hidden" name="ride_id" value="<?php echo (int)($ride['id'] ?? 0); ?>">
                                    <button type="submit" class="btn">حجز الرحلة</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>

        </div>
    </div>
</main>

</body>
</html>
