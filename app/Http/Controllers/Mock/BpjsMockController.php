<?php

namespace App\Http\Controllers\Mock;

use App\Integrations\Bpjs\Mock\BpjsMockResponder;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * HTTP face of the mock BPJS server (/mock/bpjs/vclaim/..., /mock/bpjs/antrean/...),
 * for calling it from outside the app (curl, Postman). The app itself reaches the
 * same responder in-process through MockTransport.
 */
class BpjsMockController
{
    public function __invoke(Request $request, BpjsMockResponder $responder): Response
    {
        $psr = new PsrRequest($request->method(), $request->fullUrl(), $request->headers->all(), $request->getContent());
        $reply = $responder->respond($psr);

        return response((string) $reply->getBody(), $reply->getStatusCode(), ['Content-Type' => $reply->getHeaderLine('Content-Type')]);
    }
}
