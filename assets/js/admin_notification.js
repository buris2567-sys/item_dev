let prevUserCount = null;
let prevReqCount  = null;

// ฟังก์ชันกลางสำหรับอัปเดตตัวเลขและซ่อน/แสดงป้าย
function setBadge(id, count, suffix = '') {
    const el = document.getElementById(id);
    if (!el) return;

    if (count > 0) {
        const text = count > 99 ? '99+' : count;
        el.innerText = suffix ? `${text} ${suffix}` : text;
        el.classList.remove('d-none');
    } else {
        el.classList.add('d-none');
    }
}

function fetchAdminNotifications() {
    fetch('actions/admin/get_notifications.php')
        .then(res => res.json())
        .then(data => {
            if (data.status !== 'success') return;

            const userCount  = parseInt(data.user_count) || 0;
            const reqCount   = parseInt(data.req_count) || 0;
            const totalCount = userCount + reqCount;

            // 1. อัปเดตป้ายฝั่ง "อนุมัติลงทะเบียนผู้ใช้"
            setBadge('sidebar-user-badge', userCount);
            setBadge('card-user-badge', userCount, 'รายการใหม่');

            // 2. อัปเดตป้ายฝั่ง "อนุมัติคำขอเบิก"
            setBadge('sidebar-req-badge', reqCount);
            setBadge('card-req-badge', reqCount, 'รายการใหม่');

            // 3. อัปเดตกระดิ่งรวมบน Navbar (ถ้ามี)
            setBadge('nav-noti-badge', totalCount);

            // 4. แจ้งเตือนมุมจอเมื่อมีรายการเข้ามาเพิ่มระหว่างเปิดหน้าเว็บค้างไว้
            if (typeof Swal !== 'undefined') {
                if (prevReqCount !== null && reqCount > prevReqCount) {
                    Swal.fire({
                        toast: true, position: 'top-end', icon: 'info',
                        title: `มีคำขอเบิกพัสดุใหม่ ${reqCount - prevReqCount} รายการ!`,
                        showConfirmButton: false, timer: 4000, timerProgressBar: true
                    });
                } else if (prevUserCount !== null && userCount > prevUserCount) {
                    Swal.fire({
                        toast: true, position: 'top-end', icon: 'info',
                        title: `มีผู้ลงทะเบียนรออนุมัติใหม่ ${userCount - prevUserCount} คน!`,
                        showConfirmButton: false, timer: 4000, timerProgressBar: true
                    });
                }
            }

            // 5. อัปเดตรายการใน Dropdown กระดิ่ง (ถ้าวางโค้ดกระดิ่งไว้บนหน้าเว็บ)
            const notiList = document.getElementById('nav-noti-list');
            const headerEl = notiList?.querySelector('.dropdown-header')?.parentElement;
            if (notiList && headerEl) {
                notiList.querySelectorAll('.noti-item').forEach(el => el.remove());
                if (reqCount > 0 && Array.isArray(data.items)) {
                    let html = '';
                    data.items.forEach(item => {
                        html += `
                            <li class="noti-item">
                                <a class="dropdown-item py-2 border-bottom" href="index.php?page=request_view&id=${item.request_id}">
                                    <div class="fw-bold text-dark small"><i class="bi bi-file-earmark-text text-warning me-1"></i> ${item.request_no}</div>
                                    <div class="text-muted" style="font-size: 0.7rem;">ใช้วันที่: ${item.use_date}</div>
                                </a>
                            </li>`;
                    });
                    headerEl.insertAdjacentHTML('afterend', html);
                } else {
                    headerEl.insertAdjacentHTML('afterend', '<li class="noti-item"><span class="dropdown-item text-muted small text-center py-3">ไม่มีรายการใหม่</span></li>');
                }
            }

            prevUserCount = userCount;
            prevReqCount  = reqCount;
        })
        .catch(err => console.error('Notification error:', err));
}

document.addEventListener('DOMContentLoaded', () => {
    fetchAdminNotifications();
    setInterval(fetchAdminNotifications, 30000);
});