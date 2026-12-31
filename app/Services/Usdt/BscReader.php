<?php

namespace App\Services\Usdt;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use phpseclib3\Math\BigInteger;
use Throwable;

/**
 * BEP20 through public BNB Smart Chain nodes. Transfers are listed by one node and each one is then confirmed by an
 * official node (receipt, contract, receiver, amount, 20 confirmations), so a single dishonest node cannot invent money.
 */
class BscReader implements ChainReader
{
    private const TRANSFER = '0xddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef';

    private const QUESTIONS = 40;

    public function read(string $address, ?string $cursor, int $since, callable $known): array
    {
        $error = null;
        foreach ((array) config('usdt.bsc_log_nodes') as $node => $range) {
            try {
                return $this->readFrom((string) $node, (int) $range, $address, $cursor, $since, $known);
            } catch (ChainUnavailable $e) {
                $error = $e;
            }
        }
        throw $error ?? new ChainUnavailable('No BNB Smart Chain node is set.');
    }

    private function readFrom(string $node, int $range, string $address, ?string $cursor, int $since, callable $known): array
    {
        $contract = strtolower((string) config('usdt.networks.bep20.contract'));
        $topic = '0x'.str_repeat('0', 24).strtolower(substr($address, 2));
        $safe = $this->number($this->call($node, 'eth_blockNumber')) - (int) config('usdt.bsc_confirmations');
        $done = $cursor !== null ? (int) $cursor : $this->blockBefore($node, $safe, $since - 120);
        $transfers = [];

        $stop = microtime(true) + 15; // a long gap is read in steps, one step per run
        for ($i = 0; $i < self::QUESTIONS && $done < $safe && microtime(true) < $stop; $i++) {
            $to = min($safe, $done + $range);
            $logs = $this->call($node, 'eth_getLogs', [['address' => $contract, 'topics' => [self::TRANSFER, null, $topic], 'fromBlock' => $this->hex($done + 1), 'toBlock' => $this->hex($to)]]);
            if (! is_array($logs)) {
                throw new ChainUnavailable('A BNB node gave an unreadable answer.');
            }
            foreach ($logs as $log) {
                $units = $this->units($log['data'] ?? '');
                if (! empty($log['removed']) || $units === null || UsdtService::isDust('bep20', $units) || $known((string) $log['transactionHash'], 1)) {
                    continue;
                }
                if ($found = $this->confirm($log, $contract, $topic, $units)) {
                    $transfers[] = $found;
                }
            }
            $done = $to;
        }

        return ['transfers' => $transfers, 'cursor' => (string) $done, 'until' => $this->time($node, $done)];
    }

    /** Ask an official node for the receipt and compare everything that matters. */
    private function confirm(array $log, string $contract, string $topic, string $units): ?array
    {
        $hash = strtolower((string) $log['transactionHash']);
        foreach ((array) config('usdt.bsc_check_nodes') as $node) {
            try {
                $receipt = $this->call($node, 'eth_getTransactionReceipt', [$hash]);
                $head = $this->number($this->call($node, 'eth_blockNumber'));
                if (! is_array($receipt)) {
                    continue;
                }
                $block = $this->number($receipt['blockNumber']);
                foreach (($receipt['status'] ?? '') === '0x1' && $head - $block >= (int) config('usdt.bsc_confirmations') ? $receipt['logs'] : [] as $real) {
                    if ($this->number($real['logIndex']) === $this->number($log['logIndex']) && strtolower($real['address']) === $contract
                        && strtolower($real['topics'][0] ?? '') === self::TRANSFER && strtolower($real['topics'][2] ?? '') === $topic && $this->units($real['data']) === $units) {
                        return ['hash' => $hash, 'index' => $this->number($real['logIndex']), 'from' => '0x'.substr($real['topics'][1], -40), 'units' => $units, 'time' => $this->time($node, $block)];
                    }
                }
                Log::warning('USDT: a BNB node listed a transfer that the official node does not confirm.', ['tx' => $hash]);
                throw new ChainUnavailable('A listed BEP20 transfer is not confirmed by the official node yet.');
            } catch (ChainUnavailable $e) {
                $error = $e;
            }
        }
        throw $error ?? new ChainUnavailable('The official BNB nodes do not know a listed transfer yet.');
    }

