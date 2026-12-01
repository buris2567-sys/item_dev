<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/mailer.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'Admin') {
    die("Access Denied");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $approve_user_id = (int)($_POST['user_id'] ?? 0);
    $action =$_POST['action'] ?? '';

    if ($approve_user_id <= 0 || !in_array($action, ['approve', 'reject'], true)) {
        die("เกิดข้อผิดพลาด: ข้อมูลคำร้องไม่ถูกต้อง");
    }

    try {
        $stmtUser =$pdo->prepare("SELECT user_id, username, email, full_name FROM users WHERE user_id = ? LIMIT 1");
        $stmtUser->execute([$approve_user_id]);
        $userData =$stmtUser->fetch(PDO::FETCH_ASSOC);

        if (!$userData) {
            throw new Exception("ไม่พบข้อมูลผู้ใช้งานในระบบ");
        }

        $is_approved = ($action === 'approve');
        $newStatus   =$is_approved ? 1 : 2;

        $stmt =$pdo->prepare("UPDATE users SET approve_user = ? WHERE user_id = ?");
        $stmt->execute([$newStatus,$approve_user_id]);

    } catch (Exception $e) {
        die("Database Error: " . htmlspecialchars($e->getMessage()));
    }

    // --- ส่งอีเมลแจ้งผลการพิจารณาให้ผู้ลงทะเบียน ---
    $is_sent = false;
    $to = trim($userData['email'] ?? '');

    $protocol = (!empty($_SERVER['HTTPS']) &&$_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host     =$_SERVER['HTTP_HOST'] ?? 'newitem.oap.go.th';
    $basePath = rtrim(dirname(dirname(dirname($_SERVER['SCRIPT_NAME']))), '/\\');
    $loginUrl = "{$protocol}://{$host}{$basePath}/login.php";

    $safeName     = htmlspecialchars($userData['full_name'] ?? '-');
    $safeUsername = htmlspecialchars($userData['username'] ?? '-');

    if (!empty($to)) {
        if ($is_approved) {$subject = "แจ้งผลการอนุมัติบัญชีผู้ใช้งาน - ระบบเบิกสิ่งพิมพ์และของที่ระลึก";
            $body = "
            <div style='font-family: Tahoma, Arial, sans-serif; background:#f4f6f8; padding:24px;'>
                <div style='max-width:600px; margin:0 auto; background:#ffffff; border-radius:12px; overflow:hidden; border:1px solid #e5e7eb;'>
                    <div style='background:#198754; color:#ffffff; padding:16px 24px;'>
                        <h3 style='margin:0; font-size:18px;'>บัญชีผู้ใช้งานได้รับการอนุมัติแล้ว</h3>
                    </div>
                    <div style='padding:24px; color:#333; line-height:1.6;'>
                        <p style='margin-top:0;'>สวัสดีคุณ <b>{$safeName}</b>,</p>
                        <p>บัญชีผู้ใช้งาน (Username: <b>{$safeUsername}</b>) ของคุณได้รับการ <b style='color:#198754;'>อนุมัติ</b> ให้เข้าใช้งานระบบเบิกสิ่งพิมพ์และของที่ระลึกเรียบร้อยแล้ว</p>
                        <div style='margin:24px 0; text-align:center;'>
                            <a href='{$loginUrl}' style='padding:12px 24px; background-color:#111827; color:#ffffff; text-decoration:none; font-weight:bold; border-radius:8px; display:inline-block;'>
                                เข้าสู่ระบบใช้งานทันที
                            </a>
                        </div>
                        <hr style='border:0; border-top:1px solid #eee; margin:20px 0;'>
                        <p style='margin-bottom:0; font-size:13px; color:#666;'>ระบบบริหารจัดการสิ่งพิมพ์และของที่ระลึก (OAP)</p>
                    </div>
                </div>
            </div>";
        } else {
            $subject = "แจ้งผลการลงทะเบียนบัญชีผู้ใช้ - ระบบเบิกสิ่งพิมพ์และของที่ระลึก";
            $body = "
            <div style='font-family: Tahoma, Arial, sans-serif; background:#f4f6f8; padding:24px;'>
                <div style='max-width:600px; margin:0 auto; background:#ffffff; border-radius:12px; overflow:hidden; border:1px solid #e5e7eb;'>
                    <div style='background:#dc3545; color:#ffffff; padding:16px 24px;'>
                        <h3 style='margin:0; font-size:18px;'>แจ้งผลการพิจารณาบัญชีผู้ใช้งาน</h3>
                    </div>
                    <div style='padding:24px; color:#333; line-height:1.6;'>
                        <p style='margin-top:0;'>สวัสดีคุณ <b>{$safeName}</b>,</p>
                        <p>ขออภัย บัญชีผู้ใช้งานของคุณ <b style='color:#dc3545;'>ไม่ได้รับการอนุมัติ</b> ให้เข้าใช้งานระบบในขณะนี้ หากมีข้อสงสัยกรุณาติดต่อผู้ดูแลระบบ</p>
                        <hr style='border:0; border-top:1px solid #eee; margin:20px 0;'>
                        <p style='margin-bottom:0; font-size:13px; color:#666;'>ระบบบริหารจัดการสิ่งพิมพ์และของที่ระลึก (OAP)</p>
                    </div>
                </div>
            </div>";
        }

        try {
            $is_sent = sendEmailSystem($to, $subject,$body);
        } catch (Throwable $mailEx) {$is_sent = false;
        }
    }

    // --- ตั้งค่าแถบแจ้งเตือนสีเขียวเพื่อนำไปแสดงในหน้าตาราง request_register ---
    $actionLabel =$is_approved ? 'อนุมัติผู้ใช้งาน' : 'ปฏิเสธคำขอผู้ใช้งาน';
    $emailLabel  = htmlspecialchars($to ?: 'ไม่ระบุอีเมล');

    if ($is_sent) {$_SESSION['alert'] = [
            'type'    => 'success',
            'icon'    => 'bi-envelope-check-fill',
            'title'   => "{$actionLabel}และส่งอีเมลแจ้งเตือนสำเร็จ",
            'message' => "อัปเดตสถานะของ <b>{$safeName}</b> และส่งอีเมลแจ้งผลไปที่ <b>{$emailLabel}</b> เรียบร้อยแล้ว"
        ];
    } else {
        $_SESSION['alert'] = [
            'type'    => 'warning',
            'icon'    => 'bi-exclamation-triangle-fill',
            'title'   => "{$actionLabel}เรียบร้อยแล้ว (แต่ส่งอีเมลไม่สำเร็จ)",
            'message' => "บันทึกสถานะของ <b>{$safeName}</b> แล้ว แต่ไม่สามารถส่งอีเมลไปยัง <b>{$emailLabel}</b> ได้"
        ];
    }

    header("Location: ../../index.php?page=request_register");
    exit;
}