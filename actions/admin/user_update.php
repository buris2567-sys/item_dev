<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../config/db.php';

if (!isset($_SESSION['user_id']) || !isAdmin()) {
    $_SESSION['error'] = 'เฉพาะผู้ดูแลระบบเท่านั้น';
    header('Location: ../../index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../../index.php?page=request_register');
    exit;
}

$targetUserId = (int)($_POST['user_id'] ?? 0);
$redirectUrl  = $targetUserId > 0
    ? "../../index.php?page=request_view_user&id={$targetUserId}"
    : "../../index.php?page=request_register";

function backWithEditAlert(string $url, string $message): void
{
    $_SESSION['alert'] = [
        'type'    => 'warning',
        'icon'    => 'bi-exclamation-triangle-fill',
        'title'   => 'ไม่สามารถบันทึกข้อมูลได้',
        'message' => htmlspecialchars($message, ENT_QUOTES, 'UTF-8')
    ];
    header("Location: {$url}");
    exit;
}

if ($targetUserId <= 0 || !hash_equals($_SESSION['admin_user_token'] ?? '', $_POST['csrf_token'] ?? '')) {
    backWithEditAlert($redirectUrl, 'เซสชันหมดอายุหรือไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง');
}

// ดึงข้อมูลผู้ใช้เดิม
$stmtTarget = $pdo->prepare('SELECT * FROM users WHERE user_id = ? LIMIT 1');
$stmtTarget->execute([$targetUserId]);
$currentUserData = $stmtTarget->fetch(PDO::FETCH_ASSOC);

if (!$currentUserData) {
    backWithEditAlert('../../index.php?page=request_register', 'ไม่พบข้อมูลผู้ใช้งานในระบบ');
}

if (!isSuperAdmin() && strcasecmp((string)($currentUserData['role'] ?? ''), 'SuperAdmin') === 0) {
    backWithEditAlert($redirectUrl, 'คุณไม่มีสิทธิ์แก้ไขข้อมูลของ SuperAdmin');
}

$fullName         = trim((string)($_POST['full_name'] ?? ''));
$username         = trim((string)($_POST['username'] ?? ''));
$email            = trim((string)($_POST['email'] ?? ''));
$phoneNumber      = trim((string)($_POST['phone_number'] ?? ''));
$position         = trim((string)($_POST['position'] ?? ''));
$departmentId     = trim((string)($_POST['department_id'] ?? ''));
$subDepartmentId  = trim((string)($_POST['sub_department_id'] ?? ''));
$employmentTypeId = trim((string)($_POST['employment_type_id'] ?? ''));

$newPassword     = (string)($_POST['new_password'] ?? '');
$confirmPassword = (string)($_POST['confirm_password'] ?? '');

if (in_array('', [$fullName, $username, $email, $phoneNumber, $position, $departmentId, $subDepartmentId, $employmentTypeId], true)) {
    backWithEditAlert($redirectUrl, 'กรุณากรอกข้อมูลที่จำเป็นให้ครบทุกช่อง');
}

if (mb_strlen($fullName) > 100 || mb_strlen($username) > 50 || mb_strlen($email) > 150 || mb_strlen($phoneNumber) > 20 || mb_strlen($position) > 100) {
    backWithEditAlert($redirectUrl, 'ข้อมูลบางช่องมีความยาวเกินกำหนด');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    backWithEditAlert($redirectUrl, 'รูปแบบอีเมลไม่ถูกต้อง');
}

if (!ctype_digit($departmentId) || !ctype_digit($subDepartmentId) || !ctype_digit($employmentTypeId)) {
    backWithEditAlert($redirectUrl, 'ข้อมูลหน่วยงานหรือประเภทบุคลากรไม่ถูกต้อง');
}

// ตรวจสอบรหัสผ่านใหม่ (เฉพาะกรณีมีการกรอก)
$isPasswordChanged = ($newPassword !== '' || $confirmPassword !== '');
if ($isPasswordChanged) {
    if (strlen($newPassword) < 8) {
        backWithEditAlert($redirectUrl, 'รหัสผ่านใหม่ต้องมีอย่างน้อย 8 ตัวอักษร');
    }
    if ($newPassword !== $confirmPassword) {
        backWithEditAlert($redirectUrl, 'ยืนยันรหัสผ่านใหม่ทั้ง 2 ช่องไม่ตรงกัน');
    }
}

