<?php
session_start();
include 'db_connect.php';

if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = 'أدخلي البريد وكلمة المرور';
    } else {
        $stmt = $conn->prepare("SELECT id, full_name, email, phone, password, role FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['phone'] = $user['phone'];
            $_SESSION['role'] = $user['role'];
            header("Location: dashboard.php");
            exit();
        } else {
            $error = 'البريد أو كلمة المرور غير صحيحة';
        }
    }
}

function h($v){
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تسجيل الدخول - دربنا واحد</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap">
    <style>
        :root{
            --pink:#ec4899;
            --purple:#7c3aed;
            --ink:#253245;
            --muted:#7b8190;
            --shadow:0 18px 45px rgba(31,41,55,.09);
        }

        *{box-sizing:border-box}
        html,body{margin:0;padding:0}

        body{
            font-family:"Cairo",sans-serif;
            min-height:100vh;
            overflow:hidden;
            color:var(--ink);
            background:#fcf8fc;
        }

        .page-login{
            position:relative;
            min-height:100vh;
            display:flex;
            align-items:center;
            justify-content:center;
            padding:24px 34px;
            overflow:hidden;
            background:
                linear-gradient(rgba(255,255,255,.68), rgba(255,255,255,.68)),
                radial-gradient(circle at 20% 20%, rgba(236,72,153,.08), transparent 24%),
                radial-gradient(circle at 80% 75%, rgba(124,58,237,.07), transparent 22%),
                #fcfbfe;
        }

        .login-video{
            position:absolute;
            inset:0;
            width:100%;
            height:100%;
            object-fit:cover;
            object-position:center center;
            opacity:.10;
            filter:blur(1.2px) saturate(.88);
            z-index:0;
        }

        .login-shell{
            position:relative;
            z-index:2;
            width:min(1240px,96%);
            display:grid;
            grid-template-columns:320px 385px;
            justify-content:space-between;
            align-items:center;
            gap:54px;
            direction:ltr;
        }

        .left-stack,
        .login-card{
            direction:rtl;
        }

        .left-stack{
            width:320px;
            display:flex;
            flex-direction:column;
            gap:14px;
        }

        .soft-card,
        .login-card{
            border-radius:22px;
            backdrop-filter:blur(10px);
            -webkit-backdrop-filter:blur(10px);
            box-shadow:var(--shadow);
        }

        .soft-card{
            width:100%;
            min-height:160px;
            padding:18px 16px;
            text-align:center;
            background:linear-gradient(
                180deg,
                rgba(255,255,255,.24) 0%,
                rgba(253,242,248,.20) 55%,
                rgba(245,243,255,.17) 100%
            );
            border:1px solid rgba(236,72,153,.10);
        }

        .login-card{
            position:relative;
            width:100%;
            max-width:385px;
            padding:20px 22px 16px;
            background:linear-gradient(
                180deg,
                rgba(255,255,255,.76) 0%,
                rgba(255,247,252,.84) 100%
            );
            border:1px solid rgba(236,72,153,.10);
            margin-right:0;
        }

        .login-card::before{
            content:"";
            position:absolute;
            top:0;
            right:0;
            left:0;
            height:4px;
            border-radius:22px 22px 0 0;
            background:linear-gradient(90deg,var(--purple),var(--pink));
        }

        .mini-logo{
            width:38px;
            height:38px;
            margin:0 auto 8px;
            border-radius:50%;
            display:flex;
            align-items:center;
            justify-content:center;
            background:rgba(255,255,255,.40);
            border:1px solid rgba(124,58,237,.10);
            color:#6b7280;
            font-size:9px;
            font-weight:800;
            line-height:1.1;
        }

        .soft-card h3{
            margin:0 0 7px;
            font-size:16px;
            font-weight:800;
            color:#243447;
        }

        .soft-card p{
            margin:0;
            font-size:12.5px;
            line-height:1.9;
            color:#667085;
        }

        .contact-pills{
            margin-top:10px;
            display:flex;
            flex-wrap:wrap;
            gap:8px;
            justify-content:center;
        }

        .pill{
            display:inline-flex;
            align-items:center;
            justify-content:center;
            min-width:36px;
            padding:6px 12px;
            border-radius:999px;
            background:rgba(255,255,255,.58);
            border:1px solid rgba(168,85,247,.16);
            color:#7c3aed;
            font-size:12px;
            font-weight:700;
        }

        .login-title{
            margin:2px 0 0;
            font-size:26px;
            line-height:1.1;
            font-weight:800;
            color:#243447;
        }

        .login-sub{
            margin:2px 0 12px;
            color:#8b95a7;
            font-size:12.5px;
        }

        .form-group{
            margin-bottom:10px;
        }

        .form-label{
            display:block;
            margin-bottom:6px;
            font-size:14px;
            font-weight:800;
            color:#2f3543;
        }

        .form-control{
            width:100%;
            border:none;
            outline:none;
            border-radius:13px;
            padding:11px 13px;
            background:linear-gradient(
                180deg,
                rgba(236,242,255,.92) 0%,
                rgba(232,240,255,.96) 100%
            );
            color:#374151;
            font-family:"Cairo",sans-serif;
            font-size:13px;
            box-shadow:inset 0 0 0 1px rgba(124,58,237,.05);
        }

        .form-control:focus{
            background:#f7f3ff;
            box-shadow:
                0 0 0 3px rgba(124,58,237,.08),
                inset 0 0 0 1px rgba(124,58,237,.12);
        }

        .forgot{
            display:block;
            width:fit-content;
            margin:6px 0 12px auto;
            color:#7c3aed;
            font-size:12.5px;
            font-weight:700;
            text-decoration:none;
        }

        .btn-login{
            width:100%;
            border:none;
            cursor:pointer;
            border-radius:14px;
            padding:12px 16px;
            font-family:"Cairo",sans-serif;
            font-size:16px;
            font-weight:800;
            color:#fff;
            background:linear-gradient(90deg,var(--purple),var(--pink));
            box-shadow:0 14px 24px rgba(168,85,247,.14);
        }

        .create-row{
            margin-top:8px;
            text-align:center;
            color:#7f8796;
            font-size:12.5px;
        }

        .create-row a{
            color:#7c3aed;
            font-weight:800;
            text-decoration:none;
        }

        .alert{
            margin-bottom:12px;
            padding:10px 12px;
            border-radius:12px;
            font-size:13px;
            font-weight:700;
        }

        .alert-error{
            background:#fff1f2;
            color:#9f1239;
            border:1px solid #fecdd3;
        }

        @media (max-width: 980px){
            body{overflow:auto}

            .login-shell{
                grid-template-columns:1fr;
                width:min(560px,96%);
                gap:16px;
            }

            .left-stack{
                order:2;
                width:100%;
            }

            .login-card{
                order:1;
                max-width:100%;
            }
        }
        /* تنسيق حاوية الشعار الجديد */
.main-logo-wrapper {
    width: 100%;
    display: flex;
    justify-content: center;
    margin-bottom: 3px;
}

/* تنسيق الصورة لتظهر بشكل احترافي */
.login-brand-img {
    max-width: 80px; /* يتحكم في حجم الشعار */
    height:73px;
    border-radius:5px; /* حواف ناعمة تتناسب مع كروت الصفحة */
    /* اختيار اختياري: إضافة ظل خفيف جداً خلف الشعار */
    filter: drop-shadow(0 4px 8px rgba(0,0,0,0.05));
    background: #fff; /* لضمان وضوح الشعار إذا كانت الخلفية ملونة */
    padding: 2px;
}

/* تعديل بسيط لضمان تمركز العناصر داخل الكرت */
.soft-card {
    display: flex;
    flex-direction: column;
    align-items: center;
}
    </style>
</head>
<body>
<div class="page-login">
    <video class="login-video" autoplay muted loop playsinline>
        <source src="videos/login-bg.mp4" type="video/mp4">
    </video>

    <div class="login-shell">
        <div class="left-stack">
            <div class="soft-card">
                <div class="main-logo-wrapper">
               <img src="images\logo.png" alt="دربنا واحد" class="login-brand-img">
                </div>
                <h3>من نحن</h3>
                <p>
                    دربنا واحد منصة جامعية تساهم في تسهيل مشاركة الرحلات اليومية
                    بطريقة آمنة ومنظمة، وتساهم في تقليل الازدحام وتسهيل التنقل.
                </p>
            </div>

            <div class="soft-card">
                <h3>التواصل</h3>
                <p>
                    يسعدنا استقبال استفساراتكم وملاحظاتكم عبر وسائل التواصل التالية
                </p>
                <div class="contact-pills">
                    <span class="pill">البريد الإلكتروني</span>
                    <span class="pill">إنستقرام</span>
                    <span class="pill">X</span>
                    <span class="pill">واتساب</span>
                </div>
            </div>
        </div>

        <div class="login-card">
            <h1 class="login-title">تسجيل الدخول</h1>
            <div class="login-sub">أدخلي بياناتك للوصول إلى لوحة التحكم</div>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?php echo h($error); ?></div>
            <?php endif; ?>

            <form method="POST">
                <div class="form-group">
                    <label class="form-label">البريد الجامعي</label>
                    <input type="email" name="email" class="form-control" placeholder="stu.ut.edu.sa@441000129" required>
                </div>

                <div class="form-group">
                    <label class="form-label">كلمة المرور</label>
                    <input type="password" name="password" class="form-control" placeholder="••••••••" required>
                </div>

                <a   href="forgot_password.php" class="forgot">نسيت كلمة المرور؟</a>

                <button type="submit" class="btn-login">دخول</button>
            </form>

            <div class="create-row">
                ليس لديك حساب؟ <a href="register.php">إنشاء حساب</a>
            </div>
        </div>
    </div>
</div>
</body>
</html>
