<?php

namespace App\Policies;

use App\Models\Chapter;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ChapterPolicy
{
    /**
     * Determine whether the user (or a guest) can read the chapter: the author
     * always can; others need it published in a work they can view.
     */
    public function view(?User $user, Chapter $chapter): Response
    {
        $work = $chapter->work;

        if ($work->isOwnedBy($user)) {
            return Response::allow();
        }

        if (! $chapter->isPublished()) {
            return Response::denyAsNotFound();
        }

        // The work's own answer, e.g. the adult content gate's explanation.
        return (new WorkPolicy)->view($user, $work);
    }
}