try {
    // เช็ค Username ซ้ำกับคนอื่น
    $stmtChk = $pdo->prepare('SELECT user_id FROM users WHERE username = ? AND user_id != ? LIMIT 1');
    $stmtChk->execute([$username, $targetUserId]);
    if ($stmtChk->fetch()) {
        backWithEditAlert($redirectUrl, 'ชื่อผู้ใช้งาน (Username) นี้มีผู้อื่นใช้งานแล้ว');
    }

    // เช็ค Email ซ้ำกับคนอื่น
    $stmtChk = $pdo->prepare('SELECT user_id FROM users WHERE email = ? AND user_id != ? LIMIT 1');
    $stmtChk->execute([$email, $targetUserId]);
    if ($stmtChk->fetch()) {
        backWithEditAlert($redirectUrl, 'อีเมลนี้มีผู้อื่นใช้งานแล้ว');
    }

    // เช็คความสัมพันธ์ของ กอง และ กลุ่ม
    $stmtSub = $pdo->prepare('SELECT 1 FROM sub_departments WHERE sub_department_id = ? AND department_id = ? LIMIT 1');
    $stmtSub->execute([(int)$subDepartmentId, (int)$departmentId]);
    if (!$stmtSub->fetchColumn()) {
        backWithEditAlert($redirectUrl, 'กลุ่ม/ฝ่ายที่เลือกไม่ได้สังกัดอยู่ในกองที่เลือก');
    }

    // เช็คประเภทบุคลากร
    $stmtEmp = $pdo->prepare('SELECT 1 FROM employment_types WHERE employment_type_id = ? LIMIT 1');
    $stmtEmp->execute([(int)$employmentTypeId]);
    if (!$stmtEmp->fetchColumn()) {
        backWithEditAlert($redirectUrl, 'ประเภทบุคลากรไม่ถูกต้อง');
    }

    // อัปเดตฐานข้อมูล
    if ($isPasswordChanged) {
        $stmtUpd = $pdo->prepare('
            UPDATE users
            SET full_name = ?, username = ?, email = ?, phone_number = ?, position = ?,
                department_id = ?, sub_department_id = ?, employment_type_id = ?, password = ?
            WHERE user_id = ?
        ');
        $stmtUpd->execute([
            $fullName,
            $username,
            $email,
            $phoneNumber,
            $position,
            (int)$departmentId,
            (int)$subDepartmentId,
            (int)$employmentTypeId,
            password_hash($newPassword, PASSWORD_DEFAULT),
            $targetUserId
        ]);
    } else {
        $stmtUpd = $pdo->prepare('
            UPDATE users
            SET full_name = ?, username = ?, email = ?, phone_number = ?, position = ?,
                department_id = ?, sub_department_id = ?, employment_type_id = ?
            WHERE user_id = ?
        ');
        $stmtUpd->execute([
            $fullName,
            $username,
            $email,
            $phoneNumber,
            $position,
            (int)$departmentId,
            (int)$subDepartmentId,
            (int)$employmentTypeId,
            $targetUserId
        ]);
    }

    // ถ้าแอดมินแก้ข้อมูลบัญชีของตัวเอง ให้อัปเดตชื่อใน Session ให้ตรงกันด้วย
    if ((int)$_SESSION['user_id'] === $targetUserId) {
        $_SESSION['full_name'] = $fullName;
        $_SESSION['username']  = $username;
    }

} catch (PDOException $e) {
    error_log('Admin Update User Error: ' . $e->getMessage());
    backWithEditAlert($redirectUrl, 'เกิดข้อผิดพลาดในการบันทึกฐานข้อมูล กรุณาลองใหม่อีกครั้ง');
}

$pwdText = $isPasswordChanged ? ' (พร้อมตั้งรหัสผ่านใหม่)' : '';

$_SESSION['alert'] = [
    'type'    => 'success',
    'icon'    => 'bi-check-circle-fill',
    'title'   => 'แก้ไขข้อมูลผู้ใช้งานเรียบร้อยแล้ว',
    'message' => 'อัปเดตข้อมูลของคุณ <b>' . htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') . "</b>{$pwdText} เรียบร้อยแล้ว"
];

header("Location: {$redirectUrl}");
exit;