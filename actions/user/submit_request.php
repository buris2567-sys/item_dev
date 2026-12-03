<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/request_mail_helper.php';

// ตรวจสอบว่าล็อกอินแล้วหรือไม่
if (!isset($_SESSION['user_id'])) {
    $_SESSION['error'] = 'กรุณาเข้าสู่ระบบก่อนทำรายการ';
    header("Location: ../../login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_id    = $_SESSION['user_id'];
    $use_date   = trim($_POST['use_date'] ?? '');
    $event_type = trim($_POST['event_type'] ?? '');
    $event_name = trim($_POST['event_name'] ?? '');
    $location   = trim($_POST['location'] ?? '');
    $purpose    = trim($_POST['purpose'] ?? '');
    $user_note  = trim($_POST['user_note'] ?? '');

    // 1. รับข้อมูลตะกร้าที่ส่งมาจาก JS
    $item_ids = $_POST['item_id'] ?? [];
    $qtys     = $_POST['qty'] ?? [];

    if (empty($item_ids)) {
        $_SESSION['error'] = "ไม่มีรายการสิ่งของในตะกร้า";
        header("Location: ../../index.php?page=create_request");
        exit;
    }

    // --- ส่วนที่ 1: บันทึกคำขอเบิกลงฐานข้อมูล ---
    try {
        $pdo->beginTransaction();

        // สร้าง Request No แบบรันอัตโนมัติ (เช่น REQ-2612-0001)
        $yearMonth = date('ym');
        $prefix    = "REQ-{$yearMonth}-";

        $stmtId = $pdo->prepare("SELECT request_no FROM requests WHERE request_no LIKE ? ORDER BY request_no DESC LIMIT 1");
        $stmtId->execute([$prefix . '%']);
        $lastNo = $stmtId->fetchColumn();

        if ($lastNo) {
            $lastNumber = (int)substr($lastNo, -4);
            $newNumber  = str_pad($lastNumber + 1, 4, '0', STR_PAD_LEFT);
        } else {
            $newNumber = '0001';
        }
        $request_no = $prefix . $newNumber; // สร้างเลขคำขอใหม่

        // บันทึกหัวใบเบิก
        $stmtReq = $pdo->prepare("
            INSERT INTO requests (request_no, user_id, use_date, event_type, event_name, location, purpose, user_note, status) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'รออนุมัติ')
        ");
        $stmtReq->execute([$request_no, $user_id, $use_date, $event_type, $event_name, $location, $purpose, $user_note]);

        // เก็บรหัสใบเบิกที่เพิ่งสร้างใหม่
        $new_request_id = $pdo->lastInsertId();

        // วนลูปบันทึกรายการสิ่งของลงตาราง request_items
        $stmtInsert = $pdo->prepare("INSERT INTO request_items (request_id, item_id, requested_qty) VALUES (?, ?, ?)");

        for ($i = 0; $i < count($item_ids); $i++) {
            $i_id  = $item_ids[$i] ?? '';
            $i_qty = (int)($qtys[$i] ?? 0);

            if (!empty($i_id) && $i_qty > 0) {
                $stmtInsert->execute([$new_request_id, $i_id, $i_qty]);
            }
        }

        $pdo->commit();

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        die("<div style='color:red; padding: 20px; font-size: 20px;'><b>Database Error:</b> " . htmlspecialchars($e->getMessage()) . "<br><br><a href='../../index.php?page=create_request'>กลับไปหน้าสร้างคำขอ</a></div>");
    }

    // --- ส่วนที่ 2: ส่งอีเมลแจ้งเตือนคำขอใหม่ ($isUpdate = false) ---
    $sentCount = function_exists('notifyAdminsOnRequest')
        ? notifyAdminsOnRequest($pdo, (int)$new_request_id, false)
        : 0;

    $safeReqNo = htmlspecialchars($request_no, ENT_QUOTES, 'UTF-8');
    $mailNote  = $sentCount > 0 ? ' และส่งอีเมลแจ้งผู้ดูแลระบบเรียบร้อยแล้ว' : '';

    // ส่งเข้าตัวแปรแจ้งเตือนส่วนกลางของ index.php
    $_SESSION['alert'] = [
        'type'    => 'success',
        'icon'    => 'bi-check-circle-fill',
        'title'   => 'ส่งคำขอเบิกสิ่งพิมพ์และของที่ระลึกสำเร็จ',
        'message' => "สร้างคำขอเลขที่ <b>{$safeReqNo}</b> เรียบร้อยแล้ว{$mailNote}"
    ];

    header("Location: ../../index.php?page=my_requests");
    exit;

} else {
    header("Location: ../../index.php?page=create_request");
    exit;
}