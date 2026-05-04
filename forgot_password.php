<?php
session_start();
require_once __DIR__ . '/db_connect.php';

/* =========================
   DB CONNECTION
========================= */
$fp_conn = null;

foreach (['conn', 'con', 'mysqli', 'db', 'connection', 'connect', 'link'] as $varName) {
    if (isset($GLOBALS[$varName]) && $GLOBALS[$varName] instanceof mysqli) {
        $fp_conn = $GLOBALS[$varName];
        break;
    }
}

if (!$fp_conn && function_exists('db_connect')) {
    $tmp = @db_connect();
    if ($tmp instanceof mysqli) {
        $fp_conn = $tmp;
    }
}
if (!$fp_conn && function_exists('connectDB')) {
    $tmp = @connectDB();
    if ($tmp instanceof mysqli) {
        $fp_conn = $tmp;
    }
}
if (!$fp_conn && function_exists('getDBConnection')) {
    $tmp = @getDBConnection();
    if ($tmp instanceof mysqli) {
        $fp_conn = $tmp;
    }
}
if (!$fp_conn && isset($conn) && $conn instanceof mysqli) {
    $fp_conn = $conn;
}

if (!$fp_conn instanceof mysqli) {
    die('تعذر الاتصال بقاعدة البيانات.');
}

@$fp_conn->set_charset('utf8mb4');

