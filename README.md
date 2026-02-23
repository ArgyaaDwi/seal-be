# SEAL | TECHNICAL TEST BE — Leave Permit API

> RESTful API untuk sistem manajemen pengajuan cuti karyawan, dibangun dengan **Laravel 12** + **Laravel Sanctum** + **OAuth Google**.

---

## 📋 Daftar Isi

- [Tech Stack](#-tech-stack)
- [Arsitektur Sistem](#-arsitektur-sistem)
- [Struktur Database](#-struktur-database)
- [Alur Autentikasi](#-alur-autentikasi)
- [Business Logic](#-business-logic)
- [Instalasi](#-instalasi)
- [Environment Setup](#-environment-setup)
- [Menjalankan Aplikasi](#-menjalankan-aplikasi)
- [API Endpoints](#-api-endpoints)
- [Role & Authorization](#-role--authorization)

---

## 🛠 Tech Stack

| Komponen       | Teknologi                     |
| -------------- | ----------------------------- |
| Framework      | Laravel 12                    |
| Authentication | Laravel Sanctum (Token-based) |
| OAuth          | Laravel Socialite (Google)    |
| Database       | PostgreSQL / MySQL            |
| File Storage   | Laravel Storage (public disk) |
| Authorization  | Custom Role Middleware        |

---

## 🏗 Arsitektur Sistem

Project ini menggunakan pola **Service Layer Architecture** untuk memisahkan tanggung jawab antar lapisan:

```
Request
   │
   ▼
[ Route ] ──── middleware: auth:sanctum, role
   │
   ▼
[ Form Request ] ──── validasi input (format, tipe, required)
   │
   ▼
[ Controller ] ──── menerima request, memanggil service, return response JSON
   │
   ▼
[ Service ] ──── semua business logic (hitung hari, cek kuota, cek overlap, buat ajuan cuti, update status)
   │
   ▼
[ Model ] ──── relasi, fillable
   │
   ▼
[ Database ]
```

### Pertimbangan Folder Services

- **Controller tetap tipis** — hanya handle HTTP request/response, tidak ada logika bisnis
- **Reusability** — service bisa dipanggil dari mana saja (controller lain, job, command, dll)
- **Testability** — business logic mudah di-unit test secara terpisah
- **Separation of Concerns** — setiap lapisan punya tanggung jawab yang jelas

### Struktur Folder

```
app/
├── Http/
│   ├── Controllers/
│   │   └── Api/
│   │       ├── AuthController.php
│   │       ├── OAuthController.php
│   │       └── LeavePermitController.php
│   ├── Middleware/
│   │   └── RoleMiddleware.php
│   └── Requests/
│       ├── LoginRequest.php
│       ├── StoreLeavePermitRequest.php
│       └── UpdateLeavePermitStatusRequest.php
├── Models/
│   ├── User.php
│   └── LeavePermit.php
└── Services/
    ├── AuthService.php
    └── LeaveService.php
```

---

## 🗄 Struktur Database

### Tabel `users`

| Kolom                   | Tipe      | Keterangan              |
| ----------------------- | --------- | ----------------------- |
| id                      | bigint    | Primary key             |
| name                    | varchar   | Nama pengguna           |
| email                   | varchar   | Email unik              |
| email_verified_at       | timestamp | Waktu verifikasi email  |
| password                | varchar   | Password ter-hash       |
| role                    | enum      | `employee` atau `admin` |
| remember_token          | varchar   | Token remember me       |
| created_at / updated_at | timestamp | Timestamps              |

### Tabel `leave_permits`

| Kolom                   | Tipe      | Keterangan                         |
| ----------------------- | --------- | ---------------------------------- |
| id                      | bigint    | Primary key                        |
| user_id                 | bigint    | Foreign key ke users               |
| start_date              | date      | Tanggal mulai cuti                 |
| end_date                | date      | Tanggal selesai cuti               |
| days_requested          | integer   | Jumlah hari cuti (auto-calculated) |
| reason                  | text      | Alasan pengajuan cuti              |
| attachment_path         | varchar   | Path file lampiran                 |
| status                  | enum      | `pending`, `approved`, `rejected`  |
| created_at / updated_at | timestamp | Timestamps                         |

### ERD Sederhana

```
users
  ├── id (PK)
  ├── name
  ├── email
  ├── password
  └── role
        │
        │ hasMany
        ▼
leave_permits
  ├── id (PK)
  ├── user_id (FK → users.id)
  ├── start_date
  ├── end_date
  ├── days_requested
  ├── reason
  ├── attachment_path
  └── status
```

> **Catatan:** Tidak menggunakan tabel terpisah untuk kuota karena kuota bersifat flat (12 hari/tahun untuk semua karyawan). Sisa kuota dihitung secara dinamis dari `leave_permits` yang berstatus `approved`.

---

## 🔐 Alur Autentikasi

### 1. Login Konvensional (Email & Password)

```
Client                          Server
  │                               │
  │── POST /api/login ──────────► │
  │   { email, password }         │── Auth::attempt()
  │                               │── createToken()
  │◄── { token, user } ──────────│
  │                               │
  │── Request + Bearer Token ───► │── auth:sanctum middleware
  │◄── Response ─────────────────│
```

### 2. Login OAuth (Google)

```
Client                  Server (Laravel)              Google
  │                          │                           │
  │── GET /auth/google ────► │                           │
  │                          │── generate redirect URL ──►
  │◄── { url } ─────────────│                           │
  │                          │                           │
  │── buka URL di browser ──────────────────────────────►
  │                          │                           │
  │◄──────────────────────────── redirect ke callback ──│
  │                          │◄── code dari Google ──────│
  │                          │── tukar code dgn user data│
  │                          │── updateOrCreate user      │
  │                          │── createToken()            │
  │◄── { token, user } ─────│                           │
```

> Menggunakan `stateless()` karena pure REST API tidak menggunakan session.
> User yang login via Google otomatis mendapat role `employee`.

---

## Business Logic

### Kuota Cuti

- Setiap karyawan mendapat **12 hari cuti per tahun**
- Kuota dihitung dinamis dari total `days_requested` yang berstatus `approved` pada tahun berjalan
- Jika sisa kuota tidak mencukupi, pengajuan akan ditolak dengan pesan error yang informatif

```
Kuota tersisa = 12 - SUM(days_requested WHERE status='approved' AND YEAR=tahun_ini)
```

### Perhitungan Hari

```
days_requested = (end_date - start_date) + 1
```

Contoh: cuti tanggal 10-12 Januari = 3 hari

### Pengecekan Overlap

Sebelum menyimpan pengajuan, sistem memastikan tidak ada tanggal yang bertabrakan dengan pengajuan sebelumnya yang belum `rejected`:

```
overlap jika: start_date_baru <= end_date_lama AND end_date_baru >= start_date_lama
```

### Workflow Status

```
                ┌──────────┐
   submit ────► │ PENDING  │
                └──────────┘
                     │
          ┌──────────┴──────────┐
          ▼                     ▼
    ┌──────────┐         ┌──────────┐
    │ APPROVED │         │ REJECTED │
    └──────────┘         └──────────┘
```

- Status default saat pengajuan: `pending`
- Hanya Admin yang bisa mengubah status
- Status yang sudah `approved` atau `rejected` tidak bisa diubah lagi

---

## 🚀 Instalasi

### Prasyarat

- PHP >= 8.2
- Composer
- MySQL / PostgreSQL
- Git

### Langkah Instalasi

```bash
# 1. Clone repository
git clone https://github.com/ArgyaaDwi/seal-be.git
cd seal-be

# 2. Install dependencies
composer install

# 3. Copy file environment
cp .env.example .env

# 4. Generate application key
php artisan key:generate

# 5. Setup environment (lihat bagian Environment Setup)

# 6. Jalankan migrasi
php artisan migrate

# 7. (Opsional) Jalankan seeder
php artisan db:seed

# 8. Buat symbolic link storage
php artisan storage:link
```

---

## 🔧 Environment Setup

Salin `.env.example` ke `.env` lalu sesuaikan nilai berikut:

```env
APP_NAME=SEAL-BE
APP_ENV=local
APP_KEY=                        # auto-generated via php artisan key:generate
APP_DEBUG=true
APP_URL=http://localhost:8000

# Database
DB_CONNECTION=mysql             # atau pgsql untuk PostgreSQL
DB_HOST=127.0.0.1
DB_PORT=3306                    # 5432 untuk PostgreSQL
DB_DATABASE=seal_be
DB_USERNAME=root
DB_PASSWORD=

# Google OAuth
GOOGLE_CLIENT_ID=               # dari Google Cloud Console
GOOGLE_CLIENT_SECRET=           # dari Google Cloud Console
GOOGLE_REDIRECT_URI=http://localhost:8000/api/auth/google/callback
```

### Cara Setup Google OAuth

1. Buka [Google Cloud Console](https://console.cloud.google.com)
2. Buat project baru
3. Masuk ke **APIs & Services → OAuth consent screen**, pilih **External**
4. Isi informasi aplikasi dan tambahkan email di **Test Users**
5. Masuk ke **APIs & Services → Credentials → Create Credentials → OAuth 2.0 Client ID**
6. Pilih **Web application**, tambahkan redirect URI: `http://localhost:8000/api/auth/google/callback`
7. Copy `Client ID` dan `Client Secret` ke `.env`

---

## Menjalankan Aplikasi

```bash
php artisan serve
```

API akan berjalan di `http://localhost:8000`

---

## 📡 API Endpoints

### Auth

| Method | Endpoint                    | Akses  | Deskripsi                    |
| ------ | --------------------------- | ------ | ---------------------------- |
| POST   | `/api/login`                | Public | Login konvensional           |
| POST   | `/api/logout`               | Auth   | Logout & hapus token         |
| GET    | `/api/me`                   | Auth   | Data user yang sedang login  |
| GET    | `/api/auth/google/redirect` | Public | Dapatkan URL redirect Google |
| GET    | `/api/auth/google/callback` | Public | Callback OAuth Google        |

### Leave Permits — Employee

| Method | Endpoint                     | Akses    | Deskripsi                           |
| ------ | ---------------------------- | -------- | ----------------------------------- |
| GET    | `/api/my-leave-permits`      | Employee | Lihat semua pengajuan milik sendiri |
| GET    | `/api/my-leave-permits/{id}` | Employee | Detail pengajuan milik sendiri      |
| POST   | `/api/leave-permits`         | Employee | Buat pengajuan cuti baru            |

### Leave Permits — Admin

| Method | Endpoint                         | Akses | Deskripsi                              |
| ------ | -------------------------------- | ----- | -------------------------------------- |
| GET    | `/api/leave-permits`             | Admin | Lihat semua pengajuan seluruh karyawan |
| GET    | `/api/leave-permits/{id}`        | Admin | Detail pengajuan manapun               |
| PATCH  | `/api/leave-permits/{id}/status` | Admin | Approve / Reject pengajuan             |

### Query Parameters (Pagination)

Endpoint list mendukung parameter berikut:

```
GET /api/my-leave-permits?page=1&per_page=10
GET /api/leave-permits?page=2&per_page=20
```

| Parameter  | Default | Maksimal | Keterangan                     |
| ---------- | ------- | -------- | ------------------------------ |
| `page`     | 1       | —        | Halaman yang ingin ditampilkan |
| `per_page` | 10      | 100      | Jumlah data per halaman        |

### Contoh Request & Response

**POST /api/login**

```json
// Request Body
{
    "email": "employee@example.com",
    "password": "password123"
}

// Response 200
{
    "status": "success",
    "message": "Logged in successfully",
    "data": {
        "user": {
            "id": 1,
            "name": "Admin User",
            "email": "admin@mail.com",
            "email_verified_at": "2026-02-22T09:44:31.000000Z",
            "role": "admin",
            "created_at": "2026-02-22T09:44:31.000000Z",
            "updated_at": "2026-02-22T09:44:31.000000Z"
        },
        "token": "11|xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
        "token_type": "Bearer"
    }
}
```

**POST /api/leave-permits**

```
// Headers
Authorization: Bearer {token}
Content-Type: multipart/form-data

// Request Body (form-data)
start_date  : 2025-03-10
end_date    : 2025-03-12
reason      : Keperluan keluarga
attachment  : [file: jpg/png/pdf, max 2MB]

// Response 201
{
    "status": "success",
    "message": "Leave permit created successfully",
    "data": {
        "leave": {
            "user_id": 3,
            "start_date": "2026-03-25",
            "end_date": "2026-03-27",
            "days_requested": 3,
            "reason": "Tes",
            "attachment_path": "attachments/6jzywIXKwWpCjhj1wNsXDz.jpg",
            "status": "pending",
            "updated_at": "2026-02-23T09:09:50.000000Z",
            "created_at": "2026-02-23T09:09:50.000000Z",
            "id": 3
        }
    }
}
```

**PATCH /api/leave-permits/{id}/status**

```json
// Request Body
{
    "status": "approved"
}

// Response 200
{
    "status": "success",
    "message": "Leave permit status updated successfully",
    "data": {
        "leave": {
            "id": 3,
            "user_id": 3,
            "start_date": "2026-03-25",
            "end_date": "2026-03-27",
            "days_requested": 3,
            "reason": "Tes",
            "attachment_path": "attachments/6jzywIXyg7TakKyeXbZaOv6eqKwWpCjhj1wNsXDz.jpg",
            "status": "approved",
            "created_at": "2026-02-23T09:09:50.000000Z",
            "updated_at": "2026-02-23T09:50:02.000000Z"
        }
    }
}
```

---

## Role & Authorization

| Fitur                      | Employee | Admin |
| -------------------------- | -------- | ----- |
| Login (konvensional)       | ✅       | ✅    |
| Login (OAuth)              | ✅       | ✅    |
| Lihat pengajuan sendiri    | ✅       | —     |
| Buat pengajuan cuti        | ✅       | —     |
| Lihat semua pengajuan      | —        | ✅    |
| Approve / Reject pengajuan | —        | ✅    |

Authorization ditangani oleh `RoleMiddleware` yang membaca field `role` dari tabel `users`.

---

## 📎 Catatan Tambahan

- File attachment disimpan di `storage/app/public/attachments` dan dapat diakses via `/storage/attachments/...`
- Token autentikasi menggunakan **Laravel Sanctum**
- Semua response menggunakan format JSON konsisten dengan struktur `{ status, message, data }`
- Validasi kuota dan overlap dilakukan di **Service layer** sebelum data disimpan ke database
