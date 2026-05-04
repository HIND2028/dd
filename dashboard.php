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

function get_count($conn, $sql, $types = '', $params = []) {
    $count = 0;
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return 0;
    }

    if ($types !== '' && !empty($params)) {
        $stmt->bind_param($types, ...$params);
    }

    if ($stmt->execute()) {
        $result = $stmt->get_result();
        if ($result) {
            $row = $result->fetch_assoc();
            $count = (int)($row['c'] ?? 0);
        }
    }

    $stmt->close();
    return $count;
}

$user_id   = (int)($_SESSION['user_id'] ?? 0);
$full_name = $_SESSION['full_name'] ?? 'المستخدمة';
$role      = $_SESSION['role'] ?? 'passenger';

if (!in_array($role, ['driver', 'passenger'])) {
    $role = 'passenger';
}

$total_rides = 0;
$total_bookings = 0;
$total_messages = 0;
$total_recommendations = 0;
$total_passengers = 0;
$total_available_rides = 0;

try {
    if ($role === 'driver') {
        if (table_exists($conn, 'rides')) {
            $total_rides = get_count(
                $conn,
                "SELECT COUNT(*) AS c FROM rides WHERE driver_id = ?",
                "i",
                [$user_id]
            );
        }

        if (table_exists($conn, 'bookings') && table_exists($conn, 'rides')) {
            $total_bookings = get_count(
                $conn,
                "SELECT COUNT(*) AS c
                 FROM bookings b
                 INNER JOIN rides r ON r.id = b.ride_id
                 WHERE r.driver_id = ?",
                "i",
                [$user_id]
            );

            $total_passengers = get_count(
                $conn,
                "SELECT COUNT(DISTINCT b.passenger_id) AS c
                 FROM bookings b
                 INNER JOIN rides r ON r.id = b.ride_id
                 WHERE r.driver_id = ?",
                "i",
                [$user_id]
            );
        }

        if (table_exists($conn, 'messages')) {
            $total_messages = get_count(
                $conn,
                "SELECT COUNT(*) AS c FROM messages WHERE sender_id = ? OR receiver_id = ?",
                "ii",
                [$user_id, $user_id]
            );
        }
    } else {
        if (table_exists($conn, 'rides')) {
            $total_available_rides = get_count(
                $conn,
                "SELECT COUNT(*) AS c FROM rides"
            );
        }

        if (table_exists($conn, 'bookings')) {
            $total_bookings = get_count(
                $conn,
                "SELECT COUNT(*) AS c FROM bookings WHERE passenger_id = ?",
                "i",
                [$user_id]
            );
        }

        if (table_exists($conn, 'messages')) {
            $total_messages = get_count(
                $conn,
                "SELECT COUNT(*) AS c FROM messages WHERE sender_id = ? OR receiver_id = ?",
                "ii",
                [$user_id, $user_id]
            );
        }

        if (table_exists($conn, 'ride_recommendations')) {
            $total_recommendations = get_count(
                $conn,
                "SELECT COUNT(*) AS c FROM ride_recommendations WHERE user_id = ?",
                "i",
                [$user_id]
            );
        }
    }
} catch (Throwable $e) {
    // تجاهل أي خطأ مؤقتًا حتى لا تتعطل الصفحة
}

