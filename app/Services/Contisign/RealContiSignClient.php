<?php

namespace App\Services\Contisign;

use App\Contracts\ContiSignClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/*
|--------------------------------------------------------------------------
| RealContiSignClient — live ContiSign API
|--------------------------------------------------------------------------
| Composes the real sequence proven in the Sistemas Contino integration:
|   1. uploaddocumentfile  → { ImageUrl, path }
|   2. createUniKey        → { UniKey, contractId, personId }
|   3. datatemplate        → { id }  (THE external document id)
|   4. signs               → binds signers (template_signatures mode only)
|
| ┌─ OPEN DECISION ─────────────────────────────────────────────────────┐
| │ Which of these steps a Gateway "registration" must complete is set   │
| │ by config('contisign.registration_mode'):                            │
| │   nom151              → steps 1–3, datatemplate with OnlyNOM151=true, │
| │                         no signers. Best fit for bulk unattended PDFs.│
| │   template_signatures → steps 1–4 (needs per-doc signer data).        │
| │   upload_only         → step 1 only; external id = returned path.     │
| │ The exact datatemplate body for a raw pre-made PDF (vs. a template-   │
| │ rendered one) MUST be confirmed against a live ContiSign test before  │
| │ go-live. Everything else in the system is independent of this choice. │
| └──────────────────────────────────────────────────────────────────────┘
*/
class RealContiSignClient implements ContiSignClient
{
    public function __construct(private readonly ContisignAuthService $auth) {}

    public function register(RegistrationRequest $request): RegistrationResult
    {
        $mode = (string) config('contisign.registration_mode', 'nom151');

        try {
            // Step 1 — upload the file. A failure here is safe to retry: nothing
            // has been registered yet.
            $upload = $this->uploadFile($request);
            if (! $upload['ok']) {
                return RegistrationResult::failure(
                    $this->classify($upload['status'], afterSend: false),
                    step: 'upload_file',
                    httpStatus: $upload['status'],
                    errorCode: 'UPLOAD_FAILED',
                    errorMessage: $upload['error'],
                    raw: $upload['raw'],
                );
            }

            if ($mode === 'upload_only') {
                return RegistrationResult::success(
                    externalDocumentId: $upload['path'] ?? ('file:' . $request->documentUuid),
                    raw: $upload['raw'],
                );
            }

            // Step 2 — createUniKey.
            $uniKey = $this->createUniKey($request);
            if (! $uniKey['ok']) {
                return RegistrationResult::failure(
                    $this->classify($uniKey['status'], afterSend: false),
                    step: 'create_unikey',
                    httpStatus: $uniKey['status'],
                    errorCode: 'UNIKEY_FAILED',
                    errorMessage: $uniKey['error'],
                    raw: $uniKey['raw'],
                );
            }

            // Step 3 — datatemplate. From here on, a transport failure is
            // AMBIGUOUS: the document may already have been created.
            $doc = $this->createDataTemplate($request, $upload, $uniKey, $mode);
            if (! $doc['ok']) {
                return RegistrationResult::failure(
                    $doc['ambiguous'] ? RegistrationOutcome::Ambiguous : $this->classify($doc['status'], afterSend: true),
                    step: 'datatemplate',
                    httpStatus: $doc['status'],
                    errorCode: 'DATATEMPLATE_FAILED',
                    errorMessage: $doc['error'],
                    raw: $doc['raw'],
                );
            }

            $externalId = $doc['document_id'];

            // Step 4 — signs (only when the flow requires signatures).
            if ($mode === 'template_signatures' && ! empty($request->signers)) {
                $signs = $this->sendSigns($request, $externalId);
                if (! $signs['ok']) {
                    // The document exists but signatures weren't bound — needs a
                    // human to decide, not an automatic retry.
                    return RegistrationResult::failure(
                        RegistrationOutcome::Ambiguous,
                        step: 'signs',
                        httpStatus: $signs['status'],
                        errorCode: 'SIGNS_FAILED',
                        errorMessage: $signs['error'],
                        raw: ['document_id' => $externalId] + $signs['raw'],
                    );
                }
            }

            return RegistrationResult::success(
                externalDocumentId: $externalId,
                unikey: $uniKey['unikey'],
                contractId: $uniKey['contractId'],
                personId: $uniKey['personId'],
                raw: $doc['raw'],
            );
        } catch (\Throwable $e) {
            Log::error('ContiSign registration threw.', ['error' => $e->getMessage()]);
            // Unknown failure point → ambiguous is the safe classification.
            return RegistrationResult::failure(
                RegistrationOutcome::Ambiguous,
                errorCode: 'EXCEPTION',
                errorMessage: $e->getMessage(),
            );
        }
    }

