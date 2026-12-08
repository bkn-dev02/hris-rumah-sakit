<?php

namespace Modules\Overtime\Console\Commands;

use Illuminate\Console\Command;
use Modules\Overtime\Models\OvertimeRequest;

class ExpireOvertimeRequests extends Command
{
    protected $signature = 'overtime:expire-pending';

    protected $description = 'Tandai pengajuan lembur pending yang telah melewati batas waktu sebagai kadaluarsa';

    public function handle(): int
    {
        $count = OvertimeRequest::query()
            ->where('status', 'pending')
            ->where('expires_at', '<', now())
            ->update(['status' => 'expired']);

        $this->info("{$count} pengajuan lembur ditandai kadaluarsa.");

        return self::SUCCESS;
    }
}
