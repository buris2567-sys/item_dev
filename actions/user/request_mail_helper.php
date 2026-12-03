<?php
require_once __DIR__ . '/../../includes/mailer.php'; // (ถ้าวางใน includes/ ให้เปลี่ยนเป็น __DIR__ . '/mailer.php')

if (!function_exists('notifyAdminsOnRequest')) {
    /**
     * ส่งอีเมลแจ้งเตือน Admin และ SuperAdmin เมื่อมีการสร้างหรือแก้ไขคำขอเบิก
     * @return int จำนวนอีเมลที่ส่งสำเร็จ
     */
    function notifyAdminsOnRequest(PDO $pdo, int $requestId, bool $isUpdate = false): int
    {
        if ($requestId <= 0) {
            return 0;
        }

        try {
            $stmtReqInfo = $pdo->prepare("
                SELECT r.*, u.full_name, u.email AS user_email, u.phone_number AS user_phone,
                       d.department_name, sd.sub_department_name
                FROM requests r
                LEFT JOIN users u ON r.user_id = u.user_id
                LEFT JOIN departments d ON u.department_id = d.department_id
                LEFT JOIN sub_departments sd ON u.sub_department_id = sd.sub_department_id
                WHERE r.request_id = ?
                LIMIT 1
            ");
            $stmtReqInfo->execute([$requestId]);
            $reqInfo = $stmtReqInfo->fetch(PDO::FETCH_ASSOC);

            if (!$reqInfo) {
                return 0;
            }

            $stmtItems = $pdo->prepare("
                SELECT ri.requested_qty, i.item_code, i.name AS item_name
                FROM request_items ri
                LEFT JOIN items i ON ri.item_id = i.id
                WHERE ri.request_id = ?
                ORDER BY ri.request_item_id ASC
            ");
            $stmtItems->execute([$requestId]);
            $reqItems = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

            // คำนวณ URL หลักของโปรเจกต์อัตโนมัติ รองรับการเรียกจากทุกโฟลเดอร์ย่อยใน actions/
            $protocol   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host       = $_SERVER['HTTP_HOST'] ?? 'newitem.oap.go.th';
            $scriptPath = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
            $basePath   = rtrim((string)preg_replace('#/actions(?:/.*)?$#', '', $scriptPath), '/');
            $baseUrl    = "{$protocol}://{$host}{$basePath}";

            $approveDetailUrl = "{$baseUrl}/index.php?page=request_view&id=" . urlencode((string)$requestId);
            $approveListUrl   = "{$baseUrl}/index.php?page=request_list";

            $esc = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

            $thaiMonths = [
                1 => 'ม.ค.', 2 => 'ก.พ.', 3 => 'มี.ค.', 4 => 'เม.ย.',
                5 => 'พ.ค.', 6 => 'มิ.ย.', 7 => 'ก.ค.', 8 => 'ส.ค.',
                9 => 'ก.ย.', 10 => 'ต.ค.', 11 => 'พ.ย.', 12 => 'ธ.ค.'
            ];
            $useTime = (!empty($reqInfo['use_date']) && strtotime($reqInfo['use_date']) !== false)
                ? strtotime($reqInfo['use_date'])
                : null;
            $useDateThai = $useTime
                ? date('d', $useTime) . ' ' . $thaiMonths[(int)date('n', $useTime)] . ' ' . ((int)date('Y', $useTime) + 543)
                : '-';

            $actionTimeThai = date('d/m/') . (date('Y') + 543) . ' เวลา ' . date('H:i') . ' น.';
            $phone          = !empty($reqInfo['phone_number']) ? $reqInfo['phone_number'] : ($reqInfo['user_phone'] ?: '-');
            $deptText       = ($reqInfo['department_name'] ?: '-') . ' / ' . ($reqInfo['sub_department_name'] ?: '-');

            $itemRowsHtml = '';
            foreach ($reqItems as $idx => $item) {
                $itemRowsHtml .= "
                <tr>
                    <td style='padding: 8px; border: 1px solid #e5e7eb; text-align: center;'>" . ($idx + 1) . "</td>
                    <td style='padding: 8px; border: 1px solid #e5e7eb;'>{$esc($item['item_name'] ?: '-')}</td>
                    <td style='padding: 8px; border: 1px solid #e5e7eb; text-align: center; font-weight: bold;'>" . number_format((int)$item['requested_qty']) . "</td>
                </tr>";
            }
            if ($itemRowsHtml === '') {
                $itemRowsHtml = "<tr><td colspan='3' style='padding: 8px; border: 1px solid #e5e7eb; text-align: center;'>ไม่มีรายการสิ่งของ</td></tr>";
            }

            // แยกหัวข้อ สีแถบบน และคำอธิบายระหว่าง "สร้างคำขอใหม่" กับ "แก้ไขคำขอเดิม"
            $systemName = 'ระบบเบิกสิ่งพิมพ์และของที่ระลึก ปส.';
            if ($isUpdate) {
                $adminSubject = "[แก้ไขคำขอเบิก {$reqInfo['request_no']}] อัปเดตข้อมูลล่าสุดจากคุณ{$reqInfo['full_name']} - {$systemName}";
                $headerStyle  = "background: #f54d0b; color: #ffffff;";
                $headerTitle  = "✏️ คำขอเบิกสิ่งพิมพ์และของที่ระลึก[แก้ไขข้อมูล]";
                $introHtml    = "<p>ผู้ขอเบิกได้ทำการ <b>แก้ไขรายละเอียดหรือจำนวนสิ่งของ</b> ในคำขอเลขที่ <b>{$esc($reqInfo['request_no'])}</b> กรุณาตรวจสอบข้อมูลชุดล่าสุดด้านล่างแทนฉบับก่อนหน้า:</p>";
                $timeLabel    = "แก้ไขล่าสุดเมื่อ";
            } else {
                $adminSubject = "[คำขอเบิกใหม่ {$reqInfo['request_no']}] จากคุณ{$reqInfo['full_name']} - {$systemName}";
                $headerStyle  = "background: #f59e0b; color: #111827;";
                $headerTitle  = "📦 มีคำขอเบิกสิ่งพิมพ์และของที่ระลึก[ใหม่]";
                $introHtml    = "<p>มีรายการคำขอเบิกใหม่เข้าสู่ระบบและกำลังรอการพิจารณาอนุมัติ รายละเอียดดังนี้:</p>";
                $timeLabel    = "วันที่ส่งคำขอ";
            }

            $adminBody = "
            <div style='font-family: Tahoma, Arial, sans-serif; background-color: #f4f6f8; padding: 24px;'>
                <div style='max-width: 620px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; border: 1px solid #e5e7eb;'>
                    <div style='{$headerStyle} padding: 16px 24px;'>
                        <h3 style='margin: 0; font-size: 18px;'>{$headerTitle}</h3>
                    </div>
                    <div style='padding: 24px; color: #374151; line-height: 1.6;'>
                        <p style='margin-top: 0;'>เรียน ผู้ดูแลระบบ,</p>
                        {$introHtml}

                        <table style='width: 100%; border-collapse: collapse; margin: 16px 0; font-size: 14px;'>
                            <tr><td style='padding: 8px 12px; background: #f9fafb; border: 1px solid #e5e7eb; width: 35%; font-weight: bold;'>เลขที่คำขอ</td><td style='padding: 8px 12px; border: 1px solid #e5e7eb; font-weight: bold; color: #b45309;'>{$esc($reqInfo['request_no'])}</td></tr>
                            <tr><td style='padding: 8px 12px; background: #f9fafb; border: 1px solid #e5e7eb; font-weight: bold;'>ผู้ขอเบิก</td><td style='padding: 8px 12px; border: 1px solid #e5e7eb;'>{$esc($reqInfo['full_name'])}</td></tr>
                            <tr><td style='padding: 8px 12px; background: #f9fafb; border: 1px solid #e5e7eb; font-weight: bold;'>กอง / กลุ่ม</td><td style='padding: 8px 12px; border: 1px solid #e5e7eb;'>{$esc($deptText)}</td></tr>
                            <tr><td style='padding: 8px 12px; background: #f9fafb; border: 1px solid #e5e7eb; font-weight: bold;'>เบอร์ติดต่อ</td><td style='padding: 8px 12px; border: 1px solid #e5e7eb;'>{$esc($phone)}</td></tr>
                            <tr><td style='padding: 8px 12px; background: #f9fafb; border: 1px solid #e5e7eb; font-weight: bold;'>ใช้ในวันที่</td><td style='padding: 8px 12px; border: 1px solid #e5e7eb;'>{$esc($useDateThai)}</td></tr>
                            <tr><td style='padding: 8px 12px; background: #f9fafb; border: 1px solid #e5e7eb; font-weight: bold;'>ชื่องาน / โครงการ</td><td style='padding: 8px 12px; border: 1px solid #e5e7eb;'>{$esc($reqInfo['event_name'] ?: '-')}</td></tr>
                            <tr><td style='padding: 8px 12px; background: #f9fafb; border: 1px solid #e5e7eb; font-weight: bold;'>สถานที่นำไปใช้</td><td style='padding: 8px 12px; border: 1px solid #e5e7eb;'>{$esc($reqInfo['location'] ?: '-')}</td></tr>
                            <tr><td style='padding: 8px 12px; background: #f9fafb; border: 1px solid #e5e7eb; font-weight: bold;'>{$timeLabel}</td><td style='padding: 8px 12px; border: 1px solid #e5e7eb;'>{$actionTimeThai}</td></tr>
                        </table>

                        <div style='font-weight: bold; margin: 18px 0 8px; font-size: 14px;'>รายการสิ่งของที่ขอเบิกล่าสุด:</div>
                        <table style='width: 100%; border-collapse: collapse; font-size: 14px;'>
                            <thead>
                                <tr style='background: #f3f4f6;'>
                                    <th style='padding: 8px; border: 1px solid #e5e7eb; width: 12%;'>ลำดับ</th>
                                    <th style='padding: 8px; border: 1px solid #e5e7eb; text-align: left;'>รายการ</th>
                                    <th style='padding: 8px; border: 1px solid #e5e7eb; width: 22%;'>จำนวนที่ขอ</th>
                                </tr>
                            </thead>
                            <tbody>{$itemRowsHtml}</tbody>
                        </table>

                        <div style='text-align: center; margin: 26px 0 16px;'>
                            <a href='{$approveDetailUrl}' style='display: inline-block; background-color: #111827; color: #ffffff; text-decoration: none; font-weight: bold; padding: 12px 22px; border-radius: 8px; margin: 4px;'>ตรวจสอบและอนุมัติใบเบิกนี้</a>
                            <a href='{$approveListUrl}' style='display: inline-block; background-color: #f3f4f6; color: #374151; text-decoration: none; font-weight: bold; padding: 12px 18px; border-radius: 8px; border: 1px solid #d1d5db; margin: 4px;'>ดูรายการคำขอทั้งหมด</a>
                        </div>

                        <p style='margin-bottom: 0; font-size: 12px; color: #6b7280; border-top: 1px solid #eee; padding-top: 12px;'>
                            อีเมลแจ้งเตือนอัตโนมัติจาก{$systemName}
                        </p>
                    </div>
                </div>
            </div>";

            $stmtAdmins = $pdo->query("
                SELECT email FROM users
                WHERE role IN ('Admin', 'SuperAdmin')
                  AND approve_user = 1
                  AND email IS NOT NULL
                  AND email != ''
            ");
            $adminEmails = $stmtAdmins->fetchAll(PDO::FETCH_COLUMN);

            $sentCount = 0;
            foreach ($adminEmails as $adminEmail) {
                if (sendEmailSystem($adminEmail, $adminSubject, $adminBody)) {
                    $sentCount++;
                }
            }
            return $sentCount;

        } catch (Throwable $mailErr) {
            error_log('Request Admin Notify Error: ' . $mailErr->getMessage());
            return 0;
        }
    }
}