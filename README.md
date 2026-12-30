# Lapakku Backend API

Backend REST API untuk platform e-commerce / marketplace Indonesia, dibangun dengan **Laravel 13** dan **PHP 8.3**.

- **Framework**: Laravel 13
- **Auth**: Laravel Sanctum (Bearer token)
- **Database**: PostgreSQL
- **Payment**: Midtrans
- **Shipping**: RajaOngkir
- **API Docs**: Scribe
- **Testing**: Pest

---

## Fitur

| Modul | Endpoint prefix | Keterangan |
|---|---|---|
| Autentikasi | `/api/auth` | Register, login, logout, logout-all, me |
| Katalog produk | `/api/v1/products` | Produk + varian, atribut, gambar |
| Kategori | `/api/v1/categories` | Publik (read) + admin CRUD |
| Banner | `/api/v1/banners` | Banner aktif + admin CRUD & reorder |
| Keranjang | `/api/v1/cart` | Lihat, tambah, ubah, hapus item |
| Alamat | `/api/v1/addresses` | CRUD alamat + set default |
| Pengiriman | `/api/v1/shipping` | Daftar kota & hitung ongkir (RajaOngkir) |
| Voucher | `/api/v1/vouchers` | List, detail, apply dengan validasi kuota |
| Wallet & Loyalty | `/api/v1/wallet`, `/api/v1/loyalty-points` | Saldo, top-up, riwayat, poin, redeem |
| Pesanan | `/api/v1/orders` | List, detail, buat pesanan |
| Pembayaran | `/api/v1/payments` | Snap token + webhook callback Midtrans |
| Wishlist | `/api/v1/wishlist` | List, toggle, check, hapus, clear |
| Profil | `/api/v1/profile` | Lihat & ubah profil |
| Pengaturan situs | `/api/v1/settings` | Baca & ubah site setting |

---

## Persyaratan

- PHP >= 8.3 (ekstensi: `pdo_pgsql`, `mbstring`, `openssl`, `curl`, `zip`)
- Composer
- PostgreSQL
- Node.js + NPM (opsional, untuk aset frontend)

---

## Instalasi

```bash
# 1. Clone
git clone https://github.com/Dulcoon/lapakku-BE.git
cd lapakku-BE

# 2. Dependency PHP
composer install

# 3. Environment
cp .env.example .env
php artisan key:generate

# 4. Siapkan database di PostgreSQL
createdb lapakku_be

# 5. Isi kredensial DB di .env (lihat tabel di bawah), lalu migrasi + seed
php artisan migrate --seed

# 6. Jalankan
php artisan serve
# -> http://localhost:8000
```

### Variabel `.env` yang wajib diisi

| Variabel | Keterangan |
|---|---|
| `APP_KEY` | Generated oleh `php artisan key:generate` |
| `APP_URL` | URL aplikasi |
| `DB_CONNECTION=pgsql` | Driver database |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Koneksi PostgreSQL |
| `MIDTRANS_SERVER_KEY` | Server key Midtrans (wajib untuk pembayaran) |
| `MIDTRANS_CLIENT_KEY` | Client key Midtrans |
| `MIDTRANS_IS_PRODUCTION` | `false` untuk sandbox |
| `RAJAONGKIR_API_KEY` | API key RajaOngkir (wajib untuk ongkir) |
| `RAJAONGKIR_IS_PRODUCTION` | `false` untuk sandbox |

**Callback Midtrans** — daftarkan URL ini di dashboard Midtrans:

```
https://<domain-anda>/api/v1/payments/callback
```

Endpoint ini **publik** (tanpa middleware auth); keabsahan notifikasi diverifikasi lewat `signature_key` (SHA-512).

---

## Dokumentasi API

Project memakai [Scribe](https://scribe.knuckles.dev):

```bash
php artisan scribe:generate
# lalu buka http://localhost:8000/docs
```

Sumber dokumentasi tersimpan di `.scribe/`.

---

## Testing

```bash
php artisan test
```

Test suite memakai [Pest](https://pestphp.com). Contoh saat ini:
- `tests/Feature/EcommerceFlowTest.php`
- `tests/Feature/ProductVariantUpdateTest.php`

---

## Struktur Project

```
app/
├── Enums/                     # OrderStatus, PaymentStatus, UserStatus
├── Http/
│   ├── Controllers/Api/       # AuthController + V1/* (13 controller)
│   ├── Requests/Auth/         # LoginRequest, RegisterRequest
│   └── Resources/             # ProductResource
├── Models/                    # 18 Eloquent model
└── Services/                  # RajaongkirService, SettingsService

routes/api.php                 # Semua endpoint /api/*
database/migrations/           # 22 migrasi skema
database/seeders/              # Data contoh
```

---

## Kontribusi

- `main` bersifat **protected** — jangan push langsung.
- Gunakan branch `ai/<topik>` atau `feat/<topik>`, lalu ajukan Pull Request.
- Jalankan `vendor/bin/pint` sebelum commit agar format kode konsisten.

---

## Lisensi

MIT
