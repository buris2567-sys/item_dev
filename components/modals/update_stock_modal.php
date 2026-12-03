<!-- Modal แก้ไขจำนวนสต็อก (ฟอร์มเดิม) -->
<div class="modal fade" id="updateStockModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form id="updateStockForm" action="actions/admin/item_update_stock.php" method="POST"
              onsubmit="event.preventDefault(); checkStock();" novalidate
              class="modal-content border-dark rounded-0" style="border-width: 2px !important;">
            <div class="modal-header border-dark bg-white" style="border-bottom-width: 2px !important;">
                <h5 class="modal-title fw-bold" id="us_title">แก้ไขจำนวนสต็อก</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 bg-white">
                <input type="hidden" name="item_id" id="us_item_id">
                
                <!-- จำนวนปัจจุบัน -->
                <div class="row align-items-center mb-4">
                    <div class="col-6 fw-bold small">จำนวนปัจจุบันในคลัง:</div>
                    <div class="col-6">
                        <div class="bg-light border border-secondary text-center py-2 fw-bold" id="us_current_display">0</div>
                        <input type="hidden" id="us_current_val" value="0">
                    </div>
                </div>

                <!-- เลือกดำเนินการ -->
                <div class="row mb-4">
                    <div class="col-12 fw-bold small mb-2">เลือกดำเนินการ:</div>
                    <div class="col-12 ps-4">
                        <div class="form-check mb-2">
                            <input class="form-check-input border-dark" type="radio" name="action_type" id="act_add" value="add" checked onchange="calcStock()">
                            <label class="form-check-label fw-bold" for="act_add">เพิ่มสต็อก (+)</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input border-dark" type="radio" name="action_type" id="act_reduce" value="reduce" onchange="calcStock()">
                            <label class="form-check-label fw-bold" for="act_reduce">ลดสต็อก (-)</label>
                        </div>
                    </div>
                </div>

                <!-- จำนวนที่ต้องการ -->
                <div class="row align-items-center mb-4">
                    <div class="col-6 fw-bold small">จำนวนที่ต้องการเพิ่ม/ลด:</div>
                    <div class="col-6 d-flex align-items-center">
                        <i class="bi bi-dash-circle fs-4 me-2" style="cursor:pointer;" onclick="adjustQty(-1)"></i>
                        <input type="number" name="quantity" id="us_qty" class="form-control text-center border-warning border-2 fw-bold rounded-0" value="0" min="1" oninput="calcStock()">
                        <i class="bi bi-plus-circle fs-4 ms-2" style="cursor:pointer;" onclick="adjustQty(1)"></i>
                    </div>
                </div>

                <!-- จำนวนสุทธิ -->
                <div class="row align-items-center">
                    <div class="col-6 fw-bold small">จำนวนสุทธิหลังการปรับปรุง:</div>
                    <div class="col-6">
                        <div class="bg-info bg-opacity-25 border border-dark text-center py-2 fw-bold fs-5" id="us_net_display">0</div>
                    </div>
                </div>
            </div>
            
            <div class="modal-footer bg-light border-dark justify-content-center" style="border-top-width: 2px !important;">
                <button type="submit" class="btn btn-warning border-dark rounded-0 fw-bold px-4 shadow-sm">บันทึก</button>
                <button type="button" class="btn btn-light border-dark rounded-0 fw-bold px-4 shadow-sm" data-bs-dismiss="modal">ยกเลิก</button>
            </div>
        </form>
    </div>
</div>

<!-- Popup แจ้งเตือน / ยืนยัน -->
<!-- Popup แจ้งเตือน / ยืนยัน (ขนาดเท่าป๊อปอัปเดิม) -->
<div class="modal fade" id="stockPopupModal" tabindex="-1" style="z-index: 1065; background: rgba(0,0,0,0.4);">
    <div class="modal-dialog modal-dialog-centered">
        <div id="sp_content" class="modal-content border-dark rounded-0 shadow" style="border-width: 2px !important;">
            <div class="modal-body p-4 text-center bg-white d-flex flex-column justify-content-center">
                <h5 class="fw-bolder mb-3" id="sp_title"></h5>
                <div id="sp_desc"></div>
            </div>
            <div class="modal-footer bg-light border-dark justify-content-center" style="border-top-width: 2px !important;" id="sp_footer"></div>
        </div>
    </div>
</div>

