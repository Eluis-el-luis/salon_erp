<?php

namespace App\Support;

/** Constructed by a trusted technical authority, never hydrated from an HTTP request. */
final readonly class CashDemoScope
{
    public function __construct(
        public string $uuid, public string $schema, public string $host, public int $port,
        public string $datadir, public int $connectionId, public int $sessionId, public int $ownerId,
        public string $runId, public int $version, public string $contractHash,
    ) {}
}
