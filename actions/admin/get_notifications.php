<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../config/db.php';

header('Content-Type: application/json; charset=UTF-8');

if (!isset($_SESSION['user_id']) || !isAdmin()) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

try {
    // 1. นับจำนวนผู้ใช้งานใหม่ที่รออนุมัติ (approve_user = 0)
    $stmtUser = $pdo->query("SELECT COUNT(*) FROM users WHERE approve_user = 0");
    $userCount = (int)$stmtUser->fetchColumn();

    // 2. นับจำนวนคำขอเบิกที่รออนุมัติ
    $stmtReqCount = $pdo->query("SELECT COUNT(*) FROM requests WHERE status IN ('รออนุมัติ', 'Pending')");
    $reqCount = (int)$stmtReqCount->fetchColumn();

    // 3. ดึงรายการคำขอเบิกล่าสุด 5 รายการ (เผื่อใช้กับกระดิ่งแจ้งเตือน)
    $stmtItems = $pdo->query("
        SELECT request_id, request_no, use_date
        FROM requests
        WHERE status IN ('รออนุมัติ', 'Pending')
        ORDER BY request_date DESC
        LIMIT 5
    ");
    $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'status'     => 'success',
        'user_count' => $userCount,
        'req_count'  => $reqCount,
        'count'      => $userCount + $reqCount,
        'items'      => $items
    ]);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => 'DB Error']);
}