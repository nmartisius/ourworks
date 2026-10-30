<?php

namespace App\Policies;

use App\Models\Pseudonym;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class PseudonymPolicy
{
    /**
     * Determine whether the user can update the pseudonym.
     *
     * Other users' pseudonyms answer 404 rather than 403, so the management
     * endpoints never confirm which account a pseudonym belongs to.
     */
    public function update(User $user, Pseudonym $pseudonym): Response
    {
        return $pseudonym->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Determine whether the user can delete the pseudonym.
     */
    public function delete(User $user, Pseudonym $pseudonym): Response
    {
        return $this->update($user, $pseudonym);
    }
}
