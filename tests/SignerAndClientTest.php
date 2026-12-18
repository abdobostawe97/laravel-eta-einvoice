<?php

declare(strict_types=1);

namespace EtaEInvoicing\Tests;

use EtaEInvoicing\EtaClient;
use EtaEInvoicing\Exceptions\EtaApiException;
use EtaEInvoicing\Signing\Canonicalizer;
use EtaEInvoicing\Signing\Signer;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use PHPUnit\Framework\TestCase;

final class SignerAndClientTest extends TestCase
{
    private string $certificatePath;

    private string $privateKeyPath;

    protected function setUp(): void
    {
        // A throwaway self-signed certificate committed with the tests. It is
        // not a real eSeal certificate and must never be used for submission.
        $this->certificatePath = __DIR__ . '/fixtures/test-cert.pem';
        $this->privateKeyPath = __DIR__ . '/fixtures/test-key.pem';
    }

    public function test_it_produces_a_cms_signature_over_the_canonical_document(): void
    {
        $canonical = Canonicalizer::canonicalize(['internalId' => 'INV-1']);
        $signer = new Signer($this->certificatePath, $this->privateKeyPath);

        $signature = $signer->sign($canonical);
        $raw = base64_decode($signature, true);

        $this->assertNotFalse($raw);
        $this->assertGreaterThan(500, strlen($raw));

        // The DER block must be a CMS structure that embeds the signer
        // certificate, which is what ETA requires of a CAdES-BES value. The
        // certificate itself is checked by searching for its DER bytes.
        $this->assertSame(0x30, ord($raw[0]), 'A CMS structure starts with an ASN.1 SEQUENCE.');

        $certificateDer = base64_decode(preg_replace(
            '/-----[^-]+-----|\s+/',
            '',
            (string) file_get_contents($this->certificatePath),
        ), true);

        $this->assertNotFalse($certificateDer);
        $this->assertStringContainsString($certificateDer, $raw, 'The signer certificate is not embedded in the signature.');
    }

    public function test_a_missing_certificate_is_reported(): void
    {
        $signer = new Signer('/nope/cert.pem', '/nope/key.pem');

        $this->expectException(\EtaEInvoicing\Exceptions\SigningException::class);
        $signer->sign('"INTERNALID""INV-1"');
    }

    public function test_it_submits_documents_and_reads_the_202_response(): void
    {
        $http = new Factory();
        $http->fake([
            'api.invoicing.eta.gov.eg/*' => $http->response([
                'submissionUUID' => 'TZRKK8MFZCPSTW9XCYWBMKME10',
                'acceptedDocuments' => [[
                    'uuid' => 'TZRKK8MFZCPSTW9XCYWBMKME11',
                    'longId' => 'TZRKK8MFZCPSTW9XCYWBMKME10ABC1231602681697',
                    'internalId' => 'INV-1042',
                ]],
                'rejectedDocuments' => [],
            ], 202),
        ]);

        $client = new EtaClient($http, ['token' => 'eta-token', 'base_url' => 'https://api.invoicing.eta.gov.eg']);
        $result = $client->submit(['internalId' => 'INV-1042', 'documentType' => 'i']);

        $this->assertSame('TZRKK8MFZCPSTW9XCYWBMKME10', $result->submissionId);
        $this->assertSame('TZRKK8MFZCPSTW9XCYWBMKME11', $result->accepted[0]['uuid']);
        $this->assertFalse($result->hasRejections());

        $http->assertSent(function (Request $request): bool {
            $body = $request->data();

            return $request->url() === 'https://api.invoicing.eta.gov.eg/api/v1.0/documentsubmissions'
                && $request->hasHeader('Authorization', 'Bearer eta-token')
                && count($body['documents']) === 1
                && $body['documents'][0]['internalId'] === 'INV-1042';
        });
    }

    public function test_a_rejected_submission_raises_the_eta_error(): void
    {
        $http = new Factory();
        $http->fake([
            'api.invoicing.eta.gov.eg/*' => $http->response([
                'error' => ['code' => 'IncorrectSubmitter', 'message' => 'Submitter does not match the issuer.'],
            ], 403),
        ]);

        $client = new EtaClient($http, ['token' => 'eta-token']);

        try {
            $client->submit(['internalId' => 'INV-1']);
            $this->fail('Expected an EtaApiException');
        } catch (EtaApiException $e) {
            $this->assertSame(403, $e->statusCode);
            $this->assertSame('IncorrectSubmitter', $e->errorCode);
            $this->assertSame('Submitter does not match the issuer.', $e->getMessage());
        }
    }
}
