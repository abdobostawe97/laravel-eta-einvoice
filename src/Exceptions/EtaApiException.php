<?php

declare(strict_types=1);

namespace EtaEInvoicing\Exceptions;

use RuntimeException;

final class EtaApiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 0,
        public readonly ?string $errorCode = null,
        public readonly ?string $target = null,
    ) {
        parent::__construct($message);
    }

    /**
     * @param array<string, mixed> $body
     */
    public static function fromResponse(int $statusCode, array $body): self
    {
        $error = $body['error'] ?? $body;

        return new self(
            message: is_string($error['message'] ?? null) ? $error['message'] : 'The ETA API rejected the request.',
            statusCode: $statusCode,
            errorCode: isset($error['code']) ? (string) $error['code'] : null,
            target: isset($error['target']) ? (string) $error['target'] : null,
        );
    }
}
