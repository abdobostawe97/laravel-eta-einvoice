<?php

declare(strict_types=1);

namespace EtaEInvoicing;

use EtaEInvoicing\Exceptions\EtaApiException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;

/**
 * Submits signed documents to the ETA eInvoicing API.
 *
 * POST /api/v1.0/documentsubmissions/ with {"documents": [...]} answers 202
 * and a submission UUID plus the accepted and rejected documents, as
 * documented at https://sdk.invoicing.eta.gov.eg/einvoicingapi/01-submit-documents/
 */
final class EtaClient
{
    /**
     * @param array{token?: string|null, base_url?: string} $config
     */
    public function __construct(
        private readonly Factory $http,
        private readonly array $config,
    ) {
    }

    /**
     * @param array<string, mixed>|list<array<string, mixed>> $documents a document or a list of documents
     */
    public function submit(array $documents): SubmissionResult
    {
        $documents = array_is_list($documents) ? $documents : [$documents];

        $response = $this->request()->post($this->endpoint(), ['documents' => $documents]);

        if ($response->failed()) {
            throw EtaApiException::fromResponse($response->status(), (array) $response->json());
        }

        return SubmissionResult::fromArray((array) $response->json());
    }

    public function endpoint(): string
    {
        return rtrim($this->config['base_url'] ?? 'https://api.invoicing.eta.gov.eg', '/')
            . '/api/v1.0/documentsubmissions';
    }

    private function request(): PendingRequest
    {
        return $this->http
            ->withToken((string) ($this->config['token'] ?? ''))
            ->acceptJson()
            ->asJson();
    }
}
