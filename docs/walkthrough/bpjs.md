# BPJS (VClaim and Antrean RS)

## What it does

Checks participant eligibility and the referral, creates and deletes SEPs (VClaim), and reports the queue and its task ids (Antrean RS). Every call is signed, decrypted and logged. In mock mode an in-process responder plays BPJS.

Honest status: this has never talked to the real BPJS. Credentials go only to registered facilities and vendors, so the code follows the public documentation and runs against a mock that implements the same signature and encryption.

## Main files

- `app/Integrations/Bpjs/BpjsCrypto.php`: signature, key and IV, AES-256-CBC, LZ-String.
- `app/Integrations/Bpjs/BpjsClient.php`: signs, sends, decrypts, logs.
- `app/Integrations/Bpjs/VClaimService.php`, `AntreanService.php`: the endpoints.
- `app/Integrations/Bpjs/AntreanReporter.php`: after-commit, log-only Antrean calls.
- `app/Integrations/Bpjs/Mock/BpjsMockResponder.php`: the mock server; `app/Http/Controllers/Mock/BpjsMockController.php` exposes it over HTTP. The routes are registered in mock mode and served only when `MOCK_HTTP_ROUTES=true`, the environment is local or testing, and the credentials are not blank (404 otherwise).
- `app/Integrations/MockTransport.php`: the Guzzle handler.
- `app/Actions/Clinic/RegisterVisit.php`, `CancelVisit.php`: where SEP is created and deleted.
- `app/Models/IntegrationLog.php`, `app/Livewire/Integration/Logs.php`.
- `tests/Feature/Integrations/BpjsCryptoTest.php`, `BpjsClientTest.php`, `tests/Feature/Clinic/BpjsRegistrationTest.php`.

## Key decisions

- **The security layer is real, the server is not.** `BpjsCrypto::signature` is `base64(HMAC-SHA256("consId&timestamp", secret))`. `decrypt` derives key = SHA-256(`consId + secret + timestamp`) and IV = its first 16 bytes, base64-decodes, AES-256-CBC decrypts, then LZ-String `decompressFromEncodedURIComponent`. `encrypt` (used only by the mock) is the inverse. The mock verifies the signature headers and answers 401 style envelopes on a bad signature.
- **`MockTransport` instead of calling its own mock routes over HTTP.** `php artisan serve` handles one request at a time; a request from inside a request to the same server would wait for itself. So the client uses a Guzzle handler that calls the responder in-process. The client code path (headers, signing, JSON, decrypt) is identical.
- **Business errors are values, transport errors are exceptions.** BPJS answers HTTP 200 with a `metaData.code` such as 201. `BpjsClient` returns a `BpjsResponse` with `ok()` false for those and throws `BpjsException` only when the response cannot be read (network, decryption, bad envelope).
- **Every call is logged, including failures** (a `finally` block). The signature and `user_key` are removed before storing; the stored response is the envelope with `response` already decrypted, which is what the integration log screen shows.
- **SEP before the transaction, with compensation** (see registration notes). BPJS calls never run inside a database transaction.
- **Antrean is log-only, after commit** (`AntreanReporter`): `DB::afterCommit` plus a try/catch. It runs for all visits, and the task 3 call only follows an accepted `add`.
- **Cancel deletes the SEP first.** If BPJS refuses, the cancellation stops; `sep_deleted_at` is stored right after a successful delete so a retry skips it.
- **Mock fixtures are explicit:** card number ending 9 is inactive, referral starting X does not exist. The factories avoid these so demo flows stay green.

## Interview questions

**Walk me through how a request is authenticated.**
Take the current UTC epoch as `X-timestamp`, HMAC-SHA256 `consId&timestamp` with the secret, base64 it into `X-signature`, and send `X-cons-id` and `user_key` too. Code: `BpjsCrypto::signature` and `BpjsClient::send`.

**How is the response decrypted, and why does the timestamp matter?**
The AES key and IV come from SHA-256 of `consId + secret + timestamp`, so the response can only be read with the timestamp that was sent. `BpjsCryptoTest` has a case where the wrong timestamp throws.

**Is the test vector from BPJS?**
No. The fixed signature in `BpjsCryptoTest` was computed from the documented algorithm with test values, so it guards against accidental changes. It does not prove agreement with the real server. That is the main limit of this module.

**How can you say it works without BPJS credentials?**
I cannot say it works against BPJS. I can say the signature and decryption steps follow the documentation, the client round-trips against a mock that encrypts the same way, and the failure paths (inactive card, unknown referral, bad signature, undecryptable body) are tested. Real traffic may expose field or parameter differences.

**Why not just mock with `Http::fake()`?**
`Http::fake()` skips the signing and decryption code. With `MockTransport` the request is fully built and the response must decrypt, so those steps are exercised in the running app too, not only in tests.

**What happens if BPJS is down during registration?**
A BPJS visit is refused with a field error (no SEP, no visit). A `umum` visit is unaffected. For Antrean, a failure is logged and ignored.

**Why is PCare not here?**
The clinic is a Klinik Utama (FKRTL). Its BPJS flow is VClaim with a referral, not PCare, which belongs to first-level facilities.
