<?php
if (!defined('APP_RUNNING')) exit('Forbidden');

/**
 * ตัวแปรที่ส่งมาจากไฟล์แม่ (views/admin/request_view_user.php)
 * @var array<string, mixed> $user
 * @var array<int, array<string, mixed>> $employmentTypes
 * @var array<int, array<string, mixed>> $departments
 * @var array<int, array<string, mixed>> $subDepartments
 * @var string $targetRole
 * @var int $statusVal
 */
?>
<?php if (!defined('APP_RUNNING')) exit('Forbidden'); ?>

<form action="actions/admin/user_update.php" method="POST" id="editUserProfileForm" novalidate>
    <input type="hidden" name="user_id" value="<?= (int)$user['user_id'] ?>">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['admin_user_token'], ENT_QUOTES, 'UTF-8') ?>">

    <div class="row g-4">
        <!-- ฝั่งซ้าย: ข้อมูลส่วนตัวและรหัสผ่าน -->
        <div class="col-lg-5">
            <div class="form-section h-100 bg-white shadow-sm p-4 rounded-4">
                <h5 class="fw-bold mb-3"><i class="bi bi-person-vcard text-primary me-2"></i> ข้อมูลส่วนตัวและบัญชี</h5>

                <div class="mb-3">
                    <label class="form-label text-muted small fw-bold" for="edit_full_name">ชื่อ-นามสกุล <span class="text-danger edit-req d-none">*</span></label>
                    <input type="text" id="edit_full_name" name="full_name" maxlength="100"
                           class="form-control bg-light fw-semibold text-dark editable-input"
                           value="<?= htmlspecialchars($user['full_name'] ?? '') ?>" readonly required>
                </div>

                <div class="mb-3">
                    <label class="form-label text-muted small fw-bold" for="edit_username">ชื่อผู้ใช้งาน (Username) <span class="text-danger edit-req d-none">*</span></label>
                    <input type="text" id="edit_username" name="username" maxlength="50"
                           class="form-control bg-light fw-semibold text-dark editable-input"
                           value="<?= htmlspecialchars($user['username'] ?? '') ?>" readonly required>
                </div>

                <div class="mb-3">
                    <label class="form-label text-muted small fw-bold" for="edit_email">อีเมล <span class="text-danger edit-req d-none">*</span></label>
                    <input type="email" id="edit_email" name="email" maxlength="150"
                           class="form-control bg-light fw-semibold text-dark editable-input"
                           value="<?= htmlspecialchars($user['email'] ?? '') ?>" readonly required>
                </div>

                <div class="mb-3">
                    <label class="form-label text-muted small fw-bold" for="edit_phone">เบอร์ติดต่อ <span class="text-danger edit-req d-none">*</span></label>
                    <input type="text" id="edit_phone" name="phone_number" maxlength="20"
                           class="form-control bg-light fw-semibold text-dark editable-input"
                           value="<?= htmlspecialchars($user['phone_number'] ?? '') ?>" readonly required>
                </div>

                <div class="mb-2">
                    <label class="form-label text-muted small fw-bold">วันที่สมัคร</label>
                    <input class="form-control bg-light fw-semibold text-muted"
                           value="<?= !empty($user['created_at']) ? date('d/m/Y H:i', strtotime($user['created_at'])) : '-' ?>" readonly>
                </div>

                <!-- กล่องตั้งรหัสผ่านใหม่ (แสดงเมื่อกดแก้ไข) -->
                <div id="passwordResetBox" class="d-none border-top pt-3 mt-3">
                    <div class="fw-bold text-dark small mb-2">
                        <i class="bi bi-key-fill text-warning me-1"></i> ตั้งรหัสผ่านใหม่ <span class="text-muted fw-normal">(เว้นว่างไว้หากไม่ต้องการเปลี่ยน)</span>
                    </div>

                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold" for="new_password">รหัสผ่านใหม่</label>
                        <div class="position-relative">
                            <input type="password" id="new_password" name="new_password" minlength="8"
                                   class="form-control pe-5" placeholder="อย่างน้อย 8 ตัวอักษร" autocomplete="new-password">
                            <button type="button" class="btn border-0 bg-transparent position-absolute top-50 end-0 translate-middle-y text-muted px-3 shadow-none"
                                    onclick="togglePwdVisibility('new_password', this)">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div>
                        <label class="form-label text-muted small fw-bold" for="confirm_password">ยืนยันรหัสผ่านใหม่</label>
                        <div class="position-relative">
                            <input type="password" id="confirm_password" name="confirm_password" minlength="8"
                                   class="form-control pe-5" placeholder="กรอกรหัสผ่านใหม่อีกครั้ง" autocomplete="new-password">
                            <button type="button" class="btn border-0 bg-transparent position-absolute top-50 end-0 translate-middle-y text-muted px-3 shadow-none"
                                    onclick="togglePwdVisibility('confirm_password', this)">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                        <div id="pwdErrorMsg" class="text-danger small fw-semibold mt-1 d-none"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ฝั่งขวา: ตำแหน่งและหน่วยงาน -->
        <div class="col-lg-7">
            <div class="form-section h-100 bg-white shadow-sm p-4 rounded-4">
                <h5 class="fw-bold mb-3"><i class="bi bi-briefcase text-warning me-2"></i> ตำแหน่งและหน่วยงาน</h5>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label text-muted small fw-bold" for="edit_emp_type">ประเภทบุคลากร <span class="text-danger edit-req d-none">*</span></label>
                        <select id="edit_emp_type" name="employment_type_id" class="form-select bg-light fw-semibold text-dark editable-select" disabled required>
                            <option value="">เลือกประเภทบุคลากร</option>
                            <?php foreach ($employmentTypes as $type): ?>
                                <option value="<?= (int)$type['employment_type_id'] ?>" <?= ((int)($user['employment_type_id'] ?? 0) === (int)$type['employment_type_id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($type['type_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label text-muted small fw-bold" for="edit_position">ตำแหน่ง <span class="text-danger edit-req d-none">*</span></label>
                        <input type="text" id="edit_position" name="position" maxlength="100"
                               class="form-control bg-light fw-semibold text-dark editable-input"
                               value="<?= htmlspecialchars($user['position'] ?? '') ?>" readonly required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label text-muted small fw-bold" for="edit_department">กอง <span class="text-danger edit-req d-none">*</span></label>
                        <select id="edit_department" name="department_id" class="form-select bg-light fw-semibold text-dark editable-select" disabled required>
                            <option value="">เลือกกอง</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?= (int)$dept['department_id'] ?>" <?= ((int)($user['department_id'] ?? 0) === (int)$dept['department_id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($dept['department_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label text-muted small fw-bold" for="edit_sub_department">กลุ่ม / ฝ่าย <span class="text-danger edit-req d-none">*</span></label>
                        <select id="edit_sub_department" name="sub_department_id"
                                data-initial-sub="<?= (int)($user['sub_department_id'] ?? 0) ?>"
                                class="form-select bg-light fw-semibold text-dark editable-select" disabled required>
                            <option value="">เลือกกลุ่ม / ฝ่าย</option>
                            <?php foreach ($subDepartments as $sub): ?>
                                <option value="<?= (int)$sub['sub_department_id'] ?>"
                                        data-department="<?= (int)$sub['department_id'] ?>"
                                        <?= ((int)($user['sub_department_id'] ?? 0) === (int)$sub['sub_department_id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($sub['sub_department_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6 mt-4">
                        <label class="form-label text-muted small fw-bold">สิทธิ์ในระบบ (Role)</label>
                        <div>
                            <span class="badge bg-secondary bg-opacity-10 text-dark border px-3 py-2 fs-6">
                                <?= htmlspecialchars($targetRole) ?>
                            </span>
                        </div>
                    </div>

                    <div class="col-md-6 mt-4">
                        <label class="form-label text-muted small fw-bold">สถานะการอนุมัติปัจจุบัน</label>
                        <div>
                            <?php if ($statusVal === 0): ?>
                                <span class="badge bg-warning text-dark px-3 py-2 fs-6">รอการพิจารณา</span>
                            <?php elseif ($statusVal === 1): ?>
                                <span class="badge bg-success text-white px-3 py-2 fs-6">อนุมัติแล้ว</span>
                            <?php else: ?>
                                <span class="badge bg-danger text-white px-3 py-2 fs-6">ไม่อนุมัติ</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ปุ่มบันทึก/ยกเลิก สำหรับโหมดแก้ไข -->
        <div id="editModeButtons" class="col-12 d-none justify-content-end gap-2 pt-3">
            <button type="button" class="btn btn-light border px-4 py-2 fw-bold shadow-sm" onclick="toggleUserEditMode(false)">
                ยกเลิกการแก้ไข
            </button>
            <button type="button" class="btn btn-warning px-4 py-2 fw-bold shadow-sm" onclick="validateAndOpenEditModal()">
                <i class="bi bi-save me-1"></i> บันทึกการแก้ไขข้อมูล
            </button>
        </div>
    </div>
</form>