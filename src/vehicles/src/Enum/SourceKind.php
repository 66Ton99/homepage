<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Sources age differently. A scanned PDF is frozen and identified by its
 * SHA-256; a product page changes without notice and is identified by URL plus
 * the date it was read.
 */
enum SourceKind: string
{
    case Pdf = 'pdf';
    case Url = 'url';
    case Manual = 'manual';
    case Book = 'book';
    case Measurement = 'measurement';

    public function requiresUrl(): bool
    {
        return self::Url === $this;
    }

    public function requiresChecksum(): bool
    {
        return \in_array($this, [self::Pdf, self::Manual], true);
    }
}
