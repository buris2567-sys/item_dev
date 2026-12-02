<?php
if (!defined('APP_RUNNING')) exit('Forbidden');

if (!isset($_SESSION['user_id']) || !isAdmin()) {
    $_SESSION['error'] = 'เฉพาะผู้ดูแลระบบเท่านั้น';
    header("Location: index.php");
    exit;
}

$target_user_id = $_GET['id'] ?? null;
if (!$target_user_id) {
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
');
$stmt->execute([$target_user_id]);
$user = $stmt->fetch();

if (!$user) {
    echo "<div class='alert alert-danger m-4'>ไม่พบข้อมูลผู้ใช้งานนี้</div>";
    exit;
}

$statusVal = (int)($user['approve_user'] ?? 0);
$canPromoteToAdmin = isSuperAdmin() && strtolower((string)($user['role'] ?? 'User')) === 'user';
if ($canPromoteToAdmin && empty($_SESSION['promote_admin_token'])) {
    $_SESSION['promote_admin_token'] = bin2hex(random_bytes(32));
}
?>

<div class="d-flex justify-content-between align-items-center mb-4 pb-2" style="border-bottom: 2px solid #e9ecef;">
    <div>
        <h3 class="fw-bolder mb-1 text-dark">รายละเอียดคำร้องลงทะเบียน</h3>
        <span class="text-muted small">ตรวจสอบข้อมูลเพื่อพิจารณาอนุมัติสิทธิ์การใช้งาน</span>
    </div>
    <a href="index.php?page=request_register" class="btn btn-light border"><i class="bi bi-arrow-left me-1"></i> กลับหน้ารายการ</a>
</div>

<div class="row g-4">
    <!-- ส่วนข้อมูลส่วนตัว (ฝั่งซ้าย) -->
    <div class="col-lg-5">
        <div class="form-section h-100 bg-white shadow-sm p-4 rounded-4">
            <h5 class="fw-bold mb-3"><i class="bi bi-person-vcard text-primary me-2"></i> ข้อมูลส่วนตัวและบัญชี</h5>

            <div class="mb-3">
                <label class="form-label text-muted small fw-bold">ชื่อ-นามสกุล</label>
                <input class="form-control bg-light fw-semibold text-dark" value="<?= htmlspecialchars($user['full_name'] ?? '-') ?>" readonly>
            </div>

            <div class="mb-3">
                <label class="form-label text-muted small fw-bold">ชื่อผู้ใช้งาน (Username)</label>
                <input class="form-control bg-light fw-semibold text-dark" value="<?= htmlspecialchars($user['username'] ?? '-') ?>" readonly>
            </div>

            <div class="mb-3">
                <label class="form-label text-muted small fw-bold">อีเมล</label>
                <input class="form-control bg-light fw-semibold text-dark" value="<?= htmlspecialchars($user['email'] ?? '-') ?>" readonly>
            </div>

            <div class="mb-3">
                <label class="form-label text-muted small fw-bold">เบอร์ติดต่อ</label>
                <input class="form-control bg-light fw-semibold text-dark" value="<?= htmlspecialchars($user['phone_number'] ?? '-') ?>" readonly>
            </div>

            <div class="mb-3">
                <label class="form-label text-muted small fw-bold">วันที่สมัคร</label>
                <input class="form-control bg-light fw-semibold text-dark" value="<?= date('d/m/Y H:i', strtotime($user['created_at'])) ?>" readonly>
            </div>
        </div>
    </div>

    <!-- ส่วนหน่วยงานและตำแหน่ง (ฝั่งขวา) -->
    <div class="col-lg-7">
        <div class="form-section h-100 bg-white shadow-sm p-4 rounded-4">
            <h5 class="fw-bold mb-3"><i class="bi bi-briefcase text-warning me-2"></i> ตำแหน่งและหน่วยงาน</h5>

            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label text-muted small fw-bold">ประเภทบุคลากร</label>
                    <input class="form-control bg-light fw-semibold text-dark" value="<?= htmlspecialchars($user['type_name'] ?? '-') ?>" readonly>
                </div>
                <div class="col-md-6">
                    <label class="form-label text-muted small fw-bold">ตำแหน่ง</label>
                    <input class="form-control bg-light fw-semibold text-dark" value="<?= htmlspecialchars($user['position'] ?? '-') ?>" readonly>
                </div>
                <div class="col-md-6">
                    <label class="form-label text-muted small fw-bold">กอง</label>
                    <input class="form-control bg-light fw-semibold text-dark" value="<?= htmlspecialchars($user['department_name'] ?? '-') ?>" readonly>
                </div>
                <div class="col-md-6">
                    <label class="form-label text-muted small fw-bold">กลุ่ม / ฝ่าย</label>
                    <input class="form-control bg-light fw-semibold text-dark" value="<?= htmlspecialchars($user['sub_department_name'] ?? '-') ?>" readonly>
                </div>

                <div class="col-12 mt-4">
                    <label class="form-label text-muted small fw-bold">สถานะปัจจุบัน</label>
                    <div>
                        <?php
                            if ($statusVal === 0) {
                                echo '<span class="badge bg-warning text-dark px-3 py-2 fs-6">รอการพิจารณา</span>';
                            } elseif ($statusVal === 1) {
                                echo '<span class="badge bg-success text-white px-3 py-2 fs-6">อนุมัติแล้ว</span>';
                            } else {
                                echo '<span class="badge bg-danger text-white px-3 py-2 fs-6">ไม่อนุมัติ</span>';
                            }
                        ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ส่วนปุ่มจัดการ -->
    <div class="col-12 d-flex justify-content-end gap-2 pt-3">
        <a href="index.php?page=request_register" class="btn btn-light border px-4 py-2 fw-bold shadow-sm">ย้อนกลับ</a>

        <?php if ($canPromoteToAdmin): ?>
            <button type="button" class="btn btn-primary px-4 py-2 fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#promoteAdminModal">
                <i class="bi bi-person-up me-1"></i> แต่งตั้งเป็น Admin
            </button>
        <?php endif; ?>

        <?php if ($statusVal === 0): ?>
            <button type="button"
                    class="btn btn-danger px-4 py-2 fw-bold shadow-sm"
                    onclick="openUserConfirmModal('reject')">
                <i class="bi bi-x-lg me-1"></i> ไม่อนุมัติ
            </button>

            <button type="button"
                    class="btn btn-success px-4 py-2 fw-bold shadow-sm"
                    onclick="openUserConfirmModal('approve')">
                <i class="bi bi-check-lg me-1"></i> อนุมัติ
            </button>
        <?php endif; ?>
    </div>
</div>

<?php if ($statusVal === 0): ?>
<!-- Popup Modal ยืนยันการพิจารณาผู้ใช้งาน -->
<div class="modal fade" id="confirmUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <form action="actions/admin/user_approve.php" method="POST" id="userApproveForm">
                <input type="hidden" name="user_id" value="<?= (int)$user['user_id'] ?>">
                <input type="hidden" name="action" id="modalUserAction" value="approve">

                <div class="modal-body p-4 text-center">
                    <div id="modalIconWrap" class="rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width: 68px; height: 68px;">
                        <i id="modalIcon" class="bi fs-1"></i>
                    </div>
                    <h5 class="fw-bold text-dark mb-2" id="modalTitle">ยืนยันการอนุมัติผู้ใช้งาน</h5>
                    <p class="text-muted mb-3" id="modalDesc"></p>

                    <div class="bg-light rounded-3 p-3 text-start small border">
                        <div class="mb-1"><span class="text-muted">ชื่อ-นามสกุล:</span> <strong class="text-dark"><?= htmlspecialchars($user['full_name'] ?? '-') ?></strong></div>
                        <div class="mb-1"><span class="text-muted">ชื่อบัญชี:</span> <strong class="text-dark"><?= htmlspecialchars($user['username'] ?? '-') ?></strong></div>
                        <div><span class="text-muted">ส่งอีเมลแจ้งผลไปที่:</span> <strong class="text-primary"><?= htmlspecialchars($user['email'] ?? '-') ?></strong></div>
                    </div>
                </div>

                <div class="modal-footer border-0 px-4 pb-4 pt-0 justify-content-center gap-2">
                    <button type="button" class="btn btn-light border rounded-pill px-4 fw-semibold" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="submit" id="modalSubmitBtn" class="btn rounded-pill px-4 fw-bold shadow-sm">ยืนยัน</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openUserConfirmModal(action) {
    const actionInput = document.getElementById('modalUserAction');
    const iconWrap    = document.getElementById('modalIconWrap');
    const icon        = document.getElementById('modalIcon');
    const title       = document.getElementById('modalTitle');
    const desc        = document.getElementById('modalDesc');
    const submitBtn   = document.getElementById('modalSubmitBtn');

    actionInput.value = action;

    if (action === 'approve') {
        iconWrap.style.backgroundColor = '#d1e7dd';
        iconWrap.style.color = '#198754';
        icon.className = 'bi bi-person-check-fill fs-1';
        title.textContent = 'ยืนยันการอนุมัติสิทธิ์ผู้ใช้งาน?';
        desc.textContent = 'เมื่อยืนยันแล้ว ผู้ใช้จะสามารถเข้าสู่ระบบได้ทันที และระบบจะส่งอีเมลแจ้งผลโดยอัตโนมัติ';
        submitBtn.className = 'btn btn-success rounded-pill px-4 fw-bold shadow-sm';
        submitBtn.innerHTML = '<i class="bi bi-check-lg me-1"></i> ยืนยันอนุมัติ';
    } else {
        iconWrap.style.backgroundColor = '#f8d7da';
        iconWrap.style.color = '#dc3545';
        icon.className = 'bi bi-person-x-fill fs-1';
        title.textContent = 'ยืนยันการไม่อนุมัติผู้ใช้งาน?';
        desc.textContent = 'บัญชีนี้จะถูกปฏิเสธการเข้าใช้งาน และระบบจะส่งอีเมลแจ้งผลการพิจารณาให้ผู้สมัครทราบ';
        submitBtn.className = 'btn btn-danger rounded-pill px-4 fw-bold shadow-sm';
        submitBtn.innerHTML = '<i class="bi bi-x-lg me-1"></i> ยืนยันไม่อนุมัติ';
    }

    const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('confirmUserModal'));
    modal.show();
}

