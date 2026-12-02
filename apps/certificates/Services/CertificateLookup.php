<?php

declare(strict_types=1);

namespace Apps\certificates\Services;

use Apps\certificates\Models\Certificate;

/** resolve_certificate() from the old views.py: by cert_code (any case), "TL-" + code, or numeric id. */
final class CertificateLookup
{
    public static function resolve(?string $pk): ?Certificate
    {
        if ($pk === null) {
            return null;
        }
        $clean = trim($pk);
        if ($clean === '') {
            return null;
        }
        $cert = Certificate::objects()->filter(['cert_code__iexact' => $clean])->first();
        if ($cert !== null) {
            return $cert;
        }
        if (!str_starts_with(strtoupper($clean), 'TL-')) {
            $cert = Certificate::objects()->filter(['cert_code__iexact' => 'TL-' . $clean])->first();
            if ($cert !== null) {
                return $cert;
            }
        }
        // Python int() accepts surrounding spaces, a sign and digits only.
        if (preg_match('/^[+-]?\d+$/', $clean)) {
            return Certificate::objects()->filter(['pk' => (int) $clean])->first();
        }
        return null;
    }
}
