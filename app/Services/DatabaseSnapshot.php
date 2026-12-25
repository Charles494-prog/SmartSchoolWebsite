<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use RuntimeException;
use Throwable;

class DatabaseSnapshot
{
    private const END = '-- complete';

    public function extension(): string
    {
        return $this->isSqlite() ? 'sqlite' : 'sql';
    }

    public function save(string $target): void
    {
        $part = $target.'.part';
        @unlink($part);
        try {
            $this->isSqlite() ? $this->saveSqlite($part) : $this->saveMysql($part);
            @chmod($part, 0600);
            $this->verify($part);
            if (! rename($part, $target)) {
                throw new RuntimeException('Could not finish the backup file.');
            }
        } finally {
            @unlink($part);
        }
    }

    public function restore(string $source): void
    {
        $this->verify($source);
        $this->isSqlite() ? $this->restoreSqlite($source) : $this->restoreMysql($source);
    }

    public function verify(string $file): void
    {
        if (! is_file($file) || filesize($file) === 0) {
            throw new RuntimeException('The backup file is missing or empty: '.$file);
        }
        $good = $this->isSqlite() ? $this->sqliteIsSound($file) : $this->lastLine($file) === self::END;
        if (! $good) {
            throw new RuntimeException('The backup file is damaged: '.$file);
        }
    }

    private function isSqlite(): bool
    {
        return DB::getDriverName() === 'sqlite';
    }

    private function sqliteFile(): string
    {
        $file = (string) DB::connection()->getConfig('database');
        if (! is_file($file)) {
            throw new RuntimeException('The database file was not found: '.$file);
        }

        return $file;
    }

    private function saveSqlite(string $target): void
    {
        $pdo = new PDO('sqlite:'.$this->sqliteFile(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 60]);
        $pdo->prepare('VACUUM INTO ?')->execute([$target]);
    }

    private function restoreSqlite(string $source): void
    {
        $file = $this->sqliteFile();
        $part = $file.'.restore';
        if (! copy($source, $part) || filesize($part) !== filesize($source)) {
            @unlink($part);
            throw new RuntimeException('Could not copy the backup back. Is the disk full?');
        }
        @chmod($part, fileperms($file) & 0777);
        DB::purge();
        gc_collect_cycles();
        foreach (['-journal', '-wal', '-shm'] as $suffix) {
            if (is_file($file.$suffix) && ! unlink($file.$suffix)) {
                throw new RuntimeException('Another program is still using the database file.');
            }
        }
        if (! rename($part, $file)) {
            throw new RuntimeException('Could not put the backup back in place.');
        }
    }

    private function sqliteIsSound(string $file): bool
    {
        try {
            $pdo = new PDO('sqlite:'.$file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

            return $pdo->query('PRAGMA quick_check')->fetchColumn() === 'ok';
        } catch (Throwable) {
            return false;
        }
    }

    private function saveMysql(string $target): void
    {
        $pdo = DB::connection()->getPdo();
        $buffered = constant(class_exists('Pdo\Mysql') ? 'Pdo\Mysql::ATTR_USE_BUFFERED_QUERY' : 'PDO::MYSQL_ATTR_USE_BUFFERED_QUERY');
        $out = fopen($target, 'w') ?: throw new RuntimeException('Could not create the backup file.');
        $write = function (string $line) use ($out) {
            if (fwrite($out, $line."\n") !== strlen($line) + 1) {
                throw new RuntimeException('Could not write the backup file. Is the disk full?');
            }
        };
        $pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
        try {
            $pdo->exec("SET time_zone = '+00:00'");
            $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
            foreach (['SET NAMES utf8mb4', "SET time_zone = '+00:00'", "SET sql_mode = 'NO_AUTO_VALUE_ON_ZERO'", 'SET FOREIGN_KEY_CHECKS = 0', 'SET UNIQUE_CHECKS = 0', 'SET autocommit = 0'] as $line) {
                $write($line.';');
            }
            foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $table) {
                $name = $this->name($table);
                $write('DROP TABLE IF EXISTS '.$name.';');
                $write($this->oneLine($pdo->query('SHOW CREATE TABLE '.$name)->fetch(PDO::FETCH_NUM)[1]).';');
                $pdo->setAttribute($buffered, false);
                $rows = $pdo->query('SELECT * FROM '.$name, PDO::FETCH_ASSOC);
                foreach ($rows as $row) {
                    $write('INSERT INTO '.$name.' ('.implode(',', array_map($this->name(...), array_keys($row))).') VALUES ('.implode(',', array_map(fn ($v) => $this->value($pdo, $v), $row)).');');
                }
                $rows->closeCursor();
                $pdo->setAttribute($buffered, true);
                $write('COMMIT;');
            }
            foreach ($pdo->query('SHOW TRIGGERS')->fetchAll(PDO::FETCH_ASSOC) as $t) {
                $write($this->oneLine('CREATE TRIGGER '.$this->name($t['Trigger']).' '.$t['Timing'].' '.$t['Event'].' ON '.$this->name($t['Table']).' FOR EACH ROW '.$t['Statement']).';');
            }
            foreach (['SET autocommit = 1', 'SET UNIQUE_CHECKS = 1', 'SET FOREIGN_KEY_CHECKS = 1'] as $line) {
                $write($line.';');
            }
            $write(self::END);
        } finally {
            fclose($out);
            DB::purge();
        }
    }

    private function restoreMysql(string $source): void
    {
        Schema::dropAllTables();
        $pdo = DB::connection()->getPdo();
        $in = fopen($source, 'r') ?: throw new RuntimeException('Could not open the backup file.');
        try {
            while (($line = fgets($in)) !== false) {
                $line = rtrim($line, "\n");
                if ($line === self::END) {
                    break;
                }
                try {
                    $pdo->exec(substr($line, 0, -1));
                } catch (Throwable $e) {
                    if (! str_starts_with($line, 'CREATE TRIGGER')) {
                        throw $e;
                    }
                }
            }
        } finally {
            fclose($in);
            DB::purge();
        }
    }

    private function name(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }

    private function value(PDO $pdo, ?string $value): string
    {
        return match (true) {
            $value === null => 'NULL',
            mb_check_encoding($value, 'UTF-8') => $pdo->quote($value),
            default => '0x'.bin2hex($value),
        };
    }

    private function oneLine(string $sql): string
    {
        return str_replace(["\r", "\n"], ' ', $sql);
    }

    private function lastLine(string $file): string
    {
        $in = fopen($file, 'r');
        fseek($in, max(0, filesize($file) - 64));
        $tail = explode("\n", rtrim((string) stream_get_contents($in), "\n"));
        fclose($in);

        return end($tail);
    }
}
