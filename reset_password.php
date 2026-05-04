<?php
session_start();
include 'db_connect.php';

$error = '';
$success = '';
$step = $_SESSION['reset_step'] ?? 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (isset($_POST['request_code_btn'])) {
        $email = trim($_POST['email'] ?? '');

        if ($email === '') {
            $error = 'يرجى إدخال البريد الإلكتروني.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'يرجى إدخال بريد إلكتروني صحيح.';
        } else {
            $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result ? $result->fetch_assoc() : null;
            $stmt->close();

            if (!$user) {
                $error = 'هذا البريد غير مسجل في النظام.';
            } else {
                $code = strval(rand(100000, 999999));

                $_SESSION['reset_step'] = 2;
                $_SESSION['reset_email'] = $email;
                $_SESSION['reset_code'] = $code;

                $step = 2;
                $success = 'تم إنشاء رمز التحقق بنجاح. رمز التحقق المؤقت هو: ' . $code;
            }
        }
    }

    if (isset($_POST['save_new_password_btn'])) {
        $email = trim($_POST['email'] ?? '');
        $code = trim($_POST['code'] ?? '');
        $new_password = $_POST['new_password'] ?? '';

        if ($email === '' || $code === '' || $new_password === '') {
            $error = 'يرجى تعبئة جميع الحقول.';
            $step = 2;
        } elseif (!isset($_SESSION['reset_email'], $_SESSION['reset_code'])) {
            $error = 'انتهت الجلسة، يرجى طلب رمز جديد.';
            $step = 1;
        } elseif ($email !== $_SESSION['reset_email'] || $code !== $_SESSION['reset_code']) {
            $error = 'البريد أو رمز التحقق غير صحيح.';
            $step = 2;
        } elseif (strlen($new_password) < 6) {
            $error = 'كلمة المرور يجب أن تكون 6 أحرف على الأقل.';
            $step = 2;
        } else {
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET password = ? WHERE email = ?");
            $stmt->bind_param("ss", $hashed_password, $email);

            if ($stmt->execute()) {
                unset($_SESSION['reset_step'], $_SESSION['reset_email'], $_SESSION['reset_code']);
                header("Location: login.php?reset=1");
                exit();
            } else {
                $error = 'حدث خطأ أثناء تحديث كلمة المرور.';
                $step = 2;
            }

            $stmt->close();
        }
    }
}

$session_email = $_SESSION['reset_email'] ?? '';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إعادة تعيين كلمة المرور - دربنا واحد</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="style.css?v=20">

    <style>
        body{
            min-height:100vh;
            display:flex;
            align-items:center;
            justify-content:center;
            padding:20px;
            background:
                radial-gradient(circle at 12% 18%, rgba(236,72,153,0.12), transparent 24%),
                radial-gradient(circle at 88% 12%, rgba(217,70,239,0.08), transparent 26%),
                linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
        }

        .reset-box{
            width:100%;
            max-width:430px;
            background:#fff;
            border:1px solid #EAEAF5;
            border-radius:28px;
            padding:24px 22px 20px;
            box-shadow:0 18px 45px rgba(15,23,42,.08);
        }

        .reset-head{
            text-align:center;
            margin-bottom:18px;
        }

        .reset-head h1{
            margin:0 0 6px;
            font-size:1.35rem;
            color:#425466;
        }

        .reset-head p{
            margin:0;
            color:#64748B;
            line-height:1.9;
            font-size:.92rem;
            font-weight:600;
        }

        .reset-form{
            display:flex;
            flex-direction:column;
            gap:12px;
        }

        .reset-links{
            text-align:center;
            margin-top:14px;
            font-size:.9rem;
            color:#64748B;
            font-weight:600;
        }

        .reset-links a{
            font-weight:800;
        }
    </style>
</head>
<body>

<div class="reset-box">
    <div class="reset-head">
        <h1>إعادة تعيين كلمة المرور</h1>
        <p>أدخلي بريدك الإلكتروني ثم استخدمي رمز التحقق لتعيين كلمة مرور جديدة.</p>
    </div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if ($success !== ''): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
    <?php endif; ?>

    <?php if ($step == 1): ?>
        <form method="POST" class="reset-form">
            <div class="form-group">
                <label class="form-label" for="email">البريد الإلكتروني</label>
                <input type="email" name="email" id="email" class="form-control" placeholder="example@mail.com" required>
            </div>

            <button type="submit" name="request_code_btn" class="btn btn-primary">إرسال رمز التحقق</button>
        </form>
    <?php else: ?>
        <form method="POST" class="reset-form">
            <div class="form-group">
                <label class="form-label" for="email">البريد الإلكتروني</label>
                <input type="email" name="email" id="email" class="form-control" value="<?php echo htmlspecialchars($session_email); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="code">رمز التحقق</label>
                <input type="text" name="code" id="code" class="form-control" maxlength="6" placeholder="أدخلي الرمز" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="new_password">كلمة المرور الجديدة</label>
                <input type="password" name="new_password" id="new_password" class="form-control" placeholder="أدخلي كلمة المرور الجديدة" required>
            </div>

            <button type="submit" name="save_new_password_btn" class="btn btn-primary">حفظ كلمة المرور الجديدة</button>
        </form>
    <?php endif; ?>

    <div class="reset-links">
        <a href="login.php">العودة إلى تسجيل الدخول</a>
    </div>
</div>

</body>
</html>
