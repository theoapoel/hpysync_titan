<?php

namespace App\Console\Commands;

use App\Models\StockRequest;
use App\Services\ErpNextService;
use Illuminate\Console\Command;

/**
 * Kirim ulang tanda "selesai dapur" kartu kasir yang belum sampai di ERP HPY
 * (ERP tidak terjangkau saat dapur menekan Selesai, atau POS Invoice-nya belum
 * tersinkron waktu itu). Aman dijalankan berulang. Dipasang lewat cron langsung.
 */
class KirimSelesaiKasir extends Command
{
    protected $signature = 'kasir:kirim-selesai';

    protected $description = 'Kirim ulang tanda selesai dapur (kartu kasir) ke POS Invoice di ERP HPY';

    public function handle(ErpNextService $erp): int
    {
        if (! $erp->isConfigured()) {
            $this->warn('ERP HPY belum dikonfigurasi.');

            return self::SUCCESS;
        }

        $cards = StockRequest::whereNotNull('transaction_id')
            ->where('status', 'submitted')
            ->where('kitchen_status', 'done')
            ->whereNull('erp_kitchen_marked_at')
            ->orderBy('id')
            ->get();

        $ok = 0;
        foreach ($cards as $card) {
            $result = $erp->markKasirKitchenDone($card);
            if ($result['success']) {
                $ok++;
            } else {
                $this->line("{$card->request_no}: {$result['error']}");
            }
            if (! empty($result['network_error'])) {
                break;
            }
        }
        $this->info("Terkirim {$ok} dari {$cards->count()} kartu.");

        return self::SUCCESS;
    }
}
