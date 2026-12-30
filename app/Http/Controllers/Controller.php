<?php

namespace App\Http\Controllers;

use App\Services\OrderException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;

abstract class Controller
{
    use AuthorizesRequests;

    /** Show why a business rule stopped the action, with a button to the order that must be dealt with first. */
    protected function orderError(OrderException $e, ?string $success = null, string $prefix = ''): RedirectResponse
    {
        $back = back()->with('error', $prefix.$e->getMessage())->with('error_order', $e->orderId);

        return $success ? $back->with('success', $success) : $back;
    }
}
