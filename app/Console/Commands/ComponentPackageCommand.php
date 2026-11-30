<?php

namespace App\Console\Commands;

use App\Support\ComponentPackage\ComponentPackageBuilder;
use Illuminate\Console\Command;
use Throwable;

final class ComponentPackageCommand extends Command
{
    protected $signature = 'component:package
                            {output=build/component-framework : Output directory inside this project}
                            {--package-version=0.1.0 : SemVer package version}
                            {--force : Replace an existing output directory}';

    protected $description = 'Build an isolated Composer and npm distribution of the CG component framework';

    public function handle(ComponentPackageBuilder $builder): int
    {
        try {
            $result = $builder->build(
                output: (string) $this->argument('output'),
                version: (string) $this->option('package-version'),
                force: (bool) $this->option('force'),
            );
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info('CG Component Framework package built successfully.');
        $this->components->twoColumnDetail('Path', $result['path']);
        $this->components->twoColumnDetail('Version', $result['version']);
        $this->components->twoColumnDetail('Files', (string) $result['files']);
        $this->components->twoColumnDetail('SHA-256', $result['checksum']);

        return self::SUCCESS;
    }
}
