<?php

namespace App\Services\Usdt;

use App\Support\Setting;
use App\Support\UsdtAddress;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Throwable;

/** TRC20 through TronGrid: only confirmed transfers of the USDT contract. */
class TronReader implements ChainReader
{
    private const PAGES = 5;

    private const MAX_UNREAD = 5;

    private bool $asked = false;

    /** Confirmed transfers can show up a little late, so the last ten minutes are always read again. */
    private const OVERLAP = 600;

    public function read(string $address, ?string $cursor, int $since, callable $known): array
    {
        $contract = (string) config('usdt.networks.trc20.contract');
        $from = $cursor !== null ? (int) $cursor : ($since - 120) * 1000;
        $startedAt = now()->getTimestamp();
        $seen = [];
        $last = $from;
        $fingerprint = null;
        $finished = false;

        for ($page = 0; $page < self::PAGES; $page++) {
            $body = $this->get("/v1/accounts/{$address}/transactions/trc20", [
                'only_confirmed' => 'true', 'only_to' => 'true', 'limit' => 200, 'order_by' => 'block_timestamp,asc',
                'min_timestamp' => $from, 'contract_address' => $contract,
            ] + ($fingerprint ? ['fingerprint' => $fingerprint] : []));

            foreach ($body['data'] as $row) {
                $last = max($last, (int) ($row['block_timestamp'] ?? 0));
                if (($row['type'] ?? '') === 'Transfer' && ($row['to'] ?? '') === $address && ($row['token_info']['address'] ?? '') === $contract
                    && ctype_digit((string) ($row['value'] ?? '')) && ! UsdtService::isDust('trc20', (string) $row['value'])) {
                    $seen[(string) $row['transaction_id']][] = (int) $row['block_timestamp'];
                }
            }
            $fingerprint = $body['meta']['fingerprint'] ?? null;
            if (! $fingerprint || count($body['data']) < 200) {
                $finished = true;
                break;
            }
        }

        $transfers = [];
        $unread = []; // one transfer without events must not hold up the payments of other clients
        foreach ($seen as $hash => $times) {
            if ($known((string) $hash, count($times))) {
                continue;
            }
            try {
                array_push($transfers, ...$this->events((string) $hash, $address, $contract));
            } catch (ChainUnavailable $e) {
                $unread[] = $times[0];
                if (count($unread) >= self::MAX_UNREAD) {
                    break; // the service itself is down
                }
            }
        }
        if ($unread) {
            // Read again from the first unread one next time; what was found now is stored and skipped then.
            return $transfers ? ['transfers' => $transfers, 'cursor' => (string) min($unread), 'until' => intdiv(min($unread), 1000)] : throw $e;
        }

        $until = $finished ? max(intdiv($from, 1000), $startedAt - self::OVERLAP) : intdiv($last, 1000);

        return ['transfers' => $transfers, 'cursor' => (string) max($from, $until * 1000), 'until' => $until];
    }

    /** The transfer list has no log index, so each transaction's own event log is read as well. */
    private function events(string $hash, string $address, string $contract): array
    {
        $out = [];
        $ours = UsdtAddress::tronHex($address);
        $events = [];
        $fingerprint = null;
        for ($page = 0; $page < self::PAGES; $page++) { // a transaction with many events can come in pages, like the list
            $body = $this->get("/v1/transactions/{$hash}/events", ['only_confirmed' => 'true'] + ($fingerprint ? ['fingerprint' => $fingerprint] : []));
            array_push($events, ...array_values($body['data']));
            $next = $body['meta']['fingerprint'] ?? null;
            if (! $next || $next === $fingerprint || ! $body['data']) {
                break;
            }
            $fingerprint = $next;
        }
        foreach ($events as $event) {
            $result = $event['result'] ?? [];
            $to = strtolower((string) ($result['to'] ?? $result['1'] ?? ''));
            $value = (string) ($result['value'] ?? $result['2'] ?? '');
            if (($event['event_name'] ?? '') !== 'Transfer' || ($event['contract_address'] ?? '') !== $contract || ! empty($event['_unconfirmed'])
                || ($event['transaction_id'] ?? $hash) !== $hash || ! ctype_digit($value) || ! isset($event['event_index'])
                || ($to !== '0x'.$ours && $to !== '41'.$ours && ($result['to'] ?? '') !== $address)) {
                continue;
            }
            $out[(int) $event['event_index']] = ['hash' => $hash, 'index' => (int) $event['event_index'], 'from' => $result['from'] ?? $result['0'] ?? null, 'units' => ltrim($value, '0') ?: '0', 'time' => intdiv((int) $event['block_timestamp'], 1000)];
        }
        if (! $out) {
            throw new ChainUnavailable('TronGrid has no events yet for a listed transfer.');
        }

        return array_values($out);
    }

    public function ping(string $address): string
    {
        $body = $this->get("/v1/accounts/{$address}/transactions/trc20", ['limit' => 1, 'only_confirmed' => 'true', 'contract_address' => (string) config('usdt.networks.trc20.contract')]);
        if (isset($body['meta']['at'])) {
            ChainUnavailable::unlessClockAgrees(intdiv((int) $body['meta']['at'], 1000));
        }

        return 'TronGrid answered'.(Setting::has('usdt.trongrid_key') ? ' with your key' : ' (no key: slower limits)');
    }

    private function get(string $path, array $query): array
    {
        $key = Setting::get('usdt.trongrid_key');
        try {
            // Without a key TronGrid accepts about one question a second; "too many" (429) is asked again after a pause.
            for ($try = 0; $try < 3; $try++) {
                if ($this->asked && (! $key || $try)) {
                    Sleep::for($try ? 2000 : 1100)->milliseconds();
                }
                $this->asked = true;
                $response = Http::timeout(8)->connectTimeout(5)->acceptJson()
                    ->withHeaders(array_filter(['TRON-PRO-API-KEY' => $key]))
                    ->get(config('usdt.trongrid').$path, $query);
                if ($response->status() !== 429) {
                    break;
                }
            }
        } catch (Throwable $e) {
            throw new ChainUnavailable('TronGrid could not be reached.');
        }
        $body = $response->json();
        if (! $response->successful() || ! is_array($body) || ($body['success'] ?? false) !== true || ! is_array($body['data'] ?? null)) {
            throw new ChainUnavailable('TronGrid answered with HTTP '.$response->status().'.');
        }

        return $body;
    }
}
