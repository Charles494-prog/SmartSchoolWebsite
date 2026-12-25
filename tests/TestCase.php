<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    protected bool $sendsOneTimeKey = true;

    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        if ($this->sendsOneTimeKey && strtoupper($method) !== 'GET' && ! isset($parameters['_idem']) && ! isset($server['HTTP_IDEMPOTENCY_KEY'])) {
            $server['HTTP_IDEMPOTENCY_KEY'] = (string) Str::uuid();
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }
}
