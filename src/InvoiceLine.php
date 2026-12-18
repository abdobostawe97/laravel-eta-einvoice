<?php

declare(strict_types=1);

namespace EtaEInvoicing;

use EtaEInvoicing\Exceptions\InvalidInvoiceException;

/**
 * One invoice line, with the Egyptian VAT (T1) applied by default.
 */
final class InvoiceLine
{
    private ?float $discount = null;

    private string $taxType = 'T1';

    private string $subType = 'T1';

    public function __construct(
        private readonly string $description,
        private readonly string $itemCode,
        private readonly float $quantity,
        private readonly float $unitPrice,
        private readonly float $taxRate = 14.0,
        private readonly string $unitType = 'EA',
        private readonly string $itemType = 'GS1',
    ) {
    }

    public static function make(string $description, string $itemCode, float $quantity, float $unitPrice, float $taxRate = 14.0): self
    {
        return new self($description, $itemCode, $quantity, $unitPrice, $taxRate);
    }

    public function withDiscount(float $amount): self
    {
        $this->discount = $amount;

        return $this;
    }

    public function salesTotal(): float
    {
        return round($this->quantity * $this->unitPrice, 5);
    }

    public function discountAmount(): float
    {
        return round($this->discount ?? 0.0, 5);
    }

    public function netTotal(): float
    {
        return round($this->salesTotal() - $this->discountAmount(), 5);
    }

    public function taxAmount(): float
    {
        return round($this->netTotal() * $this->taxRate / 100, 5);
    }

    public function total(): float
    {
        return round($this->netTotal() + $this->taxAmount(), 5);
    }

    /**
     * @return list<array{taxType: string, amount: float, subType: string, rate: float}>
     */
    public function taxableItems(): array
    {
        return [[
            'taxType' => $this->taxType,
            'amount' => $this->taxAmount(),
            'subType' => $this->subType,
            'rate' => $this->taxRate,
        ]];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        if ($this->quantity <= 0) {
            throw InvalidInvoiceException::because('An invoice line quantity must be greater than zero.');
        }

        if ($this->unitPrice < 0) {
            throw InvalidInvoiceException::because('An invoice line unit price cannot be negative.');
        }

        if (! in_array($this->itemType, ['GS1', 'EGS'], true)) {
            throw InvalidInvoiceException::because('itemType must be GS1 or EGS.');
        }

        $line = [
            'description' => $this->description,
            'itemType' => $this->itemType,
            'itemCode' => $this->itemCode,
            'unitType' => $this->unitType,
            'quantity' => $this->quantity,
            'unitValue' => [
                'currencySold' => 'EGP',
                'amountEGP' => $this->unitPrice,
            ],
            'salesTotal' => $this->salesTotal(),
            'total' => $this->total(),
            'valueDifference' => 0,
            'totalTaxableFees' => 0,
            'netTotal' => $this->netTotal(),
            'itemsDiscount' => 0,
            'taxableItems' => $this->taxableItems(),
        ];

        if ($this->discount !== null) {
            $line['discount'] = ['rate' => 0, 'amount' => $this->discountAmount()];
        }

        return $line;
    }
}
