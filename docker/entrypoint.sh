#!/bin/bash
# Entrypoint HPYSync: siapkan folder, kunci aplikasi, migrasi database, lalu jalankan Apache.
set -e
cd /var/www/html

mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views \
         storage/logs storage/app/public bootstrap/cache public/images/products
chown -R www-data:www-data storage bootstrap/cache public/images/products

# APP_KEY: pakai dari environment, atau buat sekali dan simpan di volume storage.
if [ -z "$APP_KEY" ]; then
    KEYFILE=storage/app/.app_key
    if [ ! -s "$KEYFILE" ]; then
        php -r 'echo "base64:" . base64_encode(random_bytes(32));' > "$KEYFILE"
        chmod 600 "$KEYFILE"
        chown www-data:www-data "$KEYFILE"
        echo "[hpysync] APP_KEY baru dibuat dan disimpan di volume storage."
    fi
    APP_KEY=$(cat "$KEYFILE")
    export APP_KEY
fi

echo "[hpysync] Menunggu database ${DB_HOST}:${DB_PORT:-3306} ..."
tries=0
until php -r 'try { new PDO("mysql:host=" . getenv("DB_HOST") . ";port=" . (getenv("DB_PORT") ?: 3306) . ";dbname=" . getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); } catch (Throwable $e) { exit(1); }'; do
    tries=$((tries + 1))
    if [ "$tries" -ge 60 ]; then
        echo "[hpysync] Database tidak bisa dihubungi setelah 2 menit." >&2
        exit 1
    fi
    sleep 2
done

php artisan config:clear >/dev/null 2>&1 || true
php artisan migrate --force

# Data contoh bawaan aplikasi (3 user, 26 produk, ~300 transaksi). Hanya sekali, hanya bila diminta.
if [ "${SEED_DEMO:-0}" = "1" ] && [ ! -f storage/app/.seeded ]; then
    php artisan db:seed --force
    touch storage/app/.seeded
    echo "[hpysync] Data contoh bawaan sudah diisi."
fi

# Admin pertama, bila tabel users masih kosong dan ADMIN_EMAIL serta ADMIN_PASSWORD diisi.
if [ -n "$ADMIN_EMAIL" ] && [ -n "$ADMIN_PASSWORD" ]; then
    php artisan tinker --execute='
        if (\App\Models\User::count() === 0) {
            \App\Models\User::create([
                "name" => getenv("ADMIN_NAME") ?: "Administrator",
                "email" => getenv("ADMIN_EMAIL"),
                "password" => \Illuminate\Support\Facades\Hash::make(getenv("ADMIN_PASSWORD")),
                "role" => "admin",
                "pin" => getenv("ADMIN_PIN") ?: null,
                "is_active" => true,
            ]);
            echo "[hpysync] Admin pertama dibuat.\n";
        }
    ' || echo "[hpysync] Gagal membuat admin pertama." >&2
fi

php artisan storage:link >/dev/null 2>&1 || true
php artisan config:cache
php artisan route:cache
php artisan view:cache
chown -R www-data:www-data storage bootstrap/cache

# Penjadwal Laravel (pengganti Task Scheduler/cron), hanya bila diminta.
if [ "${ENABLE_SCHEDULER:-0}" = "1" ]; then
    su www-data -s /bin/sh -c 'php artisan schedule:work >> storage/logs/scheduler.log 2>&1' &
    echo "[hpysync] Penjadwal Laravel dijalankan."
fi

echo "[hpysync] Siap."
exec "$@"
