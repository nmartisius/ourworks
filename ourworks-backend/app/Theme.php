<?php

namespace App;

/**
 * The site's colour themes. An account without one follows its device's
 * light or dark setting. Adding a theme here also needs a matching
 * `[data-theme]` block in the frontend stylesheet and an entry in its theme list.
 */
enum Theme: string
{
    /** Cream paper and dark ink. */
    case Light = 'light';

    /** Lamplit leather and warm paper-coloured text. */
    case Dark = 'dark';
}
