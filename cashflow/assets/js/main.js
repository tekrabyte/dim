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

// --- Itemized products management (Transactions form) ---
let itemizedItems = [];

function addItemRow() {
    const tbody  = document.getElementById('itemTableBody');
    const idx    = itemizedItems.length;
    itemizedItems.push({ product: '', price: 0, qty: 1 });

    const tr = document.createElement('tr');
    tr.id = 'item-row-' + idx;
    tr.innerHTML = `
        <td><input type="text" class="form-control form-control-sm" placeholder="Nama produk" 
            data-testid="item-product-${idx}"
            onchange="itemizedItems[${idx}].product = this.value; calcTotal();"
            oninput="itemizedItems[${idx}].product = this.value;"></td>
        <td><input type="number" class="form-control form-control-sm" placeholder="Qty" value="1" min="1"
            data-testid="item-qty-${idx}"
            onchange="itemizedItems[${idx}].qty = parseInt(this.value)||1; calcTotal();"
            style="max-width:70px"></td>
        <td><input type="number" class="form-control form-control-sm" placeholder="Harga" min="0"
            data-testid="item-price-${idx}"
            onchange="itemizedItems[${idx}].price = parseFloat(this.value)||0; calcTotal();"></td>
        <td class="item-subtotal" id="subtotal-${idx}">Rp 0</td>
        <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeItemRow(${idx})" data-testid="btn-remove-item-${idx}">
            <i class="bi bi-trash"></i></button></td>
    `;
    tbody.appendChild(tr);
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
    const totalEl = document.getElementById('itemizedTotal');
    if (totalEl) totalEl.textContent = formatRupiah(total);
    const amountInput = document.getElementById('amount');
    if (amountInput && total > 0) amountInput.value = total;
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
            itemizedItems[idx] = { product: item.product || item.product_name || '', price: parseFloat(item.unit_price || item.price || 0), qty: parseInt(item.quantity || item.qty || 1) };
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

// --- Print nota ---
function printNota() {
    window.print();
}

// --- Initialize date to today if empty ---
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
