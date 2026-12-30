<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Customer-area records are owner-only. Staff (including the legacy owner role) work on customer records through the
 * staff portal, which has its own guard, MFA, revocation and audit — never through a customer (web) session.
 */
abstract class OwnedByUserPolicy
{
    /** Someone else's record answers 404, exactly like one that does not exist. */
    public function view(User $user, Model $record): Response
    {
        return $record->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
