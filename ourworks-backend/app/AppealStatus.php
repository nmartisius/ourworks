<?php

namespace App;

enum AppealStatus: string
{
    case Open = 'open';

    /** The decision was reversed: the work restored or the suspension lifted. */
    case Granted = 'granted';

    /** The decision stands. */
    case Upheld = 'upheld';
}
