<?php

namespace Tests\Unit;

use Tests\TestCase;

class SessionConfigTest extends TestCase
{
    public function test_session_domain_treats_localhost_as_null(): void
    {
        $previous = getenv('SESSION_DOMAIN');

        putenv('SESSION_DOMAIN=localhost');
        $_ENV['SESSION_DOMAIN'] = 'localhost';
        $_SERVER['SESSION_DOMAIN'] = 'localhost';

        $config = require config_path('session.php');

        $this->assertNull($config['domain']);

        if ($previous === false) {
            putenv('SESSION_DOMAIN');
            unset($_ENV['SESSION_DOMAIN'], $_SERVER['SESSION_DOMAIN']);
        } else {
            putenv('SESSION_DOMAIN='.$previous);
            $_ENV['SESSION_DOMAIN'] = $previous;
            $_SERVER['SESSION_DOMAIN'] = $previous;
        }
    }
}
