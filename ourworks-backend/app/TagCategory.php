<?php

namespace App;

/**
 * The groups tags are sorted into, in display order. The same name may exist
 * once per category, e.g. a "Sherlock" fandom and a "Sherlock" character.
 */
enum TagCategory: string
{
    /** Closed: exactly one of the preset ratings per work. */
    case Rating = 'rating';

    /** Closed: at least one of the preset warnings per work. */
    case Warning = 'warning';

    case Fandom = 'fandom';

    case Pairing = 'pairing';

    case Character = 'character';

    /** Anything else: tropes, themes, moods. */
    case Freeform = 'freeform';

    public function label(): string
    {
        return match ($this) {
            self::Rating => 'Rating',
            self::Warning => 'Content warnings',
            self::Fandom => 'Fandoms',
            self::Pairing => 'Pairings',
            self::Character => 'Characters',
            self::Freeform => 'Additional tags',
        };
    }

    /**
     * Whether only the preset tags may be used, rather than any name.
     * Preset tags are always official.
     */
    public function isPreset(): bool
    {
        return $this === self::Rating || $this === self::Warning;
    }

    public function minPerWork(): int
    {
        return $this->isPreset() ? 1 : 0;
    }

    public function maxPerWork(): ?int
    {
        return $this === self::Rating ? 1 : null;
    }

    public function sortOrder(): int
    {
        return (int) array_search($this, self::cases(), true);
    }

    /**
     * @return list<string>
     */
    public static function presetValues(): array
    {
        return array_values(array_map(
            fn (self $category): string => $category->value,
            array_filter(self::cases(), fn (self $category): bool => $category->isPreset()),
        ));
    }
}
