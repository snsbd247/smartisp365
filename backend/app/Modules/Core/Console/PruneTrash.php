<?php

namespace App\Modules\Core\Console;

use App\Modules\Core\Services\Trash;
use Illuminate\Console\Command;

class PruneTrash extends Command
{
    protected $signature = 'trash:prune';

    protected $description = 'রিসাইকেল বিন থেকে '.Trash::DAYS.' দিনের পুরোনো জিনিস বাদ দেয়';

    public function handle(): int
    {
        $this->info(Trash::prune().'টি বাদ গেছে');

        return self::SUCCESS;
    }
}
