<?php

namespace App\Integrations;

use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\FulfilledPromise;
use Psr\Http\Message\RequestInterface;

/**
 * Guzzle handler that answers requests in-process instead of over the network.
 *
 * In mock mode the integration clients still build, sign and send real HTTP
 * requests and parse real HTTP responses; only the socket is replaced. The app
 * must never HTTP-call itself (php artisan serve is single-threaded).
 */
class MockTransport
{
    /** @param  callable(RequestInterface): \Psr\Http\Message\ResponseInterface  $responder */
    public static function handler(callable $responder): HandlerStack
    {
        return HandlerStack::create(
            fn (RequestInterface $request, array $options) => new FulfilledPromise($responder($request))
        );
    }
}