if ($role === 'driver') {
    $hero_badge = 'حساب سائقة';
    $hero_text  = 'من هنا تقدري تضيفي رحلاتك وتتابعي الطلبات وتديري كل شيء بسرعة من مكان واحد.';

    $summary_items = [
        ['label' => 'رحلاتي', 'value' => $total_rides],
        ['label' => 'طلبات الحجز', 'value' => $total_bookings],
        ['label' => 'الرسائل', 'value' => $total_messages],
    ];

    $services = [
        [
            'icon' => '🚗',
            'title' => 'إضافة رحلة',
            'desc' => 'أنشئي رحلة جديدة وحددي وقتها ووجهتها والمقاعد المتاحة.',
            'btn'  => 'إضافة رحلة',
            'link' => 'add_ride.php',
        ],
        [
            'icon' => '🛣️',
            'title' => 'رحلاتي',
            'desc' => 'راجعي الرحلات التي أضفتِها واديري حالتها بسهولة.',
            'btn'  => 'عرض رحلاتي',
            'link' => 'my_rides.php',
        ],
        [
            'icon' => '📥',
            'title' => 'طلبات الحجز',
            'desc' => 'تابعي الطلبات الجديدة ووافقي أو ارفضي حسب المتاح.',
            'btn'  => 'إدارة الطلبات',
            'link' => 'my_bookings.php',
        ],
        [
            'icon' => '💬',
            'title' => 'الدردشة',
            'desc' => 'تابعي محادثاتك داخل المنصة وتواصلي بسهولة مع الراكبات.',
            'btn'  => 'فتح الدردشة',
            'link' => 'messages.php',
        ],
    ];
} else {
    $hero_badge = 'حساب راكبة';
    $hero_text  = 'من هنا تقدري تبحثي عن الرحلات المناسبة وتحجزي بسرعة وتتابعي كل شيء من مكان واحد.';

    $summary_items = [
        ['label' => 'الرحلات المتاحة', 'value' => $total_available_rides],
        ['label' => 'حجوزاتي', 'value' => $total_bookings],
        ['label' => 'التوصيات', 'value' => $total_recommendations],
    ];

    $services = [
        [
            'icon' => '🔎',
            'title' => 'استعراض الرحلات',
            'desc' => 'ابحثي عن الرحلات المناسبة لك حسب الوجهة والوقت.',
            'btn'  => 'عرض الرحلات',
            'link' => 'search_rides.php',
        ],
        [
            'icon' => '🎫',
            'title' => 'حجوزاتي',
            'desc' => 'راجعي الحجوزات السابقة والحالية وتابعي حالتها بسهولة.',
            'btn'  => 'عرض حجوزاتي',
            'link' => 'my_bookings.php',
        ],
        [
            'icon' => '✨',
            'title' => 'التوصيات',
            'desc' => 'شاهدي الرحلات المقترحة لك حسب البيانات المتاحة.',
            'btn'  => 'عرض التوصيات',
            'link' => 'recommendations.php',
        ],
        [
            'icon' => '💬',
            'title' => 'الدردشة',
            'desc' => 'تواصلي مع السائقات داخل المنصة بخصوص الرحلات والحجوزات.',
            'btn'  => 'فتح الدردشة',
            'link' => 'messages.php',
        ],
    ];
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>لوحة التحكم - دربنا واحد</title>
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
            padding:22px 0 34px;
        }

        .hero-card,
        .service-card{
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
        .service-card::before{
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
            line-height:1.35;
            font-weight:700;
            color:#374151;
        }

        .hero-title .wave{
            margin-right:6px;
        }

        .hero-text{
            margin:8px 0 0;
            font-size:13px;
            font-weight:500;
            line-height:1.75;
            color:#7b8190;
            max-width:760px;
        }

        .hero-stats{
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

        .section-head{
            margin:20px 0 14px;
            display:flex;
            flex-direction:column;
            align-items:flex-start;
            gap:4px;
        }

        .section-title{
            margin:0;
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

        .services-grid{
            display:grid;
            grid-template-columns:repeat(4, minmax(0,1fr));
            gap:16px;
            margin-top:6px;
        }

        .service-card{
            min-height:220px;
            padding:20px 18px 18px;
            text-align:center;
            display:flex;
            flex-direction:column;
            align-items:center;
            justify-content:space-between;
            transition:all .22s ease;
        }

        .service-card:hover{
            transform:translateY(-4px);
            box-shadow:0 18px 30px rgba(236,72,153,.12);
        }

        .service-icon{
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
            margin-bottom:12px;
            transition:all .22s ease;
        }

        .service-card:hover .service-icon{
            transform:translateY(-2px) scale(1.04);
        }

        .service-card h3{
            margin:0 0 8px;
            font-size:18px;
            font-weight:700;
            color:#374151;
            line-height:1.5;
        }

        .service-card p{
            margin:0;
            color:#7b8190;
            line-height:1.9;
            font-size:13px;
            font-weight:500;
            min-height:72px;
        }

        .service-btn{
            margin-top:16px;
            min-width:136px;
            min-height:42px;
            border:none;
            border-radius:16px;
            display:inline-flex;
            align-items:center;
            justify-content:center;
            padding:0 18px;
            color:#fff;
            font-size:13px;
            font-weight:700;
            background:linear-gradient(90deg,#ec4899 0%, #d946ef 100%);
            box-shadow:0 12px 24px rgba(236,72,153,.18);
            transition:all .22s ease;
        }

        .service-card:hover .service-btn{
            transform:translateY(-2px);
            background:linear-gradient(90deg,#db2777 0%,#c026d3 100%);
            box-shadow:0 12px 24px rgba(217,70,239,.20);
        }

        @media (max-width:1100px){
            .services-grid{
                grid-template-columns:repeat(2, minmax(0,1fr));
            }

            .hero-stats{
                grid-template-columns:repeat(2, minmax(0,1fr));
            }
        }

        @media (max-width:700px){
            .page{
                padding:22px 0 40px;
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
                padding:18px 16px;
                border-radius:22px;
            }

            .hero-title{
                font-size:22px;
            }

            .hero-text{
                font-size:13px;
            }

            .hero-stats{
                grid-template-columns:1fr;
            }

            .section-title{
                font-size:20px;
            }

            .services-grid{
                grid-template-columns:1fr;
            }

            .service-card{
                min-height:unset;
                border-radius:22px;
                padding:18px 16px;
            }

            .service-card h3{
                font-size:18px;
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
            <a class="nav-link active" href="dashboard.php">الرئيسية</a>

            <?php if ($role === 'driver'): ?>
                <a class="nav-link" href="add_ride.php">إضافة رحلة</a>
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

            <section class="hero-card">
                <div class="hero-badge"><?php echo h($hero_badge); ?></div>

                <h1 class="hero-title">
                    أهلًا <?php echo h($full_name); ?>
                    <span class="wave">👋</span>
                </h1>

                <p class="hero-text"><?php echo h($hero_text); ?></p>

                <div class="hero-stats">
                    <?php foreach ($summary_items as $item): ?>
                        <div class="hero-pill">
                            <div class="value"><?php echo (int)$item['value']; ?></div>
                            <div class="label"><?php echo h($item['label']); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="section-head">
                <h2 class="section-title">الخدمات الرئيسية</h2>
                <p class="section-subtitle">أهم الأدوات اللي تحتاجيها في استخدامك اليومي للمنصة.</p>
            </section>

            <section class="services-grid">
                <?php foreach ($services as $service): ?>
                    <a class="service-card" href="<?php echo h($service['link']); ?>">
                        <div>
                            <div class="service-icon"><?php echo $service['icon']; ?></div>
                            <h3><?php echo h($service['title']); ?></h3>
                            <p><?php echo h($service['desc']); ?></p>
                        </div>
                        <span class="service-btn"><?php echo h($service['btn']); ?></span>
                    </a>
                <?php endforeach; ?>
            </section>

        </div>
    </div>
</main>

</body>
</html>
