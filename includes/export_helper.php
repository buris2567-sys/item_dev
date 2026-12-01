<?php
// ไฟล์สร้างใหม่: includes/export_helper.php
require_once __DIR__ . '/../vendor/autoload.php';

function buildRequestFilesForMail(PDO $pdo, $request_id): ?array
{
    $stmt = $pdo->prepare("
        SELECT r.*, u.full_name, u.phone_number AS user_phone
        FROM requests r
        LEFT JOIN users u ON u.user_id = r.user_id
        WHERE r.request_id = ?
    ");
    $stmt->execute([$request_id]);
    $request = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$request) {
        return null;
    }

    $itemStmt = $pdo->prepare("
        SELECT ri.requested_qty, ri.approved_qty, ri.item_status,
               i.item_code, i.name AS item_name, c.name AS category_name
        FROM request_items ri
        LEFT JOIN items i ON i.id = ri.item_id
        LEFT JOIN categories c ON c.category_id = i.category_id
        WHERE ri.request_id = ?
        ORDER BY ri.request_item_id
    ");
    $itemStmt->execute([$request_id]);
    $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

    $thaiMonths = [
        1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน',
        5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม',
        9 => 'กันยายน', 10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม'
    ];

    $reqTime = !empty($request['request_date']) ? strtotime($request['request_date']) : time();
    $reqD = date('d', $reqTime);
    $reqM = $thaiMonths[(int)date('n', $reqTime)];
    $reqY = (int)date('Y', $reqTime) + 543;

    $useTime = (!empty($request['use_date']) && strtotime($request['use_date']) !== false)
        ? strtotime($request['use_date'])
        : null;
    $useDateThai = $useTime
        ? date('d', $useTime) . ' ' . $thaiMonths[(int)date('n', $useTime)] . ' ' . ((int)date('Y', $useTime) + 543)
        : '-';

    $phone = !empty($request['phone_number']) ? $request['phone_number'] : ($request['user_phone'] ?? '-');
    $safeNo = preg_replace('/[^A-Za-z0-9_\-]/', '_', $request['request_no'] ?? (string)$request_id);
    $escape = static fn($val): string => htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');

    // ================= 1. สร้างไฟล์ PDF (mPDF) =================
    $pdfRows = '';
    foreach ($items as $item) {
        $appQty = ($item['approved_qty'] !== null && (int)$item['approved_qty'] > 0)
            ? (int)$item['approved_qty']
            : '-';
        $pdfRows .= '
        <tr>
            <td style="text-align: left;">' . $escape($item['item_name'] ?: '-') . '</td>
            <td style="text-align: center;">' . (int)$item['requested_qty'] . '</td>
            <td style="text-align: center;">' . $appQty . '</td>
        </tr>';
    }
    if (empty($items)) {
        $pdfRows = '<tr><td colspan="3" style="text-align: center;">ไม่มีรายการสิ่งของ</td></tr>';
    }

    $tempDir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . '/mpdf';
    if (!is_dir($tempDir)) {
        @mkdir($tempDir, 0775, true);
    }

    $defaultConfig = (new \Mpdf\Config\ConfigVariables())->getDefaults();
    $defaultFontConfig = (new \Mpdf\Config\FontVariables())->getDefaults();

    $mpdf = new \Mpdf\Mpdf([
        'tempDir' => $tempDir,
        'fontDir' => array_merge($defaultConfig['fontDir'], [__DIR__ . '/../assets/fonts']),
        'fontdata' => $defaultFontConfig['fontdata'] + [
            'thsarabunnew' => [
                'R'  => 'THSarabunNew.ttf',
                'B'  => 'THSarabunNew Bold.ttf',
                'I'  => 'THSarabunNew Italic.ttf',
                'BI' => 'THSarabunNew BoldItalic.ttf'
            ]
        ],
        'default_font' => 'thsarabunnew',
        'format' => 'A4',
    ]);

    $pdfHtml = '
    <style>
        body { font-family: "thsarabunnew"; font-size: 16pt; line-height: 1.25; }
        .title { text-align: center; font-size: 20pt; font-weight: bold; margin-bottom: 20px; }
        table.items-table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        table.items-table th, table.items-table td { border: 1px solid #000; padding: 5px; }
        table.items-table th { background-color: #bfbfbf; text-align: center; font-weight: bold; }
    </style>
    <div class="title">แบบฟอร์มเบิกเอกสารเผยแพร่และของที่ระลึก</div>
    <table style="width: 70%; margin: 0 auto 15px auto; border-collapse: separate; border-spacing: 0;">
        <tr>
            <td style="width: 10%; text-align: right; font-weight: bold;">วันที่</td>
            <td style="width: 15%; text-align: center; border-bottom: 1px dotted #000;">' . $reqD . '</td>
            <td style="width: 15%; text-align: right; font-weight: bold; padding-left: 10px;">เดือน</td>
            <td style="width: 30%; text-align: center; border-bottom: 1px dotted #000;">' . $reqM . '</td>
            <td style="width: 10%; text-align: right; font-weight: bold; padding-left: 10px;">พ.ศ.</td>
            <td style="width: 20%; text-align: center; border-bottom: 1px dotted #000;">' . $reqY . '</td>
        </tr>
    </table>
    <table style="width: 100%; margin-bottom: 6px;"><tr><td style="padding-left: 45px;"><b>เรียน</b> หัวหน้ากลุ่มส่งเสริมฝึกอบรมและเผยแพร่ประชาสัมพันธ์</td></tr></table>
    <table style="width: 100%; margin-bottom: 6px;"><tr><td style="width: 75px; font-weight: bold;">เลขที่คำขอ:</td><td style="border-bottom: 1px dotted #000; padding-left: 12px;">' . $escape($request['request_no']) . '</td></tr></table>
    <table style="width: 100%; margin-bottom: 6px;"><tr><td style="width: 55px; font-weight: bold;">ผู้เบิก:</td><td style="border-bottom: 1px dotted #000; padding-left: 12px;">' . $escape($request['full_name'] ?: '-') . '</td></tr></table>
    <table style="width: 100%; margin-bottom: 6px;">
        <tr>
            <td style="width: 75px; font-weight: bold;">ใช้ในวันที่</td>
            <td style="width: 250px; border-bottom: 1px dotted #000; padding-left: 12px;">' . $escape($useDateThai) . '</td>
            <td style="width: 50px; font-weight: bold; text-align: center;">โทร</td>
            <td style="border-bottom: 1px dotted #000; padding-left: 12px;">' . $escape($phone) . '</td>
        </tr>
    </table>
    <table style="width: 100%; margin-bottom: 6px;"><tr><td style="width: 105px; font-weight: bold;">ประเภทของงาน:</td><td style="border-bottom: 1px dotted #000; padding-left: 12px;">' . $escape($request['event_type'] ?: '-') . '</td></tr></table>
    <table style="width: 100%; margin-bottom: 6px;"><tr><td style="width: 205px; font-weight: bold;">ชื่องาน/โครงการ/ประชุม/สัมมนา:</td><td style="border-bottom: 1px dotted #000; padding-left: 12px;">' . $escape($request['event_name'] ?: '-') . '</td></tr></table>
    <table style="width: 100%; margin-bottom: 6px;"><tr><td style="width: 110px; font-weight: bold;">สถานที่นำไปใช้:</td><td style="border-bottom: 1px dotted #000; padding-left: 12px;">' . $escape($request['location'] ?: '-') . '</td></tr></table>
    <table style="width: 100%; margin-bottom: 12px;"><tr><td style="width: 150px; font-weight: bold;">วัตถุประสงค์เพื่อใช้ในงาน:</td><td style="border-bottom: 1px dotted #000; padding-left: 12px;">' . $escape($request['purpose'] ?: '-') . '</td></tr></table>
    <table class="items-table">
        <thead><tr><th>หนังสือทั้งหมด</th><th style="width: 15%;">คำขอ</th><th style="width: 15%;">อนุมัติ</th></tr></thead>
        <tbody>' . $pdfRows . '</tbody>
    </table>';

    $mpdf->WriteHTML($pdfHtml);
    $pdfContent = $mpdf->Output('', 'S');

    // ================= 2. สร้างไฟล์ Excel (รูปแบบเดียวกับ export_excel.php) =================
    $generatedAt = date('d/m/') . (date('Y') + 543) . ' เวลา ' . date('H:i') . ' น.';
    $excelRows = '';
    if ($items) {
        foreach ($items as $idx => $item) {
            $appText = ($item['approved_qty'] === null) ? '-' : number_format((int)$item['approved_qty']);
            $excelRows .= '<tr>
                <td class="center">' . ($idx + 1) . '</td>
                <td class="center">' . $escape($item['item_code'] ?: '-') . '</td>
                <td>' . $escape($item['item_name'] ?: 'ไม่พบรายการ') . '</td>
                <td>' . $escape($item['category_name'] ?: '-') . '</td>
                <td class="center">' . number_format((int)$item['requested_qty']) . '</td>
                <td class="center">' . $appText . '</td>
                <td class="center">' . $escape($item['item_status'] ?: '-') . '</td>
            </tr>';
        }
    } else {
        $excelRows = '<tr><td colspan="7" class="center">ไม่พบรายการสิ่งของ</td></tr>';
    }

    $excelContent = "\xEF\xBB\xBF" . '<!DOCTYPE html>
    <html lang="th">
    <head>
        <meta charset="UTF-8">
        <style>
            body, table, td, th { font-family: "TH Sarabun New", "Tahoma", sans-serif; color: #111; font-size: 14pt; }
            .title { text-align: center; font-size: 20pt; font-weight: bold; }
            .subtitle { text-align: center; font-size: 15pt; color: #555; margin-bottom: 12px; }
            .detail, .items { width: 100%; border-collapse: collapse; }
            .detail td { padding: 4px 7px; vertical-align: top; }
            .detail .label { width: 145px; font-weight: bold; }
            .detail .value { border-bottom: 1px dotted #777; }
            .section { margin: 15px 0 6px; font-size: 16pt; font-weight: bold; }
            .items th { background: #bfbfbf; border: 1px solid #000; padding: 5px 7px; text-align: center; font-weight: bold; }
            .items td { border: 1px solid #000; padding: 5px 7px; }
            .center { text-align: center; }
            .footer { margin-top: 18px; color: #555; font-size: 12pt; text-align: right; }
        </style>
    </head>
    <body>
        <div class="title">แบบฟอร์มเบิกเอกสารเผยแพร่และของที่ระลึก</div>
        <div class="subtitle">เลขที่คำขอ ' . $escape($request['request_no']) . ' (วันที่ขอ ' . $reqD . ' ' . $reqM . ' ' . $reqY . ')</div>
        <table class="detail">
            <tr><td class="label">ผู้เบิก:</td><td class="value">' . $escape($request['full_name'] ?: '-') . '</td></tr>
            <tr><td class="label">โทรศัพท์:</td><td class="value">' . $escape($phone) . '</td></tr>
            <tr><td class="label">ใช้ในวันที่:</td><td class="value">' . $escape($useDateThai) . '</td></tr>
            <tr><td class="label">ประเภทของงาน:</td><td class="value">' . $escape($request['event_type'] ?: '-') . '</td></tr>
            <tr><td class="label">ชื่องาน/โครงการ:</td><td class="value">' . $escape($request['event_name'] ?: '-') . '</td></tr>
            <tr><td class="label">สถานที่นำไปใช้:</td><td class="value">' . $escape($request['location'] ?: '-') . '</td></tr>
            <tr><td class="label">วัตถุประสงค์:</td><td class="value">' . nl2br($escape($request['purpose'] ?: '-')) . '</td></tr>
            <tr><td class="label">สถานะคำขอ:</td><td class="value">' . $escape($request['status']) . '</td></tr>
        </table>
        <div class="section">รายการสิ่งของที่ขอเบิก</div>
        <table class="items">
            <thead><tr><th>ลำดับ</th><th>รหัสพัสดุ</th><th>รายการสิ่งของ</th><th>หมวดหมู่</th><th>จำนวนที่ขอ</th><th>จำนวนอนุมัติ</th><th>ผลพิจารณา</th></tr></thead>
            <tbody>' . $excelRows . '</tbody>
        </table>
        <div class="footer">ข้อมูล ณ วันที่ ' . $escape($generatedAt) . '</div>
    </body>
    </html>';

    return [
        [
            'content' => $pdfContent,
            'name'    => "Request_{$safeNo}.pdf",
            'mime'    => 'application/pdf'
        ],
        [
            'content' => $excelContent,
            'name'    => "Request_{$safeNo}.xls",
            'mime'    => 'application/vnd.ms-excel'
        ]
    ];
}