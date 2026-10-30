<?php

namespace App\Services;

use App\Models\ModerationAction;
use App\Models\User;
use App\Notifications\AccountDeleted;
use App\WorkDisposition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class AccountDeletionService
{
    public function __construct(
        private AvatarService $avatars,
        private WorkDisposalService $works,
    ) {}

    /**
     * Permanently delete an account and its pseudonyms, and either orphan or
     * delete its works.
     *
     * The pseudonyms' names are held for 30 days with no owner, so nobody can
     * take a deleted author's name and pose as them.
     */
    public function delete(User $user, WorkDisposition $works): void
    {
        $user->load('pseudonyms');
        $avatarPaths = [$user->avatar_path, ...$user->pseudonyms->pluck('avatar_path')];

        $workFiles = DB::transaction(function () use ($user, $works): array {
            $workFiles = $this->works->dispose($user->pseudonyms->modelKeys(), $works);

            foreach ($user->pseudonyms as $pseudonym) {
                $pseudonym->releaseName(holderId: null);
            }

            DB::table('password_reset_tokens')->where('email', $user->email)->delete();

            // Log entries about the account (e.g. role changes) are labelled with its email; the log outlives the account, the email doesn't.
            ModerationAction::query()
                ->where('subject_type', $user->getMorphClass())
                ->where('subject_id', $user->id)
                ->update(['subject_label' => 'Deleted account']);

            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }

            $user->delete();

            return $workFiles;
        });

        foreach ($avatarPaths as $path) {
            $this->avatars->delete($path);
        }

        $this->works->deleteFiles($workFiles);

        Notification::route('mail', $user->email)->notify(new AccountDeleted);
    }
}
