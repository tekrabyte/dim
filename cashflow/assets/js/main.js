// ============================================
// Cashflow Qyudimsum - Main JS
// ============================================

// --- Sidebar Toggle (Mobile) ---
function toggleSidebar() {
    const sidebar  = document.getElementById('sidebar');
    const overlay  = document.getElementById('sidebarOverlay');
    sidebar.classList.toggle('open');
    if (overlay) overlay.classList.toggle('show');
}

// --- Auto-dismiss alerts after 4s ---
document.addEventListener('DOMContentLoaded', function () {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(function (alert) {
        setTimeout(function () {
            const bsAlert = new bootstrap.Alert(alert);
            if (bsAlert) bsAlert.close();
        }, 4000);
    });
});

// --- Confirm delete helper ---
function confirmDelete(msg) {
    return confirm(msg || 'Yakin ingin menghapus data ini?');
}

// --- Format number as Rupiah ---
function formatRupiah(num) {
    return 'Rp ' + parseFloat(num || 0).toLocaleString('id-ID', { minimumFractionDigits: 0 });
}

// ============================================
// ITEMIZED PRODUCTS
// ============================================
let itemizedItems = [];

function addItemRow() {
    const tbody = document.getElementById('itemTableBody');
    const idx   = itemizedItems.length;
    itemizedItems.push({ product: '', price: 0, qty: 1 });

    const tr = document.createElement('tr');
    tr.id = 'item-row-' + idx;
    tr.innerHTML = `
        <td>
            <input type="text" class="form-control form-control-sm" placeholder="Nama produk"
                data-testid="item-product-${idx}"
                oninput="itemizedItems[${idx}].product = this.value;">
        </td>
        <td>
            <input type="number" class="form-control form-control-sm" placeholder="Qty" value="1" min="1"
                data-testid="item-qty-${idx}"
                style="max-width:70px"
                oninput="itemizedItems[${idx}].qty = parseInt(this.value)||1; calcTotal();">
        </td>
        <td>
            <input type="number" class="form-control form-control-sm" placeholder="Harga" min="0"
                data-testid="item-price-${idx}"
                oninput="itemizedItems[${idx}].price = parseFloat(this.value)||0; calcTotal();">
        </td>
        <td class="item-subtotal fw-semibold" id="subtotal-${idx}">Rp 0</td>
        <td>
            <button type="button" class="btn btn-sm btn-outline-danger"
                onclick="removeItemRow(${idx})" data-testid="btn-remove-item-${idx}">
                <i class="bi bi-trash"></i>
            </button>
        </td>
    `;
    tbody.appendChild(tr);
    tbody.querySelector(`#item-row-${idx} input`).focus();
}

function removeItemRow(idx) {
    itemizedItems[idx] = null;
    const row = document.getElementById('item-row-' + idx);
    if (row) row.remove();
    calcTotal();
}

function calcTotal() {
    let total = 0;
    itemizedItems.forEach(function (item, idx) {
        if (!item) return;
        const sub = (item.qty || 1) * (item.price || 0);
        total += sub;
        const el = document.getElementById('subtotal-' + idx);
        if (el) el.textContent = formatRupiah(sub);
    });

    // Update Total Rincian display
    const totalEl = document.getElementById('itemizedTotal');
    if (totalEl) totalEl.textContent = formatRupiah(total);

    // Auto-fill Jumlah (amount) from rincian total
    const amountInput = document.getElementById('amount');
    if (amountInput && total > 0) {
        amountInput.value = total;
        updateFeePreview(); // recalculate fee with new amount
    }
}

function getItemizedJSON() {
    return JSON.stringify(itemizedItems.filter(function (i) { return i && i.product; }));
}

function loadItemized(jsonStr) {
    if (!jsonStr) return;
    try {
        const items = JSON.parse(jsonStr);
        itemizedItems = [];
        const tbody = document.getElementById('itemTableBody');
        if (tbody) tbody.innerHTML = '';
        items.forEach(function (item) {
            addItemRow();
            const idx = itemizedItems.length - 1;
            itemizedItems[idx] = {
                product : item.product || item.product_name || '',
                price   : parseFloat(item.unit_price || item.price || 0),
                qty     : parseInt(item.quantity || item.qty || 1)
            };
            const row = document.getElementById('item-row-' + idx);
            if (row) {
                row.querySelectorAll('input')[0].value = itemizedItems[idx].product;
                row.querySelectorAll('input')[1].value = itemizedItems[idx].qty;
                row.querySelectorAll('input')[2].value = itemizedItems[idx].price;
            }
        });
        calcTotal();
    } catch (e) { console.log('Invalid JSON items'); }
}

