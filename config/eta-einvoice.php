<?php

declare(strict_types=1);

return [

    /*
    | API token issued by the ETA portal for the taxpayer.
    */
    'token' => env('ETA_EINVOICE_TOKEN'),

    /*
    | Production is https://api.invoicing.eta.gov.eg, pre-production is
    | https://api.preprod.invoicing.eta.gov.eg.
    */
    'base_url' => env('ETA_EINVOICE_BASE_URL', 'https://api.invoicing.eta.gov.eg'),

    /*
    | The taxpayer's eSeal certificate and private key used to create the
    | CAdES-BES signature.
    */
    'certificate_path' => env('ETA_EINVOICE_CERTIFICATE_PATH'),
    'private_key_path' => env('ETA_EINVOICE_PRIVATE_KEY_PATH'),
    'private_key_passphrase' => env('ETA_EINVOICE_PRIVATE_KEY_PASSPHRASE'),

    /*
    | The taxpayer activity code (4 digits) that appears on every document.
    */
    'activity_code' => env('ETA_EINVOICE_ACTIVITY_CODE', '4620'),

];
