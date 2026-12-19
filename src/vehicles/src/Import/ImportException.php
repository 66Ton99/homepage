<?php

declare(strict_types=1);

namespace App\Import;

/**
 * An import that cannot continue.
 *
 * Always names the row. `import-provenance` / *Value the importer cannot
 * parse*: the import fails loudly and no partial vehicle is written, which is
 * why every one of these is thrown before the transaction commits.
 */
final class ImportException extends \RuntimeException
{
}
