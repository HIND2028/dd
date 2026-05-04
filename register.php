<?php
session_start();
include 'db_connect.php';

if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}

$error = '';
$success = '';

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $role = trim($_POST['role'] ?? 'passenger');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if ($full_name === '' || $email === '' || $phone === '' || $password === '' || $confirm_password === '') {
        $error = 'من فضلك كمّلي كل الحقول';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'البريد الإلكتروني غير صحيح';
    } elseif (!in_array($role, ['driver', 'passenger'])) {
        $error = 'نوع الحساب غير صحيح';
    } elseif (strlen($password) < 6) {
        $error = 'كلمة المرور لازم تكون 6 أحرف على الأقل';
    } elseif ($password !== $confirm_password) {
        $error = 'كلمتا المرور غير متطابقتين';
    } else {
        $check = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $check->bind_param("s", $email);
        $check->execute();
        $result = $check->get_result();

        if ($result->num_rows > 0) {
            $error = 'هذا البريد مسجل بالفعل';
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO users (full_name, email, phone, password, role) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssss", $full_name, $email, $phone, $hashed_password, $role);

            if ($stmt->execute()) {
                $success = 'تم إنشاء الحساب بنجاح';
                $_POST = [];
            } else {
                $error = 'حدث خطأ أثناء إنشاء الحساب';
            }

            $stmt->close();
        }

        $check->close();
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إنشاء حساب جديد - دربنا واحد</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap">
    <style>
        :root{
            --pink:#ec4899;
            --pink-soft:#fdf2f8;
            --pink-border:#f8d6e7;
            --purple:#8b5cf6;
            --text:#475569;
            --title:#334155;
            --white:rgba(255,255,255,.72);
            --shadow:0 14px 40px rgba(236,72,153,.10);
        }

        *{box-sizing:border-box}
        html,body{margin:0;padding:0}
        body{
            font-family:"Cairo",sans-serif;
            min-height:100vh;
            background:
                radial-gradient(circle at top left, rgba(244,114,182,.14), transparent 34%),
                radial-gradient(circle at top right, rgba(196,181,253,.18), transparent 34%),
                linear-gradient(180deg, #fffafb 0%, #fffefe 100%);
            display:flex;
            align-items:center;
            justify-content:center;
            padding:24px 14px;
            color:var(--text);
            overflow-x:hidden;
        }

        .page-wrap{
            width:100%;
            display:flex;
            align-items:center;
            justify-content:center;
            position:relative;
        }

        .form-card{
            width:410px;
            max-width:92vw;
            padding:20px 18px 18px;
            border-radius:24px;
            background:var(--white);
            border:1px solid rgba(255,255,255,.65);
            backdrop-filter:blur(14px);
            -webkit-backdrop-filter:blur(14px);
            box-shadow:var(--shadow);
            position:relative;
        }

        .form-card::before{
            content:"";
            position:absolute;
            top:0;
            right:12px;
            left:12px;
            height:4px;
            border-radius:999px;
            background:linear-gradient(90deg,#ff4db8,#d946ef,#8b5cf6);
        }

        .badge{
            width:max-content;
            margin:0 auto 10px;
            padding:5px 12px;
            border-radius:999px;
            font-size:11px;
            font-weight:700;
            color:#c026d3;
            background:linear-gradient(180deg, rgba(253,242,248,.95), rgba(245,243,255,.95));
            border:1px solid #f3d4e7;
        }

        .title{
            margin:0 0 18px;
            text-align:center;
            font-size:18px;
            font-weight:800;
            color:var(--title);
        }

        .alert{
            margin-bottom:12px;
            padding:10px 12px;
            border-radius:14px;
            font-size:12px;
            font-weight:700;
            text-align:center;
        }

        .alert.error{
            background:#fff1f2;
            color:#9f1239;
            border:1px solid #fecdd3;
        }

        .alert.success{
            background:#ecfdf5;
            color:#065f46;
            border:1px solid #a7f3d0;
        }

        .form-group{
            margin-bottom:12px;
        }

        .label{
            display:block;
            margin:0 0 6px;
            font-size:14px;
            font-weight:800;
            color:var(--text);
        }

        .input{
            width:100%;
            height:42px;
            border-radius:14px;
            border:1px solid #f2e7ec;
            background:rgba(255,250,252,.96);
            padding:0 14px;
            font-family:"Cairo",sans-serif;
            font-size:13px;
            color:#334155;
            outline:none;
            transition:.2s ease;
        }

        .input::placeholder{
            color:#a1a1aa;
        }

        .input:focus{
            border-color:#f472b6;
            background:#fff;
            box-shadow:0 0 0 4px rgba(244,114,182,.12);
        }

        .role-title{
            display:block;
            margin:0 0 6px;
            font-size:14px;
            font-weight:800;
            color:var(--text);
        }

        .role-switch{
            display:grid;
            grid-template-columns:1fr 1fr;
            gap:8px;
        }

        .role-switch input{
            display:none;
        }

        .role-option{
            height:42px;
            border-radius:14px;
            display:flex;
            align-items:center;
            justify-content:center;
            gap:6px;
            font-size:14px;
            font-weight:800;
            color:#64748b;
            background:rgba(255,255,255,.92);
            border:1px solid #f1e4ea;
            cursor:pointer;
            transition:.2s ease;
            user-select:none;
        }

        #role_passenger:checked + label,
        #role_driver:checked + label{
            background:linear-gradient(180deg,#fde6f3 0%, #fce7f3 100%);
            color:#c026d3;
            border-color:#f9a8d4;
            box-shadow:0 6px 16px rgba(244,114,182,.12);
        }

        .submit-btn{
            width:100%;
            height:46px;
            border:none;
            border-radius:16px;
            margin-top:6px;
            font-family:"Cairo",sans-serif;
            font-size:16px;
            font-weight:800;
            color:#fff;
            cursor:pointer;
            background:linear-gradient(90deg,#8b5cf6 0%, #d946ef 50%, #ec4899 100%);
            box-shadow:0 12px 24px rgba(217,70,239,.18);
        }

        .bottom-link{
            margin-top:12px;
            text-align:center;
            font-size:13px;
            color:#7c8698;
        }

        .bottom-link a{
            color:#c026d3;
            font-weight:800;
            text-decoration:none;
        }

        @media (max-width:480px){
            .form-card{
                width:100%;
                max-width:100%;
                border-radius:22px;
                padding:18px 14px 16px;
            }
        }
    </style>
</head>
<body>
    <div class="page-wrap">
        <div class="form-card">
            <div class="badge">انضمي معنا ✨</div>
            <h1 class="title">إنشاء حساب جديد</h1>

            <?php if ($error !== ''): ?>
                <div class="alert error"><?php echo h($error); ?></div>
            <?php endif; ?>

            <?php if ($success !== ''): ?>
                <div class="alert success">
                    <?php echo h($success); ?> -
                    <a href="login.php" style="color:#065f46;font-weight:800;">تسجيل الدخول</a>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="form-group">
                    <label class="label">الاسم الكامل</label>
                    <input
                        type="text"
                        name="full_name"
                        class="input"
                        placeholder="منال محمد"
                        value="<?php echo h($_POST['full_name'] ?? ''); ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label class="label">البريد الإلكتروني</label>
                    <input
                        type="email"
                        name="email"
                        class="input"
                        placeholder="441000124@stu.ut.edu.sa"
                        value="<?php echo h($_POST['email'] ?? ''); ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label class="label">رقم الجوال</label>
                    <input
                        type="text"
                        name="phone"
                        class="input"
                        placeholder="05xxxxxxxx"
                        value="<?php echo h($_POST['phone'] ?? ''); ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <span class="role-title">نوع الحساب</span>
                    <div class="role-switch">
                        <div>
                            <input
                                type="radio"
                                id="role_driver"
                                name="role"
                                value="driver"
                                <?php echo (($_POST['role'] ?? '') === 'driver') ? 'checked' : ''; ?>
                            >
                            <label class="role-option" for="role_driver">سائق 🚗</label>
                        </div>

                        <div>
                            <input
                                type="radio"
                                id="role_passenger"
                                name="role"
                                value="passenger"
                                <?php echo (!isset($_POST['role']) || ($_POST['role'] ?? '') === 'passenger') ? 'checked' : ''; ?>
                            >
                            <label class="role-option" for="role_passenger">راكب 🧍</label>
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label class="label">كلمة المرور</label>
                    <input
                        type="password"
                        name="password"
                        class="input"
                        placeholder="••••••••"
                        required
                    >
                </div>

                <div class="form-group">
                    <label class="label">تأكيد كلمة المرور</label>
                    <input
                        type="password"
                        name="confirm_password"
                        class="input"
                        placeholder="••••••••"
                        required
                    >
                </div>

                <button type="submit" class="submit-btn">إنشاء الحساب</button>

                <div class="bottom-link">
                    عندك حساب؟ <a href="login.php">تسجيل الدخول</a>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
