<?php

/*
 * USDT payments. Everything the owner decides (on/off, addresses, rate, minimum) is in Admin → Settings → Payments.
 * Contracts checked 2026-12-31: TRC20 on Tether's own "Supported protocols" page; BEP20 on chain (symbol USDT, 18
 * decimals) and in the Trust Wallet and PancakeSwap lists, because Tether's page names no BEP20 contract.
 */
return [
    'networks' => [
        'trc20' => ['label' => 'TRC20 (Tron)', 'contract' => 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t', 'decimals' => 6],
        'bep20' => ['label' => 'BEP20 (BNB Smart Chain)', 'contract' => '0x55d398326f99059fF775485246999027B3197955', 'decimals' => 18],
    ],
    'trongrid' => 'https://api.trongrid.io',
    // The official BNB nodes do not list transfers, so these public nodes do: url => most blocks per question.
    'bsc_log_nodes' => ['https://bsc-rpc.publicnode.com' => 1000, 'https://1rpc.io/bnb' => 49, 'https://bsc.blockrazor.xyz' => 24],
    // Every transfer they report is then checked against an official node before it counts.
    'bsc_check_nodes' => ['https://bsc-dataseed.bnbchain.org', 'https://bsc-dataseed.defibit.io', 'https://bsc-dataseed.nariox.org'],
    'bsc_confirmations' => 20,
    'minutes' => 60,        // shown to the client
    'match_hours' => 24,    // an exact transfer still counts this long after that
    'max_open' => 5,
    'watch_seconds' => 15,  // at most one look per 15 seconds while a client watches
];
