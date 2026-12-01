<?php
if (!defined('APP_RUNNING')) exit('Forbidden');
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'Admin') exit('Unauthorized');

require_once 'config/db.php';

// ดึงตัวเลขนับสถานะ
$countAll      = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'User'")->fetchColumn();
$countWait     = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'User' AND approve_user = 0")->fetchColumn();
$countActive   = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'User' AND approve_user = 1")->fetchColumn();
$countInactive = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'User' AND approve_user = 2")->fetchColumn();

// ดึงข้อมูลผู้ใช้งาน (เพิ่ม email เพื่อแสดงใน Popup ยืนยัน)
$users = $pdo->query("
    SELECT user_id, username, full_name, email, created_at, approve_user, role 
    FROM users 
    WHERE role = 'User' 
    ORDER BY created_at DESC 
")->fetchAll();

$pageHeader = [
    'icon'  => 'bi-person-plus',
    'title' => 'จัดการคำร้องลงทะเบียนผู้ใช้ใหม่',
];
include 'components/ui/page_header.php';
?>

<!-- Card ตารางรายการคำขอ -->
<div class="card border-0 rounded-4 shadow-sm mb-5 border-warning border-top border-4 bg-white">
    <?php
    ob_start(); ?>
    <button type="button" class="btn btn-warning text-dark fw-bold px-3 py-1 rounded-pill filter-btn active" data-status="all">
        ทั้งหมด <span class="badge text-dark ms-1 rounded-pill fs-6"><?= $countAll ?></span>
    </button>
    <button type="button" class="btn bg-white border text-secondary fw-bold px-3 py-1 rounded-pill filter-btn" data-status="0">
        รอการพิจารณา <span class="badge bg-warning bg-opacity-25 text-warning ms-1 rounded-pill fs-6"><?= $countWait ?></span>
    </button>
    <button type="button" class="btn bg-white border text-secondary fw-bold px-3 py-1 rounded-pill filter-btn" data-status="1">
        อนุมัติแล้ว <span class="badge bg-success bg-opacity-25 text-success ms-1 rounded-pill fs-6"><?= $countActive ?></span>
    </button>
    <button type="button" class="btn bg-white border text-secondary fw-bold px-3 py-1 rounded-pill filter-btn" data-status="2">
        ไม่อนุมัติ <span class="badge bg-danger bg-opacity-25 text-danger ms-1 rounded-pill fs-6"><?= $countInactive ?></span>
    </button>
    <?php $extraHtml = ob_get_clean();

    $cardHeader = [
        'icon'   => 'bi-person-plus',
        'title'  => 'รายการคำร้องลงทะเบียนทั้งหมด',
        'search' => ['id' => 'searchUserInput', 'placeholder' => 'ชื่อ-นามสกุล ชื่อบัญชี...'],
        'extra'  => $extraHtml,
    ];
    include 'components/ui/card_header.php';
    ?>

    <div class="card-body p-0 table-responsive">
        <table class="table table-hover align-middle text-center mb-0">
            <thead class="table-light text-muted">
                <tr>
                    <th class="fw-bold py-3 border-0">ลำดับ</th>
                    <th class="fw-bold py-3 border-0 text-start">ชื่อ-นามสกุล</th>
                    <th class="fw-bold py-3 border-0">ชื่อบัญชี</th>
                    <th class="fw-bold py-3 border-0">วันที่สมัคร</th>
                    <th class="fw-bold py-3 border-0">สถานะ</th>
                    <th class="fw-bold py-3 border-0" style="width: 280px;">การจัดการ</th>
                </tr>
            </thead>
            <tbody class="border-top-0">
                <?php if (empty($users)): ?>
                    <tr>
                        <td colspan="6" class="text-center py-5 text-muted border-0">
                            <div class="bg-light rounded-circle d-inline-flex justify-content-center align-items-center mb-3 shadow-sm" style="width: 70px; height: 70px;">
                                <i class="bi bi-people fs-2 text-secondary opacity-50"></i>
                            </div>
                            <h6 class="fw-bold mb-0">ยังไม่มีรายการคำขอลงทะเบียน</h6>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($users as $index => $user):
                        $statusVal = (int)($user['approve_user'] ?? 0);
                        $badgeClass = 'rounded-pill px-3 py-2 fw-bold shadow-sm ';

                        if ($statusVal === 0) {
                            $statusText = 'รอการพิจารณา';
                            $badgeClass .= 'bg-warning text-dark';
                        } elseif ($statusVal === 1) {
                            $statusText = 'อนุมัติแล้ว';
                            $badgeClass .= 'bg-success text-white';
                        } else {
                            $statusText = 'ไม่อนุมัติ';
                            $badgeClass .= 'bg-danger text-white';
                        }
                    ?>
                        <tr class="user-row" data-status="<?= $statusVal ?>" style="border-bottom: 1px solid #f8f9fa;">
                            <td class="fw-bold text-muted py-3"><?= $index + 1 ?></td>

                            <td class="text-dark fw-semibold text-start user-fullname">
                                <?= htmlspecialchars($user['full_name'] ?? '') ?>
                            </td>

                            <td class="text-dark fw-semibold user-username">
                                <?= htmlspecialchars($user['username'] ?? '') ?>
                            </td>

                            <td class="text-muted"><?= date('d/m/Y H:i', strtotime($user['created_at'])) ?></td>

                            <td>
                                <span class="badge fs-6 fw-bold px-1 py-2 <?= $badgeClass ?>" style="min-width: 100px;">
                                    <?= htmlspecialchars($statusText) ?>
                                </span>
                            </td>

                            <td>
                                <div class="row g-2 justify-content-center">
                                    <div class="col-2">
                                        <a href="index.php?page=request_view_user&id=<?= (int)$user['user_id'] ?>" class="btn btn-sm btn-light border fw-bold w-100 shadow-sm" title="ดูรายละเอียด">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                    </div>
                                    <?php if ($statusVal === 0): ?>
                                        <div class="col-4">
                                            <button type="button"
                                                    class="btn btn-sm bg-success bg-opacity-25 text-success fw-bold w-100 shadow-sm user-action-btn"
                                                    data-user-id="<?= (int)$user['user_id'] ?>"
                                                    data-fullname="<?= htmlspecialchars($user['full_name'] ?? '-') ?>"
                                                    data-username="<?= htmlspecialchars($user['username'] ?? '-') ?>"
                                                    data-email="<?= htmlspecialchars($user['email'] ?? '-') ?>"
                                                    data-action="approve">
                                                <i class="bi bi-check2"></i> อนุมัติ
                                            </button>
                                        </div>
                                        <div class="col-5">
                                            <button type="button"
                                                    class="btn btn-sm bg-danger bg-opacity-25 text-danger fw-bold w-100 shadow-sm user-action-btn"
                                                    data-user-id="<?= (int)$user['user_id'] ?>"
                                                    data-fullname="<?= htmlspecialchars($user['full_name'] ?? '-') ?>"
                                                    data-username="<?= htmlspecialchars($user['username'] ?? '-') ?>"
                                                    data-email="<?= htmlspecialchars($user['email'] ?? '-') ?>"
                                                    data-action="reject">
                                                <i class="bi bi-x"></i> ไม่อนุมัติ
                                            </button>
                                        </div>
                                    <?php else: ?>
                                        <div class="col-4"><button class="btn btn-sm disabled w-100" style="opacity: 0;">-</button></div>
                                        <div class="col-5"><button class="btn btn-sm disabled w-100" style="opacity: 0;">-</button></div>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>

                <tr id="noDataSearchRowUser" style="display: none;">
                    <td colspan="6" class="text-center py-5 text-muted border-0">
                        <h6 class="fw-bold mb-0">ไม่พบรายการที่ค้นหา</h6>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <?php
    $paginationWrapperId = 'userPaginationWrapper';
    include 'components/ui/card_footer_pagination.php';
    ?>
</div>

<!-- Popup Modal ยืนยันการอนุมัติ/ไม่อนุมัติจากหน้าตาราง -->
<div class="modal fade" id="listConfirmUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <form action="actions/admin/user_approve.php" method="POST" id="listUserApproveForm">
                <input type="hidden" name="user_id" id="listModalUserId" value="">
                <input type="hidden" name="action" id="listModalAction" value="">

                <div class="modal-body p-4 text-center">
                    <div id="listModalIconWrap" class="rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width: 68px; height: 68px;">
                        <i id="listModalIcon" class="bi fs-1"></i>
                    </div>
                    <h5 class="fw-bold text-dark mb-2" id="listModalTitle"></h5>
                    <p class="text-muted mb-3 small" id="listModalDesc"></p>

                    <div class="bg-light rounded-3 p-3 text-start small border">
                        <div class="mb-1"><span class="text-muted">ชื่อ-นามสกุล:</span> <strong class="text-dark" id="listModalFullname"></strong></div>
                        <div class="mb-1"><span class="text-muted">ชื่อบัญชี:</span> <strong class="text-dark" id="listModalUsername"></strong></div>
                        <div><span class="text-muted">ส่งอีเมลแจ้งผลไปที่:</span> <strong class="text-primary" id="listModalEmail"></strong></div>
                    </div>
                </div>

                <div class="modal-footer border-0 px-4 pb-4 pt-0 justify-content-center gap-2">
                    <button type="button" class="btn btn-light border rounded-pill px-4 fw-semibold" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="submit" id="listModalSubmitBtn" class="btn rounded-pill px-4 fw-bold shadow-sm">ยืนยัน</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="assets/js/table_pagination.js"></script>
<script>
document.addEventListener("DOMContentLoaded", function() {
    // --- 1. เปิด Modal ยืนยันเมื่อคลิกปุ่มในตาราง ---
    document.querySelectorAll('.user-action-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const action   = this.dataset.action;
            const iconWrap = document.getElementById('listModalIconWrap');
            const icon     = document.getElementById('listModalIcon');
            const title    = document.getElementById('listModalTitle');
            const desc     = document.getElementById('listModalDesc');
            const submit   = document.getElementById('listModalSubmitBtn');

            document.getElementById('listModalUserId').value        = this.dataset.userId;
            document.getElementById('listModalAction').value        = action;
            document.getElementById('listModalFullname').textContent = this.dataset.fullname;
            document.getElementById('listModalUsername').textContent = this.dataset.username;
            document.getElementById('listModalEmail').textContent    = this.dataset.email;

            if (action === 'approve') {
                iconWrap.style.backgroundColor = '#d1e7dd';
                iconWrap.style.color = '#198754';
                icon.className = 'bi bi-person-check-fill fs-1';
                title.textContent = 'ยืนยันการอนุมัติผู้ใช้งาน?';
                desc.textContent = 'ระบบจะเปิดสิทธิ์การเข้าใช้งานและส่งอีเมลแจ้งผู้ลงทะเบียนทันที';
                submit.className = 'btn btn-success rounded-pill px-4 fw-bold shadow-sm';
                submit.innerHTML = '<i class="bi bi-check-lg me-1"></i> ยืนยันอนุมัติ';
            } else {
                iconWrap.style.backgroundColor = '#f8d7da';
                iconWrap.style.color = '#dc3545';
                icon.className = 'bi bi-person-x-fill fs-1';
                title.textContent = 'ยืนยันการไม่อนุมัติผู้ใช้งาน?';
                desc.textContent = 'ระบบจะปฏิเสธคำร้องนี้และส่งอีเมลแจ้งผลให้ผู้ลงทะเบียนทราบ';
                submit.className = 'btn btn-danger rounded-pill px-4 fw-bold shadow-sm';
                submit.innerHTML = '<i class="bi bi-x-lg me-1"></i> ยืนยันไม่อนุมัติ';
            }

            bootstrap.Modal.getOrCreateInstance(document.getElementById('listConfirmUserModal')).show();
        });
    });

    document.getElementById('listUserApproveForm')?.addEventListener('submit', function() {
        const submit = document.getElementById('listModalSubmitBtn');
        submit.disabled = true;
        submit.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>กำลังส่งอีเมล...';
    });

    // --- 2. ระบบค้นหาและตัวกรองสถานะ ---
    let currentStatusFilter = 'all';
    const searchBox = document.getElementById('searchUserInput');
    const rows = document.querySelectorAll('.user-row');
    const noMatchRow = document.getElementById('noDataSearchRowUser');

    function applyFilterAndSearch() {
        const keyword = searchBox ? searchBox.value.toLowerCase().trim() : '';
        let visibleCount = 0;

        rows.forEach(row => {
            const rowStatus = row.getAttribute('data-status');
            const rowName = row.querySelector('.user-fullname').textContent.toLowerCase();
            const rowAccount = row.querySelector('.user-username').textContent.toLowerCase();

            const matchStatus = (currentStatusFilter === 'all' || rowStatus === currentStatusFilter);
            const matchKeyword = rowName.includes(keyword) || rowAccount.includes(keyword);

            if (matchStatus && matchKeyword) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
            }
        });

        if (noMatchRow) {
            noMatchRow.style.display = (visibleCount === 0 && rows.length > 0) ? '' : 'none';
        }
    }

    if (searchBox) {
        searchBox.addEventListener('input', applyFilterAndSearch);
    }

    document.querySelectorAll('.filter-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            document.querySelectorAll('.filter-btn').forEach(b => {
                b.classList.remove('btn-warning', 'text-dark', 'btn-success', 'btn-danger', 'text-white', 'active');
                b.classList.add('bg-white', 'border', 'text-secondary');
            });

            this.classList.remove('bg-white', 'border', 'text-secondary');
            this.classList.add('active');

            currentStatusFilter = this.getAttribute('data-status');

            if (currentStatusFilter === 'all') this.classList.add('btn-warning', 'text-dark');
            else if (currentStatusFilter === '1') this.classList.add('btn-success', 'text-white');
            else if (currentStatusFilter === '2') this.classList.add('btn-danger', 'text-white');
            else this.classList.add('btn-warning', 'text-dark');

            applyFilterAndSearch();
        });
    });

    // --- 3. ระบบแบ่งหน้า (Pagination) ---
    if (typeof initTablePagination === 'function') {
        initTablePagination({
            rowSelector: '.user-row',
            wrapperSelector: '#userPaginationWrapper',
            noDataSelector: '#noDataSearchRowUser',
            triggerInputs: searchBox ? [searchBox] : [],
            filterLogic: function(row) {
                if (!searchBox) return true;
                const keyword = searchBox.value.toLowerCase().trim();
                const rowStatus = row.getAttribute('data-status');
                const rowName = row.querySelector('.user-fullname').textContent.toLowerCase();
                const rowAccount = row.querySelector('.user-username').textContent.toLowerCase();

                const matchStatus = (currentStatusFilter === 'all' || rowStatus === currentStatusFilter);
                return matchStatus && (rowName.includes(keyword) || rowAccount.includes(keyword));
            }
        });
    }
});
</script>