<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php';

// 1. ตรวจสอบการล็อกอินและสิทธิ์การใช้งาน
if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    exit('Access Denied: กรุณาเข้าสู่ระบบก่อนดาวน์โหลดเอกสาร');
}

$request_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($request_id <= 0) {
    http_response_code(400);
    exit('ไม่พบรหัสคำขอเบิกที่ต้องการส่งออก');
}

$currentRole = $_SESSION['role'] ?? '';

$isAdminUser = function_exists('isAdmin')
    ? isAdmin()
    : in_array($currentRole, ['Admin', 'SuperAdmin'], true);

// 2. ดึงข้อมูลหัวใบเบิกพร้อมข้อมูลผู้เบิกและหน่วยงาน
$stmt = $pdo->prepare("
    SELECT r.*,
           u.full_name,
           u.phone_number AS user_phone,
           u.position,
           d.department_name,
           sd.sub_department_name
    FROM requests r
    LEFT JOIN users u ON r.user_id = u.user_id
    LEFT JOIN departments d ON u.department_id = d.department_id
    LEFT JOIN sub_departments sd ON u.sub_department_id = sd.sub_department_id
    WHERE r.request_id = ?
    LIMIT 1
");
$stmt->execute([$request_id]);
$req = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$req) {
    http_response_code(404);
    exit('ไม่พบข้อมูลคำขอเบิกในระบบ');
}

// ป้องกัน User ทั่วไปแอบเปลี่ยนเลข id บน URL ไปโหลดใบเบิกของคนอื่น
if (!$isAdminUser && (int)$req['user_id'] !== (int)$_SESSION['user_id']) {
    http_response_code(403);
    exit('Access Denied: คุณไม่มีสิทธิ์ดาวน์โหลดคำขอเบิกนี้');
}

