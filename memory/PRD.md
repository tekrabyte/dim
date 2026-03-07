# PRD - Cashflow Qyudimsum

## Problem Statement
Membangun aplikasi manajemen arus kas standalone berbasis PHP Native + MySQL untuk bisnis dimsum "Qyudimsum". Konversi dari React/TypeScript ke PHP native, dengan database MySQL lengkap, sistem login, dan semua data tersimpan ke database.

## Architecture
- **Stack**: PHP 8.2 Native (no framework), MySQL/MariaDB, Bootstrap 5.3, Chart.js, Bootstrap Icons
- **Server**: PHP built-in server on port 3000 (via supervisor yarn script override)
- **Database**: MySQL - cashflow_qyudimsum
- **Auth**: PHP Session-based

## Core Requirements (Static)
1. Standalone PHP application
2. MySQL database for all data
3. Login / User Management (admin/user roles)
4. Indonesian language UI
5. Red color theme (#B91C1C)

## Database Schema
- `users` - id, username, email, password (bcrypt), full_name, role (admin/user), is_active
- `outlets` - id, name, address, phone, is_active
- `payment_methods` - id, name, category, sub_category, fee_type (none/percentage/flat), fee_value, is_enabled
- `categories` - id, name, type (income/expense), description, is_default
- `transactions` - id, title, type, amount, category_id, payment_method_id, outlet_id, description, note, image_url, transaction_date, transaction_time, created_by
- `transaction_items` - id, transaction_id, product_name, quantity, unit_price, total_price, sort_order

## What's Been Implemented

### 2026-03-07: MVP Complete
- PHP Native application running on port 3000
- Login page with red dimsum branding
- Dashboard: summary cards, trend chart, outlet breakdown, recent transactions
- Transactions CRUD: list, add, edit, delete with filters (daily/weekly/monthly, outlet, payment, type, search)
- Nota/Struk viewer: modal with itemized products, qty, price, total, print support
- Outlet management: CRUD with transaction count protection
- Payment Methods management: CRUD with status toggle + fee field (% or flat)
- Categories management: CRUD, split view income/expense
- Users management: CRUD with admin/user roles, password management
- Sidebar navigation with role-based access (admin-only pages)
- Flash messages, responsive design

### 2026-03-07: Fee Field for Payment Methods
- Added `fee_type` (none/percentage/flat) and `fee_value` columns to payment_methods
- Form: dynamic fee section - Jenis Fee dropdown, value input shows/hides based on type
- Table: Fee badge (yellow for %, blue for flat, gray for none)
- Hint text for each fee type

### 2026-03-07: database.sql
- File `/app/cashflow/database.sql` (226 baris) siap import
- Berisi: DROP+CREATE semua tabel, index, foreign key, data awal (2 user, 3 outlet, 7 metode, 10 kategori, 8 transaksi contoh + nota)
- Cara import: `mysql -u root -p < database.sql` atau via phpMyAdmin Import
- **Modal scroll**: CSS fix dengan `dvh`, `min-height:0` (flexbox critical), `overscroll-behavior-y`, `-webkit-overflow-scrolling:touch` — bekerja di mobile + desktop
- **`fee_amount` column** di tabel transactions — disimpan ke DB saat transaksi dibuat/diedit
- **Fee otomatis** terhitung + tersimpan sebagai `fee_amount` (hidden input diupdate oleh `updateFeePreview()`)
- **Nota** menampilkan Subtotal → Fee (% info) → TOTAL (subtotal + fee)
- **Custom date range** filter: tombol "Kustom" → tampilkan date picker Dari-Sampai + Terapkan
- **Export CSV/PDF** menggunakan `date_from`/`date_to` custom + kolom Fee (Rp) di CSV & PDF

## Default Credentials
- Admin: admin / admin123
- Kasir: kasir / admin123

## File Structure
```
/app/cashflow/
├── index.php          # Router
├── router.php         # PHP built-in server router
├── config/
│   ├── database.php
│   └── config.php
├── includes/
│   ├── auth.php
│   ├── functions.php
│   ├── header.php
│   ├── sidebar.php
│   └── footer.php
├── pages/
│   ├── login.php
│   ├── dashboard.php
│   ├── transactions.php
│   ├── outlets.php
│   ├── payment_methods.php
│   ├── categories.php
│   └── users.php
├── api/
│   └── nota.php
├── assets/
│   ├── css/style.css
│   └── js/main.js
└── uploads/
```

## Prioritized Backlog

### P0 - Critical
- None currently

### P1 - High Priority
- Export laporan ke PDF/Excel
- Cetak nota langsung (print-ready)
- Fee otomatis terhitung saat input transaksi

### P2 - Medium
- Recurring transactions
- Attachment/foto bukti upload
- Laporan bulanan per kategori

### Future / Backlog
- Multi-user session tracking
- Notifikasi saldo rendah
- Grafik pie breakdown pengeluaran
- Mobile app wrapper (PWA)
