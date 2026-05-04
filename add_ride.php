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
        try {
            $safe = $conn->real_escape_string($table_name);
            $result = $conn->query("SHOW TABLES LIKE '{$safe}'");
            if (!$result || $result->num_rows === 0) {
                return false;
            }

            $test = $conn->query("SELECT 1 FROM `{$safe}` LIMIT 1");
            return $test !== false;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('column_exists')) {
    function column_exists($conn, $table_name, $column_name) {
        try {
            if (!table_exists($conn, $table_name)) {
                return false;
            }

            $table_name = $conn->real_escape_string($table_name);
            $column_name = $conn->real_escape_string($column_name);
            $result = $conn->query("SHOW COLUMNS FROM `{$table_name}` LIKE '{$column_name}'");
            return $result && $result->num_rows > 0;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('ensure_upload_folder')) {
    function ensure_upload_folder($folder_path) {
        if (!is_dir($folder_path)) {
            return mkdir($folder_path, 0777, true);
        }
        return true;
    }
}

if (!function_exists('ensure_rides_table_structure')) {
    function ensure_rides_table_structure($conn) {
        try {
            if (!table_exists($conn, 'rides')) {
                $create_sql = "
                    CREATE TABLE rides (
                        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        driver_id INT UNSIGNED NOT NULL,
                        from_location VARCHAR(150) NOT NULL,
                        to_location VARCHAR(150) NOT NULL,
                        departure_date DATE NOT NULL,
                        departure_time TIME NOT NULL,
                        available_seats INT NOT NULL DEFAULT 1,
                        price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                        notes TEXT DEFAULT NULL,
                        car_name VARCHAR(150) DEFAULT NULL,
                        plate_number VARCHAR(100) DEFAULT NULL,
                        car_color VARCHAR(100) DEFAULT NULL,
                        car_seats INT DEFAULT NULL,
                        car_model_year VARCHAR(20) DEFAULT NULL,
                        car_image VARCHAR(255) DEFAULT NULL,
                        status VARCHAR(30) NOT NULL DEFAULT 'active',
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        INDEX idx_driver_id (driver_id),
                        INDEX idx_departure_date (departure_date)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ";
                if (!$conn->query($create_sql)) {
                    return false;
                }
            }

            $alter_queries = [];

            if (!column_exists($conn, 'rides', 'driver_id')) {
                $alter_queries[] = "ALTER TABLE rides ADD COLUMN driver_id INT UNSIGNED NOT NULL AFTER id";
            }
            if (!column_exists($conn, 'rides', 'from_location')) {
                $alter_queries[] = "ALTER TABLE rides ADD COLUMN from_location VARCHAR(150) NOT NULL AFTER driver_id";
            }
            if (!column_exists($conn, 'rides', 'to_location')) {
                $alter_queries[] = "ALTER TABLE rides ADD COLUMN to_location VARCHAR(150) NOT NULL AFTER from_location";
            }
            if (!column_exists($conn, 'rides', 'departure_date')) {
                $alter_queries[] = "ALTER TABLE rides ADD COLUMN departure_date DATE NOT NULL AFTER to_location";
            }
            if (!column_exists($conn, 'rides', 'departure_time')) {
                $alter_queries[] = "ALTER TABLE rides ADD COLUMN departure_time TIME NOT NULL AFTER departure_date";
            }
            if (!column_exists($conn, 'rides', 'available_seats')) {
                $alter_queries[] = "ALTER TABLE rides ADD COLUMN available_seats INT NOT NULL DEFAULT 1 AFTER departure_time";
            }
            if (!column_exists($conn, 'rides', 'price')) {
                $alter_queries[] = "ALTER TABLE rides ADD COLUMN price DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER available_seats";
            }
            if (!column_exists($conn, 'rides', 'notes')) {
                $alter_queries[] = "ALTER TABLE rides ADD COLUMN notes TEXT DEFAULT NULL AFTER price";
            }
            if (!column_exists($conn, 'rides', 'car_name')) {
                $alter_queries[] = "ALTER TABLE rides ADD COLUMN car_name VARCHAR(150) DEFAULT NULL AFTER notes";
            }
            if (!column_exists($conn, 'rides', 'plate_number')) {
                $alter_queries[] = "ALTER TABLE rides ADD COLUMN plate_number VARCHAR(100) DEFAULT NULL AFTER car_name";
            }
            if (!column_exists($conn, 'rides', 'car_color')) {
                $alter_queries[] = "ALTER TABLE rides ADD COLUMN car_color VARCHAR(100) DEFAULT NULL AFTER plate_number";
            }
            if (!column_exists($conn, 'rides', 'car_seats')) {
                $alter_queries[] = "ALTER TABLE rides ADD COLUMN car_seats INT DEFAULT NULL AFTER car_color";
            }
            if (!column_exists($conn, 'rides', 'car_model_year')) {
                $alter_queries[] = "ALTER TABLE rides ADD COLUMN car_model_year VARCHAR(20) DEFAULT NULL AFTER car_seats";
            }
            if (!column_exists($conn, 'rides', 'car_image')) {
                $alter_queries[] = "ALTER TABLE rides ADD COLUMN car_image VARCHAR(255) DEFAULT NULL AFTER car_model_year";
            }
            if (!column_exists($conn, 'rides', 'status')) {
                $alter_queries[] = "ALTER TABLE rides ADD COLUMN status VARCHAR(30) NOT NULL DEFAULT 'active' AFTER car_image";
            }
            if (!column_exists($conn, 'rides', 'created_at')) {
                $alter_queries[] = "ALTER TABLE rides ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP AFTER status";
            }

            foreach ($alter_queries as $sql) {
                $conn->query($sql);
            }

            return true;
        } catch (Throwable $e) {
            return false;
        }
    }
}

$user_id   = (int)($_SESSION['user_id'] ?? 0);
$full_name = $_SESSION['full_name'] ?? 'المستخدمة';
$role      = $_SESSION['role'] ?? 'passenger';
$is_driver = ($role === 'driver');

$success = '';
$error = '';
$recent_rides = [];
$total_rides = 0;

$from_location   = trim($_POST['from_location'] ?? '');
$to_location     = trim($_POST['to_location'] ?? '');
$departure_date  = trim($_POST['departure_date'] ?? '');
$departure_time  = trim($_POST['departure_time'] ?? '');
$available_seats = trim($_POST['available_seats'] ?? '1');
$price           = trim($_POST['price'] ?? '0');
$notes           = trim($_POST['notes'] ?? '');

$car_name        = trim($_POST['car_name'] ?? '');
$plate_number    = trim($_POST['plate_number'] ?? '');
$car_color       = trim($_POST['car_color'] ?? '');
$car_seats       = trim($_POST['car_seats'] ?? '');
$car_model_year  = trim($_POST['car_model_year'] ?? '');

if (isset($_GET['added']) && $_GET['added'] == '1') {
    $success = 'تمت إضافة الرحلة بنجاح وظهرت ضمن رحلاتك.';
}

if ($is_driver) {
    if (!ensure_rides_table_structure($conn)) {
        $error = 'تعذر تجهيز جدول الرحلات. لو ظهر لك خطأ tablespace سابقًا أصلحي جدول rides من phpMyAdmin أولًا.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$is_driver) {
        $error = 'هذه الصفحة مخصصة للسائقة فقط.';
    } elseif (!ensure_rides_table_structure($conn)) {
        $error = 'جدول الرحلات غير جاهز للحفظ حاليًا.';
    } else {
        if (
            $from_location === '' ||
            $to_location === '' ||
            $departure_date === '' ||
            $departure_time === '' ||
            $available_seats === '' ||
            $price === '' ||
            $car_name === '' ||
            $plate_number === '' ||
            $car_color === '' ||
            $car_seats === ''
        ) {
            $error = 'من فضلك املئي الحقول الأساسية في بيانات الرحلة والسيارة.';
        } elseif (!is_numeric($available_seats) || (int)$available_seats < 1) {
            $error = 'عدد المقاعد المتاحة في الرحلة غير صحيح.';
        } elseif (!is_numeric($car_seats) || (int)$car_seats < 1) {
            $error = 'عدد مقاعد السيارة غير صحيح.';
        } elseif (!is_numeric($price) || (float)$price < 0) {
            $error = 'السعر غير صحيح.';
        } else {
            $car_image_path = null;

            if (isset($_FILES['car_image']) && !empty($_FILES['car_image']['name'])) {
                $allowed_extensions = ['jpg', 'jpeg', 'png', 'webp'];
                $original_name = $_FILES['car_image']['name'];
                $tmp_name = $_FILES['car_image']['tmp_name'];
                $file_size = (int)$_FILES['car_image']['size'];
                $extension = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));

                if (!in_array($extension, $allowed_extensions)) {
                    $error = 'صيغة صورة السيارة يجب أن تكون JPG أو JPEG أو PNG أو WEBP.';
                } elseif ($file_size > 2 * 1024 * 1024) {
                    $error = 'حجم صورة السيارة يجب ألا يتجاوز 2MB.';
                } else {
                    $upload_dir = __DIR__ . '/uploads/cars/';
                    if (!ensure_upload_folder($upload_dir)) {
                        $error = 'تعذر إنشاء مجلد رفع الصور.';
                    } else {
                        $new_file_name = 'car_' . $user_id . '_' . time() . '.' . $extension;
                        $target_path = $upload_dir . $new_file_name;

                        if (move_uploaded_file($tmp_name, $target_path)) {
                            $car_image_path = 'uploads/cars/' . $new_file_name;
                        } else {
                            $error = 'فشل رفع صورة السيارة.';
                        }
                    }
                }
            }

            if ($error === '') {
                try {
                    $stmt = $conn->prepare("
                        INSERT INTO rides
                        (
                            driver_id,
                            from_location,
                            to_location,
                            departure_date,
                            departure_time,
                            available_seats,
                            price,
                            notes,
                            car_name,
                            plate_number,
                            car_color,
                            car_seats,
                            car_model_year,
                            car_image,
                            status
                        )
                        VALUES
                        (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')
                    ");

                    $price_value = (float)$price;
                    $available_seats_value = (int)$available_seats;
                    $car_seats_value = (int)$car_seats;
                    $notes_value = $notes !== '' ? $notes : null;
                    $car_model_year_value = $car_model_year !== '' ? $car_model_year : null;
                    $car_image_value = $car_image_path !== null ? $car_image_path : null;

                    $stmt->bind_param(
                        "issssidssssiss",
                        $user_id,
                        $from_location,
                        $to_location,
                        $departure_date,
                        $departure_time,
                        $available_seats_value,
                        $price_value,
                        $notes_value,
                        $car_name,
                        $plate_number,
                        $car_color,
                        $car_seats_value,
                        $car_model_year_value,
                        $car_image_value
                    );

                    if ($stmt->execute()) {
                        $stmt->close();
                        header("Location: add_ride.php?added=1");
                        exit();
                    } else {
                        $error = 'فشل حفظ الرحلة في قاعدة البيانات.';
                        $stmt->close();
                    }
                } catch (Throwable $e) {
                    $error = 'حدث خطأ أثناء حفظ الرحلة. تأكدي من إصلاح جدول rides أولًا لو كان تالفًا.';
                }
            }
        }
    }
}

if ($is_driver && table_exists($conn, 'rides') && column_exists($conn, 'rides', 'driver_id')) {
    try {
        $count_stmt = $conn->prepare("SELECT COUNT(*) AS c FROM rides WHERE driver_id = ?");
        $count_stmt->bind_param("i", $user_id);
        $count_stmt->execute();
        $count_result = $count_stmt->get_result()->fetch_assoc();
        $total_rides = (int)($count_result['c'] ?? 0);
        $count_stmt->close();

        $recent_stmt = $conn->prepare("
            SELECT
                id,
                from_location,
                to_location,
                departure_date,
                departure_time,
                available_seats,
                price,
                car_name,
                car_color,
                plate_number,
                car_image
            FROM rides
            WHERE driver_id = ?
            ORDER BY id DESC
            LIMIT 6
        ");
        $recent_stmt->bind_param("i", $user_id);
        $recent_stmt->execute();
        $recent_result = $recent_stmt->get_result();

        while ($row = $recent_result->fetch_assoc()) {
            $recent_rides[] = $row;
        }
        $recent_stmt->close();
    } catch (Throwable $e) {
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إضافة رحلة - دربنا واحد</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap">
    <style>
        :root{
            --pink:#ec4899;
            --pink2:#f472b6;
            --purple:#8b5cf6;
            --text:#374151;
            --muted:#7b8190;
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
            padding:24px 0 40px;
        }

        .hero-card,
        .section-card,
        .blocked-card{
            position:relative;
            border-radius:24px;
            background:linear-gradient(180deg, rgba(255,255,255,.72) 0%, rgba(255,247,252,.86) 100%);
            border:1px solid rgba(255,255,255,.65);
            box-shadow:var(--shadow);
            backdrop-filter:blur(14px);
            -webkit-backdrop-filter:blur(14px);
            overflow:hidden;
        }

        .hero-card{
            padding:18px 20px;
        }

        .section-card,
        .blocked-card{
            margin-top:16px;
            padding:16px;
        }

        .hero-card::before,
        .section-card::before,
        .blocked-card::before{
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

        .hero-text{
            margin:8px 0 0;
            color:#7b8190;
            font-size:13px;
            font-weight:500;
            line-height:1.8;
        }

        .hero-pills{
            margin-top:16px;
            display:flex;
            flex-wrap:wrap;
            gap:10px;
        }

        .hero-pill{
            min-width:140px;
            padding:10px 14px;
            border-radius:16px;
            background:rgba(255,255,255,.72);
            border:1px solid rgba(236,72,153,.10);
            box-shadow:var(--shadow-soft);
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
        }

        .section-header{
            margin-bottom:16px;
        }

        .section-title{
            margin:0 0 6px;
            font-size:20px;
            font-weight:700;
            color:#374151;
        }

        .section-subtitle{
            margin:0;
            color:#8b95a7;
            font-size:13px;
            font-weight:500;
        }

        .alerts{
            display:grid;
            gap:10px;
            margin:16px 0;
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

        .form-grid{
            display:grid;
            grid-template-columns:repeat(2, minmax(0,1fr));
            gap:14px;
        }

        .field{
            display:flex;
            flex-direction:column;
            gap:6px;
        }

        .field.full{
            grid-column:1 / -1;
        }

        .field label{
            font-size:13px;
            font-weight:500;
            color:#7b8190;
        }

        .input,
        .textarea,
        .file-input{
            border:none;
            outline:none;
            border-radius:16px;
            background:rgba(255,255,255,.82);
            border:1px solid rgba(236,72,153,.10);
            font-family:"Cairo",sans-serif;
            font-size:13px;
            font-weight:500;
            color:#374151;
            transition:all .22s ease;
        }

        .input,
        .file-input{
            height:48px;
            padding:0 14px;
        }

        .textarea{
            min-height:110px;
            padding:14px;
            resize:vertical;
        }

        .input:focus,
        .textarea:focus,
        .file-input:focus{
            background:#fff;
            box-shadow:0 0 0 4px rgba(244,114,182,.10);
            border-color:#f9a8d4;
        }

        .actions{
            display:flex;
            flex-wrap:wrap;
            gap:10px;
            margin-top:18px;
        }

        .btn,
        .btn-outline{
            height:46px;
            border:none;
            border-radius:14px;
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
        }

        .btn-outline{
            color:#7c3aed;
            background:rgba(255,255,255,.78);
            border:1px solid rgba(167,139,250,.26);
        }

        .btn-outline:hover{
            transform:translateY(-2px);
            background:linear-gradient(180deg,#faf5ff 0%, #fff 100%);
        }

        .rides-grid{
            display:grid;
            grid-template-columns:repeat(2, minmax(0,1fr));
            gap:16px;
        }

        .ride-card{
            min-height:240px;
            border-radius:24px;
            background:rgba(255,255,255,.84);
            border:1px solid rgba(255,255,255,.72);
            box-shadow:var(--shadow-soft);
            padding:16px;
            display:flex;
            flex-direction:column;
            justify-content:space-between;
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
        }

        .ride-title{
            margin:0 0 4px;
            font-size:18px;
            font-weight:700;
            color:#374151;
            line-height:1.5;
        }

        .ride-sub{
            margin:0;
            color:#8b95a7;
            font-size:13px;
            font-weight:500;
        }

        .ride-pills{
            display:flex;
            flex-wrap:wrap;
            gap:8px;
            margin:14px 0;
        }

        .pill{
            padding:8px 12px;
            border-radius:999px;
            background:rgba(255,255,255,.86);
            border:1px solid rgba(236,72,153,.10);
            color:#7b8190;
            font-size:13px;
            font-weight:500;
        }

        .car-thumb{
            width:100%;
            height:150px;
            object-fit:cover;
            border-radius:18px;
            margin-top:10px;
            border:1px solid rgba(236,72,153,.10);
        }

        .empty-state{
            padding:18px;
            border-radius:20px;
            background:rgba(255,255,255,.66);
            border:1px solid rgba(236,72,153,.10);
            color:#7b8190;
            font-size:13px;
            font-weight:500;
            line-height:1.9;
        }

        @media (max-width:1100px){
            .rides-grid{
                grid-template-columns:repeat(2, minmax(0,1fr));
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

            .page-container{
                width:min(94%,94%);
            }

            .hero-card,
            .section-card,
            .blocked-card{
                border-radius:24px;
            }

            .hero-card{
                padding:16px 14px;
            }

            .section-card,
            .blocked-card{
                padding:14px;
            }

            .hero-title{
                font-size:20px;
            }

            .form-grid,
            .rides-grid{
                grid-template-columns:1fr;
            }

            .actions{
                flex-direction:column;
                align-items:stretch;
            }

            .btn,
            .btn-outline,
            .nav-link{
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
                <img src="images/logo.png" alt="شعار الشركة">
            </div>
        </div>

        <nav class="nav-links">
            <a class="nav-link" href="dashboard.php">الرئيسية</a>

            <?php if ($is_driver): ?>
                <a class="nav-link active" href="add_ride.php">إضافة رحلة</a>
                <a class="nav-link" href="my_rides.php">رحلاتي</a>
                <a class="nav-link" href="my_bookings.php">طلبات الحجز</a>
                <a class="nav-link" href="messages.php">الدردشة</a>
            <?php else: ?>
                <a class="nav-link" href="search_rides.php">استعراض الرحلات</a>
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

            <?php if (!$is_driver): ?>
                <section class="blocked-card">
                    <div class="hero-badge">تنبيه</div>
                    <h1 class="hero-title">إضافة الرحلات متاحة للسائقة فقط</h1>
                    <p class="hero-text">حساب الراكبة لا يمكنه إنشاء رحلة جديدة. يمكنك الرجوع إلى لوحة التحكم أو استعراض الرحلات المتاحة.</p>
                    <div class="actions">
                        <a href="dashboard.php" class="btn">العودة للرئيسية</a>
                        <a href="search_rides.php" class="btn-outline">استعراض الرحلات</a>
                    </div>
                </section>
            <?php else: ?>

                <section class="hero-card">
                    <div class="hero-badge">إضافة رحلة</div>
                    <h1 class="hero-title">أنشئي رحلة واضحة ومكتملة</h1>
                    <p class="hero-text">
                        أضيفي بيانات الرحلة والسيارة بشكل مرتب وواضح حتى تظهر للراكبات بنفس التنسيق الموحّد لباقي الصفحات.
                    </p>

                    <div class="hero-pills">
                        <div class="hero-pill">
                            <div class="value"><?= (int)$total_rides; ?></div>
                            <div class="label">إجمالي رحلاتك</div>
                        </div>
                        <div class="hero-pill">
                            <div class="value">جاهزة</div>
                            <div class="label">إضافة رحلة جديدة</div>
                        </div>
                    </div>
                </section>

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

                <form method="POST" enctype="multipart/form-data">
                    <section class="section-card">
                        <div class="section-header">
                            <h2 class="section-title">🗺️ بيانات الرحلة</h2>
                            <p class="section-subtitle">هذه البيانات تظهر للراكبات عند استعراض الرحلات.</p>
                        </div>

                        <div class="form-grid">
                            <div class="field">
                                <label>الحي / نقطة الانطلاق</label>
                                <input type="text" name="from_location" class="input" placeholder="مثال: حي المروج" value="<?php echo h($from_location); ?>" required>
                            </div>

                            <div class="field">
                                <label>تاريخ الانطلاق</label>
                                <input type="date" name="departure_date" class="input" value="<?php echo h($departure_date); ?>" required>
                            </div>

                            <div class="field">
                                <label>الوجهة</label>
                                <input type="text" name="to_location" class="input" placeholder="مثال: جامعة تبوك" value="<?php echo h($to_location); ?>" required>
                            </div>

                            <div class="field">
                                <label>وقت الانطلاق</label>
                                <input type="time" name="departure_time" class="input" value="<?php echo h($departure_time); ?>" required>
                            </div>

                            <div class="field">
                                <label>عدد المقاعد المتاحة في الرحلة</label>
                                <input type="number" min="1" name="available_seats" class="input" placeholder="مثال: 3" value="<?php echo h($available_seats); ?>" required>
                            </div>

                            <div class="field">
                                <label>السعر</label>
                                <input type="number" min="0" step="0.01" name="price" class="input" placeholder="مثال: 15" value="<?php echo h($price); ?>" required>
                            </div>

                            <div class="field full">
                                <label>ملاحظات إضافية</label>
                                <textarea name="notes" class="textarea" placeholder="مثال: نقطة التجمع أمام البوابة الرئيسية"><?php echo h($notes); ?></textarea>
                            </div>
                        </div>
                    </section>

                    <section class="section-card">
                        <div class="section-header">
                            <h2 class="section-title">🚘 بيانات السيارة</h2>
                            <p class="section-subtitle">هذه البيانات تساعد الراكبة على التأكد من السيارة بعد القبول.</p>
                        </div>

                        <div class="form-grid">
                            <div class="field">
                                <label>اسم السيارة / الموديل</label>
                                <input type="text" name="car_name" class="input" placeholder="مثال: أكسنت" value="<?php echo h($car_name); ?>" required>
                            </div>

                            <div class="field">
                                <label>رقم اللوحة</label>
                                <input type="text" name="plate_number" class="input" placeholder="مثال: أ ب ن 1234" value="<?php echo h($plate_number); ?>" required>
                            </div>

                            <div class="field">
                                <label>لون السيارة</label>
                                <input type="text" name="car_color" class="input" placeholder="مثال: أبيض" value="<?php echo h($car_color); ?>" required>
                            </div>

                            <div class="field">
                                <label>عدد مقاعد السيارة</label>
                                <input type="number" min="1" name="car_seats" class="input" placeholder="مثال: 5" value="<?php echo h($car_seats); ?>" required>
                            </div>

                            <div class="field">
                                <label>موديل السيارة (اختياري)</label>
                                <input type="text" name="car_model_year" class="input" placeholder="مثال: 2022" value="<?php echo h($car_model_year); ?>">
                            </div>

                            <div class="field">
                                <label>صورة السيارة (اختياري)</label>
                                <input type="file" name="car_image" class="file-input" accept=".jpg,.jpeg,.png,.webp">
                            </div>
                        </div>

                        <div class="actions">
                            <button type="submit" class="btn">حفظ الرحلة</button>
                            <a href="my_rides.php" class="btn-outline">عرض رحلاتي</a>
                        </div>
                    </section>
                </form>

                <section class="section-card">
                    <div class="section-header">
                        <h2 class="section-title">آخر الرحلات المضافة</h2>
                        <p class="section-subtitle">هذه القائمة تساعدك تتأكدي إن الحفظ تم فعلاً في قاعدة البيانات.</p>
                    </div>

                    <?php if (empty($recent_rides)): ?>
                        <div class="empty-state">لا توجد رحلات مضافة بعد. أول رحلة تضيفيها هتظهر هنا مباشرة.</div>
                    <?php else: ?>
                        <div class="rides-grid">
                            <?php foreach ($recent_rides as $ride): ?>
                                <div class="ride-card">
                                    <div>
                                        <div class="ride-top">
                                            <div>
                                                <h3 class="ride-title">
                                                    <?php echo h($ride['from_location'] ?? 'غير محدد'); ?>
                                                    ←
                                                    <?php echo h($ride['to_location'] ?? 'غير محدد'); ?>
                                                </h3>
                                                <p class="ride-sub">
                                                    <?php echo h($ride['departure_date'] ?? ''); ?>
                                                    <?php if (!empty($ride['departure_time'])): ?>
                                                        - <?php echo h($ride['departure_time']); ?>
                                                    <?php endif; ?>
                                                </p>
                                            </div>
                                            <div class="ride-icon">🚘</div>
                                        </div>

                                        <div class="ride-pills">
                                            <span class="pill">المقاعد: <?php echo h($ride['available_seats'] ?? '0'); ?></span>
                                            <span class="pill"><?php echo h($ride['car_name'] ?? ''); ?></span>
                                            <span class="pill"><?php echo h($ride['car_color'] ?? ''); ?></span>
                                        </div>

                                        <p class="ride-sub">اللوحة: <?php echo h($ride['plate_number'] ?? ''); ?></p>

                                        <?php if (!empty($ride['car_image']) && file_exists(__DIR__ . '/' . $ride['car_image'])): ?>
                                            <img src="<?php echo h($ride['car_image']); ?>" alt="صورة السيارة" class="car-thumb">
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

            <?php endif; ?>

        </div>
    </div>
</main>

</body>
</html>
