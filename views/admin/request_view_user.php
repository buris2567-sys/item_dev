<?php
if (!defined('APP_RUNNING')) exit('Forbidden');

if (!isset($_SESSION['user_id']) || !isAdmin()) {
    $_SESSION['error'] = 'เฉพาะผู้ดูแลระบบเท่านั้น';
    header("Location: index.php");
    exit;
}

$target_user_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($target_user_id <= 0) {
    header("Location: index.php?page=request_register");
    exit;
}

$stmt = $pdo->prepare('
    SELECT u.*, d.department_name, sd.sub_department_name, et.type_name
    FROM users u
    LEFT JOIN departments d ON u.department_id = d.department_id
    LEFT JOIN sub_departments sd ON u.sub_department_id = sd.sub_department_id
    LEFT JOIN employment_types et ON u.employment_type_id = et.employment_type_id
    WHERE u.user_id = ?
    LIMIT 1
');
$stmt->execute([$target_user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    echo "<div class='alert alert-danger m-4'>ไม่พบข้อมูลผู้ใช้งานนี้</div>";
    exit;
}

$departments     = $pdo->query('SELECT department_id, department_name FROM departments ORDER BY department_name')->fetchAll(PDO::FETCH_ASSOC);
$subDepartments  = $pdo->query('SELECT sub_department_id, department_id, sub_department_name FROM sub_departments ORDER BY sub_department_name')->fetchAll(PDO::FETCH_ASSOC);
$employmentTypes = $pdo->query('SELECT employment_type_id, type_name FROM employment_types ORDER BY type_name')->fetchAll(PDO::FETCH_ASSOC);

$statusVal  = (int)($user['approve_user'] ?? 0);
$targetRole = (string)($user['role'] ?? 'User');

$canEditTarget     = isSuperAdmin() || strcasecmp($targetRole, 'SuperAdmin') !== 0;
$canPromoteToAdmin = isSuperAdmin() && strtolower($targetRole) === 'user';

if ($canPromoteToAdmin && empty($_SESSION['promote_admin_token'])) {
    $_SESSION['promote_admin_token'] = bin2hex(random_bytes(32));
}
if (empty($_SESSION['admin_user_token'])) {
    $_SESSION['admin_user_token'] = bin2hex(random_bytes(32));
}
?>

<!-- ส่วนหัวของหน้า -->
<div class="d-flex justify-content-between align-items-center mb-4 pb-2 flex-wrap gap-2" style="border-bottom: 2px solid #e9ecef;">
    <div>
        <h3 class="fw-bolder mb-1 text-dark">รายละเอียดและจัดการบัญชีผู้ใช้งาน</h3>
        <span class="text-muted small">ตรวจสอบ แก้ไขข้อมูลส่วนตัว รีเซ็ตรหัสผ่าน หรือปรับสถานะการอนุมัติ</span>
    </div>
    <div>
        <a href="index.php?page=request_register" class="btn btn-light border">
            <i class="bi bi-arrow-left me-1"></i> กลับหน้ารายการ
        </a>
    </div>
</div>

<!-- 1. ดึงฟอร์มข้อมูลผู้ใช้งานและรหัสผ่าน -->
<?php include __DIR__ . '/partials/request_view_user_2.php'; ?>

<!-- 2. แถบปุ่มด้านล่าง (แยกฝั่งปุ่มแก้ไข กับ ปุ่มอนุมัติ/ไม่อนุมัติ และปิด div ครบถ้วน) -->
<div id="viewModeButtons" class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-4">
    <div class="d-flex flex-wrap gap-2">
        <?php if ($canEditTarget): ?>
            <button type="button" id="btnStartEdit" class="btn btn-warning fw-bold px-4 py-2 shadow-sm" onclick="toggleUserEditMode(true)">
                <i class="bi bi-pencil-square me-1"></i> แก้ไขข้อมูล / รหัสผ่าน
            </button>
        <?php endif; ?>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <a href="index.php?page=request_register" class="btn btn-light border px-4 py-2 fw-bold shadow-sm">ย้อนกลับ</a>

        <?php if ($canPromoteToAdmin): ?>
            <button type="button" class="btn btn-primary px-4 py-2 fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#promoteAdminModal">
                <i class="bi bi-person-up me-1"></i> แต่งตั้งเป็น Admin
            </button>
        <?php endif; ?>

        <?php if ($canEditTarget): ?>
            <?php if ($statusVal === 0 || $statusVal === 1): ?>
                <button type="button" class="btn btn-danger px-4 py-2 fw-bold shadow-sm" onclick="openUserConfirmModal('reject')">
                    <i class="bi bi-x-lg me-1"></i> <?= $statusVal === 1 ? 'เปลี่ยนเป็นไม่อนุมัติ' : 'ไม่อนุมัติ' ?>
                </button>
            <?php endif; ?>

            <?php if ($statusVal !== 1): ?>
                <button type="button" class="btn btn-success px-4 py-2 fw-bold shadow-sm" onclick="openUserConfirmModal('approve')">
                    <i class="bi bi-check-lg me-1"></i> <?= $statusVal === 0 ? 'อนุมัติ' : 'เปลี่ยนเป็นอนุมัติ' ?>
                </button>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<!-- 3. ดึงกล่อง Popup Modal ทั้งหมด (อยู่นอก viewModeButtons ปลอดภัยไม่โดนซ่อน) -->
<?php include __DIR__ . '/partials/user_modals.php'; ?>

<!-- 4. โหลด JavaScript แยกไฟล์ -->
<script src="assets/js/admin_user_view.js"></script>