/* =========================
   HELPERS
========================= */
if (!function_exists('fp_h')) {
    function fp_h($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('fp_table_exists')) {
    function fp_table_exists(mysqli $conn, string $table): bool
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

if (!function_exists('fp_column_exists')) {
    function fp_column_exists(mysqli $conn, string $table, string $column): bool
    {
        if ($table === '' || $column === '') {
            return false;
        }

        $safeTable = $conn->real_escape_string($table);
        $safeCol   = $conn->real_escape_string($column);
        $result = $conn->query("SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeCol}'");
        return $result instanceof mysqli_result && $result->num_rows > 0;
    }
}

if (!function_exists('fp_first_existing_table')) {
    function fp_first_existing_table(mysqli $conn, array $tables): string
    {
        foreach ($tables as $table) {
            if (fp_table_exists($conn, $table)) {
                return $table;
            }
        }
        return '';
    }
}

if (!function_exists('fp_first_existing_column')) {
    function fp_first_existing_column(mysqli $conn, string $table, array $columns): string
    {
        foreach ($columns as $column) {
            if (fp_column_exists($conn, $table, $column)) {
                return $column;
            }
        }
        return '';
    }
}

if (!function_exists('fp_pick_existing_file')) {
    function fp_pick_existing_file(array $candidates, string $fallback): string
    {
        foreach ($candidates as $file) {
            if (file_exists(__DIR__ . '/' . $file)) {
                return $file;
            }
        }
        return $fallback;
    }
}

if (!function_exists('fp_set_flash')) {
    function fp_set_flash(string $type, string $message): void
    {
        $_SESSION['fp_flash'] = [
            'type' => $type,
            'message' => $message,
        ];
    }
}

if (!function_exists('fp_get_flash')) {
    function fp_get_flash(): ?array
    {
        if (!isset($_SESSION['fp_flash']) || !is_array($_SESSION['fp_flash'])) {
            return null;
        }

        $flash = $_SESSION['fp_flash'];
        unset($_SESSION['fp_flash']);
        return $flash;
    }
}

if (!function_exists('fp_redirect')) {
    function fp_redirect(string $url): void
    {
        header('Location: ' . $url);
        exit;
    }
}

/* =========================
   TABLE / COLUMN DETECTION
========================= */
$usersTable = fp_first_existing_table($fp_conn, ['users', 'user', 'accounts', 'members']);

if ($usersTable === '') {
    die('تعذر العثور على جدول المستخدمين.');
}

$userIdCol       = fp_first_existing_column($fp_conn, $usersTable, ['id', 'user_id', 'uid']);
$userNameCol     = fp_first_existing_column($fp_conn, $usersTable, ['full_name', 'name', 'username']);
$userEmailCol    = fp_first_existing_column($fp_conn, $usersTable, ['email', 'user_email']);
$userPhoneCol    = fp_first_existing_column($fp_conn, $usersTable, ['phone', 'mobile', 'phone_number']);
$userPasswordCol = fp_first_existing_column($fp_conn, $usersTable, ['password', 'user_password', 'pass']);

if ($userIdCol === '' || $userPasswordCol === '') {
    die('جدول المستخدمين لا يحتوي على الأعمدة الأساسية المطلوبة لتحديث كلمة المرور.');
}

$loginLink = fp_pick_existing_file(['login.php', 'signin.php'], 'login.php');

/* =========================
   STATE
========================= */
$error = '';
$success = '';
$step = 'identify';

$flash = fp_get_flash();
if ($flash) {
    if (($flash['type'] ?? '') === 'success') {
        $success = (string)($flash['message'] ?? '');
    } else {
        $error = (string)($flash['message'] ?? '');
    }
}

if (isset($_SESSION['fp_reset_user_id']) && (int)$_SESSION['fp_reset_user_id'] > 0) {
    $step = 'reset';
}

$identifier = trim((string)($_POST['identifier'] ?? ''));

/* =========================
   HANDLE IDENTIFY
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'identify_user') {
    $identifier = trim((string)($_POST['identifier'] ?? ''));

    if ($identifier === '') {
        $error = 'من فضلك أدخلي البريد الإلكتروني أو رقم الجوال.';
    } elseif ($userEmailCol === '' && $userPhoneCol === '') {
        $error = 'لا يوجد عمود بريد إلكتروني أو رقم جوال في جدول المستخدمين.';
    } else {
        $whereParts = [];
        $types = '';
        $values = [];

        if ($userEmailCol !== '') {
            $whereParts[] = "`{$userEmailCol}` = ?";
            $types .= 's';
            $values[] = $identifier;
        }

        if ($userPhoneCol !== '') {
            $whereParts[] = "`{$userPhoneCol}` = ?";
            $types .= 's';
            $values[] = $identifier;
        }

        $nameExpr = $userNameCol !== '' ? "`{$userNameCol}` AS display_name" : "'' AS display_name";

        $sql = "
            SELECT
                `{$userIdCol}` AS user_id,
                {$nameExpr}
            FROM `{$usersTable}`
            WHERE " . implode(' OR ', $whereParts) . "
            LIMIT 1
        ";

        $stmt = $fp_conn->prepare($sql);
        if ($stmt) {
            $bindParams = [];
            $bindParams[] = &$types;
            foreach ($values as $k => $v) {
                $bindParams[] = &$values[$k];
            }

            call_user_func_array([$stmt, 'bind_param'], $bindParams);
            $stmt->execute();
            $res = $stmt->get_result();

            if ($res instanceof mysqli_result && $row = $res->fetch_assoc()) {
                $_SESSION['fp_reset_user_id'] = (int)$row['user_id'];
                $_SESSION['fp_reset_user_name'] = (string)($row['display_name'] ?? 'المستخدمة');
                $_SESSION['fp_reset_identifier'] = $identifier;
                $step = 'reset';
            } else {
                $error = 'لم يتم العثور على حساب بهذه البيانات.';
            }

            $stmt->close();
        } else {
            $error = 'حدث خطأ أثناء التحقق من الحساب.';
        }
    }
}

/* =========================
   HANDLE RESET
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reset_password') {
    $resetUserId = (int)($_SESSION['fp_reset_user_id'] ?? 0);
    $newPassword = (string)($_POST['new_password'] ?? '');
    $confirmPass = (string)($_POST['confirm_password'] ?? '');

    if ($resetUserId <= 0) {
        $error = 'انتهت الجلسة الخاصة بإعادة التعيين. أعيدي المحاولة من البداية.';
        $step = 'identify';
    } elseif ($newPassword === '' || $confirmPass === '') {
        $error = 'من فضلك أدخلي كلمة المرور الجديدة وتأكيدها.';
        $step = 'reset';
    } elseif (mb_strlen($newPassword, 'UTF-8') < 6) {
        $error = 'كلمة المرور يجب أن تكون 6 أحرف على الأقل.';
        $step = 'reset';
    } elseif ($newPassword !== $confirmPass) {
        $error = 'كلمتا المرور غير متطابقتين.';
        $step = 'reset';
    } else {
        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

        $sql = "UPDATE `{$usersTable}` SET `{$userPasswordCol}` = ? WHERE `{$userIdCol}` = ? LIMIT 1";
        $stmt = $fp_conn->prepare($sql);

        if ($stmt) {
            $stmt->bind_param('si', $hashedPassword, $resetUserId);

            if ($stmt->execute()) {
                unset($_SESSION['fp_reset_user_id'], $_SESSION['fp_reset_user_name'], $_SESSION['fp_reset_identifier']);
                fp_set_flash('success', 'تم تحديث كلمة المرور بنجاح. يمكنك الآن تسجيل الدخول.');
                $stmt->close();
                fp_redirect($loginLink);
            } else {
                $error = 'تعذر تحديث كلمة المرور. حاولي مرة أخرى.';
                $step = 'reset';
                $stmt->close();
            }
        } else {
            $error = 'تعذر تجهيز عملية تحديث كلمة المرور.';
            $step = 'reset';
        }
    }
}

/* =========================
   OPTIONAL RESET STEP BACK
========================= */
if (isset($_GET['restart']) && $_GET['restart'] === '1') {
    unset($_SESSION['fp_reset_user_id'], $_SESSION['fp_reset_user_name'], $_SESSION['fp_reset_identifier']);
    $step = 'identify';
}

/* =========================
   DISPLAY VALUES
========================= */
$displayName = (string)($_SESSION['fp_reset_user_name'] ?? 'المستخدمة');
$displayIdentifier = (string)($_SESSION['fp_reset_identifier'] ?? '');
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>نسيت كلمة المرور - دربنا واحد</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap">
    <style>
        :root{
            --pink:#ec4899;
            --pink2:#f472b6;
            --purple:#8b5cf6;
            --purple2:#7c3aed;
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
                radial-gradient(circle at top left,rgba(244,114,182,.16),transparent 28%),
                radial-gradient(circle at top right,rgba(196,181,253,.18),transparent 30%),
                linear-gradient(180deg,#fffafb 0%,#fffefe 100%);
            display:flex;
            align-items:center;
            justify-content:center;
            padding:24px;
        }

        .page-shell{
            width:min(960px,100%);
        }

        .auth-card{
            position:relative;
            display:grid;
            grid-template-columns:1fr 1fr;
            overflow:hidden;
            border-radius:30px;
            background:rgba(255,255,255,.82);
            border:1px solid rgba(255,255,255,.7);
            box-shadow:var(--shadow);
            backdrop-filter:blur(14px);
            -webkit-backdrop-filter:blur(14px);
        }

        .auth-card::before{
            content:"";
            position:absolute;
            top:0;
            right:22px;
            left:22px;
            height:4px;
            border-radius:999px;
            background:linear-gradient(90deg,#ff4db8,#d946ef,#8b5cf6);
        }

        .auth-side{
            padding:34px 30px;
        }

        .auth-side.brand{
            background:linear-gradient(135deg, rgba(253,242,248,.92), rgba(245,243,255,.92));
            border-left:1px solid rgba(236,72,153,.08);
            display:flex;
            flex-direction:column;
            justify-content:center;
        }

        .brand-logo{
            width:72px;
            height:72px;
            border-radius:22px;
            overflow:hidden;
            display:flex;
            align-items:center;
            justify-content:center;
            background:#fff;
            box-shadow:var(--shadow-soft);
            margin-bottom:16px;
        }

        .brand-logo img{
            width:90px;
            height:90px;
            object-fit:cover;
            display:block;
        }

        .brand-badge{
            display:inline-flex;
            width:max-content;
            align-items:center;
            gap:8px;
            padding:7px 14px;
            border-radius:999px;
            background:#fff;
            color:#c026d3;
            border:1px solid #f2d7e8;
            font-size:12px;
            font-weight:700;
            margin-bottom:12px;
        }

        .brand h1{
            margin:0 0 10px;
            font-size:28px;
            line-height:1.35;
            color:#374151;
        }

        .brand p{
            margin:0;
            font-size:14px;
            line-height:1.95;
            color:#6b7280;
            font-weight:500;
        }

        .form-title{
            margin:0 0 6px;
            font-size:24px;
            font-weight:800;
            color:#374151;
        }

        .form-subtitle{
            margin:0 0 18px;
            color:#7b8190;
            font-size:13px;
            line-height:1.9;
            font-weight:500;
        }

        .flash{
            margin-bottom:14px;
            padding:13px 14px;
            border-radius:16px;
            font-size:13px;
            font-weight:700;
            line-height:1.8;
        }

        .flash.error{
            background:#fff1f2;
            color:#9f1239;
            border:1px solid #fecdd3;
        }

        .flash.success{
            background:#ecfdf5;
            color:#065f46;
            border:1px solid #a7f3d0;
        }

        .field{
            margin-bottom:14px;
        }

        .field label{
            display:block;
            margin-bottom:7px;
            font-size:13px;
            font-weight:700;
            color:#374151;
        }

        .field input{
            width:100%;
            min-height:48px;
            border:none;
            outline:none;
            border-radius:16px;
            background:rgba(255,255,255,.92);
            border:1px solid rgba(236,72,153,.10);
            box-shadow:var(--shadow-soft);
            padding:0 15px;
            font-size:14px;
            color:#374151;
        }

        .field input:focus{
            border-color:rgba(139,92,246,.35);
            box-shadow:0 0 0 4px rgba(139,92,246,.08);
        }

        .helper-box{
            margin:0 0 16px;
            padding:13px 14px;
            border-radius:16px;
            background:linear-gradient(180deg,#faf5ff 0%, #fff 100%);
            border:1px solid rgba(167,139,250,.25);
            color:#6b7280;
            font-size:13px;
            line-height:1.9;
            font-weight:600;
        }

        .helper-box strong{
            color:#7c3aed;
        }

        .actions{
            display:flex;
            flex-wrap:wrap;
            gap:10px;
            margin-top:8px;
        }

        .btn,
        .btn-outline{
            min-width:140px;
            min-height:46px;
            border:none;
            border-radius:16px;
            padding:0 18px;
            font-size:13px;
            font-weight:800;
            cursor:pointer;
            transition:all .22s ease;
            display:inline-flex;
            align-items:center;
            justify-content:center;
            text-decoration:none;
        }

        .btn{
            color:#fff;
            background:linear-gradient(90deg,#ec4899 0%,#d946ef 100%);
            box-shadow:0 12px 24px rgba(236,72,153,.18);
        }

        .btn-outline{
            color:#7c3aed;
            background:rgba(255,255,255,.82);
            border:1px solid rgba(167,139,250,.26);
        }

        .btn:hover,
        .btn-outline:hover{
            transform:translateY(-2px);
        }

        .mini-links{
            margin-top:14px;
            display:flex;
            flex-wrap:wrap;
            gap:10px;
        }

        .mini-links a{
            font-size:12px;
            font-weight:700;
            color:#8b5cf6;
            text-decoration:none;
        }

        @media (max-width:860px){
            .auth-card{
                grid-template-columns:1fr;
            }

            .auth-side.brand{
                border-left:none;
                border-bottom:1px solid rgba(236,72,153,.08);
            }
        }

        @media (max-width:520px){
            body{
                padding:14px;
            }

            .auth-side{
                padding:24px 18px;
            }

            .brand h1,
            .form-title{
                font-size:22px;
            }

            .actions{
                flex-direction:column;
            }

            .btn,
            .btn-outline{
                width:100%;
            }
        }
    </style>
</head>
<body>

<div class="page-shell">
    <div class="auth-card">

        <section class="auth-side brand">
            <div class="brand-logo">
                <img src="images/logo.png" alt="شعار دربنا واحد">
            </div>

            <div class="brand-badge">استرجاع الوصول</div>
            <h1>نسيتِ كلمة المرور؟</h1>
            <p>
                لا تقلقي، هذه الصفحة تساعدك على إعادة تعيين كلمة المرور بسرعة داخل البروتوتايب.
                في النسخة النهائية يمكن تطويرها لاحقًا لتعمل عبر كود تحقق OTP أو رابط يُرسل إلى البريد الإلكتروني.
            </p>
        </section>

        <section class="auth-side">
            <?php if ($step === 'identify'): ?>
                <h2 class="form-title">التحقق من الحساب</h2>
                <p class="form-subtitle">
                    أدخلي البريد الإلكتروني أو رقم الجوال المرتبط بالحساب، ثم سنسمح لك بتعيين كلمة مرور جديدة.
                </p>
            <?php else: ?>
                <h2 class="form-title">تعيين كلمة مرور جديدة</h2>
                <p class="form-subtitle">
                    الحساب الذي تم العثور عليه:
                    <strong><?= fp_h($displayName); ?></strong>
                </p>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="flash error"><?= fp_h($error); ?></div>
            <?php endif; ?>

            <?php if ($success !== ''): ?>
                <div class="flash success"><?= fp_h($success); ?></div>
            <?php endif; ?>

            <?php if ($step === 'identify'): ?>
                <div class="helper-box">
                    يمكنك استخدام:
                    <strong>البريد الإلكتروني</strong>
                    أو
                    <strong>رقم الجوال</strong>
                    بحسب البيانات المسجلة في جدول المستخدمين.
                </div>

                <form method="post">
                    <input type="hidden" name="action" value="identify_user">

                    <div class="field">
                        <label for="identifier">البريد الإلكتروني أو رقم الجوال</label>
                        <input
                            id="identifier"
                            name="identifier"
                            type="text"
                            placeholder="مثال: user@email.com أو 05xxxxxxxx"
                            value="<?= fp_h($identifier); ?>"
                        >
                    </div>

                    <div class="actions">
                        <button type="submit" class="btn">متابعة</button>
                        <a class="btn-outline" href="<?= fp_h($loginLink); ?>">العودة لتسجيل الدخول</a>
                    </div>
                </form>
            <?php else: ?>
                <div class="helper-box">
                    تم التحقق من الحساب باستخدام:
                    <strong><?= fp_h($displayIdentifier); ?></strong>
                </div>

                <form method="post">
                    <input type="hidden" name="action" value="reset_password">

                    <div class="field">
                        <label for="new_password">كلمة المرور الجديدة</label>
                        <input
                            id="new_password"
                            name="new_password"
                            type="password"
                            placeholder="أدخلي كلمة المرور الجديدة"
                        >
                    </div>

                    <div class="field">
                        <label for="confirm_password">تأكيد كلمة المرور</label>
                        <input
                            id="confirm_password"
                            name="confirm_password"
                            type="password"
                            placeholder="أعيدي إدخال كلمة المرور"
                        >
                    </div>

                    <div class="actions">
                        <button type="submit" class="btn">حفظ كلمة المرور</button>
                        <a class="btn-outline" href="?restart=1">البدء من جديد</a>
                    </div>
                </form>
            <?php endif; ?>

            <div class="mini-links">
                <a href="<?= fp_h($loginLink); ?>">تسجيل الدخول</a>
            </div>
        </section>

    </div>
</div>

</body>
</html>
