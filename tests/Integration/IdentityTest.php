<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

/** S7: NIK/KK terbaca admin — terenkripsi di DB, masked di layar, dibuka lewat reveal yang diaudit. */
final class IdentityTest extends DbTestCase
{
    public function testMigration011AddsKkHmacAndDocumentTypes(): void
    {
        $columns = fn(string $table): array => array_column(self::pdo()->query("SHOW COLUMNS FROM {$table}")->fetchAll(), 'Type', 'Field');

        self::assertSame('char(64)', $columns('renters')['kk_hmac'] ?? null);
        $docs = $columns('renter_documents');
        self::assertSame("enum('ktp','kk','sim_c','selfie','lainnya')", $docs['document_type']);
        self::assertSame('varchar(80)', $docs['label'] ?? null);
    }
}
