# 🔗 DAFTAR LENGKAP PERMALINK - Qyudimsum POS System

## 📱 **PUBLIC ACCESS (Tanpa Login)**

### Homepage / Kiosk (Self-Service)
```
URL: http://yourdomain.com/
atau: http://yourdomain.com/?p=kiosk
```
**Akses:** Semua orang (customer umum)  
**Fitur:** 
- Pilih outlet
- Browse menu & produk
- Add to cart
- Checkout (auto-create customer)
- Pembayaran tanpa login

---

### Dine-in (QR Code Scan)
```
URL: http://yourdomain.com/?p=dinein
atau: http://yourdomain.com/?p=dinein&table={QR_TOKEN}
```
**Akses:** Customer dengan scan QR di meja  
**Fitur:**
- QR Scanner untuk auto-detect meja
- Pilih outlet manual (jika tidak scan)
- Order makanan untuk dine-in
- Upload bukti pembayaran (transfer/QRIS)

---

### Takeaway (Pesan Bawa Pulang)
```
URL: http://yourdomain.com/?p=takeaway
atau: http://yourdomain.com/?p=takeaway&outlet={OUTLET_ID}
```
**Akses:** Customer umum  
**Fitur:**
- Pilih outlet
- Order takeaway
- Tanpa login (opsional login untuk tracking)

---

### Customer Login / Register
```
URL: http://yourdomain.com/?p=customer_login
```
**Akses:** Customer yang ingin tracking pesanan  
**Fitur:**
- Login customer
- Register customer baru (Nama, Email, Password, HP, Alamat)
- Redirect ke halaman tracking setelah login

---

### Customer Order Tracking
```
URL: http://yourdomain.com/?p=customer_orders
```
**Akses:** Customer yang sudah login  
**Fitur:**
- Lihat semua pesanan customer
- Status tracking real-time (Pending → Proses → Siap → Selesai)
- Detail pesanan & items
- Timeline visual

---

## 👨‍💼 **ADMIN / STAFF ACCESS (Perlu Login)**

### Admin/Staff Login
```
URL: http://yourdomain.com/?p=login
```
**Akses:** Admin, Manager, Kasir  
**Kredensial:**
- Admin: `admin` / `admin123`
- Kasir: `kasir` / `kasir123`

---

### Dashboard (Admin/Manager/Kasir)
```
URL: http://yourdomain.com/?p=dashboard
```
**Akses:** Admin, Manager, Kasir  
**Fitur:**
- Overview statistik (penjualan hari ini, bulan ini)
- Chart penjualan
- Recent orders dengan status management
- Update status pesanan (ACC, Proses, Siap, Selesai, Tolak)

---

### Point of Sale (POS)
```
URL: http://yourdomain.com/?p=pos
```
**Akses:** Kasir, Admin, Manager  
**Fitur:**
- Transaksi penjualan langsung
- Pilih produk, tambah ke cart
- Pilih metode pembayaran
- Print nota
- Auto-update stok & cashflow

---

### Transactions (Riwayat Transaksi)
```
URL: http://yourdomain.com/?p=transactions
```
**Akses:** Admin, Manager, Kasir (filter outlet sendiri)  
**Fitur:**
- Lihat semua transaksi
- Filter by date, outlet, status
- Detail transaksi
- Cetak nota

---

### Outlets (Master Outlet)
```
URL: http://yourdomain.com/?p=outlets
```
**Akses:** Admin, Manager only  
**Fitur:**
- CRUD outlets
- Upload QRIS statis per outlet
- Activate/deactivate outlet

---

### Products (Master Produk)
```
URL: http://yourdomain.com/?p=products
```
**Akses:** Admin, Manager only  
**Fitur:**
- CRUD produk
- Upload gambar produk
- Set harga, kategori, brand
- Aktif/nonaktif produk

---

### Inventory (Manajemen Stok)
```
URL: http://yourdomain.com/?p=inventory
```
**Akses:** Admin, Manager only  
**Fitur:**
- Lihat stok per outlet
- Adjust stok (+/-)
- **BULK TRANSFER** stok antar outlet
- Real-time stock display

---

### Categories & Brand
```
URL: http://yourdomain.com/?p=category_brand
```
**Akses:** Admin, Manager only  
**Fitur:**
- Manage kategori produk
- Manage brand produk

---

### Tables (Manajemen Meja)
```
URL: http://yourdomain.com/?p=tables
```
**Akses:** Admin, Manager only  
**Fitur:**
- CRUD tables
- Auto-generate QR code per meja
- Update status meja (Available, Occupied, Reserved)
- Download QR untuk print

---

### Customers (Manajemen Customer)
```
URL: http://yourdomain.com/?p=customers
```
**Akses:** Admin, Manager only  
**Fitur:**
- CRUD customers
- Manual reset password customer
- Lihat riwayat pesanan customer