    public function reconcile(RegistrationRequest $request, ?string $externalReference = null): RegistrationResult
    {
        // ContiSign exposes no documented "look up by my reference" endpoint in
        // the integration we have. Until one is confirmed, we cannot safely
        // auto-resolve: keep the document in requires_review.
        return RegistrationResult::failure(
            RegistrationOutcome::Ambiguous,
            step: 'reconcile',
            errorCode: 'NO_RECONCILE_ENDPOINT',
            errorMessage: 'ContiSign reconciliation lookup not available; manual review required.',
        );
    }

    public function healthCheck(): bool
    {
        try {
            $this->auth->token();
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /* ---------------- steps ---------------- */

    private function uploadFile(RegistrationRequest $r): array
    {
        $url = $this->url('upload_file');
        $handle = fopen($r->absoluteFilePath, 'r');
        if ($handle === false) {
            return ['ok' => false, 'status' => null, 'error' => 'Cannot open file', 'raw' => []];
        }

        try {
            $resp = $this->http()
                ->attach('file', $handle, basename($r->absoluteFilePath))
                ->post($url, ['type' => 'annexed']);
        } catch (ConnectionException $e) {
            return ['ok' => false, 'status' => null, 'error' => $e->getMessage(), 'raw' => []];
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }

        $resp = $this->retryOn401($resp, fn () => $this->http()
            ->attach('file', fopen($r->absoluteFilePath, 'r'), basename($r->absoluteFilePath))
            ->post($url, ['type' => 'annexed']));

        if (! $resp->successful()) {
            return ['ok' => false, 'status' => $resp->status(), 'error' => $resp->body(), 'raw' => []];
        }

        $data = $resp->json() ?? [];
        return [
            'ok'       => true,
            'status'   => $resp->status(),
            'image_url' => $data['ImageUrl'] ?? null,
            'path'     => $data['path'] ?? null,
            'raw'      => $data,
        ];
    }

    private function createUniKey(RegistrationRequest $r): array
    {
        $result = $this->postJson('create_unikey', [
            'UniKey'         => $this->generateUniKey($r->originalFilename),
            'thisTemplateId' => $r->contisignTemplateId,
            'user_id'        => config('contisign.user_id'),
            'version'        => false,
        ]);

        if (! $result['ok']) {
            return $result + ['unikey' => null, 'contractId' => null, 'personId' => null];
        }

        $d = $result['raw'];
        return $result + [
            'unikey'     => $d['UniKey']     ?? null,
            'contractId' => $d['contractId'] ?? ($d['contract_id'] ?? null),
            'personId'   => $d['personId']   ?? ($d['dtperson_id'] ?? null),
        ];
    }

    private function createDataTemplate(RegistrationRequest $r, array $upload, array $uniKey, string $mode): array
    {
        $annexed = [[
            'FileName' => $r->meta['document_name'] ?? $r->originalFilename,
            'FieldUrl' => $upload['image_url'] ?? null,
            'Path'     => $upload['path'] ?? null,
        ]];

        $body = [
            'Active'           => true,
            'annexed'          => $annexed,
            'Signsstatus'      => 'Este documento no ha sido firmado',
            'contract_id'      => $uniKey['contractId'],
            'DataTemplates'    => [],
            'DocumentName'     => $r->meta['document_name'] ?? $r->originalFilename,
            'dtperson_id'      => $uniKey['personId'],
            'Tags'             => [],
            'Emptytemplate'    => null,
            'user_id'          => config('contisign.user_id'),
            'positionRequired' => $mode === 'template_signatures',
            'UniKey'           => $uniKey['unikey'],
            'html'             => '',
            'templateId'       => $r->contisignTemplateId,
            'documentUrl'      => $upload['path'] ?? null,
            'ConstancePSC'     => false,
            // nom151 mode registers the PDF for NOM-151 conservation (no signers).
            'OnlyNOM151'       => $mode === 'nom151',
            'Fields'           => null,
            'requireSMS'       => false,
            'signatures'       => $mode === 'template_signatures' ? $r->signers : [],
        ];

        $result = $this->postJson('datatemplate', $body);

        if (! $result['ok']) {
            return $result + ['document_id' => null];
        }

        $documentId = $result['raw']['id'] ?? null;
        if (! $documentId) {
            // 2xx but no id → treat as ambiguous (unexpected shape).
            return ['ok' => false, 'ambiguous' => true, 'status' => $result['status'],
                    'error' => 'datatemplate returned no document id', 'raw' => $result['raw']];
        }

        return $result + ['document_id' => $documentId];
    }

    private function sendSigns(RegistrationRequest $r, string $documentId): array
    {
        $signatures = array_map(function ($s) use ($documentId) {
            $s['documentid'] = $documentId;
            return $s;
        }, $r->signers);

        return $this->postJson('send_signs', [
            'signs'  => $signatures,
            'firmas' => count($signatures),
        ]);
    }

    /* ---------------- HTTP helpers ---------------- */

    private function postJson(string $endpointKey, array $body): array
    {
        $url = $this->url($endpointKey);

        try {
            $resp = $this->http()->post($url, $body);
            $resp = $this->retryOn401($resp, fn () => $this->http()->post($url, $body));
        } catch (ConnectionException $e) {
            // Transport failure: for datatemplate the caller treats this as
            // ambiguous; signal it with a null status + ambiguous flag.
            return ['ok' => false, 'ambiguous' => true, 'status' => null,
                    'error' => $e->getMessage(), 'raw' => []];
        }

        if (! $resp->successful()) {
            Log::error("ContiSign $endpointKey failed.", ['status' => $resp->status(), 'body' => $resp->body()]);
            return ['ok' => false, 'ambiguous' => false, 'status' => $resp->status(),
                    'error' => $resp->body(), 'raw' => $resp->json() ?? []];
        }

        return ['ok' => true, 'ambiguous' => false, 'status' => $resp->status(), 'raw' => $resp->json() ?? []];
    }

    /** One retry with a forced re-auth on a 401, mirroring the reference code. */
    private function retryOn401(Response $resp, callable $retry): Response
    {
        if ($resp->status() === 401) {
            $this->auth->forget();
            return $retry();
        }
        return $resp;
    }

    private function http()
    {
        return Http::timeout((int) config('contisign.http.timeout', 60))
            ->connectTimeout((int) config('contisign.http.connect_timeout', 15))
            ->withHeaders(['Authorization' => $this->auth->token()])
            ->acceptJson();
    }

    private function url(string $endpointKey): string
    {
        return rtrim((string) config('contisign.base_url'), '/')
            . config("contisign.endpoints.$endpointKey");
    }

    /**
     * Map an HTTP status to a retry classification.
     *   afterSend=true → a transport-less 5xx still can't be confirmed as
     *   "not registered", but a clean 4xx/5xx with a body is classifiable.
     */
    private function classify(?int $status, bool $afterSend): RegistrationOutcome
    {
        if ($status === null) {
            // No response at all (timeout/reset).
            return $afterSend ? RegistrationOutcome::Ambiguous : RegistrationOutcome::Retryable;
        }
        if ($status === 429 || $status === 408 || $status >= 500) {
            return RegistrationOutcome::Retryable;
        }
        if ($status >= 400) {
            return RegistrationOutcome::Permanent;
        }
        return RegistrationOutcome::Retryable;
    }

    /** Generate a UniKey from the document name (per the reference unikey logic). */
    private function generateUniKey(string $name): string
    {
        $name = str_replace('-', '', trim(Str::ascii($name)));
        preg_match_all('/[A-Z_]/', strtoupper($name), $m);
        return 'OU' . implode('', $m[0]) . strtoupper(Str::random(4));
    }
}
