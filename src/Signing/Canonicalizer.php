<?php

declare(strict_types=1);

namespace EtaEInvoicing\Signing;

/**
 * ETA's canonical serialization, the string that gets hashed and signed.
 *
 * The algorithm is documented at
 * https://sdk.invoicing.eta.gov.eg/document-serialization-approach/ :
 * property names are uppercased and quoted, values are copied verbatim and
 * quoted, and in JSON each array element is preceded by the array's own name.
 */
final class Canonicalizer
{
    /**
     * @param array<string, mixed> $document
     */
    public static function canonicalize(array $document): string
    {
        return self::walk($document, null);
    }

    private static function walk(mixed $value, ?string $key): string
    {
        if (is_array($value)) {
            if (array_is_list($value)) {
                $name = '"' . strtoupper((string) $key) . '"';
                $out = '';

                foreach ($value as $item) {
                    $out .= $name . self::walk($item, $key);
                }

                return $out;
            }

            $out = '';

            foreach ($value as $childKey => $childValue) {
                $out .= '"' . strtoupper((string) $childKey) . '"' . self::walk($childValue, (string) $childKey);
            }

            return $out;
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if ($value === null) {
            return 'null';
        }

        if (is_float($value) && floor($value) === $value) {
            // Keep whole floats as they were supplied: "100.0" must not become "100".
            return '"' . rtrim(rtrim(number_format($value, 5, '.', ''), '0'), '.') . '"';
        }

        return '"' . $value . '"';
    }
}
