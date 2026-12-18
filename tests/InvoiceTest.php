<?php

declare(strict_types=1);

namespace EtaEInvoicing\Tests;

use DateTimeImmutable;
use EtaEInvoicing\Exceptions\InvalidInvoiceException;
use EtaEInvoicing\Invoice;
use EtaEInvoicing\InvoiceLine;
use EtaEInvoicing\Signing\Canonicalizer;
use PHPUnit\Framework\TestCase;

final class InvoiceTest extends TestCase
{
    private function invoice(): Invoice
    {
        return Invoice::make()
            ->issuer('10201020102', 'Issuer Company', [
                'branchId' => '1',
                'country' => 'EG',
                'governate' => 'Cairo',
                'regionCity' => 'Nasr City',
                'street' => '10 El Nasr St',
                'buildingNumber' => '10',
            ])
            ->receiver('313717919', 'Receiver Company', [
                'country' => 'EG',
                'governate' => 'Giza',
                'regionCity' => 'Dokki',
                'street' => '17 Nabil Al Wakad',
                'buildingNumber' => '17',
            ])
            ->internalId('INV-1042')
            ->issuedAt(new DateTimeImmutable('2026-12-18 09:00:00', new \DateTimeZone('UTC')))
            ->addLine(InvoiceLine::make('Laptop', '10001774', 2, 1000.0));
    }

    public function test_it_builds_the_document_with_eta_fields(): void
    {
        $document = $this->invoice()->toArray();

        $this->assertSame('i', $document['documentType']);
        $this->assertSame('1.0', $document['documentTypeVersion']);
        $this->assertSame('2026-12-18T09:00:00Z', $document['dateTimeIssued']);
        $this->assertSame('INV-1042', $document['internalId']);
        $this->assertSame('10201020102', $document['issuer']['id']);
        $this->assertSame('313717919', $document['receiver']['id']);
        $this->assertCount(1, $document['invoiceLines']);

        $line = $document['invoiceLines'][0];
        $this->assertSame(2000.0, $line['salesTotal']);
        $this->assertSame('T1', $line['taxableItems'][0]['taxType']);
        $this->assertSame(280.0, $line['taxableItems'][0]['amount']);
        $this->assertSame('GS1', $line['itemType']);
        $this->assertSame('EA', $line['unitType']);
    }

    public function test_it_computes_the_totals(): void
    {
        $invoice = $this->invoice()->addLine(
            InvoiceLine::make('Mouse', '10003752', 1, 500.0)->withDiscount(100.0),
        );

        $this->assertSame(2500.0, $invoice->totalSalesAmount());
        $this->assertSame(100.0, $invoice->totalDiscountAmount());
        $this->assertSame(2400.0, $invoice->netAmount());
        $this->assertSame([['taxType' => 'T1', 'amount' => 336.0]], $invoice->taxTotals());
        $this->assertSame(2736.0, $invoice->totalAmount());
    }

    public function test_it_rejects_an_invoice_without_lines(): void
    {
        $this->expectException(InvalidInvoiceException::class);
        $this->expectExceptionMessage('at least one invoice line');

        Invoice::make()
            ->issuer('10201020102', 'Issuer', ['country' => 'EG'])
            ->receiver('313717919', 'Receiver', ['country' => 'EG'])
            ->internalId('INV-1')
            ->issuedAt(new DateTimeImmutable('2026-12-18 09:00:00'))
            ->toArray();
    }

    public function test_it_rejects_the_same_issuer_and_receiver(): void
    {
        $this->expectException(InvalidInvoiceException::class);
        $this->expectExceptionMessage('cannot be the same taxpayer');

        Invoice::make()
            ->issuer('10201020102', 'Issuer', ['country' => 'EG'])
            ->receiver('10201020102', 'Issuer again', ['country' => 'EG'])
            ->internalId('INV-1')
            ->issuedAt(new DateTimeImmutable('2026-12-18 09:00:00'))
            ->addLine(InvoiceLine::make('Item', '1', 1, 10.0))
            ->toArray();
    }

    public function test_it_rejects_a_future_issue_date(): void
    {
        $this->expectException(InvalidInvoiceException::class);
        $this->expectExceptionMessage('cannot be in the future');

        $this->invoice()
            ->issuedAt(new DateTimeImmutable('+2 days'))
            ->toArray();
    }

    public function test_it_rejects_a_line_with_no_quantity(): void
    {
        $this->expectException(InvalidInvoiceException::class);

        InvoiceLine::make('Item', '1', 0, 10.0)->toArray();
    }

    public function test_the_canonical_form_follows_the_eta_algorithm(): void
    {
        $canonical = Canonicalizer::canonicalize([
            'issuer' => ['id' => '10201020102', 'name' => 'Issuer Company'],
            'internalId' => 'INV-1',
            'invoiceLines' => [
                ['description' => 'Laptop', 'quantity' => 2],
                ['description' => 'Mouse', 'quantity' => 1],
            ],
        ]);

        $this->assertSame(
            '"ISSUER""ID""10201020102""NAME""Issuer Company"'
            . '"INTERNALID""INV-1"'
            . '"INVOICELINES""INVOICELINES""DESCRIPTION""Laptop""QUANTITY""2"'
            . '"INVOICELINES""DESCRIPTION""Mouse""QUANTITY""1"',
            $canonical,
        );
    }

    public function test_the_canonical_form_keeps_values_verbatim(): void
    {
        $canonical = Canonicalizer::canonicalize(['amount' => '0.0', 'flag' => true, 'empty' => null]);

        $this->assertSame('"AMOUNT""0.0""FLAG"true"EMPTY"null', $canonical);
    }
}
