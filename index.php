<?php
session_start();
require_once 'config/db.php';

// 1. เช็คก่อนว่ามีสิทธิ์เข้าใช้งานไหม (ล็อกอินหรือยัง)
// 4. สร้างตัวแปรป้องกันการเข้าไฟล์ตรงๆ  ประกาศ APP_RUNNING: ป้องกันไม่ให้คนพิมพ์ URL เข้าไฟล์ย่อยในโฟลเดอร์ views/ โดยตรง

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// 2. ถ้าล็อกอินแล้ว ค่อยมาทำระบบจับเวลา Timeout: 15 นาที (900 วินาที)
$timeout_duration = 900;

if (isset($_SESSION['last_activity'])) {
    $duration = time() - $_SESSION['last_activity'];
    
    if ($duration > $timeout_duration) {
        // ถ้าปล่อยหน้าเว็บทิ้งไว้ (ไม่รีเฟรช/ไม่เปลี่ยนหน้า) เกิน 15 นาที ให้เตะออก
        session_unset();
        session_destroy();
        
        session_start(); // สตาร์ทใหม่เพื่อสร้าง Session แจ้งเตือน
        $_SESSION['error'] = 'ระบบตัดการเชื่อมต่ออัตโนมัติเนื่องจากไม่มีการใช้งานเกิน 15 นาที';
        header("Location: login.php");
        exit;
    }
}

// 3. ถ้ายังไม่หมดเวลา ให้อัปเดตเวลาล่าสุดทุกครั้งที่มีการโหลดหน้าเว็บ
$_SESSION['last_activity'] = time();

// 4. ประกาศตัวแปรอนุญาตให้โหลดไฟล์ย่อย (ห้ามลบบรรทัดนี้)
define('APP_RUNNING', true);


// รับค่าหน้าเว็บ และดักกรณีส่งค่าผิดประเภท
$page = $_GET['page'] ?? 'home';
$role = $_SESSION['role'] ?? 'User';

// แยก Route ตามสิทธิ์ชัดเจน:
// ตารางแจกจ่ายเส้นทาง (Front Controller Pattern)
$routes = [];
if ($role === 'Admin') {
    $routes = [
        'home'           => ['file' => 'views/admin/home.php', 'title' => 'หน้าหลักผู้ดูแลระบบ'],
        'profile'        => ['file' => 'profile.php', 'title' => 'แก้ไขข้อมูลส่วนตัว'],
        'manage_items'   => ['file' => 'views/admin/manage_items.php', 'title' => 'จัดการสิ่งของ'],
        'request_list'   => ['file' => 'views/admin/request_list.php', 'title' => 'รายการคำขอเบิกสิ่งของ'],
        'request_view'   => ['file' => 'views/admin/request_view.php', 'title' => 'รายละเอียดคำขอเบิกสิ่งของ'],
        'manage_categories'   => ['file' => 'views/admin/manage_categories.php', 'title' => 'จัดการหมวดหมู่สิ่งของ'],
        'request_register'   => ['file' => 'views/admin/request_register.php', 'title' => 'รายการลงทะเบียนบัญชีผู้ใช้'],
        'request_view_user'   => ['file' => 'views/admin/request_view_user.php', 'title' => 'รายละเอียดคำร้องลงทะเบียน'],
        'inventory_report'    => ['file' => 'views/admin/inventory_report.php', 'title' => 'สรุปรายงานการเบิกจ่าย']
    ];
} else {
    $routes = [
        'home'           => ['file' => 'views/user/home.php', 'title' => 'หน้าหลัก'],
        'profile'        => ['file' => 'profile.php', 'title' => 'แก้ไขข้อมูลส่วนตัว'],
        'create_request' => ['file' => 'views/user/create_request.php', 'title' => 'สร้างคำขอเบิกสิ่งของ'],
        'my_requests'    => ['file' => 'views/user/my_requests.php', 'title' => 'ติดตามสถานะคำขอ'],
        'request_view'   => ['file' => 'views/user/request_view.php', 'title' => 'รายละเอียดคำขอเบิกสิ่งของ']
    ];
}

