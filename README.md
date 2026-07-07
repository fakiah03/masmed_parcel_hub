# MASMED Parcel Hub System

## Setup Instructions (Laragon)

### 1. Place Files
Move or copy the `masmed_parcel_hub/` folder into your Laragon web directory (usually):
```
C:\laragon\www\masmed_parcel_hub\
```

### 2. Create Database
1. Start **All** (Apache/Nginx & MySQL) in Laragon
2. Open **HeidiSQL** (or phpMyAdmin if installed) → Connect to MySQL
3. Create a new database named: `masmed_db`
4. Import the file: `database/masmed_db.sql`

### 3. Download phpqrcode
*(Note: I have already downloaded and placed this library in your folder for you, so you can skip this step!)*
If you ever need it manually:
Download from: https://github.com/t0k4rt/phpqrcode  
Place the contents inside: `lib/phpqrcode/`  
Required file: `lib/phpqrcode/qrlib.php`

### 4. Access the System
If you are using Laragon's auto-virtual hosts, open:
`http://masmed_parcel_hub.test/`

*(Alternatively, open: `http://localhost/masmed_parcel_hub/`)*

---

## Demo Accounts

| Role    | Email                  | Password  |
|---------|------------------------|-----------|
| Admin   | admin@masmed.edu.my    | Admin@1234  |
| Staff   | staff@masmed.edu.my    | Staff@1234  |
| Student | student@masmed.edu.my  | Student@1234|

---

## Project Structure
```
masmed_parcel_hub/
├── admin/          ← Admin module (11 pages)
├── api/            ← AJAX API endpoints
├── assets/css/     ← style.css (full theme)
├── assets/js/      ← app.js (global utilities)
├── auth/           ← Login, register, forgot password
├── config/         ← DB, constants, session
├── database/       ← SQL schema with sample data
├── includes/       ← Shared header, footer, functions
├── lib/phpqrcode/  ← QR code library (download separately)
├── staff/          ← Staff module (7 pages)
├── student/        ← Student module (9 pages)
├── uploads/        ← Profile pictures
└── index.php       ← Entry point / router
```

---

## Core Workflow
1. **Parcel Arrives** → Staff scans barcode → enters details → system auto-assigns locker
2. **Student Notified** → In-app notification sent immediately
3. **QR Code** → Student views QR code (refreshes every 60s)
4. **Collection** → Staff scans student's QR → validates token → confirms payment → releases locker
5. **Payment** → Base fee RM1.50 always + RM0.50/day after 7 free days
6. **Receipt** → Generated automatically, viewable and printable

---

## Technology Stack
- **Backend**: Native PHP 8.x (no framework)
- **Database**: MySQL via PDO (prepared statements)
- **Frontend**: HTML5, Bootstrap 5.3, Vanilla JS
- **Charts**: Chart.js (CDN)
- **QR Code**: phpqrcode library
- **Icons**: Bootstrap Icons
- **Font**: Montserrat (Google Fonts)
