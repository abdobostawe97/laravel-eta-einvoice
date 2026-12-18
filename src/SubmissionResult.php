<?php

declare(strict_types=1);

namespace EtaEInvoicing;

final class SubmissionResult
{
    /**
     * @param list<array<string, mixed>> $accepted
     * @param list<array<string, mixed>> $rejected
     * @param array<string, mixed>       $raw
     */
    private function __construct(
        public readonly ?string $submissionId,
        public readonly array $accepted,
        public readonly array $rejected,
        public readonly array $raw,
    ) {
    }

    /**
     * @param array<string, mixed> $body
     */
    public static function fromArray(array $body): self
    {
        return new self(
            submissionId: $body['submissionUUID'] ?? null,
            accepted: $body['acceptedDocuments'] ?? [],
            rejected: $body['rejectedDocuments'] ?? [],
            raw: $body,
        );
    }

    public function hasRejections(): bool
    {
        return $this->rejected !== [];
    }
}
