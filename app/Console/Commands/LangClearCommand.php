<?php

namespace App\Console\Commands;

use App\Support\TranslationExporter;
use Illuminate\Console\Command;

class LangClearCommand extends Command
{
    protected $signature = 'lang:clear';

    protected $description = 'Remove the translation cache file';

    public function handle(TranslationExporter $exporter): int
    {
        $exporter->clear();

        $this->components->info('Translation cache cleared successfully.');

        return self::SUCCESS;
    }
}