---

### Staff / Users
```
URL: http://yourdomain.com/?p=users
```
**Akses:** Admin only  
**Fitur:**
- CRUD staff/users (kasir, manager)
- Assign outlet ke user
- Set role (admin, manager, kasir)

---

### Payment Methods
```
URL: http://yourdomain.com/?p=payment_methods
```
**Akses:** Admin, Manager only  
**Fitur:**
- CRUD metode pembayaran
- Set fee/charge per metode

---

### Promos
```
URL: http://yourdomain.com/?p=promos
```
**Akses:** Admin, Manager only  
**Fitur:**
- CRUD promo
- Set diskon, periode berlaku
- Aktif/nonaktif promo

---

### Reports (Laporan)
```
URL: http://yourdomain.com/?p=reports
```
**Akses:** Admin, Manager only  
**Fitur:**
- Laporan penjualan
- Laporan stok
- Export to Excel/PDF

---

### Settings (Konfigurasi Aplikasi)
```
URL: http://yourdomain.com/?p=settings
```
**Akses:** Admin only  
**Fitur:**
- **Resend API Configuration** (untuk email)
- Set From Email & From Name
- Tax Rate configuration

---

## 📊 **ROLE-BASED PERMALINK SUMMARY**

### 🌐 **PUBLIC (No Login Required)**
```
/                           → Kiosk (Homepage)
/?p=kiosk                   → Kiosk
/?p=dinein                  → Dine-in
/?p=takeaway                → Takeaway
/?p=customer_login          → Customer Login/Register
/?p=customer_orders         → Customer Order Tracking (need customer login)
```

### 🔑 **ADMIN (Full Access)**
```
/?p=login                   → Admin/Staff Login
/?p=dashboard               → Dashboard
/?p=pos                     → Point of Sale
/?p=transactions            → All Transactions
/?p=outlets                 → Outlets Management
/?p=products                → Products Management
/?p=inventory               → Inventory & Bulk Transfer
/?p=category_brand          → Categories & Brands
/?p=tables                  → Tables & QR Management
/?p=customers               → Customers Management
/?p=users                   → Staff/Users Management
/?p=payment_methods         → Payment Methods
/?p=promos                  → Promos Management
/?p=reports                 → Reports
/?p=settings                → App Settings
```

### 👔 **MANAGER (Same as Admin minus Users)**
```
Sama seperti Admin, kecuali:
- /?p=users (tidak bisa akses)
- /?p=settings (tidak bisa akses)
```

### 💰 **KASIR (Limited Access)**
```
/?p=login                   → Kasir Login
/?p=dashboard               → Dashboard (outlet sendiri)
/?p=pos                     → Point of Sale
/?p=transactions            → Transactions (outlet sendiri saja)
```

### 👤 **CUSTOMER (After Login)**
```
/?p=customer_login          → Login
/?p=customer_orders         → My Orders (tracking)
```

---

## 🎯 **QUICK ACCESS LINKS**

### For Customers:
- **Pesan Sekarang (Kiosk):** `http://yourdomain.com/`
- **Dine-in (Scan QR):** `http://yourdomain.com/?p=dinein`
- **Takeaway:** `http://yourdomain.com/?p=takeaway`
- **Track Pesanan:** `http://yourdomain.com/?p=customer_login`

### For Staff:
- **Admin Login:** `http://yourdomain.com/?p=login`
- **Dashboard:** `http://yourdomain.com/?p=dashboard`
- **POS Kasir:** `http://yourdomain.com/?p=pos`

---

## 🔐 **SECURITY NOTES**

1. **Public pages** tidak perlu autentikasi
2. **Admin/Staff pages** auto-redirect ke login jika belum login
3. **Customer pages** (customer_orders) perlu customer login
4. **Role-based access** diatur per halaman:
   - Admin: Full access
   - Manager: Semua kecuali Users & Settings
   - Kasir: Dashboard, POS, Transactions (outlet sendiri)

---

## 📱 **MOBILE vs DESKTOP**

Semua permalink responsive:
- **Desktop:** Split pane WhatsApp-style (kiosk, takeaway, dinein)
- **Mobile:** Single pane dengan floating cart di bottom

---

## 🚀 **PRODUCTION URL EXAMPLES**

Jika domain production: `https://qyudimsum.com`

```
https://qyudimsum.com/                        → Kiosk
https://qyudimsum.com/?p=dinein                → Dine-in
https://qyudimsum.com/?p=takeaway              → Takeaway
https://qyudimsum.com/?p=login                 → Admin Login
https://qyudimsum.com/?p=dashboard             → Dashboard
```

---

**Last Updated:** April 15, 2026  
**Version:** 2.0 (Bulk Transfer + Customer Tracking)
