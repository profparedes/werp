<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Symfony's `Request::create()` injects a synthetic `en-us,en;q=0.5`
     * `Accept-Language` header when no real header is present. Clear it for
     * test requests that did not set the header explicitly so "no header"
     * behaves like a real request and falls back to the default locale.
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        if (! array_key_exists('HTTP_ACCEPT_LANGUAGE', $server) && ! array_key_exists('HTTP_ACCEPT_LANGUAGE', $this->serverVariables)) {
            $server['HTTP_ACCEPT_LANGUAGE'] = '';
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }
}
