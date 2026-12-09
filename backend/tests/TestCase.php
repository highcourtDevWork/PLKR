<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Refuse to run against any database except learnos_test. A cached config (php artisan optimize or
     * config:cache) overrides phpunit.xml, and RefreshDatabase would then wipe the dev database.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $database = $app['config']->get('database.connections.'.$app['config']->get('database.default').'.database');
        if ($database !== 'learnos_test') {
            throw new RuntimeException("Tests must run on learnos_test, not [{$database}]. Run `php artisan optimize:clear` (a cached config overrides phpunit.xml).");
        }

        return $app;
    }
}
