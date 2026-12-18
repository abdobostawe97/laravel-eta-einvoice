<?php

declare(strict_types=1);

namespace EtaEInvoicing;

use DateTimeImmutable;
use DateTimeInterface;
use EtaEInvoicing\Exceptions\InvalidInvoiceException;

/**
 * Builds an ETA invoice document (documentType "i", version "1.0").
 *
 * Field names and rules follow the ETA eInvoicing SDK documentation:
 * https://sdk.invoicing.eta.gov.eg/documents/invoice-v1-0/
 */
final class Invoice
{
    /** @var array<string, mixed> */
    private array $issuer = [];

    /** @var array<string, mixed> */
    private array $receiver = [];

    /** @var list<InvoiceLine> */
    private array $lines = [];

    private string $internalId = '';

    private string $dateTimeIssued = '';

    private string $activityCode = '4620';

    public static function make(): self
    {
        return new self();
    }

    /**
     * @param array<string, mixed> $address
     */
    public function issuer(string $registrationNumber, string $name, array $address, string $type = 'B'): self
    {
        $this->issuer = ['type' => $type, 'id' => $registrationNumber, 'name' => $name, 'address' => $address];

        return $this;
    }

    /**
     * @param array<string, mixed> $address
     */
    public function receiver(string $registrationNumber, string $name, array $address, string $type = 'B'): self
    {
        $this->receiver = ['type' => $type, 'id' => $registrationNumber, 'name' => $name, 'address' => $address];

        return $this;
    }

    public function internalId(string $internalId): self
    {
        $this->internalId = $internalId;

        return $this;
    }

    public function issuedAt(DateTimeInterface $issuedAt): self
    {
        $this->dateTimeIssued = $issuedAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');

        return $this;
    }

    public function activityCode(string $activityCode): self
    {
        $this->activityCode = $activityCode;

        return $this;
    }

    public function addLine(InvoiceLine $line): self
    {
        $this->lines[] = $line;

        return $this;
    }

    /**
     * @return list<InvoiceLine>
     */
    public function lines(): array
    {
        return $this->lines;
    }

    public function totalSalesAmount(): float
    {
        return round(array_sum(array_map(static fn (InvoiceLine $l): float => $l->salesTotal(), $this->lines)), 5);
    }

    public function totalDiscountAmount(): float
    {
        return round(array_sum(array_map(static fn (InvoiceLine $l): float => $l->discountAmount(), $this->lines)), 5);
    }

    public function netAmount(): float
    {
        return round($this->totalSalesAmount() - $this->totalDiscountAmount(), 5);
    }

    /**
     * @return list<array{taxType: string, amount: float}>
     */
    public function taxTotals(): array
    {
        $totals = [];

        foreach ($this->lines as $line) {
            foreach ($line->taxableItems() as $item) {
                $type = $item['taxType'];
                $totals[$type] = round(($totals[$type] ?? 0) + $item['amount'], 5);
            }
        }

        $result = [];

        foreach ($totals as $type => $amount) {
            $result[] = ['taxType' => (string) $type, 'amount' => $amount];
        }

        return $result;
    }

    public function totalAmount(): float
    {
        $taxes = array_sum(array_map(static fn (array $t): float => $t['amount'], $this->taxTotals()));

        return round($this->netAmount() + $taxes, 5);
    }

    /**
     * The document as the JSON body the submission API expects.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $this->assertComplete();

        return [
            'issuer' => $this->issuer,
            'receiver' => $this->receiver,
            'documentType' => 'i',
            'documentTypeVersion' => '1.0',
            'dateTimeIssued' => $this->dateTimeIssued,
            'taxpayerActivityCode' => $this->activityCode,
            'internalId' => $this->internalId,
            'invoiceLines' => array_map(static fn (InvoiceLine $l): array => $l->toArray(), $this->lines),
            'totalSalesAmount' => $this->totalSalesAmount(),
            'totalDiscountAmount' => $this->totalDiscountAmount(),
            'netAmount' => $this->netAmount(),
            'taxTotals' => $this->taxTotals(),
            'extraDiscountAmount' => 0,
            'totalItemsDiscountAmount' => 0,
            'totalAmount' => $this->totalAmount(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    private function assertComplete(): void
    {
        if ($this->issuer === []) {
            throw InvalidInvoiceException::because('The issuer is required.');
        }

        if ($this->receiver === []) {
            throw InvalidInvoiceException::because('The receiver is required.');
        }

        if ($this->issuer['id'] === $this->receiver['id']) {
            throw InvalidInvoiceException::because('The receiver and the issuer cannot be the same taxpayer.');
        }

        if ($this->lines === []) {
            throw InvalidInvoiceException::because('An invoice needs at least one invoice line.');
        }

        if ($this->internalId === '') {
            throw InvalidInvoiceException::because('The internalId is required to map the ETA document back to your own records.');
        }

        if ($this->dateTimeIssued === '') {
            throw InvalidInvoiceException::because('dateTimeIssued is required.');
        }

        if (new DateTimeImmutable($this->dateTimeIssued) > new DateTimeImmutable('+1 minute')) {
            throw InvalidInvoiceException::because('dateTimeIssued cannot be in the future.');
        }
    }
}
