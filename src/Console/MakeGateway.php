<?php

namespace Farayaz\Larapay\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

final class MakeGateway extends Command
{
    protected $signature = 'larapay:make-gateway {name}';

    protected $description = 'Create a Larapay driver and a contract test in the host application';

    public function handle(Filesystem $files): int
    {
        $name = $this->argument('name');
        if (! preg_match('/^[A-Z][A-Za-z0-9]*$/D', $name)) {
            $this->error('Use a single StudlyCase gateway name.');

            return self::FAILURE;
        }
        $filesToCreate = [
            'gateway' => app_path("Payments/{$name}Gateway.php"),
            'test' => base_path("tests/Unit/{$name}GatewayTest.php"),
        ];
        $namespace = rtrim($this->laravel->getNamespace(), '\\');
        foreach ($filesToCreate as $path) {
            if ($files->exists($path)) {
                $this->error("Already exists: $path");

                return self::FAILURE;
            }
        }
        foreach ($filesToCreate as $stub => $path) {
            $files->ensureDirectoryExists(dirname($path));
            $files->put($path, str_replace(['{{namespace}}', '{{name}}'], [$namespace, $name], $files->get(__DIR__ . "/stubs/$stub.stub")));
        }
        $this->info("Register Larapay::extend('$name', \\$namespace\\Payments\\{$name}Gateway::class) in your service provider.");

        return self::SUCCESS;
    }
}
