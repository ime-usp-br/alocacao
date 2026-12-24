<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use RuntimeException;

trait CreatesApplication
{
    /**
     * Creates the application.
     *
     * @return \Illuminate\Foundation\Application
     */
    public function createApplication()
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        $this->assertDatabaseParity($app);

        return $app;
    }

    protected function assertDatabaseParity($app = null): void
    {
        $app = $app ?: $this->app;

        $connection = $app->make('config')->get('database.default');

        if ($connection !== 'mysql') {
            throw new RuntimeException(
                "A suite oficial de testes deve executar em MariaDB (mysql); conexao atual: {$connection}."
            );
        }
    }
}
