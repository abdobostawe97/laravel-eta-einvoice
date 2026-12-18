<?php

declare(strict_types=1);

namespace EtaEInvoicing\Exceptions;

use InvalidArgumentException;

final class InvalidInvoiceException extends InvalidArgumentException
{
    public static function because(string $message): self
    {
        return new self($message);
    }
}
