<?php

declare(strict_types=1);

namespace EtaEInvoicing\Exceptions;

use RuntimeException;

final class SigningException extends RuntimeException
{
    public static function because(string $message): self
    {
        return new self($message);
    }
}
