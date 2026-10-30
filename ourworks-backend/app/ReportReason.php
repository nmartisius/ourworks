<?php

namespace App;

/**
 * Why a user reported something.
 */
enum ReportReason: string
{
    case ContentRules = 'content_rules';

    case Spam = 'spam';

    case Harassment = 'harassment';

    /** The rating or warnings don't match the content. */
    case MissingWarnings = 'missing_warnings';

    case Plagiarism = 'plagiarism';

    case Illegal = 'illegal';

    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::ContentRules => 'Breaks the content rules',
            self::Spam => 'Spam or advertising',
            self::Harassment => 'Harassment or hate',
            self::MissingWarnings => 'Wrong rating or missing warnings',
            self::Plagiarism => 'Plagiarism or copyright',
            self::Illegal => 'Illegal content',
            self::Other => 'Something else',
        };
    }
}
