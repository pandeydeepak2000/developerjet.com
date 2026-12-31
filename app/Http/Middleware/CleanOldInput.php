<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * After a refused form the page is shown again with what was typed. A forged request can put an array into a text field
 * (or text into a list), and printing that would end in an error page. So only values in the shape the form uses are kept:
 * text everywhere, and arrays only in the fields below.
 */
class CleanOldInput
{
    /** Form fields that are arrays => levels ("scopes[]" = 1, "items[5][amount]" = 2). A test compares this with the views. */
    public const ARRAY_FIELDS = [
        'addon_ids' => 1, 'departments' => 1, 'files' => 1, 'permissions' => 1, 'req' => 1, 'scopes' => 1,
        'items' => 2, 'periods' => 2, 'setup' => 2,
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession() && is_array($old = $request->session()->get('_old_input'))) {
            foreach ($old as $field => $value) {
                $levels = self::ARRAY_FIELDS[$field] ?? 0;
                if (is_array($value) !== ($levels > 0)) {
                    unset($old[$field]);
                } elseif ($levels > 0) {
                    $old[$field] = $this->trim($value, $levels - 1);
                }
            }
            $request->session()->put('_old_input', $old);
        }

        return $next($request);
    }

    private function trim(array $values, int $levels): array
    {
        $out = [];
        foreach ($values as $key => $value) {
            if (is_array($value) === ($levels > 0)) {
                $out[$key] = $levels > 0 ? $this->trim($value, $levels - 1) : $value;
            }
        }

        return $out;
    }
}
