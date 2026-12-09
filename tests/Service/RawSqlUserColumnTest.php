<?php
namespace OCA\Journeys\Tests\Service;

use PHPUnit\Framework\TestCase;

/**
 * oc_photos_albums names its owner column `user`, a reserved word on PostgreSQL:
 * unquoted in raw SQL it means the database session user, so the match silently
 * never succeeds (issue #45). Only the query builder quotes it per platform.
 */
class RawSqlUserColumnTest extends TestCase {
    public function testNoRawSqlComparesTheUserColumn(): void {
        $root = dirname(__DIR__, 2) . '/lib';
        $offenders = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            foreach (token_get_all(file_get_contents($file->getPathname())) as $token) {
                if (!is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
                    continue;
                }
                if (preg_match('/\b(SELECT|UPDATE|DELETE|INSERT)\b/i', $token[1])
                    && preg_match('/(?<![\w."`])user\s*(=|<>|!=|\bIN\b)/i', $token[1])) {
                    $offenders[] = substr($file->getPathname(), strlen($root) + 1) . ':' . $token[2];
                }
            }
        }
        $this->assertSame([], $offenders, 'Raw SQL compares the unquoted `user` column; use the query builder');
    }
}