// ============================================
// FEE PREVIEW
// ============================================
// pmFeeData is injected from PHP as window.pmFeeData = {...}
function updateFeePreview() {
    const box     = document.getElementById('feePreviewBox');
    if (!box) return;

    const pmId    = document.getElementById('formPm') ? document.getElementById('formPm').value : '';
    const amount  = parseFloat(document.getElementById('amount') ? document.getElementById('amount').value : 0) || 0;
    const data    = (window.pmFeeData || {})[pmId];

    if (!pmId || !data || data.fee_type === 'none' || data.fee_value <= 0) {
        box.style.display = 'none';
        const feeInput = document.getElementById('feeAmountInput');
        if (feeInput) feeInput.value = '0';
        return;
    }

    let feeAmount = 0;
    let feeText   = '';
    let cls       = '';

    if (data.fee_type === 'percentage') {
        feeAmount = amount * data.fee_value / 100;
        feeText   = `Fee ${data.fee_value}% = ${formatRupiah(feeAmount)}`;
        cls       = '';
    } else if (data.fee_type === 'flat') {
        feeAmount = data.fee_value;
        feeText   = `Fee tetap ${data.name} = ${formatRupiah(feeAmount)}`;
        cls       = 'flat';
    }

    const netAmount = Math.max(0, amount - feeAmount);

    box.className = 'fee-preview-box ' + cls;
    box.innerHTML = `
        <div class="fee-preview-line"><i class="bi bi-info-circle-fill"></i> ${feeText}</div>
        <div class="fee-preview-line fee-net-amount"><i class="bi bi-wallet2"></i> Masuk rekening: ${formatRupiah(netAmount)}</div>
    `;
    box.style.display = 'flex';

    // Store computed fee amount in hidden input
    const feeInput = document.getElementById('feeAmountInput');
    if (feeInput) feeInput.value = feeAmount.toFixed(2);
}

// Attach fee preview listeners after DOM ready
document.addEventListener('DOMContentLoaded', function () {
    const pmSel = document.getElementById('formPm');
    const amtEl = document.getElementById('amount');
    if (pmSel) pmSel.addEventListener('change', updateFeePreview);
    if (amtEl) amtEl.addEventListener('input', updateFeePreview);
});

// ============================================
// MODAL RESET ON CLOSE
// ============================================
function resetTxModal() {
    document.getElementById('txModalTitle').innerHTML = '<i class="bi bi-plus-circle me-2 text-danger"></i>Tambah Transaksi';
    document.getElementById('formAction').value = 'add';
    document.getElementById('formId').value     = '';
    document.getElementById('formType').value   = 'income';
    document.getElementById('formTitle').value  = '';
    document.getElementById('amount').value     = '';
    document.getElementById('feeAmountInput').value = '0';
    document.getElementById('formCategory').value = '';
    document.getElementById('formPm').value       = '';
    document.getElementById('formOutlet').value   = '';
    document.getElementById('formDesc').value     = '';
    document.getElementById('formNote').value     = '';
    
    // Reset date and time to today/now
    const dateInput = document.getElementById('transaction_date');
    if (dateInput) dateInput.value = new Date().toISOString().split('T')[0];
    const timeInput = document.getElementById('transaction_time');
    if (timeInput) {
        const now = new Date();
        timeInput.value = now.getHours().toString().padStart(2,'0') + ':' + now.getMinutes().toString().padStart(2,'0');
    }

    // Clear file input
    const fileInput = document.querySelector('#txForm input[type="file"]');
    if (fileInput) fileInput.value = '';

    // Clear itemized items
    itemizedItems = [];
    const tbody = document.getElementById('itemTableBody');
    if (tbody) tbody.innerHTML = '';
    const totalEl = document.getElementById('itemizedTotal');
    if (totalEl) totalEl.textContent = 'Rp 0';

    // Hide fee preview
    const feeBox = document.getElementById('feePreviewBox');
    if (feeBox) feeBox.style.display = 'none';

    // Remove edit param from URL without reload
    const url = new URL(window.location);
    if (url.searchParams.has('edit')) {
        url.searchParams.delete('edit');
        window.history.replaceState({}, '', url);
    }
}

// Listen for modal close to reset
document.addEventListener('DOMContentLoaded', function () {
    const txModalEl = document.getElementById('txModal');
    if (txModalEl) {
        txModalEl.addEventListener('hidden.bs.modal', function () {
            resetTxModal();
        });
    }
});

// ============================================
// PRINT NOTA
// ============================================
function printNota() {
    window.print();
}

// ============================================
// DATE/TIME DEFAULTS
// ============================================
document.addEventListener('DOMContentLoaded', function () {
    const dateInput = document.getElementById('transaction_date');
    if (dateInput && !dateInput.value) {
        dateInput.value = new Date().toISOString().split('T')[0];
    }
    const timeInput = document.getElementById('transaction_time');
    if (timeInput && !timeInput.value) {
        const now = new Date();
        timeInput.value = now.getHours().toString().padStart(2,'0') + ':' + now.getMinutes().toString().padStart(2,'0');
    }
});
