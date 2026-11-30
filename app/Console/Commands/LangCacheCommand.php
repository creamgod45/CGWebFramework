<?php

namespace App\Console\Commands;

use App\Support\TranslationExporter;
use Illuminate\Console\Command;

class LangCacheCommand extends Command
{
    protected $signature = 'lang:cache';

    protected $description = 'Create a cache file of the translation lines exported to the browser';

    public function handle(TranslationExporter $exporter): int
    {
        $this->callSilent('lang:clear');

        $lines = $exporter->cache();

        $this->components->info('Translations cached successfully.');

        foreach ($lines as $locale => $groups) {
            $this->components->twoColumnDetail($locale, implode(', ', array_keys($groups)) ?: '—');
        }

        return self::SUCCESS;
    }
}
