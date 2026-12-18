# Laravel ETA e-invoice

[![Tests](https://github.com/abdobostawe97/laravel-eta-einvoice/actions/workflows/tests.yml/badge.svg)](https://github.com/abdobostawe97/laravel-eta-einvoice/actions/workflows/tests.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

Build, sign and submit Egyptian Tax Authority (ETA) e-invoices from Laravel: the invoice document, ETA's canonical serialization, the CAdES-BES signature and the document submission call.

Built against the official ETA eInvoicing SDK documentation: [invoice v1.0 structure](https://sdk.invoicing.eta.gov.eg/documents/invoice-v1-0/), [document serialization](https://sdk.invoicing.eta.gov.eg/document-serialization-approach/), [signature creation](https://sdk.invoicing.eta.gov.eg/signature-creation/) and the [submit documents API](https://sdk.invoicing.eta.gov.eg/einvoicingapi/01-submit-documents/).

```php
use EtaEInvoicing\Invoice;
use EtaEInvoicing\InvoiceLine;

$invoice = Invoice::make()
    ->issuer('10201020102', 'Issuer Company', $issuerAddress)
    ->receiver('313717919', 'Receiver Company', $receiverAddress)
    ->internalId('INV-1042')
    ->issuedAt(new DateTimeImmutable('now', new DateTimeZone('UTC')))
    ->addLine(InvoiceLine::make('Laptop', '10001774', 2, 1000.0));  // 14% VAT by default

$document = $invoice->toArray();   // the ETA invoice v1.0 JSON document
```

## What it does

- **Builds the document.** `Invoice` and `InvoiceLine` produce the ETA invoice v1.0 shape: issuer, receiver, document type and version, `dateTimeIssued` in UTC, activity code, invoice lines with `taxableItems`, and the document totals (`totalSalesAmount`, `totalDiscountAmount`, `netAmount`, `taxTotals`, `totalAmount`), computed for you.
- **Serializes it the way ETA hashes it.** `Canonicalizer::canonicalize()` implements ETA's documented algorithm: property names uppercased and quoted, values copied verbatim, and in JSON each array element preceded by the array's name.
- **Signs it.** `Signer` produces a CAdES-BES (CMS) signature over the SHA-256 hash of the canonical document, with the signer certificate embedded, base64-encoded for the document's `signatures` array.
- **Submits it.** `EtaClient::submit()` posts `{"documents": [...]}` to `/api/v1.0/documentsubmissions` and returns the submission UUID, accepted and rejected documents; API errors become `EtaApiException` with ETA's own error code.

## Installation

```bash
composer require abdobostawe97/laravel-eta-einvoice
php artisan vendor:publish --tag=eta-einvoice-config
```

Requires PHP 8.1+ with `ext-openssl`, and Laravel 10, 11 or 12.

```dotenv
ETA_EINVOICE_TOKEN=...
ETA_EINVOICE_BASE_URL=https://api.preprod.invoicing.eta.gov.eg
ETA_EINVOICE_CERTIFICATE_PATH=/path/to/eseal.pem
ETA_EINVOICE_PRIVATE_KEY_PATH=/path/to/eseal-key.pem
ETA_EINVOICE_PRIVATE_KEY_PASSPHRASE=
ETA_EINVOICE_ACTIVITY_CODE=4620
```

Pre-production is `https://api.preprod.invoicing.eta.gov.eg`; production is the default.

## Signing and submitting

```php
use EtaEInvoicing\EtaClient;
use EtaEInvoicing\Signing\Canonicalizer;
use EtaEInvoicing\Signing\Signer;

$document = $invoice->toArray();

$signer = new Signer($certificatePath, $privateKeyPath, $passphrase);
$document['signatures'] = [[
    'type' => 'I',
    'value' => $signer->sign(Canonicalizer::canonicalize($document)),
]];

$result = app(EtaClient::class)->submit($document);

$result->submissionId;   // TZRKK8MFZCPSTW9XCYWBMKME10
$result->accepted;       // [{uuid, longId, internalId}, ...]
$result->rejected;       // [{internalId, error}, ...]
```

The signature is computed over the document *without* the `signatures` key, exactly as the specification describes. Submit one document per call while you are integrating, and read `rejected` even on a 202: ETA validates asynchronously, so a submission can be accepted and a document still rejected later.

## What is verified and what is not

Verified locally, by the test suite:

- the document shape and every total, against the published invoice v1.0 field list
- the canonical string, against the documented serialization rules
- the CMS signature structure: a DER SEQUENCE carrying the signer certificate, over the SHA-256 hash of the canonical string
- the submission request: endpoint, bearer token, `documents` wrapper, and parsing of the 202 response and error bodies

Not verified, because it cannot be without ETA credentials and a real eSeal certificate:

- that ETA accepts the signature chain. ETA requires a CAdES-BES signature made with an approved eSeal or natural-person certificate issued in Egypt; the test certificate is self-signed and is not accepted by the authority
- the asynchronous validation result of a submitted document, and the other endpoints (search, cancel, reject, printouts)
- credit notes, debit notes, export invoices, and documents other than the invoice type `i`

There is no sandbox shortcut here: the pre-production environment needs a taxpayer account and a registered certificate. Treat this package as the document and plumbing layer, and test against pre-production with real credentials before going live.

## Tests

```bash
composer install
composer test
```

## License

MIT. See [LICENSE](LICENSE).
