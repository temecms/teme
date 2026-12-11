<?php

declare(strict_types=1);

use App\Domain\Benchmark\Tally;

it('counts a statement that writes, a WITH ending in a write included', function (string $sql, int $writes): void {
    $tally = new Tally;
    $tally->start();
    $tally->statement($sql);

    expect($tally->writes())->toBe($writes);
})->with([
    'an update' => ['UPDATE comments SET ip = NULL WHERE id = 1', 1],
    'a WITH that updates' => ["WITH chunk AS MATERIALIZED (SELECT id FROM comments LIMIT 10 FOR UPDATE SKIP LOCKED)\nUPDATE comments SET ip = NULL WHERE id IN (SELECT id FROM chunk)", 1],
    'a WITH that deletes' => ['WITH chunk AS MATERIALIZED (SELECT id FROM jobs LIMIT 10) DELETE FROM jobs WHERE id IN (SELECT id FROM chunk)', 1],
    'a WITH that inserts' => ['WITH picked AS (SELECT 1 AS id) INSERT INTO marks (id) SELECT id FROM picked', 1],
    'a WITH that reads' => ['WITH recent AS (SELECT id FROM comments) SELECT * FROM recent', 0],
    'a WITH that locks rows to read them' => ['WITH picked AS (SELECT id FROM comments FOR UPDATE) SELECT * FROM picked', 0],
    'a select' => ['SELECT * FROM comments', 0],
    'a set' => ['SET LOCAL statement_timeout = 1000', 0],
]);
