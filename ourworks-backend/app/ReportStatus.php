<?php

namespace App;

enum ReportStatus: string
{
    case Open = 'open';

    /** A moderator acted on it. */
    case Resolved = 'resolved';

    /** A moderator decided no action was needed. */
    case Dismissed = 'dismissed';
}