<script>
function openUpdateStockModal(id, name, current) {
    document.getElementById('us_title').innerText = 'แก้ไขจำนวนสต็อก: ' + name;
    document.getElementById('us_item_id').value = id;
    document.getElementById('us_current_val').value = current;
    document.getElementById('us_current_display').innerText = current;
    document.getElementById('act_add').checked = true;
    document.getElementById('us_qty').value = 0;
    calcStock();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('updateStockModal')).show();
}

function adjustQty(amount) {
    let input = document.getElementById('us_qty');
    let val = parseInt(input.value) || 0;
    if (val + amount >= 0) input.value = val + amount;
    calcStock();
}

function calcStock() {
    let current = parseInt(document.getElementById('us_current_val').value) || 0;
    let qty = parseInt(document.getElementById('us_qty').value) || 0;
    let isAdd = document.getElementById('act_add').checked;
    let net = isAdd ? (current + qty) : (current - qty);
    document.getElementById('us_net_display').innerText = net < 0 ? 0 : net;
}

function openPopup(titleHtml, descHtml, isConfirm) {
    document.getElementById('sp_title').innerHTML = titleHtml;
    document.getElementById('sp_desc').innerHTML = descHtml;
    document.getElementById('sp_footer').innerHTML = isConfirm
        ? `<button type="button" class="btn btn-warning border-dark rounded-0 fw-bold px-4 shadow-sm" onclick="document.getElementById('updateStockForm').submit()">ใช่</button>
           <button type="button" class="btn btn-light border-dark rounded-0 fw-bold px-4 shadow-sm" onclick="closePopup()">ไม่</button>`
        : `<button type="button" class="btn btn-dark rounded-0 fw-bold px-4 shadow-sm" onclick="closePopup()">รับทราบ</button>`;

    // ดึงความสูงและตำแหน่งของป๊อปอัปเดิมมาใส่ให้ครอบทับกันพอดี
    const baseModal = document.getElementById('updateStockModal');
    const baseForm  = document.getElementById('updateStockForm');
    const popupEl   = document.getElementById('stockPopupModal');
    const spContent = document.getElementById('sp_content');

    if (baseForm && spContent) {
        spContent.style.minHeight = baseForm.offsetHeight + 'px';
    }
    if (baseModal && popupEl) {
        popupEl.style.paddingRight = baseModal.style.paddingRight;
    }

    bootstrap.Modal.getOrCreateInstance(popupEl, { backdrop: false }).show();
}

function closePopup() {
    bootstrap.Modal.getOrCreateInstance(document.getElementById('stockPopupModal')).hide();
}

function checkStock() {
    let current = parseInt(document.getElementById('us_current_val').value) || 0;
    let qty = parseInt(document.getElementById('us_qty').value) || 0;
    let isAdd = document.getElementById('act_add').checked;

    if (qty <= 0) {
        openPopup(
            'ระบุจำนวนไม่ถูกต้อง',
            `<div class="bg-warning bg-opacity-25 border border-warning p-2 fw-bold text-dark">กรุณากรอกจำนวนมากกว่า 0 ชิ้น</div>`,
            false
        );
        return;
    }

    if (!isAdd && qty > current) {
        openPopup(
            '<span class="text-danger">ลบจำนวนเกินกว่า Stock ที่มีไม่ได้</span>',
            `<div class="bg-warning bg-opacity-25 border border-warning p-2 fw-bold text-dark">
                ปัจจุบันมี <span class="bg-success text-white px-2 py-0 fw-bold">${current}</span> ชิ้น
                </div>
                <div class="bg-danger bg-opacity-10 border border-danger p-2 text-dark">
                ลดออกเกินกว่า <span class="bg-danger text-white px-2 py-0 fw-bold">${qty}</span> ชิ้น
            
                </div>`,
            false
        );
        return;
    }

    if (isAdd) {
        openPopup(
            'คุณแน่ใจว่าจะเพิ่มใช่หรือไม่?',
            `<div class="bg-success bg-opacity-10 border border-success p-2 fw-bold text-success">เพิ่มสต็อก +${qty} ชิ้น</div>`,
            true
        );
    } else {
        openPopup(
            'คุณแน่ใจว่าจะลดใช่หรือไม่?',
            `<div class="bg-warning bg-opacity-25 border border-warning p-2 fw-bold text-dark">ลดสต็อก -${qty} ชิ้น</div>`,
            true
        );
    }
}
</script>