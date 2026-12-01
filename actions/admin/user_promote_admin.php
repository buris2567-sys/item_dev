<?php
session_start();

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/mailer.php';

$redirect = static function (int $userId): void {
    header('Location: ../../index.php?page=request_view_user&id=' . $userId);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_SESSION['user_id']) || !isSuperAdmin()) {
    http_response_code(403);
    exit('Access Denied');
}

$userId = (int) ($_POST['user_id'] ?? 0);
$token = (string) ($_POST['csrf_token'] ?? '');
$sessionToken = (string) ($_SESSION['promote_admin_token'] ?? '');

if ($userId <= 0 || $sessionToken === '' || !hash_equals($sessionToken, $token)) {
    $_SESSION['alert'] = [
        'type' => 'warning',
        'icon' => 'bi-shield-exclamation',
        'title' => 'ไม่สามารถแต่งตั้งสิทธิ์ได้',
        'message' => 'ข้อมูลยืนยันไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง',
    ];
    $redirect($userId);
}
unset($_SESSION['promote_admin_token']);

try {
    $stmt = $pdo->prepare('SELECT user_id, username, full_name, email, role FROM users WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || strtolower((string) $user['role']) !== 'user') {
        throw new RuntimeException('ไม่พบผู้ใช้ หรือผู้ใช้นี้มีสิทธิ์ผู้ดูแลระบบอยู่แล้ว');
    }

    $update = $pdo->prepare("UPDATE users SET role = 'Admin' WHERE user_id = ? AND role = 'User'");
    $update->execute([$userId]);

    if ($update->rowCount() !== 1) {
        throw new RuntimeException('ไม่สามารถอัปเดตสิทธิ์ผู้ใช้ได้');
    }
} catch (Throwable $exception) {
    $_SESSION['alert'] = [
        'type' => 'warning',
        'icon' => 'bi-exclamation-triangle-fill',
        'title' => 'ไม่สามารถแต่งตั้งเป็น Admin ได้',
        'message' => htmlspecialchars($exception->getMessage(), ENT_QUOTES, 'UTF-8'),
    ];
    $redirect($userId);
}

$name = htmlspecialchars((string) ($user['full_name'] ?: $user['username']), ENT_QUOTES, 'UTF-8');
$email = trim((string) ($user['email'] ?? ''));
$emailSent = false;

if ($email !== '') {
    $subject = 'แจ้งการแต่งตั้งสิทธิ์ผู้ดูแลระบบ';
    $body = "
        <div style='font-family:Tahoma,Arial,sans-serif;background:#f4f6f8;padding:24px;'>
            <div style='max-width:600px;margin:0 auto;background:#fff;border:1px solid #e5e7eb;border-radius:12px;overflow:hidden;'>
                <div style='background:#0d6efd;color:#fff;padding:16px 24px;'><h3 style='margin:0;font-size:18px;'>ได้รับการแต่งตั้งเป็นผู้ดูแลระบบ</h3></div>
                <div style='padding:24px;color:#333;line-height:1.6;'>
                    <p style='margin-top:0;'>สวัสดีคุณ <b>{$name}</b>,</p>
                    <p>บัญชีผู้ใช้งานของคุณได้รับการแต่งตั้งเป็น <b style='color:#0d6efd;'>Admin</b> สำหรับระบบเบิกสิ่งพิมพ์และของที่ระลึกแล้ว</p>
                    <p style='margin-bottom:0;'>หากคุณไม่ได้คาดหมายการเปลี่ยนแปลงนี้ กรุณาติดต่อ SuperAdmin หรือผู้ดูแลระบบทันที</p>
                </div>
            </div>
        </div>";

    try {
        $emailSent = sendEmailSystem($email, $subject, $body);
    } catch (Throwable $exception) {
        error_log('Promote Admin Mail Error: ' . $exception->getMessage());
    }
}

$safeEmail = htmlspecialchars($email ?: 'ไม่ระบุอีเมล', ENT_QUOTES, 'UTF-8');
$_SESSION['alert'] = $emailSent
    ? [
        'type' => 'success',
        'icon' => 'bi-person-check-fill',
        'title' => 'แต่งตั้งเป็น Admin สำเร็จ',
        'message' => "อัปเดตสิทธิ์ของ <b>{$name}</b> และส่งอีเมลแจ้งเตือนไปที่ <b>{$safeEmail}</b> แล้ว",
    ]
    : [
        'type' => 'warning',
        'icon' => 'bi-exclamation-triangle-fill',
        'title' => 'แต่งตั้งเป็น Admin สำเร็จ แต่ส่งอีเมลไม่สำเร็จ',
        'message' => "อัปเดตสิทธิ์ของ <b>{$name}</b> แล้ว แต่ไม่สามารถส่งอีเมลไปที่ <b>{$safeEmail}</b> ได้",
    ];

$redirect($userId);
