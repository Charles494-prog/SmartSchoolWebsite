<?php

[, $mode, $dbFile, $jsonFile] = $argv;
$db = new PDO('sqlite:'.$dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 30]);
$quote = fn (string $name) => '"'.str_replace('"', '""', $name).'"';
$tables = $db->query("select name from sqlite_master where type = 'table' and name not like 'sqlite_%' order by name")->fetchAll(PDO::FETCH_COLUMN);
$changing = ['migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'sessions'];

$digest = function (string $table, array $columns) use ($db, $quote) {
    $list = implode(', ', array_map($quote, $columns));
    $rows = $db->query("select $list from ".$quote($table))->fetchAll(PDO::FETCH_NUM);
    $lines = array_map(fn ($row) => json_encode($row, JSON_INVALID_UTF8_SUBSTITUTE), $rows);
    sort($lines);

    return ['count' => count($rows), 'hash' => hash('sha256', implode("\n", $lines))];
};

if ($mode === 'fill') {
    foreach (['students', 'enrollments', 'scores', 'payments', 'attendance_records'] as $table) {
        if (! in_array($table, $tables, true)) {
            echo "no table: $table\n";

            continue;
        }
        $columns = array_filter($db->query('pragma table_info('.$quote($table).')')->fetchAll(PDO::FETCH_ASSOC), fn ($c) => ! $c['pk'] && $c['notnull'] && $c['dflt_value'] === null);
        $names = array_column($columns, 'name');
        $insert = $db->prepare('insert into '.$quote($table).' ('.implode(', ', array_map($quote, $names)).') values ('.implode(', ', array_fill(0, count($names), '?')).')');
        try {
            $db->beginTransaction();
            for ($i = 1; $i <= 200; $i++) {
                $insert->execute(array_map(fn ($c) => match (true) {
                    str_contains(strtolower($c['type']), 'int') => $i,
                    str_contains(strtolower($c['type']), 'date') => '2026-01-15 08:00:00',
                    preg_match('/num|dec|real|double|float/i', $c['type']) === 1 => 100 + $i / 4,
                    default => "Test Ñino $i",
                }, array_values($columns)));
            }
            $db->commit();
            echo "filled: $table\n";
        } catch (Throwable $e) {
            $db->rollBack();
            echo "not filled: $table: {$e->getMessage()}\n";
        }
    }
    if ((int) $db->query('select count(*) from students')->fetchColumn() < 200) {
        fwrite(STDERR, "students were not filled\n");
        exit(1);
    }
    exit(0);
}

if ($mode === 'save') {
    $out = [];
    foreach (array_diff($tables, $changing) as $table) {
        $columns = array_column($db->query('pragma table_info('.$quote($table).')')->fetchAll(PDO::FETCH_ASSOC), 'name');
        $out[$table] = ['columns' => $columns] + $digest($table, $columns);
    }
    file_put_contents($jsonFile, json_encode($out, JSON_PRETTY_PRINT));
    echo count($out)." tables saved\n";
    exit(0);
}

$bad = 0;
$before = json_decode(file_get_contents($jsonFile), true);
foreach ($before as $table => $old) {
    try {
        $new = $digest($table, $old['columns']);
        $state = $new['hash'] === $old['hash'] ? 'same' : 'CHANGED';
    } catch (Throwable $e) {
        $new = ['count' => 'missing'];
        $state = 'MISSING '.$e->getMessage();
    }
    if ($state !== 'same') {
        $bad++;
        echo "$table: $state ({$old['count']} -> {$new['count']})\n";
    }
}
echo count($before)." tables compared, $bad different\n";
echo 'integrity: '.$db->query('pragma integrity_check')->fetchColumn()."\n";
exit($bad ? 1 : 0);
