<?php

namespace App\Services;

use Illuminate\Container\Attributes\Singleton;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Inline\Text;

#[Singleton]
class MarkdownService
{
    /** @var array<string, MarkdownConverter> */
    private array $converters = [];

    public function __construct(private ChapterImageService $images) {}

    /**
     * Render user-written Markdown to HTML that is safe to show as-is.
     *
     * Raw HTML is escaped, javascript:/data: links are dropped, and external
     * links get rel="nofollow noopener noreferrer". Single line breaks are
     * kept, as writers expect. Headings start at <h2>, since the page around
     * the text already has its own <h1>.
     *
     * Images are only shown when allowed (in chapters) and uploaded here.
     * Any other image becomes a plain link: an embedded remote image would
     * reveal every reader's IP address to whoever hosts it.
     */
    public function toHtml(?string $markdown, bool $allowImages = false): ?string
    {
        if ($markdown === null || trim($markdown) === '') {
            return null;
        }

        return (string) $this->converter($allowImages)->convert($markdown);
    }

    /**
     * Count the words in rendered HTML. Each CJK character counts as a word,
     * since those scripts don't separate words with spaces.
     */
    public static function countWords(?string $html): int
    {
        if ($html === null) {
            return 0;
        }

        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_match_all("/[\p{Han}\p{Hiragana}\p{Katakana}]|[\p{L}\p{M}\p{N}]+(?:['’-][\p{L}\p{M}\p{N}]+)*/u", $text);
    }

    private function converter(bool $allowImages): MarkdownConverter
    {
        $key = $allowImages ? 'with-images' : 'without-images';

        if (isset($this->converters[$key])) {
            return $this->converters[$key];
        }

        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 50,
            'max_delimiters_per_line' => 1000,
            'renderer' => ['soft_break' => "<br />\n"],
            'external_link' => [
                'internal_hosts' => [(string) parse_url((string) config('app.frontend_url'), PHP_URL_HOST)],
                'nofollow' => 'external',
                'noopener' => 'external',
                'noreferrer' => 'external',
            ],
        ]);

        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new AutolinkExtension);
        $environment->addExtension(new StrikethroughExtension);
        $environment->addExtension(new TableExtension);
        $environment->addExtension(new ExternalLinkExtension);

        // Runs before the external link processor (priority -50), so links made from images get rel attributes too.
        $environment->addEventListener(DocumentParsedEvent::class, function (DocumentParsedEvent $event) use ($allowImages): void {
            $images = [];

            foreach ($event->getDocument()->iterator() as $node) {
                if ($node instanceof Heading) {
                    $node->setLevel(min(6, $node->getLevel() + 1));
                } elseif ($node instanceof Image) {
                    $images[] = $node;
                }
            }

            foreach ($images as $image) {
                if ($allowImages && $this->images->isHosted($image->getUrl())) {
                    $image->data->set('attributes/loading', 'lazy');
                    $image->data->set('attributes/decoding', 'async');

                    continue;
                }

                $this->replaceWithLink($image);
            }
        });

        return $this->converters[$key] = new MarkdownConverter($environment);
    }

    private function replaceWithLink(Image $image): void
    {
        $link = new Link($image->getUrl(), null, $image->getTitle());

        while ($child = $image->firstChild()) {
            $link->appendChild($child);
        }

        if ($link->firstChild() === null) {
            $link->appendChild(new Text($image->getUrl()));
        }

        $image->replaceWith($link);
    }
}
