# HPYSync dengan Docker

Berkas: `Dockerfile`, `docker-compose.yml`, `docker/entrypoint.sh`, `docker/apache-vhost.conf`, `docker/php.ini`, `.env.docker.example`.

Isi stack: `app` (PHP 8.3 + Apache, aplikasi HPYSync) dan `db` (MySQL 8.0). Tidak perlu build Node, karena tampilan tidak memakai Vite.

## Menjalankan

```bash
cp .env.docker.example .env.docker     # isi DB_PASSWORD, DB_ROOT_PASSWORD, APP_URL
docker compose --env-file .env.docker up -d --build
docker compose --env-file .env.docker logs -f app
```

Saat container `app` menyala, entrypoint otomatis:

1. Membuat `APP_KEY` (bila tidak diisi) dan menyimpannya di volume `storage`.
2. Menunggu database siap, lalu `php artisan migrate --force`.
3. Mengisi data contoh bawaan bila `SEED_DEMO=1` (sekali saja).
4. Membuat admin pertama bila `ADMIN_EMAIL` dan `ADMIN_PASSWORD` diisi dan belum ada user.
5. Membuat cache config, route, view, lalu menjalankan Apache.

Pemeriksaan kesehatan: `GET /up` harus menjawab 200.

## Variabel penting

| Variabel | Arti |
|---|---|
| `APP_URL` | Alamat publik, misalnya `https://demo-hpysync.hpy.my.id` |
| `APP_BIND`, `APP_PORT` | Alamat dan port di host. Bawaan `127.0.0.1:8095` (hanya untuk reverse proxy) |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD` | Wajib diisi |
| `ADMIN_EMAIL`, `ADMIN_PASSWORD`, `ADMIN_PIN` | Admin pertama. Setelah admin dibuat, kosongkan lagi di `.env.docker` |
| `SEED_DEMO` | `1` untuk data contoh bawaan (user admin@larapos.com dst.). Jangan dipakai untuk toko sungguhan |
| `ENABLE_SCHEDULER` | `1` untuk menjalankan penjadwal Laravel di container: auto sync stok per jam (bila diaktifkan di menu Sync), rekonsiliasi customer, backup database harian. Bawaan `0` |
| `BACKUP_DISK` | Tujuan backup harian. Bawaan `local` (volume storage). `google` memerlukan kredensial Google Drive |
| `ERPNEXT_*` | Nilai awal koneksi ke HPYERP. Yang berlaku adalah isi menu Pengaturan di HPYSync |

## Di belakang reverse proxy (HTTPS)

Proxy cukup meneruskan header `Host` dan `X-Forwarded-Proto`. Apache di container menandai request sebagai HTTPS dari header itu, jadi tidak perlu ubah kode. Contoh Nginx:

```nginx
server {
    server_name demo-hpysync.hpy.my.id;
    client_max_body_size 100m;
    location / {
        proxy_pass http://127.0.0.1:8095;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
```

## Data yang tersimpan (volume)

- `hpysync_dbdata`: database MySQL.
- `hpysync_storage`: log, sesi, berkas unggahan, `APP_KEY`.
- `hpysync_product_images`: gambar produk.

`docker compose down` tidak menghapus volume. `docker compose down -v` menghapus semua data.

## Pembaruan versi

Menu pembaruan otomatis di dalam aplikasi (git pull) tidak berlaku di Docker. Cara memperbarui: tarik kode terbaru, lalu

```bash
docker compose --env-file .env.docker up -d --build
```

Migrasi database dijalankan otomatis saat container menyala.

## Perintah berguna

```bash
docker compose --env-file .env.docker exec app php artisan tinker
docker compose --env-file .env.docker exec db sh -c 'mysqldump -u root -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' > backup.sql
```
