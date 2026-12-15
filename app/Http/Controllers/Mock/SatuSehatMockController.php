<?php

namespace App\Http\Controllers\Mock;

use App\Integrations\SatuSehat\Mock\SatuSehatMockResponder;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * HTTP face of the mock SatuSehat server (/mock/satusehat/oauth2/v1/..., /mock/satusehat/fhir-r4/v1/...),
 * for calling it from outside the app (curl, Postman). The app itself reaches the
 * same responder in-process through MockTransport.
 */
class SatuSehatMockController
{
    public function __invoke(Request $request, SatuSehatMockResponder $responder): Response
    {
        // Development only (R31): with blank credentials anyone could get a token and
        // look up patients, so refuse that as well.
        abort_unless(config('integrations.mock_http_routes'), 404);
        abort_unless(app()->environment(['local', 'testing']), 404);
        abort_if(blank(config('satusehat.client_id')) || blank(config('satusehat.client_secret')), 404);

        $psr = new PsrRequest($request->method(), $request->fullUrl(), $request->headers->all(), $request->getContent());
        $reply = $responder->respond($psr);

        return response((string) $reply->getBody(), $reply->getStatusCode(), ['Content-Type' => $reply->getHeaderLine('Content-Type')]);
    }
}