// ตรวจสอบว่ามีหน้าที่ระบุในระบบหรือไม่ ใช้ Whitelist (array_key_exists): ป้องกันการใส่พาธหลอกอย่าง
if (array_key_exists($page, $routes)) {
    $current_file = $routes[$page]['file'];
    $pageTitle = $routes[$page]['title'];
    
    // 🟢 1. โหลด Header (พวกแท็ก <head>, CSS)
    include 'includes/header.php';
    ?>

    <!-- 🟢 2. โครงสร้าง Layout หลัก (Master Layout) คลุมทั้งระบบ -->
    <div class="container-fluid p-0" style="background-color: #f4f6f8; min-height: 100vh;">
        <div class="row g-0 flex-nowrap">
            
            <!-- 🟢 3. ดึง Sidebar มาแสดงทางซ้าย อัตโนมัติตามสิทธิ์ (Role) -->
            <?php 
            if ($role === 'Admin') {
   
                include 'includes/sidebar_admin.php';
            } else {
                include 'includes/sidebar_user.php';
            }
            ?>

            <!-- 🟢 4. พื้นที่ Content ตรงกลางที่จะเปลี่ยนเนื้อหาไปตาม URL -->
            <div class="col p-4 flex-grow-1 d-flex flex-column transition-all" style="font-family: 'Prompt', sans-serif; min-width: 0;">
                
<?php if (!empty($_SESSION['alert'])): 
    $alert = $_SESSION['alert'];
    unset($_SESSION['alert'], $_SESSION['success']);
    $isSuccess = ($alert['type'] === 'success');
?>
    <div id="actionAlert" 
         class="alert <?= $isSuccess ? 'alert-success' : 'alert-warning' ?> alert-dismissible fade show border-0 shadow-sm rounded-3 mb-4 d-flex align-items-center justify-content-between flex-wrap gap-2" 
         role="alert"
         style="border-left: 5px solid <?= $isSuccess ? '#198754' : '#f59e0b' ?> !important;">
        <div class="d-flex align-items-center">
            <i class="bi <?= htmlspecialchars($alert['icon'] ?? 'bi-check-circle-fill') ?> fs-3 me-3"></i>
            <div>
                <div class="fw-bold"><?= htmlspecialchars($alert['title']) ?></div>
                <div class="small"><?= $alert['message'] ?></div>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2 ms-auto">
            <?php if (!empty($alert['link'])): ?>
                <a href="<?= htmlspecialchars($alert['link']) ?>" class="btn btn-sm btn-light border fw-semibold shadow-sm">
                    <i class="bi bi-file-earmark-text"></i> ดูใบเบิก / พิมพ์ PDF
                </a>
            <?php endif; ?>
            <button type="button" class="btn-close position-static" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    </div>
    <script>
        setTimeout(() => {
            const el = document.getElementById('actionAlert');
            if (el && typeof bootstrap !== 'undefined') {
                bootstrap.Alert.getOrCreateInstance(el).close();
            }
        }, 7000);
    </script>
<?php endif; ?>

                <?php 
                // 🟢 5. แทรกไฟล์เนื้อหา (เช่น home.php หรือ my_requests.php) มาลงตรงนี้!
                include $current_file; 
                ?>

            </div>

        </div>
    </div>

    <?php
    // 🟢 6. โหลด Footer (ปิดแท็ก </body> และโหลด JS)
    include 'includes/footer.php';

} else {
    // กรณีพิมพ์ URL ผิด
    http_response_code(404);
    echo "<div style='text-align: center; margin-top: 50px; font-family: Prompt, sans-serif;'>";
    echo "<h1>404 Not Found</h1>";
    echo "<p>ไม่พบหน้าที่คุณต้องการ</p>";
    echo "<a href='index.php' class='btn btn-dark mt-3'>กลับหน้าหลัก</a>";
    echo "</div>";
}
?>
