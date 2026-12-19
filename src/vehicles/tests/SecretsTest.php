<?php

declare(strict_types=1);

namespace App\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `hosting` / *Repository scan*: no credential exists in this repository, in
 * any form.
 *
 * The Symfony skeleton commits a random `APP_SECRET` to `.env.dev` by default,
 * which on a public repository is exactly the thing this requirement forbids —
 * so that file is gone, and this test is what keeps it gone. Production reads
 * its secrets from the host's environment file; nothing here does.
 */
final class SecretsTest extends TestCase
{
    /** Files that ship with the application and could carry a credential. */
    #[DataProvider('committedEnvironmentFiles')]
    public function testCommittedEnvironmentFilesCarryNoCredential(string $file): void
    {
        $path = \dirname(__DIR__).'/'.$file;

        // A file that does not exist carries nothing, which is the safest
        // state of all — .env.dev is absent for exactly that reason.
        $lines = is_file($path) ? file($path, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES) : [];
        self::assertIsArray($lines, $file.' could not be read');

        foreach ($lines as $line) {
            if (str_starts_with(trim($line), '#')) {
                continue;
            }

            self::assertDoesNotMatchRegularExpression(
                // A long run of hex or base64 after an "=" is what a real
                // secret looks like and what a scanner reports.
                '/=\s*[\'"]?[A-Za-z0-9+\/]{24,}={0,2}[\'"]?\s*$/',
                $line,
                \sprintf('%s carries what looks like a credential: %s', $file, $line),
            );
        }
    }

    /** @return iterable<string, array{string}> */
    public static function committedEnvironmentFiles(): iterable
    {
        foreach (['.env', '.env.dev', '.env.prod', '.env.test'] as $file) {
            yield $file => [$file];
        }
    }

    /** And .env.local, which would carry one, must stay out of git. */
    public function testLocalEnvironmentFilesAreIgnored(): void
    {
        $gitignore = (string) file_get_contents(\dirname(__DIR__).'/.gitignore');

        foreach (['/.env.local', '/.env.local.php', '/.env.*.local'] as $pattern) {
            self::assertStringContainsString($pattern, $gitignore);
        }
    }

    /** Nor does anything else in the tree hold a private key or a dump. */
    public function testNoKeyMaterialOrDatabaseDumpIsCommitted(): void
    {
        $root = \dirname(__DIR__);
        $skip = ['vendor', 'node_modules', 'var', 'public/build', '.git', '.phpunit.cache'];

        $found = [];
        $files = new \RecursiveIteratorIterator(
            new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
                static function (\SplFileInfo $file) use ($root, $skip): bool {
                    $relative = str_replace($root.'/', '', $file->getPathname());

                    foreach ($skip as $ignored) {
                        if (str_starts_with($relative, $ignored)) {
                            return false;
                        }
                    }

                    return true;
                },
            ),
        );

        foreach ($files as $file) {
            \assert($file instanceof \SplFileInfo);

            if (\in_array($file->getExtension(), ['pem', 'key', 'p12', 'pfx', 'sql'], true)) {
                $found[] = $file->getFilename();
            }
        }

        self::assertSame([], $found, 'key material and database dumps do not belong in a public repository');
    }
}
