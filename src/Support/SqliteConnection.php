<?php

namespace Forumwright\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Database\SQLiteConnection as Connection;
use PDOException;

/**
 * In a "like", a backslash makes the _ or % after it an ordinary letter: MySQL, MariaDB and PostgreSQL know that by themselves, SQLite
 * only when it's told. Without it nobody named jonas_s was found there, by whoever looked for them and by what erases an account.
 */
final class SqliteConnection extends Connection
{
    /**
     * A transaction may write from its start on. SQLite has one writer at a time, and to a transaction that has only read so far it
     * says "database is locked" at once, without waiting, when somebody else is about to write. Nearly all of ours read first. So
     * they wait their turn, up to a minute, as they do elsewhere with "for update", which SQLite doesn't know. The statement deletes
     * nothing, but it takes the lock. "BEGIN IMMEDIATE" does the same, for PDO only from PHP 8.4 on.
     */
    protected function executeBeginTransactionStatement(): void
    {
        parent::executeBeginTransactionStatement();
        try {
            $this->getPdo()->exec('delete from sqlite_sequence where 0');
        } catch (PDOException $e) {
            if ((($e->errorInfo[1] ?? 0) & 0xFF) === 5) { // it has waited, and the other one still writes
                $this->getPdo()->rollBack();
                throw $e;
            } // else there's no such table yet, or the file can only be read: then it goes on as SQLite has it
        }
    }

    protected function getDefaultQueryGrammar(): SQLiteGrammar
    {
        return new class($this) extends SQLiteGrammar
        {
            /** @param array<string, mixed> $where */
            protected function whereBasic(Builder $query, $where): string
            {
                return parent::whereBasic($query, $where).(in_array(strtolower((string) $where['operator']), ['like', 'not like'], true) ? " escape '\\'" : '');
            }
        };
    }
}
