<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/mailer.php';
require_once __DIR__ . '/../../includes/export_helper.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'Admin') {
    die("<div style='color:red; padding: 20px;'><b>Access Denied:</b> คุณไม่มีสิทธิ์เข้าถึงหน้านี้ หรือ Session หมดอายุ กรุณาเข้าสู่ระบบใหม่ <a href='../../login.php'>คลิกที่นี่</a></div>");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $request_id    = trim($_POST['request_id'] ?? '');
    $action        = $_POST['action'] ?? '';
    $admin_comment = trim($_POST['admin_comment'] ?? '');
    $admin_id      = $_SESSION['user_id'];
    $approved_qty  = $_POST['approved_qty'] ?? [];

    if (empty($request_id) || !in_array($action, ['approve', 'cancel'], true)) {
        die("เกิดข้อผิดพลาด: ข้อมูลคำร้องไม่ถูกต้อง");
    }

    try {
        $pdo->beginTransaction();

        $stmtCheck = $pdo->prepare("SELECT status FROM requests WHERE request_id = ? FOR UPDATE");
        $stmtCheck->execute([$request_id]);
        $currentStatus = $stmtCheck->fetchColumn();

        if ($currentStatus === false) {
            throw new Exception("ไม่พบข้อมูลคำร้องในระบบ");
        }

        if ($action === 'cancel') {
            if ($currentStatus === 'ยกเลิก') {
                throw new Exception("คำร้องนี้ถูกยกเลิกไปแล้ว");
            }

            if ($currentStatus === 'อนุมัติ' || $currentStatus === 'อนุมัติบางส่วน') {
                $stmtGetItems = $pdo->prepare("SELECT item_id, approved_qty FROM request_items WHERE request_id = ?");
                $stmtGetItems->execute([$request_id]);
                $itemsToReturn = $stmtGetItems->fetchAll();

                foreach ($itemsToReturn as $item) {
                    if ($item['approved_qty'] > 0) {
                        $pdo->prepare("UPDATE items SET current_stock = current_stock + ? WHERE id = ?")
                            ->execute([$item['approved_qty'], $item['item_id']]);

                        $stmtStock = $pdo->prepare("SELECT current_stock FROM items WHERE id = ?");
                        $stmtStock->execute([$item['item_id']]);
                        $new_stock = $stmtStock->fetchColumn();

                        $pdo->prepare("
                            INSERT INTO inventory_transactions 
                            (item_id, transaction_type, quantity, previous_stock, current_stock, request_id, remark, created_by, created_at)
                            VALUES (?, 'ยกเลิกคำร้อง', ?, ?, ?, ?, 'คืนสต็อกจากการยกเลิกคำขอ', ?, NOW())
                        ")->execute([
                            $item['item_id'],
                            $item['approved_qty'],
                            $new_stock - $item['approved_qty'],
                            $new_stock,
                            $request_id,
                            $admin_id
                        ]);
                    }
                }
            }

            $pdo->prepare("UPDATE request_items SET approved_qty = 0, item_status = 'ยกเลิก' WHERE request_id = ?")->execute([$request_id]);
            $stmtUpdateReq = $pdo->prepare("UPDATE requests SET status = 'ยกเลิก', admin_comment = ?, approved_by = ?, approved_at = NOW(), is_read_user = 0 WHERE request_id = ?");
            $stmtUpdateReq->execute([$admin_comment, $admin_id, $request_id]);

        } elseif ($action === 'approve') {
            if ($currentStatus !== 'รออนุมัติ' && $currentStatus !== 'รอดำเนินการ') {
                throw new Exception("คำร้องนี้ได้รับการพิจารณาไปแล้ว (สถานะปัจจุบัน: {$currentStatus})");
            }

            $all_full = true;
            $all_zero = true;

            foreach ($approved_qty as $req_item_id => $qty) {
                $qty = max(0, (int)$qty);

                $stmtItem = $pdo->prepare("SELECT item_id, requested_qty FROM request_items WHERE request_item_id = ?");
                $stmtItem->execute([$req_item_id]);
                $reqItem = $stmtItem->fetch();

                if ($reqItem) {
                    if ($qty > 0) $all_zero = false;
                    if ($qty < $reqItem['requested_qty']) $all_full = false;

                    $itemStatus = 'อนุมัติบางส่วน';
                    if ($qty === 0) $itemStatus = 'ไม่อนุมัติ';
                    elseif ($qty === (int)$reqItem['requested_qty']) $itemStatus = 'อนุมัติเต็ม';

                    $pdo->prepare("UPDATE request_items SET approved_qty = ?, item_status = ? WHERE request_item_id = ?")
                        ->execute([$qty, $itemStatus, $req_item_id]);

                    if ($qty > 0) {
                        $stmtInfo = $pdo->prepare("SELECT current_stock FROM items WHERE id = ?");
                        $stmtInfo->execute([$reqItem['item_id']]);
                        $prev_stock = $stmtInfo->fetchColumn();

                        $new_stock = $prev_stock - $qty;
                        if ($new_stock < 0) {
                            throw new Exception("สต็อกไม่เพียงพอ (ไอเทม: {$reqItem['item_id']} มีเหลือ $prev_stock แต่อยากให้ $qty)");
                        }

                        $pdo->prepare("UPDATE items SET current_stock = ? WHERE id = ?")
                            ->execute([$new_stock, $reqItem['item_id']]);

                        $pdo->prepare("
                            INSERT INTO inventory_transactions 
                            (item_id, transaction_type, quantity, previous_stock, current_stock, request_id, remark, created_by, created_at)
                            VALUES (?, 'ถอนจากคำร้อง', ?, ?, ?, ?, 'จ่ายออกตามคำขอเบิก', ?, NOW())
                        ")->execute([
                            $reqItem['item_id'],
                            -$qty,
                            $prev_stock,
                            $new_stock,
                            $request_id,
                            $admin_id
                        ]);
                    }
                }
            }

            $final_status = 'อนุมัติบางส่วน';
            if ($all_zero) $final_status = 'ไม่อนุมัติ';
            elseif ($all_full) $final_status = 'อนุมัติ';

            $stmtUpdateReq = $pdo->prepare("UPDATE requests SET status = ?, admin_comment = ?, approved_by = ?, approved_at = NOW(), is_read_user = 0 WHERE request_id = ?");
            $stmtUpdateReq->execute([$final_status, $admin_comment, $admin_id, $request_id]);
        }

        $pdo->commit();

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        die("<div style='color:red; padding: 20px; font-size: 20px;'><b>Database Error:</b> " . htmlspecialchars($e->getMessage()) . "<br><br><a href='javascript:history.back()'>ย้อนกลับ</a></div>");
    }

    // --- ส่งอีเมลแจ้งผู้เบิกพร้อมแนบไฟล์ PDF และ Excel ---
    $stmtReq = $pdo->prepare("
        SELECT r.request_no, r.status, u.email, u.full_name 
        FROM requests r 
        JOIN users u ON r.user_id = u.user_id 
        WHERE r.request_id = ?
    ");
    $stmtReq->execute([$request_id]);
    $reqData = $stmtReq->fetch();

    $is_sent = false;
    $to = $reqData['email'] ?? '';
    $attachments = [];

    // 1. สร้างไฟล์ PDF และ Excel อัตโนมัติเมื่อพิจารณาคำร้อง
    if ($action === 'approve') {
        try {
            $autoFiles = buildRequestFilesForMail($pdo, $request_id);
            if ($autoFiles) {
                $attachments = array_merge($attachments, $autoFiles);
            }
        } catch (Throwable $ex) {
            error_log('Auto PDF/Excel Attachment Error: ' . $ex->getMessage());
        }
    }

    // 2. รองรับไฟล์แนบเพิ่มเติมกรณี Admin อัปโหลดจากหน้าฟอร์ม (ถ้ามี)
    if (!empty($_FILES['extra_files']['name'][0])) {
        $allowedExts = ['pdf', 'xls', 'xlsx'];
        foreach ($_FILES['extra_files']['name'] as $idx => $origName) {
            if ($_FILES['extra_files']['error'][$idx] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                if (in_array($ext, $allowedExts, true)) {
                    $attachments[] = [
                        'path' => $_FILES['extra_files']['tmp_name'][$idx],
                        'name' => basename($origName)
                    ];
                }
            }
        }
    }

    if ($reqData && !empty($to)) {
        $safeName    = htmlspecialchars($reqData['full_name']);
        $safeReqNo   = htmlspecialchars($reqData['request_no']);
        $safeComment = !empty($admin_comment) ? nl2br(htmlspecialchars($admin_comment)) : "-";

        if ($action === 'cancel') {
            $subject = "แจ้งผล: คำร้องถูกยกเลิก (ใบเบิก {$reqData['request_no']})";
            $badgeBg = '#fee2e2';
            $badgeColor = '#dc3545';
            $statusLabel = 'ถูกยกเลิก';
        } else {
            $subject = "แจ้งผล: {$reqData['status']}ใบเบิก {$reqData['request_no']} - ระบบเบิกสิ่งพิมพ์และของที่ระลึก";
            $isReject = ($reqData['status'] === 'ไม่อนุมัติ');
            $badgeBg = $isReject ? '#fee2e2' : '#d1fae5';
            $badgeColor = $isReject ? '#dc3545' : '#0f5132';
            $statusLabel = htmlspecialchars($reqData['status']);
        }

        $attachBanner = !empty($attachments)
            ? "<p style='background:#f8f9fa; border:1px solid #e9ecef; padding:10px 14px; border-radius:8px; font-size:14px;'>📎 <b>เอกสารแนบ:</b> แนบไฟล์ใบเบิก (PDF) และสรุปรายการ (Excel) มาพร้อมอีเมลฉบับนี้แล้ว</p>"
            : "";

        $body = "
            <div style='font-family: Tahoma, Arial, sans-serif; background:#f4f6f8; padding:24px;'>
                <div style='max-width:600px; margin:0 auto; background:#ffffff; border-radius:12px; overflow:hidden; border:1px solid #e5e7eb;'>
                    <div style='background:#b45309; color:#ffffff; padding:16px 24px;'>
                        <h3 style='margin:0; font-size:18px;'>แจ้งผลการพิจารณาคำร้องขอเบิก</h3>
                    </div>
                    <div style='padding:24px; color:#333; line-height:1.6;'>
                        <p style='margin-top:0;'>สวัสดีคุณ <b>{$safeName}</b>,</p>
                        <p>ระบบขอแจ้งผลการพิจารณาคำร้องขอเบิกสิ่งพิมพ์และของที่ระลึก หมายเลข <b>{$safeReqNo}</b></p>
                        <p>สถานะปัจจุบัน: <span style='background:{$badgeBg}; color:{$badgeColor}; padding:4px 12px; border-radius:99px; font-weight:bold;'>{$statusLabel}</span></p>
                        <p><b>หมายเหตุจากผู้ดูแลระบบ:</b><br>{$safeComment}</p>
                        {$attachBanner}
                        <hr style='border:0; border-top:1px solid #eee; margin:20px 0;'>
                        <p style='margin-bottom:0; font-size:14px; color:#666;'>ขอบคุณครับ<br>ระบบเบิกสิ่งพิมพ์และของที่ระลึก (OAP)</p>
                    </div>
                </div>
            </div>
        ";

        try {
            $is_sent = sendEmailSystem($to, $subject, $body, $attachments);
        } catch (Throwable $mailEx) {
            $is_sent = false;
        }
    }

    $reqNoLabel = htmlspecialchars($reqData['request_no'] ?? $request_id);
    $emailLabel = htmlspecialchars($to);
    $attachText = !empty($attachments) ? ' พร้อมไฟล์แนบ PDF/Excel' : '';

    if ($is_sent) {
        $_SESSION['alert'] = [
            'type'    => 'success',
            'icon'    => 'bi-envelope-check-fill',
            'title'   => 'ดำเนินการและส่งอีเมลสำเร็จ',
            'message' => "อัปเดตใบเบิก <b>{$reqNoLabel}</b> และส่งอีเมล{$attachText}ไปที่ <b>{$emailLabel}</b> เรียบร้อยแล้ว",
            'link'    => "index.php?page=request_view&id=" . urlencode($request_id)
        ];
    } else {
        $_SESSION['alert'] = [
            'type'    => 'warning',
            'icon'    => 'bi-exclamation-triangle-fill',
            'title'   => 'บันทึกสถานะเรียบร้อยแล้ว (แต่ส่งอีเมลไม่สำเร็จ)',
            'message' => "อัปเดตใบเบิก <b>{$reqNoLabel}</b> ลงระบบแล้ว แต่ไม่สามารถส่งอีเมลไปยัง <b>" . ($emailLabel ?: 'ผู้เบิก') . "</b> ได้",
            'link'    => "index.php?page=request_view&id=" . urlencode($request_id)
        ];
    }

    $_SESSION['success'] = $_SESSION['alert']['title'];

    // เด้งกลับไปหน้าตารางคำร้องเพื่อให้ Admin ไล่อนุมัติรายการถัดไปได้ต่อเนื่อง
    header("Location: ../../index.php?page=request_list");
    exit;
}