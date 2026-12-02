<?php

namespace Tests\Feature\Api;

/**
 * The test app is shared between requests, so a guard would remember the
 * Bearer user of an earlier request. Real requests never share guards.
 * Not for tests that use Sanctum::actingAs (that sets the guard directly).
 */
trait FreshAuthPerRequest
{
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app['auth']->forgetGuards();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }
}
