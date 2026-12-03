<?php
if (!defined('APP_RUNNING')) exit('Forbidden');

/**
 * ตัวแปรที่ส่งมาจากไฟล์แม่ (views/admin/request_view_user.php)
 * @var array<string, mixed> $user
 * @var bool $canPromoteToAdmin
 */
?>
<?php if (!defined('APP_RUNNING')) exit('Forbidden'); ?>

<!-- Modal 1: ยืนยันการบันทึกแก้ไขข้อมูล / รีเซ็ตรหัสผ่าน -->
<div class="modal fade" id="confirmEditUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-body p-4 text-center">
                <div class="rounded-circle d-inline-flex align-items-center justify-content-center mb-3 bg-warning bg-opacity-25 text-dark" style="width: 68px; height: 68px;">
                    <i class="bi bi-pencil-square fs-1"></i>
                </div>
                <h5 class="fw-bold text-dark mb-2">ยืนยันการบันทึกข้อมูลผู้ใช้งาน?</h5>
            

        
            </div>
            <div class="modal-footer border-0 px-4 pb-4 pt-0 justify-content-center gap-2">
                <button type="button" class="btn btn-light border rounded-pill px-4 fw-semibold" data-bs-dismiss="modal">ยกเลิก</button>
                <button type="button" id="confirmEditSubmitBtn" class="btn btn-warning rounded-pill px-4 fw-bold shadow-sm" onclick="submitEditUserForm()">
                    <i class="bi bi-check-lg me-1"></i> ยืนยันบันทึก
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal 2: ยืนยันการอนุมัติ / ไม่อนุมัติผู้ใช้งาน -->
<div class="modal fade" id="confirmUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <form action="actions/admin/user_approve.php" method="POST" id="userApproveForm">
                <input type="hidden" name="user_id" value="<?= (int)$user['user_id'] ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['admin_user_token'], ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" id="modalUserAction" value="approve">

                <div class="modal-body p-4 text-center">
                    <div id="modalIconWrap" class="rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width: 68px; height: 68px;">
                        <i id="modalIcon" class="bi fs-1"></i>
                    </div>
                    <h5 class="fw-bold text-dark mb-2" id="modalTitle">ยืนยันการพิจารณาผู้ใช้งาน</h5>
                    <p class="text-muted mb-3 small" id="modalDesc"></p>

                   
                </div>

                <div class="modal-footer border-0 px-4 pb-4 pt-0 justify-content-center gap-2">
                    <button type="button" class="btn btn-light border rounded-pill px-4 fw-semibold" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="submit" id="modalSubmitBtn" class="btn rounded-pill px-4 fw-bold shadow-sm">ยืนยัน</button>
                </div>
            </form>
        </div>
    </div>
</div>