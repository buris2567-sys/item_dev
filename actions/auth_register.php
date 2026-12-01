<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/mailer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../register.php');
    exit;
}

$fields = ['full_name', 'username', 'email', 'phone_number', 'position', 'department_id', 'sub_department_id', 'employment_type_id'];
$old = [];
foreach ($fields as $field) {
    $old[$field] = trim((string) ($_POST[$field] ?? ''));
}
$_SESSION['register_old'] = $old;

function backWithRegisterError(string $message): void {
    $_SESSION['register_error'] = $message;
    header('Location: ../register.php');
    exit;
}

if (!hash_equals($_SESSION['form_token'] ?? '', $_POST['form_token'] ?? '')) {
    backWithRegisterError('ไม่สามารถส่งแบบฟอร์มได้ กรุณาลองใหม่อีกครั้ง');
}

$password = $_POST['password'] ?? '';
$confirmPassword = $_POST['confirm_password'] ?? '';
if (in_array('', $old, true) || $password === '' || $confirmPassword === '') {
    backWithRegisterError('กรุณากรอกข้อมูลที่จำเป็นให้ครบถ้วน');
}
if (mb_strlen($old['full_name']) > 100 || mb_strlen($old['username']) > 50 || mb_strlen($old['email']) > 150 || mb_strlen($old['phone_number']) > 20 || mb_strlen($old['position']) > 100) {
    backWithRegisterError('ข้อมูลบางรายการมีความยาวเกินกำหนด');
}
if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
    backWithRegisterError('รูปแบบอีเมลไม่ถูกต้อง');
}
if (strlen($password) < 8) {
    backWithRegisterError('รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร');
}
if ($password !== $confirmPassword) {
    backWithRegisterError('ยืนยันรหัสผ่านไม่ตรงกัน');
}
if (!ctype_digit($old['department_id']) || !ctype_digit($old['sub_department_id']) || !ctype_digit($old['employment_type_id'])) {
    backWithRegisterError('ข้อมูลหน่วยงานไม่ถูกต้อง');
}

