<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $this->assertTestDatabase($app);

        return $app;
    }

    protected function assertTestDatabase(?Application $app = null): void
    {
        $app ??= $this->app;
        if ($app['db']->connection()->getDatabaseName() !== 'financiera_pruebas') {
            throw new \RuntimeException('Tests must use financiera_pruebas before database refresh is allowed.');
        }
    }
}
