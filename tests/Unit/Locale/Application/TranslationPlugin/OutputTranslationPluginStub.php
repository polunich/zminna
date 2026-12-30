<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin;

use Polunich\Zminna\Locale\Application\TranslationPlugin\OutputTranslationPlugin;
use Polunich\Zminna\Locale\Domain\Locale;

/**
 * an active plugin that keeps the words of its filter `acme_words`,
 * and as many of the texts as the test says
 */
final readonly class OutputTranslationPluginStub implements OutputTranslationPlugin
{
    public function __construct(
        private ?string $switch = null,
        private int $keptCount = PHP_INT_MAX,
    ) {}

    public function isActive(): bool
    {
        return true;
    }

    public function pageLocale(): ?Locale
    {
        return null;
    }

    public function locales(): ?array
    {
        return null;
    }

    public function preservedWordsFilter(): string
    {
        return 'acme_words';
    }

    public function preservedWordsSwitch(): ?string
    {
        return $this->switch;
    }

    public function textsPreservedBeside(array $words, array $texts): array
    {
        return array_slice($texts, 0, $this->keptCount);
    }
}
