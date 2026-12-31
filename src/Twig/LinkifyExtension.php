<?php

namespace App\Twig;

use Twig\TwigFilter;
use Twig\Extension\AbstractExtension;

/**
 * Class LinkifyExtension
 *
 * Extension for linkifying text
 *
 * @package App\Twig
 */
class LinkifyExtension extends AbstractExtension
{
    /**
     * Get filters provided by this extension
     *
     * Input of linkify is escaped by twig before link conversion (unless it is already marked as safe)
     *
     * @return array<TwigFilter> Array of Twig filters
     */
    public function getFilters(): array
    {
        return [
            new TwigFilter('linkify', [$this, 'linkifyText'], ['pre_escape' => 'html', 'is_safe' => ['html']])
        ];
    }

    /**
     * Convert links in the given text to clickable HTML links
     *
     * @param string $text The input text
     *
     * @return string|null The text with clickable HTML links
     */
    public function linkifyText(string $text): ?string
    {
        return preg_replace(
            '/(https?:\/\/[^\s]+)/',
            '<a href="$1" class="link" target="_blank">$1</a>',
            $text
        );
    }
}
