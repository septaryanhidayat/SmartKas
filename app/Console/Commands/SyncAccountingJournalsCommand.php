<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\AccountingSyncService;
use Illuminate\Console\Command;

class SyncAccountingJournalsCommand extends Command
{
    protected $signature = 'smartkas:sync-accounting';

    protected $description = 'Sinkronisasi transaksi historis (tagihan, pembayaran, belanja, tabungan, saldo awal) ke jurnal akuntansi buku besar';

    public function handle(AccountingSyncService $syncService): int
    {
        $this->info('Memulai sinkronisasi jurnal akuntansi...');
        $result = $syncService->syncMissingJournals();

        $this->table(
            ['Entitas', 'Jurnal Baru Dibuat'],
            [
                ['Tagihan Siswa (Piutang/Pendapatan)', $result['invoices']],
                ['Pembayaran Kwitansi (Kas/Piutang)', $result['payments']],
                ['Pengeluaran Cair (Beban/Kas)', $result['expenses']],
                ['Transaksi Tabungan Siswa', $result['savings']],
                ['Saldo Awal Akun Kas/Bank', $result['opening_accounts']],
            ]
        );

        $this->info('Sinkronisasi jurnal akuntansi selesai!');

        return self::SUCCESS;
    }
}
