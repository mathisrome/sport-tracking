<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Encrypting health data, step 2 of 3. Only UPDATEs, in one transaction: interrupted, it leaves nothing done and
 * runs again from the start.
 */
final class Version20261225170100 extends AbstractMigration
{
    private const array COLUMNS = [
        'wellness_check_in' => ['mood', 'sleep', 'energy', 'soreness_upper', 'soreness_lower', 'nutrition', 'stress', 'motivation', 'note'],
        'workout_session' => ['athlete_note'],
        'session_exercise' => ['athlete_note'],
    ];

    public function getDescription(): string
    {
        return 'Health data, 2/3: encrypt what is stored';
    }

    public function up(Schema $schema): void
    {
        $this->copy('plain', 'encrypted', $this->encrypt(...));
    }

    public function postUp(Schema $schema): void
    {
        $this->compare();
    }

    public function down(Schema $schema): void
    {
        $this->copy('encrypted', 'plain', $this->decrypt(...));
    }

    public function postDown(Schema $schema): void
    {
        $this->compare();
    }

    /**
     * @param callable(string): string $convert
     */
    private function copy(string $from, string $to, callable $convert): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                foreach ($this->connection->fetchAllKeyValue("SELECT id, {$column}_{$from} FROM {$table} WHERE {$column}_{$from} IS NOT NULL") as $id => $value) {
                    $this->addSql("UPDATE {$table} SET {$column}_{$to} = ? WHERE id = ?", [$convert((string) $value), $id]);
                }
            }
        }
    }

    /**
     * Reads both columns back before the transaction is committed: a difference cancels the whole copy.
     */
    private function compare(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                foreach ($this->connection->fetchAllAssociative("SELECT id, {$column}_plain AS plain, {$column}_encrypted AS encrypted FROM {$table}") as $row) {
                    $plain = null === $row['plain'] ? null : (string) $row['plain'];
                    if ($plain !== (null === $row['encrypted'] ? null : $this->decrypt($row['encrypted']))) {
                        throw new \RuntimeException("{$table}.{$column} of row {$row['id']} differs once encrypted: the copy is cancelled.");
                    }
                }
            }
        }
    }

    private function encrypt(string $value): string
    {
        return $this->connection->convertToDatabaseValue($value, 'encrypted_text');
    }

    private function decrypt(string $value): string
    {
        return $this->connection->convertToPHPValue($value, 'encrypted_text');
    }
}
