<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once '../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!empty($username) && !empty($password)) {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = :username LIMIT 1");
        $stmt->execute([':username' => $username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            if ((int)$user['approve_user'] === 0) {
                $_SESSION['error'] = 'บัญชีของคุณกำลังอยู่ระหว่างรอการอนุมัติ';
                header("Location: ../login.php");
                exit;
            } elseif ((int)$user['approve_user'] === 2) {
                $_SESSION['error'] = 'บัญชีของคุณถูกปฏิเสธหรือระงับการเข้าใช้งาน';
                header("Location: ../login.php");
                exit;
            }

            session_regenerate_id(true);

            $_SESSION['user_id']       = $user['user_id'];
            $_SESSION['full_name']     = $user['full_name'];
            $_SESSION['role']          = $user['role'];
            $_SESSION['department_id'] = $user['department_id'];
            $_SESSION['last_activity'] = time();

            // หากคลิกลิงก์มาจากอีเมล ให้พากลับไปยังหน้านั้นทันทีหลังล็อกอิน
            $redirectQuery = $_SESSION['redirect_query'] ?? '';
            unset($_SESSION['redirect_query']);
            $targetUrl = '../index.php' . (!empty($redirectQuery) ? '?' . $redirectQuery : '');

            header("Location: " . $targetUrl);
            exit;
        } else {
            $_SESSION['error'] = 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง';
        }
    } else {
        $_SESSION['error'] = 'กรุณากรอกข้อมูลให้ครบถ้วน';
    }
}

header("Location: ../login.php");
exit;