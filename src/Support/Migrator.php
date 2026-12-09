<?php

declare(strict_types=1);

namespace MotoGuard\Support;

use PDO;

/** Menjalankan migrations/NNN_*.sql berurutan, sekali per versi (idempoten). */
final class Migrator
{
    public function __construct(private PDO $pdo, private string $dir) {}

    /** @return list<string> versi yang baru diterapkan */
    public function run(): array
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
            version VARCHAR(64) NOT NULL PRIMARY KEY,
            applied_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci');

        $done = $this->pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
        $files = glob(rtrim($this->dir, '/') . '/*.sql') ?: [];
        sort($files, SORT_STRING);

        $applied = [];
        foreach ($files as $file) {
            $version = basename($file, '.sql');
            if (in_array($version, $done, true)) {
                continue;
            }
            foreach (self::split((string) file_get_contents($file)) as $stmt) {
                $this->pdo->exec($stmt);
            }
            $ins = $this->pdo->prepare('INSERT INTO schema_migrations (version) VALUES (?)');
            $ins->execute([$version]);
            $applied[] = $version;
        }

        return $applied;
    }

    /**
     * Pecah SQL per ';' di akhir baris; komentar baris '--' dibuang.
     *
     * @return list<string>
     */
    public static function split(string $sql): array
    {
        $lines = array_filter(
            preg_split('/\R/', $sql) ?: [],
            static fn(string $l): bool => !str_starts_with(ltrim($l), '--'),
        );
        $parts = preg_split('/;\s*(?:\R|$)/', implode("\n", $lines)) ?: [];

        return array_values(array_filter(array_map('trim', $parts), static fn(string $s): bool => $s !== ''));
    }
}