    public function ping(string $address): string
    {
        $contract = strtolower((string) config('usdt.networks.bep20.contract'));
        $topic = '0x'.str_repeat('0', 24).strtolower(substr($address, 2));
        $good = 0;
        $time = 0;
        foreach (array_keys((array) config('usdt.bsc_log_nodes')) as $node) {
            try {
                $head = $this->number($this->call((string) $node, 'eth_blockNumber'));
                $this->call((string) $node, 'eth_getLogs', [['address' => $contract, 'topics' => [self::TRANSFER, null, $topic], 'fromBlock' => $this->hex($head - 20), 'toBlock' => $this->hex($head)]]);
                $time = $this->time((string) $node, $head);
                $good++;
            } catch (ChainUnavailable) {
            }
        }
        $checks = 0;
        foreach ((array) config('usdt.bsc_check_nodes') as $node) {
            try {
                $decimals = $this->number($this->call($node, 'eth_call', [['to' => $contract, 'data' => '0x313ce567'], 'latest']));
                $checks += $decimals === (int) config('usdt.networks.bep20.decimals') ? 1 : 0;
            } catch (ChainUnavailable) {
            }
        }
        if (! $good || ! $checks) {
            throw new ChainUnavailable('The BNB Smart Chain nodes did not answer.');
        }
        ChainUnavailable::unlessClockAgrees($time);

        return "{$good} of ".count((array) config('usdt.bsc_log_nodes'))." list nodes and {$checks} of ".count((array) config('usdt.bsc_check_nodes')).' official nodes answered';
    }

    /** A block that is certainly not newer than $time. */
    private function blockBefore(string $node, int $safe, int $time): int
    {
        $back = max(200, (int) ((now()->getTimestamp() - $time) * 2.5)); // blocks come about every 0.45 s
        for ($i = 0; $i < 6; $i++, $back *= 2) {
            $block = max(1, $safe - $back);
            if ($this->time($node, $block) <= $time) {
                return $block;
            }
        }
        throw new ChainUnavailable('The start block could not be found.');
    }

    private function time(string $node, int $block): int
    {
        $data = $this->call($node, 'eth_getBlockByNumber', [$this->hex($block), false]);

        return is_array($data) ? $this->number($data['timestamp'] ?? null) : throw new ChainUnavailable('A BNB node does not have a block yet.');
    }

    private function call(string $node, string $method, array $params = []): mixed
    {
        try {
            $response = Http::timeout(8)->connectTimeout(5)->acceptJson()->post($node, ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]);
        } catch (Throwable) {
            throw new ChainUnavailable('A BNB node could not be reached.');
        }
        $body = $response->json();
        if (! $response->successful() || ! is_array($body) || isset($body['error']) || ! array_key_exists('result', $body)) {
            throw new ChainUnavailable('A BNB node refused the question ('.$method.').');
        }

        return $body['result'];
    }

    private function number(mixed $hex): int
    {
        return is_string($hex) && preg_match('/^0x[0-9a-fA-F]{1,64}$/', $hex) && strlen(ltrim(substr($hex, 2), '0')) <= 15
            ? (int) hexdec($hex) : throw new ChainUnavailable('A BNB node gave an unreadable number.');
    }

    private function hex(int $number): string
    {
        return '0x'.dechex($number);
    }

    private function units(mixed $data): ?string
    {
        return is_string($data) && preg_match('/^0x[0-9a-fA-F]{64}$/', $data) ? (new BigInteger(substr($data, 2), 16))->toString() : null;
    }
}
