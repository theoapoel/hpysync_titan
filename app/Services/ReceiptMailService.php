<?php

namespace App\Services;

use App\Http\Controllers\SettingsController;
use App\Models\Setting;
use App\Models\Transaction;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;

/**
 * Kirim struk lewat email. Server SMTP diatur di Pengaturan Toko (tabel settings),
 * bukan di .env, supaya tiap instalasi bisa memakai akun email tokonya sendiri.
 */
class ReceiptMailService
{
    /** Kunci pengaturan yang boleh tampil di form (password tidak termasuk). */
    public const KEYS = [
        'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username',
        'mail_from_address', 'mail_from_name',
    ];

    public static function settings(): array
    {
        return [
            'smtp_host'         => (string) Setting::get('smtp_host', ''),
            'smtp_port'         => (string) Setting::get('smtp_port', '587'),
            'smtp_encryption'   => (string) Setting::get('smtp_encryption', 'tls'),
            'smtp_username'     => (string) Setting::get('smtp_username', ''),
            'mail_from_address' => (string) Setting::get('mail_from_address', ''),
            'mail_from_name'    => (string) Setting::get('mail_from_name', ''),
            'smtp_password_set' => (string) Setting::get('smtp_password', '') !== '',
        ];
    }

    public static function configured(): bool
    {
        $s = static::settings();

        return $s['smtp_host'] !== '' && static::fromAddress($s) !== '';
    }

    /** Simpan password terenkripsi. String kosong = hapus. */
    public static function storePassword(string $plain): void
    {
        Setting::set('smtp_password', $plain === '' ? '' : Crypt::encryptString($plain), 'mail');
    }

    private static function password(): ?string
    {
        $stored = (string) Setting::get('smtp_password', '');
        if ($stored === '') {
            return null;
        }

        try {
            return Crypt::decryptString($stored);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function fromAddress(array $s): string
    {
        if ($s['mail_from_address'] !== '') {
            return $s['mail_from_address'];
        }

        // Kebanyakan server SMTP memakai alamat email sebagai username.
        return filter_var($s['smtp_username'], FILTER_VALIDATE_EMAIL) ? $s['smtp_username'] : '';
    }

    /** Terapkan pengaturan SMTP dari database ke mailer Laravel. */
    private function mailer(): \Illuminate\Contracts\Mail\Mailer
    {
        $s = static::settings();
        if (! static::configured()) {
            throw new \RuntimeException('Email belum diatur. Isi server SMTP di Pengaturan Toko.');
        }

        $port   = (int) ($s['smtp_port'] ?: 587);
        $store  = SettingsController::storeSettings();
        $name   = $s['mail_from_name'] ?: ($store['store_name'] ?: 'Kasir');

        Config::set('mail.mailers.receipt_smtp', [
            'transport'  => 'smtp',
            // smtps = SSL/TLS langsung (port 465); smtp = STARTTLS bila server mendukung (port 587).
            'scheme'     => ($s['smtp_encryption'] === 'ssl' || $port === 465) ? 'smtps' : 'smtp',
            'host'       => $s['smtp_host'],
            'port'       => $port,
            'username'   => $s['smtp_username'] ?: null,
            'password'   => static::password(),
            'timeout'    => 20,
        ]);
        Config::set('mail.from', ['address' => static::fromAddress($s), 'name' => $name]);

        Mail::purge('receipt_smtp');

        return Mail::mailer('receipt_smtp');
    }

    public function sendReceipt(Transaction $transaction, string $to): void
    {
        $transaction->load('items.product', 'customer', 'user');
        $store = SettingsController::storeSettings();
        $name  = $store['store_name'] ?: 'Toko';

        $this->mailer()->send(
            'emails.receipt',
            ['transaction' => $transaction, 'store' => $store],
            function ($message) use ($to, $transaction, $name, $store) {
                $message->to($to)->subject("Struk {$transaction->invoice_no} - {$name}");
                if (! empty($store['store_email']) && filter_var($store['store_email'], FILTER_VALIDATE_EMAIL)) {
                    $message->replyTo($store['store_email'], $name);
                }
            }
        );
    }

    public function sendTest(string $to): void
    {
        $store = SettingsController::storeSettings();
        $name  = $store['store_name'] ?: 'Toko';

        $this->mailer()->raw(
            "Ini email uji dari kasir {$name}.\n\nJika email ini sampai, pengaturan SMTP sudah benar dan struk bisa dikirim lewat email.",
            fn ($message) => $message->to($to)->subject("Uji email struk - {$name}")
        );
    }

    /** Ubah pesan galat SMTP menjadi kalimat yang bisa dipahami kasir/admin. */
    public static function friendlyError(\Throwable $e): string
    {
        $m = $e->getMessage();

        if ($e instanceof \RuntimeException && str_starts_with($m, 'Email belum diatur')) {
            return $m;
        }
        if (stripos($m, 'authenticat') !== false || str_contains($m, '535')) {
            return 'Login ke server email ditolak. Periksa username dan password SMTP.';
        }
        if (stripos($m, 'Connection could not be established') !== false || stripos($m, 'timed out') !== false || stripos($m, 'getaddrinfo') !== false) {
            return 'Tidak bisa terhubung ke server email. Periksa host, port, keamanan, dan koneksi internet.';
        }
        if (stripos($m, 'SSL') !== false || stripos($m, 'TLS') !== false || stripos($m, 'certificate') !== false) {
            return 'Sambungan aman ke server email gagal. Periksa pilihan keamanan dan port (587 = STARTTLS, 465 = SSL/TLS).';
        }

        return 'Email gagal dikirim: ' . \Illuminate\Support\Str::limit($m, 200);
    }
}