// 3. ดึงรายการสิ่งของในใบเบิก
$stmtItems = $pdo->prepare("
    SELECT ri.*, i.item_code, i.name AS item_name
    FROM request_items ri
    LEFT JOIN items i ON ri.item_id = i.id
    WHERE ri.request_id = ?
    ORDER BY ri.request_item_id ASC
");
$stmtItems->execute([$request_id]);
$items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

// 4. ฟังก์ชันช่วยแปลงวันที่เป็นภาษาไทย (พ.ศ.)
$thaiMonthsFull = [
    1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน',
    5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม',
    9 => 'กันยายน', 10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม'
];

$reqTimestamp = !empty($req['request_date']) ? strtotime($req['request_date']) : time();
$reqDay       = date('d', $reqTimestamp);
$reqMonth     = $thaiMonthsFull[(int)date('n', $reqTimestamp)] ?? '';
$reqYear      = (int)date('Y', $reqTimestamp) + 543;

$useDateText = '-';
if (!empty($req['use_date']) && strtotime($req['use_date']) !== false) {
    $useTs       = strtotime($req['use_date']);$useDateText = date('d', $useTs) . ' ' . ($thaiMonthsFull[(int)date('n', $useTs)] ?? '') . ' ' . ((int)date('Y',$useTs) + 543);
}

$esc = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
// แปลงการขึ้นบรรทัดใหม่ให้อยู่ในเซลล์เดียวกันของ Excel ไม่แตกแถวใหม่
$escMultilineExcel = static function ($v) use ($esc): string {
    $text = trim((string)$v);
    if ($text === '') {
        return '-';
    }
    return str_replace(["\r\n", "\r", "\n"], '<br style="mso-data-placement:same-cell;">', $esc($text));
};

$requestNo  = $req['request_no'] ?: ('REQ-' .$request_id);
$phone      = !empty($req['phone_number']) ? $req['phone_number'] : ($req['user_phone'] ?: '-');
$statusText = trim((string)($req['status'] ?? 'รออนุมัติ'));
$isPending  = ($statusText === 'รออนุมัติ' || strtolower($statusText) === 'pending');

// กำหนดสีป้ายสถานะ
if ($statusText === 'อนุมัติ') {
    $statusBg = '#dcfce7'; $statusColor = '#166534';
} elseif (strpos($statusText, 'อนุมัติบางส่วน') !== false) {
    $statusBg = '#dbeafe'; $statusColor = '#1e40af';
} elseif (strpos($statusText, 'ไม่อนุมัติ') !== false) {
    $statusBg = '#fee2e2'; $statusColor = '#991b1b';
} else {
    $statusBg = '#fef3c7'; $statusColor = '#92400e';
}

// ดึงหมายเหตุผู้เบิก และความคิดเห็นของเจ้าหน้าที่แยกกันชัดเจน
$userNoteRaw  =$req['user_note'] ?? '';
$adminNoteRaw =$req['admin_note'] ?? $req['admin_comment'] ?? $req['comment'] ?? '';

$totalRequested = 0;
$totalApproved  = 0;
$hasApprovedVal = false;
$minRows        = max(8, count($items));

// 5. ล้าง Output Buffer และส่ง Header ดาวน์โหลดไฟล์ Excel
while (ob_get_level() > 0) {
    ob_end_clean();
}

$safeFileName = preg_replace('/[^A-Za-z0-9_\-]/', '_',$requestNo);
header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="Requisition_' . $safeFileName . '.xls"');
header('Cache-Control: max-age=0');
header('Pragma: public');

echo "\xEF\xBB\xBF";
?>
<html xmlns:o="urn:schemas-microsoft-com:office:office"
      xmlns:x="urn:schemas-microsoft-com:office:excel"
      xmlns="http://www.w3.org/TR/REC-html40">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <!--[if gte mso 9]>
    <xml>
        <x:ExcelWorkbook>
            <x:ExcelWorksheets>
                <x:ExcelWorksheet>
                    <x:Name>แบบฟอร์มใบเบิก</x:Name>
                    <x:WorksheetOptions>
                        <x:Print>
                            <x:ValidPrinterInfo/>
                            <x:PaperSizeIndex>9</x:PaperSizeIndex>
                            <x:HorizontalResolution>600</x:HorizontalResolution>
                            <x:VerticalResolution>600</x:VerticalResolution>
                        </x:Print>
                        <x:FitToPage/>
                        <x:Selected/>
                        <x:DoNotDisplayGridlines/>
                    </x:WorksheetOptions>
                </x:ExcelWorksheet>
            </x:ExcelWorksheets>
        </x:ExcelWorkbook>
    </xml>
    <![endif]-->
    <style>
        @page {
            size: A4 portrait;
            margin: 0.5in 0.5in 0.5in 0.5in;
            mso-header-margin: 0.3in;
            mso-footer-margin: 0.3in;
        }
        body, table {
            font-family: "TH Sarabun New", "Sarabun", Tahoma, sans-serif;
            font-size: 15pt;
            color: #1e293b;
        }
        table {
            border-collapse: collapse;
            table-layout: fixed;
            width: 720px;
        }
        .banner {
            background-color: #1f3864;
            color: #ffffff;
            font-size: 14pt;
            font-weight: bold;
            text-align: center;
            vertical-align: middle;
            height: 30px;
        }
        .form-title {
            font-size: 20pt;
            font-weight: bold;
            color: #1f3864;
            text-align: center;
            vertical-align: middle;
            height: 40px;
        }
        .label {
            font-weight: bold;
            color: #1e293b;
            vertical-align: middle;
            height: 28px;
        }
        .label-right {
            font-weight: bold;
            color: #1e293b;
            text-align: right;
            vertical-align: middle;
            padding-right: 6px;
        }
        .val-dotted {
            border-bottom: 1pt dotted #64748b;
            vertical-align: middle;
            padding-left: 6px;
            height: 28px;
        }
        .val-center-dotted {
            border-bottom: 1pt dotted #64748b;
            text-align: center;
            vertical-align: middle;
            height: 28px;
        }
        .th-cell {
            background-color: #2c3e50;
            color: #ffffff;
            font-weight: bold;
            text-align: center;
            vertical-align: middle;
            border: 1pt solid #2c3e50;
            height: 32px;
        }
        .td-cell {
            border: 1pt solid #2c3e50;
            vertical-align: middle;
            height: 28px;
            padding: 2px 6px;
        }
        .sign-cell {
            font-size: 14pt;
            text-align: center;
            vertical-align: middle;
            height: 26px;
        }
    </style>
</head>
<body>

<table>
    <colgroup>
        <col style="width: 52px;">  <!-- A -->
        <col style="width: 92px;">  <!-- B -->
        <col style="width: 86px;">  <!-- C -->
        <col style="width: 78px;">  <!-- D -->
        <col style="width: 78px;">  <!-- E -->
        <col style="width: 78px;">  <!-- F -->
        <col style="width: 64px;">  <!-- G -->
        <col style="width: 64px;">  <!-- H -->
        <col style="width: 64px;">  <!-- I -->
        <col style="width: 64px;">  <!-- J -->
    </colgroup>

    <!-- แถบหัวหน่วยงาน -->
    <tr>
        <td colspan="10" class="banner">สำนักงานปรมาณูเพื่อสันติ (ปส.)</td>
    </tr>

    <!-- ชื่อแบบฟอร์ม -->
    <tr>
        <td colspan="10" class="form-title">แบบฟอร์มเบิกเอกสารเผยแพร่และของที่ระลึก</td>
    </tr>

    <tr><td colspan="10" style="height: 8px;"></td></tr>

    <!-- แถววันที่ -->
    <tr>
        <td colspan="2"></td>
        <td class="label-right">วันที่</td>
        <td class="val-center-dotted" style="mso-number-format: '\@';"><?= $esc($reqDay) ?></td>
        <td class="label-right">เดือน</td>
        <td colspan="2" class="val-center-dotted"><?= $esc($reqMonth) ?></td>
        <td class="label-right">พ.ศ.</td>
        <td class="val-center-dotted" style="mso-number-format: '\@';"><?= $esc($reqYear) ?></td>
        <td></td>
    </tr>

    <tr><td colspan="10" style="height: 10px;"></td></tr>

    <!-- เรียน -->
    <tr>
        <td class="label">เรียน</td>
        <td colspan="9" style="vertical-align: middle;">หัวหน้ากลุ่มส่งเสริมฝึกอบรมและเผยแพร่ประชาสัมพันธ์</td>
    </tr>

    <tr><td colspan="10" style="height: 8px;"></td></tr>

    <!-- เลขที่คำขอ + สถานะ -->
    <tr>
        <td colspan="2" class="label">เลขที่คำขอ:</td>
        <td colspan="4" class="val-dotted" style="font-weight: bold; color: #1f3864; mso-number-format: '\@';"><?= $esc($requestNo) ?></td>
        <td class="label-right">สถานะ:</td>
        <td colspan="3" class="val-center-dotted" style="font-weight: bold; background-color: <?= $statusBg ?>; color: <?= $statusColor ?>;">
            <?= $esc($statusText) ?>
        </td>
    </tr>

    <!-- ผู้เบิก -->
    <tr>
        <td colspan="2" class="label">ผู้เบิก:</td>
        <td colspan="8" class="val-dotted"><?= $esc($req['full_name'] ?: '-') ?></td>
    </tr>

    <!-- ใช้ในวันที่ + โทร -->
    <tr>
        <td colspan="2" class="label">ใช้ในวันที่:</td>
        <td colspan="4" class="val-dotted"><?= $esc($useDateText) ?></td>
        <td class="label-right">โทร:</td>
        <td colspan="3" class="val-dotted" style="mso-number-format: '\@';"><?= $esc($phone) ?></td>
    </tr>

    <!-- ประเภทของงาน -->
    <tr>
        <td colspan="2" class="label">ประเภทของงาน:</td>
        <td colspan="8" class="val-dotted"><?= $esc($req['event_type'] ?: '-') ?></td>
    </tr>

    <!-- ชื่องาน/โครงการ -->
    <tr>
        <td colspan="3" class="label">ชื่องาน/โครงการ/ประชุม/สัมมนา:</td>
        <td colspan="7" class="val-dotted"><?= $esc($req['event_name'] ?: '-') ?></td>
    </tr>

    <!-- สถานที่นำไปใช้ -->
    <tr>
        <td colspan="2" class="label">สถานที่นำไปใช้:</td>
        <td colspan="8" class="val-dotted"><?= $esc($req['location'] ?: '-') ?></td>
    </tr>

    <!-- วัตถุประสงค์ -->
    <tr>
        <td colspan="3" class="label">วัตถุประสงค์เพื่อใช้ในงาน:</td>
        <td colspan="7" class="val-dotted"><?= $esc($req['purpose'] ?: '-') ?></td>
    </tr>

      <!-- หมายเหตุ (ผู้ขอเบิก) -->
    <tr>
        <td colspan="2" class="label" style="vertical-align: top; padding-top: 4px;">หมายเหตุ:</td>
        <td colspan="8" class="val-dotted" style="white-space: normal; word-wrap: break-word;">
            <?= $escMultilineExcel($userNoteRaw) ?>
        </td>
    </tr>

    <tr><td colspan="10" style="height: 14px;"></td></tr>

    <!-- หัวตารางรายการสิ่งของ -->
    <tr>
        <td class="th-cell">ลำดับ</td>
        <td colspan="5" class="th-cell">รายการเอกสารเผยแพร่และของที่ระลึก (หนังสือทั้งหมด)</td>
        <td colspan="2" class="th-cell">จำนวนคำขอ</td>
        <td colspan="2" class="th-cell">จำนวนอนุมัติ</td>
    </tr>

    <!-- แถวรายการสิ่งของ -->
    <?php for ($i = 0; $i < $minRows; $i++):
        $bgStyle = ($i % 2 === 1) ? 'background-color: #f8fafc;' : 'background-color: #ffffff;';
        if (isset($items[$i])):$item   = $items[$i];
            $reqQty = (int)($item['requested_qty'] ?? 0);
            $totalRequested +=$reqQty;

            $appQtyRaw =$item['approved_qty'] ?? null;
            if (!$isPending && $appQtyRaw !== null &&$appQtyRaw !== '') {
                $appQtyVal      = (int)$appQtyRaw;
                $totalApproved +=$appQtyVal;
                $hasApprovedVal = true;
                $appDisplay     =$appQtyVal;
                $appNumStyle    = "mso-number-format: '\#\,\#\#0';";
            } else {
                $appDisplay  = '-';$appNumStyle = '';
            }
    ?>
    <tr>
        <td class="td-cell" style="text-align: center; <?= $bgStyle ?>"><?= $i + 1 ?></td>
        <td colspan="5" class="td-cell" style="<?= $bgStyle ?>"><?= $esc($item['item_name'] ?: '-') ?></td>
        <td colspan="2" class="td-cell" style="text-align: center; <?= $bgStyle ?> mso-number-format: '\#\,\#\#0';"><?= $reqQty ?></td>
        <td colspan="2" class="td-cell" style="text-align: center; <?= $bgStyle ?> <?= $appNumStyle ?>"><?= $appDisplay ?></td>
    </tr>
    <?php else: ?>
    <tr>
        <td class="td-cell" style="text-align: center; <?= $bgStyle ?>">&nbsp;</td>
        <td colspan="5" class="td-cell" style="<?= $bgStyle ?>">&nbsp;</td>
        <td colspan="2" class="td-cell" style="<?= $bgStyle ?>">&nbsp;</td>
        <td colspan="2" class="td-cell" style="<?= $bgStyle ?>">&nbsp;</td>
    </tr>
    <?php endif; endfor; ?>

    <!-- แถวสรุปยอดรวม -->
    <tr>
        <td colspan="6" style="background-color: #e9eef5; color: #1f3864; font-weight: bold; text-align: center; vertical-align: middle; height: 32px; padding: 2px 6px; border-top: 1pt solid #2c3e50; border-bottom: 2.25pt double #2c3e50; border-left: 1pt solid #2c3e50; border-right: 1pt solid #2c3e50;">
            รวมจำนวนทั้งสิ้น
        </td>
        <td colspan="2" style="background-color: #e9eef5; color: #1f3864; font-weight: bold; text-align: center; vertical-align: middle; height: 32px; padding: 2px 6px; border-top: 1pt solid #2c3e50; border-bottom: 2.25pt double #2c3e50; border-left: 1pt solid #2c3e50; border-right: 1pt solid #2c3e50; mso-number-format: '\#\,\#\#0';">
            <?= $totalRequested ?>
        </td>
        <td colspan="2" style="background-color: #e9eef5; color: #1f3864; font-weight: bold; text-align: center; vertical-align: middle; height: 32px; padding: 2px 6px; border-top: 1pt solid #2c3e50; border-bottom: 2.25pt double #2c3e50; border-left: 1pt solid #2c3e50; border-right: 1pt solid #2c3e50; <?= $hasApprovedVal ? "mso-number-format: '\#\,\#\#0';" : '' ?>">
            <?= $hasApprovedVal ? $totalApproved : '-' ?>
        </td>
    </tr>

    <tr><td colspan="10" style="height: 12px;"></td></tr>

  

    <!-- ความคิดเห็นของเจ้าหน้าที่ -->
    <tr>
        <td colspan="3" class="label" style="vertical-align: top; padding-top: 4px;">ความคิดเห็นของเจ้าหน้าที่:</td>
        <td colspan="7" class="val-dotted" style="white-space: normal; word-wrap: break-word;">
            <?= $escMultilineExcel($adminNoteRaw) ?>
        </td>
    </tr>

    <tr><td colspan="10" style="height: 22px;"></td></tr>

    <!-- ส่วนลงชื่อ -->
    <tr>
        <td colspan="5" class="sign-cell">ลงชื่อ .................................................... ผู้ขอเบิก</td>
        <td colspan="5" class="sign-cell">ลงชื่อ .................................................... ผู้อนุมัติ</td>
    </tr>
    <tr>
        <td colspan="5" class="sign-cell">( <?= $esc($req['full_name'] ?: '....................................................') ?> )</td>
        <td colspan="5" class="sign-cell">( .................................................... )</td>
    </tr>
    <tr>
        <td colspan="5" class="sign-cell">ตำแหน่ง <?= $esc($req['position'] ?: '....................................................') ?></td>
        <td colspan="5" class="sign-cell">ตำแหน่ง หัวหน้ากลุ่มส่งเสริมฝึกอบรมฯ</td>
    </tr>
    <tr>
        <td colspan="5" class="sign-cell">วันที่ ........../........../..........</td>
        <td colspan="5" class="sign-cell">วันที่ ........../........../..........</td>
    </tr>
</table>

</body>
</html>