document.getElementById('userApproveForm')?.addEventListener('submit', function () {
    const btn = document.getElementById('modalSubmitBtn');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>กำลังบันทึกและส่งอีเมล...';
});
</script>
<?php endif; ?>

<?php if ($canPromoteToAdmin): ?>
<!-- Modal ยืนยันการแต่งตั้งสิทธิ์ (แสดงเฉพาะ SuperAdmin) -->
<div class="modal fade" id="promoteAdminModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <form action="actions/admin/user_promote_admin.php" method="POST" id="promoteAdminForm">
                <input type="hidden" name="user_id" value="<?= (int)$user['user_id'] ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['promote_admin_token'], ENT_QUOTES, 'UTF-8') ?>">

                <div class="modal-body p-4 text-center">
                    <div class="rounded-circle d-inline-flex align-items-center justify-content-center mb-3 bg-primary bg-opacity-10 text-primary" style="width: 68px; height: 68px;">
                        <i class="bi bi-person-up fs-1"></i>
                    </div>
                    <h5 class="fw-bold text-dark mb-2">ยืนยันการแต่งตั้งเป็น Admin?</h5>
                    <p class="text-muted mb-3">ผู้ใช้นี้จะได้รับสิทธิ์การใช้งานระดับผู้ดูแลระบบ และจะได้รับอีเมลแจ้งเตือน</p>

                    <div class="bg-light rounded-3 p-3 text-start small border">
                        <div class="mb-1"><span class="text-muted">ชื่อ-นามสกุล:</span> <strong class="text-dark"><?= htmlspecialchars($user['full_name'] ?? '-') ?></strong></div>
                        <div class="mb-1"><span class="text-muted">ชื่อบัญชี:</span> <strong class="text-dark"><?= htmlspecialchars($user['username'] ?? '-') ?></strong></div>
                        <div><span class="text-muted">อีเมล:</span> <strong class="text-primary"><?= htmlspecialchars($user['email'] ?? '-') ?></strong></div>
                    </div>
                </div>

                <div class="modal-footer border-0 px-4 pb-4 pt-0 justify-content-center gap-2">
                    <button type="button" class="btn btn-light border rounded-pill px-4 fw-semibold" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="submit" id="promoteAdminSubmitBtn" class="btn btn-primary rounded-pill px-4 fw-bold shadow-sm"><i class="bi bi-person-up me-1"></i> ยืนยันการแต่งตั้ง</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.getElementById('promoteAdminForm')?.addEventListener('submit', function () {
    const button = document.getElementById('promoteAdminSubmitBtn');
    button.disabled = true;
    button.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>กำลังบันทึกและส่งอีเมล...';
});
</script>
<?php endif; ?>
