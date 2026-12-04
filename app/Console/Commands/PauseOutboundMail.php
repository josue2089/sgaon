<?php

namespace App\Console\Commands;

use App\Support\OutboundMail;
use Illuminate\Console\Command;

/** #616: pausa los correos de la cola hasta `mail:resume`. */
class PauseOutboundMail extends Command
{
    protected $signature = 'mail:pause';

    protected $description = 'Pausa los correos de la cola: los avisos se guardan y los resúmenes diarios se descartan.';

    public function handle(): int
    {
        OutboundMail::pause();
        $this->info('Envío de correos en pausa. Para reanudar: php artisan mail:resume');

        return self::SUCCESS;
    }
}
