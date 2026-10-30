<?php

namespace App;

/**
 * What happens to a user's works when they delete their account.
 */
enum WorkDisposition: string
{
    /** Keep the works online, credited to the orphan account. */
    case Orphan = 'orphan';

    /** Permanently delete the works along with the account. */
    case Delete = 'delete';
}