try {
    $stmt = $pdo->prepare('SELECT user_id FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$old['username']]);
    if ($stmt->fetch()) {
        backWithRegisterError('ชื่อผู้ใช้งานนี้ถูกใช้แล้ว');
    }

    $stmt = $pdo->prepare('SELECT user_id FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$old['email']]);
    if ($stmt->fetch()) {
        backWithRegisterError('อีเมลนี้ถูกใช้แล้ว');
    }

    $stmt = $pdo->prepare('SELECT sub_department_id, sub_department_name FROM sub_departments WHERE sub_department_id = ? AND department_id = ?');
    $stmt->execute([(int) $old['sub_department_id'], (int) $old['department_id']]);
    $subDeptRow = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$subDeptRow) {
        backWithRegisterError('กลุ่มที่เลือกไม่อยู่ในกองที่เลือก');
    }

    $stmt = $pdo->prepare('SELECT employment_type_id, type_name FROM employment_types WHERE employment_type_id = ?');
    $stmt->execute([(int) $old['employment_type_id']]);
    $empTypeRow = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$empTypeRow) {
        backWithRegisterError('ประเภทบุคลากรไม่ถูกต้อง');
    }

    $stmtDept = $pdo->prepare('SELECT department_name FROM departments WHERE department_id = ?');
    $stmtDept->execute([(int) $old['department_id']]);
    $deptName = $stmtDept->fetchColumn() ?: '-';

    $stmt = $pdo->prepare('
        INSERT INTO users (username, password, full_name, email, department_id, sub_department_id, employment_type_id, phone_number, position, role, approve_user, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "User", 0, NOW())
    ');
    $stmt->execute([
        $old['username'],
        password_hash($password, PASSWORD_DEFAULT),
        $old['full_name'],
        $old['email'],
        (int) $old['department_id'],
        (int) $old['sub_department_id'],
        (int) $old['employment_type_id'],
        $old['phone_number'],
        $old['position']
    ]);

    $newUserId = $pdo->lastInsertId();

} catch (PDOException $exception) {
    backWithRegisterError('ไม่สามารถลงทะเบียนได้ในขณะนี้ กรุณาลองใหม่อีกครั้ง');
}

// --- ส่งอีเมลแจ้งเตือนผู้ดูแลระบบ (Admin) พร้อมลิงก์กดไปหน้าอนุมัติ ---
try {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host     = $_SERVER['HTTP_HOST'] ?? 'newitem.oap.go.th';
    $basePath = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\');
    $baseUrl  = "{$protocol}://{$host}{$basePath}";

    $approveDetailUrl = "{$baseUrl}/index.php?page=request_view_user&id=" . urlencode((string)$newUserId);
    $approveListUrl   = "{$baseUrl}/index.php?page=request_register";

    $esc = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $regTimeThai = date('d/m/') . (date('Y') + 543) . ' เวลา ' . date('H:i') . ' น.';

    $adminSubject = "[รออนุมัติบัญชีใหม่] คุณ{$old['full_name']} ลงทะเบียนเข้าใช้งานระบบ";
    $adminBody = "
    <div style='font-family: Tahoma, Arial, sans-serif; background-color: #f4f6f8; padding: 24px;'>
        <div style='max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; border: 1px solid #e5e7eb;'>
            <div style='background: #f59e0b; color: #111827; padding: 16px 24px;'>
                <h3 style='margin: 0; font-size: 18px;'>🔔 แจ้งเตือนผู้ลงทะเบียนใช้งานระบบใหม่</h3>
            </div>
            <div style='padding: 24px; color: #374151; line-height: 1.6;'>
                <p style='margin-top: 0;'>เรียน ผู้ดูแลระบบ,</p>
                <p>มีบุคลากรลงทะเบียนสร้างบัญชีใหม่และกำลังรอการอนุมัติเข้าใช้งาน รายละเอียดดังนี้:</p>
                <table style='width: 100%; border-collapse: collapse; margin: 16px 0; font-size: 14px;'>
                    <tr><td style='padding: 8px 12px; background: #f9fafb; border: 1px solid #e5e7eb; width: 35%; font-weight: bold;'>ชื่อ-นามสกุล</td><td style='padding: 8px 12px; border: 1px solid #e5e7eb;'>{$esc($old['full_name'])}</td></tr>
                    <tr><td style='padding: 8px 12px; background: #f9fafb; border: 1px solid #e5e7eb; font-weight: bold;'>ชื่อผู้ใช้งาน</td><td style='padding: 8px 12px; border: 1px solid #e5e7eb;'>{$esc($old['username'])}</td></tr>
                    <tr><td style='padding: 8px 12px; background: #f9fafb; border: 1px solid #e5e7eb; font-weight: bold;'>ประเภทบุคลากร</td><td style='padding: 8px 12px; border: 1px solid #e5e7eb;'>{$esc($empTypeRow['type_name'])}</td></tr>
                    <tr><td style='padding: 8px 12px; background: #f9fafb; border: 1px solid #e5e7eb; font-weight: bold;'>ตำแหน่ง</td><td style='padding: 8px 12px; border: 1px solid #e5e7eb;'>{$esc($old['position'])}</td></tr>
                    <tr><td style='padding: 8px 12px; background: #f9fafb; border: 1px solid #e5e7eb; font-weight: bold;'>กอง / กลุ่ม</td><td style='padding: 8px 12px; border: 1px solid #e5e7eb;'>{$esc($deptName)} / {$esc($subDeptRow['sub_department_name'])}</td></tr>
                    <tr><td style='padding: 8px 12px; background: #f9fafb; border: 1px solid #e5e7eb; font-weight: bold;'>เบอร์ติดต่อ / อีเมล</td><td style='padding: 8px 12px; border: 1px solid #e5e7eb;'>{$esc($old['phone_number'])} | {$esc($old['email'])}</td></tr>
                    <tr><td style='padding: 8px 12px; background: #f9fafb; border: 1px solid #e5e7eb; font-weight: bold;'>วันที่ลงทะเบียน</td><td style='padding: 8px 12px; border: 1px solid #e5e7eb;'>{$regTimeThai}</td></tr>
                </table>
                <div style='text-align: center; margin: 26px 0 16px;'>
                    <a href='{$approveDetailUrl}' style='display: inline-block; background-color: #111827; color: #ffffff; text-decoration: none; font-weight: bold; padding: 12px 22px; border-radius: 8px; margin: 4px;'>ตรวจสอบและอนุมัติผู้ใช้นี้</a>
                    <a href='{$approveListUrl}' style='display: inline-block; background-color: #f3f4f6; color: #374151; text-decoration: none; font-weight: bold; padding: 12px 18px; border-radius: 8px; border: 1px solid #d1d5db; margin: 4px;'>ดูรายการรออนุมัติทั้งหมด</a>
                </div>
                <p style='font-size: 12px; color: #6b7280; border-top: 1px solid #eee; padding-top: 12px; margin-bottom: 0;'>
                    หากปุ่มกดไม่ได้ สามารถเปิดลิงก์นี้โดยตรง:<br>
                    <a href='{$approveDetailUrl}' style='color: #b45309;'>{$approveDetailUrl}</a>
                </p>
            </div>
        </div>
    </div>";

    $stmtAdmins = $pdo->query("SELECT email FROM users WHERE role IN ('Admin', 'SuperAdmin') AND approve_user = 1 AND email IS NOT NULL AND email != ''");
    $adminEmails = $stmtAdmins->fetchAll(PDO::FETCH_COLUMN);

    foreach ($adminEmails as $adminEmail) {
        sendEmailSystem($adminEmail, $adminSubject, $adminBody);
    }
} catch (Throwable $mailErr) {
    error_log('Register Admin Notify Error: ' . $mailErr->getMessage());
}

unset($_SESSION['register_old'], $_SESSION['form_token']);
$_SESSION['success'] = 'ลงทะเบียนสำเร็จ ระบบจะส่งอีเมลยืนยันการสมัครให้คุณภายใน 24 ชั่วโมง หากไม่ได้รับอีเมล กรุณาติดต่อผู้ดูแลระบบ';
header('Location: ../login.php');
exit;
