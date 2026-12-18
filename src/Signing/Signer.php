<?php

declare(strict_types=1);

namespace EtaEInvoicing\Signing;

use EtaEInvoicing\Exceptions\SigningException;
use OpenSSLAsymmetricKey;

/**
 * Creates the CAdES-BES (CMS/PKCS#7) signature ETA requires.
 *
 * The signature is made over the SHA-256 hash of the canonical document, as
 * described at https://sdk.invoicing.eta.gov.eg/signature-creation/.
 */
final class Signer
{
    public function __construct(
        private readonly string $certificatePath,
        private readonly string $privateKeyPath,
        private readonly ?string $passphrase = null,
    ) {
    }

    /**
     * The base64 value that goes into the document's signatures array.
     */
    public function sign(string $canonicalDocument): string
    {
        return base64_encode($this->rawSignature($canonicalDocument));
    }

    public function rawSignature(string $canonicalDocument): string
    {
        $certificate = @file_get_contents($this->certificatePath);
        $keyContents = @file_get_contents($this->privateKeyPath);

        if ($certificate === false || $keyContents === false) {
            throw SigningException::because('Could not read the certificate or the private key.');
        }

        $privateKey = openssl_pkey_get_private($keyContents, $this->passphrase ?? '');

        if (! $privateKey instanceof OpenSSLAsymmetricKey) {
            throw SigningException::because('The private key could not be opened: ' . (string) openssl_error_string());
        }

        $hash = hash('sha256', $canonicalDocument, true);
        $output = '';
        $headers = [];

        // openssl_cms_sign reads binary input from a file: the hash can
        // contain NUL bytes, which it would otherwise mistake for a filename.
        $hashFile = tempnam(sys_get_temp_dir(), 'eta-hash');
        file_put_contents($hashFile, $hash);

        // With DER encoding OpenSSL writes the signature to the file named by
        // the output argument, so hand it a temporary path and read it back.
        $signatureFile = tempnam(sys_get_temp_dir(), 'eta-sig');

        $signed = openssl_cms_sign(
            $hashFile,
            $signatureFile,
            $certificate,
            $privateKey,
            $headers,
            OPENSSL_CMS_BINARY,
            OPENSSL_ENCODING_DER,
        );

        $output = is_file($signatureFile) ? (string) file_get_contents($signatureFile) : '';

        @unlink($hashFile);
        @unlink($signatureFile);

        if (! $signed || $output === '') {
            throw SigningException::because('Signing failed: ' . (string) openssl_error_string());
        }

        return $output;
    }
}
