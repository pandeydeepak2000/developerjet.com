<?php

namespace Tests\Concerns;

use App\Models\Server;
use App\Services\Provisioning\RemoteTransport;
use App\Services\Provisioning\TransportException;

/** Default transport in tests: refuses every connection, so a forgotten fake can never reach a real server. */
class BlockedTransport implements RemoteTransport
{
    public function connect(Server $server, ?string $pinnedFingerprint): string
    {
        throw new TransportException('Real SSH is disabled in tests');
    }

    public function exec(string $command, ?callable $onOutput = null): array
    {
        throw new TransportException('Real SSH is disabled in tests');
    }

    public function disconnect(): void {}
}
