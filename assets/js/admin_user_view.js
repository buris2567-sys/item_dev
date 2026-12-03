document.addEventListener('DOMContentLoaded', function () {
    const deptSelect = document.getElementById('edit_department');
    const subSelect  = document.getElementById('edit_sub_department');

    if (deptSelect && subSelect) {
        const allSubOptions = Array.from(subSelect.options).map(opt => opt.cloneNode(true));
        const initialSubId  = subSelect.getAttribute('data-initial-sub') || '';

        window.filterUserSubDepartments = function (keepCurrent = true) {
            const currentVal = keepCurrent ? subSelect.value : '';
            subSelect.innerHTML = '';
            allSubOptions.forEach(opt => {
                if (!opt.value || opt.dataset.department === deptSelect.value) {
                    subSelect.appendChild(opt.cloneNode(true));
                }
            });
            subSelect.value = currentVal;
            if (subSelect.value !== currentVal) {
                subSelect.value = '';
            }
        };

        window.resetUserSubDepartment = function () {
            window.filterUserSubDepartments(false);
            subSelect.value = initialSubId;
        };

        deptSelect.addEventListener('change', () => window.filterUserSubDepartments(false));
        window.filterUserSubDepartments(true);
    }

    document.getElementById('userApproveForm')?.addEventListener('submit', function () {
        const btn = document.getElementById('modalSubmitBtn');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>กำลังดำเนินการ...';
        }
    });

    document.getElementById('promoteAdminForm')?.addEventListener('submit', function () {
        const btn = document.getElementById('promoteAdminSubmitBtn');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>กำลังดำเนินการ...';
        }
    });
});

function toggleUserEditMode(isEdit) {
    const form        = document.getElementById('editUserProfileForm');
    if (!form) return;

    const inputs      = form.querySelectorAll('.editable-input');
    const selects     = form.querySelectorAll('.editable-select');
    const reqStars    = form.querySelectorAll('.edit-req');
    const pwdBox      = document.getElementById('passwordResetBox');
    const editBtns    = document.getElementById('editModeButtons');
    const viewBtns    = document.getElementById('viewModeButtons');
    const pwdErrorMsg = document.getElementById('pwdErrorMsg');

    if (!isEdit) {
        form.reset();
        if (typeof window.resetUserSubDepartment === 'function') {
            window.resetUserSubDepartment();
        }
        pwdErrorMsg?.classList.add('d-none');
        document.getElementById('new_password')?.classList.remove('is-invalid');
        document.getElementById('confirm_password')?.classList.remove('is-invalid');
    }

    inputs.forEach(el => {
        el.readOnly = !isEdit;
        el.classList.toggle('bg-light', !isEdit);
    });
    selects.forEach(el => {
        el.disabled = !isEdit;
        el.classList.toggle('bg-light', !isEdit);
    });
    reqStars.forEach(el => el.classList.toggle('d-none', !isEdit));

    pwdBox?.classList.toggle('d-none', !isEdit);

    editBtns?.classList.toggle('d-none', !isEdit);
    editBtns?.classList.toggle('d-flex', isEdit);

    viewBtns?.classList.toggle('d-none', isEdit);
    viewBtns?.classList.toggle('d-flex', !isEdit);
}

function togglePwdVisibility(inputId, btn) {
    const input = document.getElementById(inputId);
    const icon  = btn.querySelector('i');
    if (!input || !icon) return;

    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.replace('bi-eye', 'bi-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.replace('bi-eye-slash', 'bi-eye');
    }
}

// ตรวจสอบข้อมูลและรหัสผ่าน 2 ช่อง แล้วส่งบันทึกทันทีโดยไม่ต้องผ่าน Modal ส่งเมล
function validateAndOpenEditModal() {
    const form   = document.getElementById('editUserProfileForm');
    const pwd1   = document.getElementById('new_password');
    const pwd2   = document.getElementById('confirm_password');
    const pwdErr = document.getElementById('pwdErrorMsg');

    if (!form) return;

    pwdErr?.classList.add('d-none');
    pwd1?.classList.remove('is-invalid');
    pwd2?.classList.remove('is-invalid');

    if (!form.reportValidity()) {
        return;
    }

    if (pwd1 && pwd2 && (pwd1.value !== '' || pwd2.value !== '')) {
        if (pwd1.value.length < 8) {
            if (pwdErr) {
                pwdErr.textContent = 'รหัสผ่านใหม่ต้องมีอย่างน้อย 8 ตัวอักษร';
                pwdErr.classList.remove('d-none');
            }
            pwd1.classList.add('is-invalid');
            pwd1.focus();
            return;
        }
        if (pwd1.value !== pwd2.value) {
            if (pwdErr) {
                pwdErr.textContent = 'รหัสผ่านทั้ง 2 ช่องไม่ตรงกัน กรุณาตรวจสอบอีกครั้ง';
                pwdErr.classList.remove('d-none');
            }
            pwd2.classList.add('is-invalid');
            pwd2.focus();
            return;
        }
    }

    // ปลดล็อก select ทุกตัวก่อนส่ง เพื่อให้ค่าถูกส่งไปกับ POST ครบทุกช่อง
    form.querySelectorAll('.editable-select').forEach(el => {
        el.disabled = false;
    });

    const saveBtn = document.querySelector('#editModeButtons .btn-warning');
    if (saveBtn) {
        saveBtn.disabled = true;
        saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>กำลังบันทึกข้อมูล...';
    }

    form.submit();
}

function openUserConfirmModal(action) {
    const modalEl     = document.getElementById('confirmUserModal');
    const actionInput = document.getElementById('modalUserAction');
    const iconWrap    = document.getElementById('modalIconWrap');
    const icon        = document.getElementById('modalIcon');
    const title       = document.getElementById('modalTitle');
    const desc        = document.getElementById('modalDesc');
    const submitBtn   = document.getElementById('modalSubmitBtn');

    if (!modalEl || !actionInput) return;
    actionInput.value = action;

    if (action === 'approve') {
        iconWrap.style.backgroundColor = '#d1e7dd';
        iconWrap.style.color = '#198754';
        icon.className = 'bi bi-person-check-fill fs-1';
        title.textContent = 'ยืนยันการอนุมัติสิทธิ์ผู้ใช้งาน?';
        desc.textContent = 'ผู้ใช้จะสามารถเข้าสู่ระบบได้ทันที';
        submitBtn.className = 'btn btn-success rounded-pill px-4 fw-bold shadow-sm';
        submitBtn.innerHTML = '<i class="bi bi-check-lg me-1"></i> ยืนยันอนุมัติ';
    } else {
        iconWrap.style.backgroundColor = '#f8d7da';
        iconWrap.style.color = '#dc3545';
        icon.className = 'bi bi-person-x-fill fs-1';
        title.textContent = 'ยืนยันการไม่อนุมัติ?';
        desc.textContent = 'บัญชีนี้จะไม่สามารถเข้าสู่ระบบได้';
        submitBtn.className = 'btn btn-danger rounded-pill px-4 fw-bold shadow-sm';
        submitBtn.innerHTML = '<i class="bi bi-x-lg me-1"></i> ยืนยันไม่อนุมัติ';
    }

    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}