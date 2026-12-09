<?php

namespace App\Console\Commands;

use App\Catalog\Sync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('donna:models:sync')]
#[Description('Bring the model catalog in line with Anthropic\'s list of models. Scheduled daily; safe to run by hand.')]
class DonnaModelsSync extends Command
{
    public function handle(Sync $sync): int
    {
        $counts = $sync->run();

        $this->info("New models: {$counts['new']}. Status changes: {$counts['changed']}.");

        return self::SUCCESS;
    }
}
