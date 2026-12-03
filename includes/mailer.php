<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../libs/PHPMailer/Exception.php';
require_once __DIR__ . '/../libs/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/../libs/PHPMailer/SMTP.php';

// เพื่อรับไฟล์แนบทั้ง PDF/Excel
function sendEmailSystem($toEmail, $subject, $htmlBody, $attachments = [])
{
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->SMTPAuth   = true;
        $mail->Host       = 'mailrelay.uc-workd.com';
        $mail->Port       = 465;
        $mail->Username   = 'noreply@oap.go.th';
        $mail->Password   = 'NzlEN0I4QkIRjE1NiRkQ0UIyM0QMDI5QkVFRTREQ0Qx';

        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->CharSet    = 'UTF-8';
        $mail->Encoding   = 'base64';
        $mail->SMTPDebug  = 0;

        $mail->SMTPOptions = [
            'ssl' => [
                'verify_peer'       => false,
                'verify_peer_name'  => false,
                'allow_self_signed' => true
            ]
        ];

        $mail->setFrom('noreply@oap.go.th', 'กลุ่มเทคโนโลยีสารสนเทศ กองยุทธศาสตร์และแผนงาน สำนักงานปรมาณูเพื่อสันติ');
        $mail->addAddress($toEmail);

        // แนบไฟล์เอกสาร (รองรับทั้งไฟล์สร้างสดในหน่วยความจำ และไฟล์อัปโหลด)
        if (!empty($attachments)) {
            foreach ($attachments as $file) {
                if (is_array($file) && isset($file['content'])) {
                    $mail->addStringAttachment(
                        $file['content'],
                        $file['name'] ?? 'document.pdf',
                        'base64',
                        $file['mime'] ?? 'application/octet-stream'
                    );
                } elseif (is_array($file) && !empty($file['path']) && file_exists($file['path'])) {
                    $mail->addAttachment($file['path'], $file['name'] ?? '');
                } elseif (is_string($file) && file_exists($file)) {
                    $mail->addAttachment($file);
                }
            }
        }
// ส่งเมลแบบ html รองรับแอปเมลรุ่นใหม่
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;
        $mail->AltBody = strip_tags($htmlBody);

        $mail->send();
        return true;
    } catch (Exception $e) {
        // บันทึกลง Log แทนการ echo เพื่อไม่ให้คำสั่ง header("Location: ...") พัง
        error_log("Mailer Error ({$toEmail}): {$mail->ErrorInfo}");
        return false;
    }
}

// $mail = new PHPMailer(true);

// // Debug สำหรับทดสอบเท่านั้น
// $mail->SMTPAuth   = true;
// $mail->isSMTP();
// $mail->Port       =  465;
// $mail->Host       = "mailrelay.uc-workd.com";
// $mail->Username   = 'noreply@oap.go.th';
// $mail->Password   = 'NzlEN0I4QkIRjE1NiRkQ0UIyM0QMDI5QkVFRTREQ0Qx';
// $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
// $mail->CharSet  = 'UTF-8';
// $mail->Encoding = 'base64';
// $mail->SMTPDebug = 0;
// $mail->SMTPOptions = array(
//     'ssl' => array(
//         'verify_peer' => false,
//         'verify_peer_name' => false,
//         'allow_self_signed' => true
//     )
// );
     // Recipients

// $mail->setFrom(
//     'noreply@oap.go.th',
//     'กลุ่มเทคโนโลยีสารสนเทศ กองยุทธศาสตร์และแผนงาน สำนักงานปรมาณูเพื่อสันติ'
// );

// $mail->addAddress('it@oap.go.th', 'Recipient Name');
// // Content (supports Blade views via view()->render())
// $mail->isHTML(true);
// $mail->Subject = 'แจ้ง Login เข้าสู่ระบบครุภัณฑ์คอมพิวเตอร์เพื่อใช้งาน ';
// $mail->Body = '                                            
//                                             <p> ท่านกำลังเข้าสู่ระบบครุภัณฑ์คอมพิวเตอร์ เมื่อวันที่ : ' . date('Y-m-d H:i:s') . ' IP : ' . $_SERVER['REMOTE_ADDR'] . ' </p>
//                                             <p> ระบบส่งอีเมลอัตโนมัติ โปรดอย่าตอบกลับอีเมลนี้ </p>
//                                         ';
// $mail->AltBody = 'Plain-text fallback body';
// $mail->send();

