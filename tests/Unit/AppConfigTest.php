<?php

namespace Tests\Unit;

use Tests\TestCase;

class AppConfigTest extends TestCase
{
    public function test_app_key_falls_back_to_env_value_when_missing(): void
    {
        $previousKey = getenv('APP_KEY');
        $previousFallback = getenv('APP_FALLBACK_KEY');

        putenv('APP_KEY');
        unset($_ENV['APP_KEY'], $_SERVER['APP_KEY']);

        $customFallback = 'base64:5Qk1XGXNQhxPZDUV0wVh5WJpIhGSWbPV8DwFRcwZlgY=';
        $defaultFallback = 'base64:ZsQuOULEDvpxralgsERvitOXl27SQE8oK+L8BA9VM2o=';

        putenv('APP_FALLBACK_KEY='.$customFallback);
        $_ENV['APP_FALLBACK_KEY'] = $customFallback;
        $_SERVER['APP_FALLBACK_KEY'] = $customFallback;

        $configWithCustomFallback = require config_path('app.php');

        $this->assertSame($customFallback, $configWithCustomFallback['key']);

        putenv('APP_FALLBACK_KEY');
        unset($_ENV['APP_FALLBACK_KEY'], $_SERVER['APP_FALLBACK_KEY']);

        $configWithDefaultFallback = require config_path('app.php');

        $this->assertSame($defaultFallback, $configWithDefaultFallback['key']);

        if ($previousFallback === false) {
            putenv('APP_FALLBACK_KEY');
            unset($_ENV['APP_FALLBACK_KEY'], $_SERVER['APP_FALLBACK_KEY']);
        } else {
            putenv('APP_FALLBACK_KEY='.$previousFallback);
            $_ENV['APP_FALLBACK_KEY'] = $previousFallback;
            $_SERVER['APP_FALLBACK_KEY'] = $previousFallback;
        }

        if ($previousKey === false) {
            putenv('APP_KEY');
            unset($_ENV['APP_KEY'], $_SERVER['APP_KEY']);
        } else {
            putenv('APP_KEY='.$previousKey);
            $_ENV['APP_KEY'] = $previousKey;
            $_SERVER['APP_KEY'] = $previousKey;
        }
    }
}
