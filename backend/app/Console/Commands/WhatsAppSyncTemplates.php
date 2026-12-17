<?php

namespace App\Console\Commands;

use App\Domain\Notifications\WhatsApp\TemplateSync;
use Illuminate\Console\Command;
use RuntimeException;

class WhatsAppSyncTemplates extends Command
{
    protected $signature = 'whatsapp:sync-templates';

    protected $description = 'Pull message templates from the WhatsApp Business Account into the template manager';

    public function handle(TemplateSync $sync): int
    {
        try {
            $tally = $sync->run();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf('Synced %d templates (%d approved), retired %d.', $tally['synced'], $tally['approved'], $tally['removed']));

        return self::SUCCESS;
    }
}
