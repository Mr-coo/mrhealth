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
        // Development only: the app reaches the mock in-process, so these HTTP routes are
        // for local tools. With blank credentials anyone could forge a valid signature and
        // read patient data, so refuse that as well.
        abort_unless(config('integrations.mock_http_routes'), 404);
        abort_unless(app()->environment(['local', 'testing']), 404);
        abort_if(blank(config('bpjs.cons_id')) || blank(config('bpjs.secret')), 404);

        $psr = new PsrRequest($request->method(), $request->fullUrl(), $request->headers->all(), $request->getContent());
        $reply = $responder->respond($psr);

        return response((string) $reply->getBody(), $reply->getStatusCode(), ['Content-Type' => $reply->getHeaderLine('Content-Type')]);
    }
}
