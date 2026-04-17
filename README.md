# ⚡ Lumina — Invoice & Billing System

A professional, full-featured Invoice & Billing System built with PHP (backend) and HTML/CSS/JavaScript (frontend).

---

## 📁 Project Structure

```
invoice-system/
├── index.html          ← Login / Register page
├── app.html            ← Main application (all screens)
├── database.sql        ← Database setup script
├── api/
│   ├── config.php      ← DB connection & helpers
│   ├── auth.php        ← Login, register, logout
│   ├── clients.php     ← Client CRUD API
│   ├── invoices.php    ← Invoice CRUD API
│   ├── payments.php    ← Payment tracking API
│   └── reports.php     ← Dashboard & analytics API
└── README.md
```

---

## 🚀 Setup Instructions (Laragon)

### 1. Place project files
Copy the entire `invoice-system` folder into:
```
C:\laragon\www\invoice-system\
```

### 2. Create the database
Open **phpMyAdmin** (http://localhost/phpmyadmin) and:
- Click **Import**
- Select `database.sql`
- Click **Go**

Or run in MySQL terminal:
```sql
source C:/laragon/www/invoice-system/database.sql
```

### 3. Configure database credentials (if needed)
Edit `api/config.php` — defaults are:
```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'invoice_system');
```

### 4. Open the app
Visit: **http://localhost/invoice-system/**

---

## ✅ Features

| Screen | Features |
|---|---|
| **Login / Register** | Secure auth with password hashing |
| **Dashboard** | Stats overview, recent invoices, revenue chart |
| **Invoices** | Create/edit/delete, line items, tax, discount, status |
| **Clients** | Full client management with contact info |
| **Payment Tracking** | Record payments, multiple payment methods |
| **Reports** | Monthly trends, client revenue, financial summary |
| **Export PDF** | Generate professional PDF invoices with one click |

---

## 🔐 Security
- Passwords hashed with `password_hash()` (bcrypt)
- PHP sessions for authentication
- Prepared statements (no SQL injection)
- Per-user data isolation (users only see their own data)

---

## 💡 Tech Stack
- **Frontend**: HTML5, CSS3, Vanilla JavaScript
- **Backend**: PHP 8+
- **Database**: MySQL (via Laragon)
- **PDF**: jsPDF + AutoTable (CDN)
- **Fonts**: Cormorant Garamond + DM Sans (Google Fonts)
