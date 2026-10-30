<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Work;
use Illuminate\Auth\Access\Response;

class WorkPolicy
{
    /**
     * Determine whether the user (or a guest) can view the work.
     *
     * The author always can. Others see published works that aren't hidden;
     * moderators also see hidden ones. Everything else answers 404, so a
     * draft's existence isn't revealed even to moderators.
     *
     * Works with an adult rating also need a signed-in reader who confirmed
     * they are 18 or older; those answer 403 explaining what's needed.
     */
    public function view(?User $user, Work $work): Response
    {
        if ($work->isOwnedBy($user)) {
            return Response::allow();
        }

        if (! $work->isPublished() || ($work->isHidden() && ! $user?->role->canModerate())) {
            return Response::denyAsNotFound();
        }

        if ($work->isAdult() && $user?->adult_confirmed_at === null) {
            return Response::deny($user === null
                ? 'This work is only available to registered users.'
                : 'Confirm that you are 18 or older to read this work.');
        }

        return Response::allow();
    }

    /**
     * Determine whether the user can update the work and its chapters.
     *
     * Other users' works answer 404 rather than 403, matching pseudonyms.
     * A hidden work can still be edited, e.g. to fix what got it hidden, but
     * one locked as evidence can't be touched, chapters, cover and images included.
     */
    public function update(User $user, Work $work): Response
    {
        if (! $work->isOwnedBy($user)) {
            return Response::denyAsNotFound();
        }

        return $work->isLocked()
            ? Response::deny('This work is under review by moderators and can\'t be changed or deleted right now.')
            : Response::allow();
    }

    /**
     * Determine whether the user can delete the work.
     */
    public function delete(User $user, Work $work): Response
    {
        return $this->update($user, $work);
    }

    /**
     * Determine whether a moderator can hide or restore the work. Drafts are
     * private, so only published works can be moderated.
     */
    public function moderate(User $user, Work $work): Response
    {
        return $user->role->canModerate() && $work->isPublished()
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
