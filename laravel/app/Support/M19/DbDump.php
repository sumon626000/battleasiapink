<?php

namespace App\Support\M19;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Module 19 — database dump/restore.
 *   MySQL:      mysqldump (if a binary + proc_open are available) else the PHP exporter (full DDL + data).
 *   PostgreSQL: pg_dump --clean --if-exists (plain SQL) else the PHP exporter (data only; schema from migrations).
 * Output is always gzip. Credentials never appear on a command line (MySQL: 0600 defaults file; Postgres: PGPASSWORD env).
 *
 * PHP exporter format: exactly one SQL statement per line (newlines inside values are escaped), so restore can stream it.
 */
class DbDump
{
    public static function procAvailable(): bool
    {
        if (! function_exists('proc_open')) {
            return false;
        }
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));

        return ! in_array('proc_open', $disabled, true);
    }

    public static function binary(string $name): ?string
    {
        $configured = (string) config("system_ops.{$name}_bin", '');
        if ($configured !== '') {
            return is_file($configured) && is_executable($configured) ? $configured : null;
        }
        $dirs = array_merge(array_filter(explode(PATH_SEPARATOR, (string) getenv('PATH'))), ['/usr/bin', '/usr/local/bin', '/bin']);
        foreach (array_unique($dirs) as $dir) {
            $p = rtrim($dir, '/').'/'.$name;
            if (@is_file($p) && @is_executable($p)) {
                return $p;
            }
        }

        return null;
    }

    /** Which driver would be used for $connection (null = default). */
    public static function plannedDriver(?string $connection = null, ?string $force = null): string
    {
        $driver = DB::connection($connection)->getDriverName();
        if ($force === 'php') {
            return 'php';
        }
        if ($driver === 'mysql' || $driver === 'mariadb') {
            return self::procAvailable() && self::binary('mysqldump') ? 'mysqldump' : 'php';
        }
        if ($driver === 'pgsql') {
            return self::procAvailable() && self::binary('pg_dump') ? 'pg_dump' : 'php';
        }

        return 'php';
    }

    /** Dump $connection into gzip file $dst. Returns ['driver'=>..,'tables'=>n|null]. */
    public static function dump(string $dst, ?string $connection = null, ?string $force = null): array
    {
        $plan = self::plannedDriver($connection, $force);
        $cfg = DB::connection($connection)->getConfig();
        if ($plan === 'mysqldump') {
            $defaults = self::mysqlDefaultsFile($cfg);
            try {
                self::pipeToGzip([
                    self::binary('mysqldump'), '--defaults-extra-file='.$defaults, '--single-transaction', '--quick',
                    '--no-tablespaces', '--skip-lock-tables', '--default-character-set=utf8mb4', '--hex-blob',
                    '--add-drop-table', '--set-gtid-purged=OFF', (string) $cfg['database'],
                ], $dst, null, ['--set-gtid-purged=OFF']);
            } finally {
                @unlink($defaults);
            }

            return ['driver' => 'mysqldump', 'tables' => null];
        }
        if ($plan === 'pg_dump') {
            self::pipeToGzip([
                self::binary('pg_dump'), '--no-owner', '--no-privileges', '--clean', '--if-exists', '--encoding=UTF8',
                '-h', (string) ($cfg['host'] ?? '127.0.0.1'), '-p', (string) ($cfg['port'] ?? 5432),
                '-U', (string) $cfg['username'], '-d', (string) $cfg['database'],
            ], $dst, ['PGPASSWORD' => (string) ($cfg['password'] ?? '')]);

            return ['driver' => 'pg_dump', 'tables' => null];
        }

        return ['driver' => 'php', 'tables' => self::phpExport($dst, $connection)];
    }

    /**
     * Run a dump binary and stream its stdout into gzip. mysqldump < 8 rejects --set-gtid-purged: retried without it.
     */
    private static function pipeToGzip(array $cmd, string $dst, ?array $env = null, array $optionalFlags = []): void
    {
        $err = tempnam(sys_get_temp_dir(), 'm19err');
        $environment = $env ? array_merge(getenv() ?: [], $env) : null;
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['file', $err, 'w']], $pipes, null, $environment);
        if (! is_resource($proc)) {
            throw new RuntimeException('Could not start '.basename((string) $cmd[0]));
        }
        $gz = gzopen($dst, 'wb6');
        while (! feof($pipes[1])) {
            $chunk = fread($pipes[1], 1048576);
            if ($chunk === false) {
                break;
            }
            if ($chunk !== '') {
                gzwrite($gz, $chunk);
            }
        }
        fclose($pipes[1]);
        gzclose($gz);
        $code = proc_close($proc);
        $stderr = trim((string) @file_get_contents($err));
        @unlink($err);
        if ($code !== 0) {
            if ($optionalFlags && (str_contains($stderr, 'unknown variable') || stripos($stderr, 'gtid') !== false)) {
                self::pipeToGzip(array_values(array_diff($cmd, $optionalFlags)), $dst, $env);

                return;
            }
            throw new RuntimeException(basename((string) $cmd[0]).' failed (exit '.$code.'): '.mb_substr(LogScanner::scrub($stderr), 0, 300));
        }
    }

    private static function mysqlDefaultsFile(array $cfg): string
    {
        $path = tempnam(sys_get_temp_dir(), 'm19my');
        @chmod($path, 0600);
        $q = fn ($v) => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], (string) $v).'"';
        $lines = ['[client]', 'user='.$q($cfg['username'] ?? ''), 'password='.$q($cfg['password'] ?? '')];
        if (! empty($cfg['unix_socket'])) {
            $lines[] = 'socket='.$q($cfg['unix_socket']);
        } else {
            $lines[] = 'host='.$q($cfg['host'] ?? '127.0.0.1');
            $lines[] = 'port='.(int) ($cfg['port'] ?? 3306);
        }
        file_put_contents($path, implode("\n", $lines)."\n");

        return $path;
    }

    // ------------------------------------------------------------------ PHP exporter

    private static function phpExport(string $dst, ?string $connection): int
    {
        $db = DB::connection($connection);
        $driver = $db->getDriverName();
        $isMy = in_array($driver, ['mysql', 'mariadb'], true);
        $gz = gzopen($dst, 'wb6');
        $w = fn (string $line) => gzwrite($gz, $line."\n");
        $w('-- BattleAsia PHP export ('.$driver.') '.now()->toIso8601String());
        $w('-- format: one statement per line');
        if ($isMy) {
            $w('SET NAMES utf8mb4;');
            $w('SET FOREIGN_KEY_CHECKS=0;');
            $w("SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';");
        } else {
            $w('-- PostgreSQL data-only export: the schema must exist (php artisan migrate) before restoring.');
        }
        $tables = self::tables($connection);
        if (! $isMy) {
            // No superuser needed: wipe everything in one TRUNCATE, then insert parents before children (FK order).
            $tables = self::pgFkOrder($connection, $tables);
            $w('TRUNCATE TABLE '.implode(', ', array_map(fn ($t) => '"'.str_replace('"', '""', $t).'"', $tables)).' CASCADE;');
        }
        foreach ($tables as $table) {
            $qt = $isMy ? '`'.str_replace('`', '``', $table).'`' : '"'.str_replace('"', '""', $table).'"';
            if ($isMy) {
                $create = (array) $db->selectOne('SHOW CREATE TABLE '.$qt);
                $ddl = (string) ($create['Create Table'] ?? array_values($create)[1] ?? '');
                $w('DROP TABLE IF EXISTS '.$qt.';');
                $w(str_replace(["\r", "\n"], ' ', $ddl).';');
            }
            $cols = null;
            $pk = self::singleIntPk($connection, $table);
            $last = null;
            $offset = 0;
            while (true) {
                $q = $db->table($table)->limit(500);
                if ($pk) {
                    $q->orderBy($pk);
                    if ($last !== null) {
                        $q->where($pk, '>', $last);
                    }
                } else {
                    $q->offset($offset);
                }
                $rows = $q->get();
                if ($rows->isEmpty()) {
                    break;
                }
                $values = [];
                foreach ($rows as $row) {
                    $row = (array) $row;
                    $cols ??= array_keys($row);
                    $values[] = '('.implode(',', array_map(fn ($v) => self::literal($v, $isMy), array_values($row))).')';
                    if ($pk) {
                        $last = $row[$pk];
                    }
                }
                $colList = implode(',', array_map(fn ($c) => $isMy ? '`'.str_replace('`', '``', $c).'`' : '"'.str_replace('"', '""', $c).'"', $cols));
                $w('INSERT INTO '.$qt.' ('.$colList.') VALUES '.implode(',', $values).';');
                $offset += 500;
                if ($rows->count() < 500) {
                    break;
                }
            }
            if (! $isMy && $pk) { // keep sequences in step
                $seq = $db->selectOne('select pg_get_serial_sequence(?, ?) as s', [$table, $pk])->s ?? null;
                if ($seq) {
                    $w("SELECT setval('".str_replace("'", "''", $seq)."', GREATEST((SELECT COALESCE(MAX(".'"'.$pk.'"'.'),0) FROM '.$qt.'),1));');
                }
            }
        }
        if ($isMy) {
            $w('SET FOREIGN_KEY_CHECKS=1;');
        }
        $w('-- end of export');
        gzclose($gz);

        return count($tables);
    }

    /** Topological order (referenced tables first). Cycles / self references keep their original position. */
    private static function pgFkOrder(?string $connection, array $tables): array
    {
        $deps = array_fill_keys($tables, []);
        foreach (DB::connection($connection)->select("select c.conrelid::regclass::text as child, c.confrelid::regclass::text as parent from pg_constraint c join pg_namespace n on n.oid = c.connamespace where c.contype = 'f' and n.nspname = current_schema()") as $r) {
            $child = trim((string) $r->child, '"');
            $parent = trim((string) $r->parent, '"');
            if ($child !== $parent && isset($deps[$child], $deps[$parent])) {
                $deps[$child][] = $parent;
            }
        }
        $out = [];
        $state = [];
        $visit = function (string $t) use (&$visit, &$out, &$state, $deps) {
            if (($state[$t] ?? 0) === 2 || ($state[$t] ?? 0) === 1) {
                return; // done, or a cycle
            }
            $state[$t] = 1;
            foreach ($deps[$t] as $p) {
                $visit($p);
            }
            $state[$t] = 2;
            $out[] = $t;
        };
        foreach ($tables as $t) {
            $visit($t);
        }

        return $out;
    }

    /** @return string[] base tables of the connection's database/schema */
    public static function tables(?string $connection = null): array
    {
        $db = DB::connection($connection);
        if ($db->getDriverName() === 'pgsql') {
            return array_map(fn ($r) => $r->tablename, $db->select("select tablename from pg_tables where schemaname = current_schema() order by tablename"));
        }
        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return array_map(fn ($r) => array_values((array) $r)[0], $db->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"));
        }

        return array_map(fn ($r) => $r->name, $db->select("select name from sqlite_master where type='table' and name not like 'sqlite_%'"));
    }

    private static function singleIntPk(?string $connection, string $table): ?string
    {
        try {
            $db = DB::connection($connection);
            if ($db->getDriverName() === 'pgsql') {
                $rows = $db->select("select a.attname as col, format_type(a.atttypid, a.atttypmod) as type from pg_index i join pg_attribute a on a.attrelid = i.indrelid and a.attnum = any(i.indkey) where i.indrelid = ?::regclass and i.indisprimary", ['"'.str_replace('"', '""', $table).'"']);
                if (count($rows) === 1 && preg_match('/int/', (string) $rows[0]->type)) {
                    return $rows[0]->col;
                }

                return null;
            }
            $rows = $db->select('SHOW KEYS FROM `'.str_replace('`', '``', $table)."` WHERE Key_name = 'PRIMARY'");
            if (count($rows) !== 1) {
                return null;
            }
            $col = $rows[0]->Column_name;
            $type = $db->selectOne('SHOW COLUMNS FROM `'.str_replace('`', '``', $table).'` WHERE Field = ?', [$col])->Type ?? '';

            return preg_match('/int/i', (string) $type) ? $col : null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function literal($v, bool $isMy): string
    {
        if ($v === null) {
            return 'NULL';
        }
        if (is_bool($v)) {
            return $isMy ? ($v ? '1' : '0') : ($v ? 'true' : 'false');
        }
        if (is_int($v) || is_float($v)) {
            return (string) $v;
        }
        $s = (string) $v;
        if ($isMy) {
            return "'".strtr($s, ['\\' => '\\\\', "\0" => '\\0', "\n" => '\\n', "\r" => '\\r', "'" => "\\'", "\x1a" => '\\Z'])."'";
        }

        return "E'".strtr($s, ['\\' => '\\\\', "\n" => '\\n', "\r" => '\\r', "'" => "''"])."'";
    }

    // ------------------------------------------------------------------ restore

    /**
     * Restore a gzip SQL file into $connection. $driver = the backup's driver (mysqldump|pg_dump|php).
     * pg_dump output needs psql (COPY blocks); everything else can run through PDO line-by-line.
     */
    public static function restore(string $gzFile, string $driver, string $connection): array
    {
        $db = DB::connection($connection);
        $target = $db->getDriverName();
        $cfg = $db->getConfig();
        if ($driver === 'pg_dump') {
            if ($target !== 'pgsql') {
                throw new RuntimeException('A PostgreSQL dump can only be restored into PostgreSQL');
            }
            $psql = self::binary('psql');
            if (! $psql || ! self::procAvailable()) {
                throw new RuntimeException('psql is required to restore a pg_dump backup');
            }
            self::pipeFromGzip([$psql, '-v', 'ON_ERROR_STOP=1', '-q', '-h', (string) ($cfg['host'] ?? '127.0.0.1'), '-p', (string) ($cfg['port'] ?? 5432),
                '-U', (string) $cfg['username'], '-d', (string) $cfg['database']], $gzFile, ['PGPASSWORD' => (string) ($cfg['password'] ?? '')]);

            return ['method' => 'psql'];
        }
        $mysql = self::binary('mysql');
        if ($driver === 'mysqldump' && in_array($target, ['mysql', 'mariadb'], true) && $mysql && self::procAvailable()) {
            $defaults = self::mysqlDefaultsFile($cfg);
            try {
                self::pipeFromGzip([$mysql, '--defaults-extra-file='.$defaults, '--default-character-set=utf8mb4', (string) $cfg['database']], $gzFile);
            } finally {
                @unlink($defaults);
            }

            return ['method' => 'mysql-client'];
        }

        // PDO streaming executor: accumulate lines until a statement ends with ';'.
        $gz = gzopen($gzFile, 'rb');
        $buf = '';
        $n = 0;
        $pdo = $db->getPdo();
        while (! gzeof($gz)) {
            $line = gzgets($gz, 16 * 1048576);
            if ($line === false) {
                break;
            }
            $trim = rtrim($line, "\r\n");
            if ($buf === '' && ($trim === '' || str_starts_with($trim, '--'))) {
                continue;
            }
            $buf .= ($buf === '' ? '' : "\n").$trim;
            if (str_ends_with(rtrim($trim), ';')) {
                $pdo->exec($buf);
                $buf = '';
                $n++;
            }
        }
        gzclose($gz);
        if (trim($buf) !== '') {
            $pdo->exec($buf);
            $n++;
        }

        return ['method' => 'pdo', 'statements' => $n];
    }

    private static function pipeFromGzip(array $cmd, string $gzFile, ?array $env = null): void
    {
        $err = tempnam(sys_get_temp_dir(), 'm19err');
        $environment = $env ? array_merge(getenv() ?: [], $env) : null;
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', $err, 'w']], $pipes, null, $environment);
        if (! is_resource($proc)) {
            throw new RuntimeException('Could not start '.basename((string) $cmd[0]));
        }
        $gz = gzopen($gzFile, 'rb');
        while (! gzeof($gz)) {
            $chunk = gzread($gz, 1048576);
            if ($chunk === false || $chunk === '') {
                break;
            }
            fwrite($pipes[0], $chunk);
        }
        gzclose($gz);
        fclose($pipes[0]);
        $code = proc_close($proc);
        $stderr = trim((string) @file_get_contents($err));
        @unlink($err);
        if ($code !== 0) {
            throw new RuntimeException(basename((string) $cmd[0]).' failed (exit '.$code.'): '.mb_substr(LogScanner::scrub($stderr), 0, 400));
        }
    }
}
