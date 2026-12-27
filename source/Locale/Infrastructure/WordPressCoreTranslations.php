<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure;

use Polunich\Zminna\Locale\Application\CoreTranslations;
use Polunich\Zminna\Locale\Application\Report\Failure;
use Polunich\Zminna\Locale\Application\Report\FailureReports;
use Polunich\Zminna\Locale\Domain\Code;

/**
 * reads and switches the locale through the functions of WordPress,
 * which name a locale by a text of their own.
 * a name that is no locale code is reported once in a request
 * and read as `Code::DEFAULT`
 *
 * @internal
 */
final readonly class WordPressCoreTranslations implements CoreTranslations
{
    public function __construct(private FailureReports $failureReports) {}

    public function determinedLocaleCode(): Code
    {
        return $this->code(__METHOD__, determine_locale());
    }

    public function translationLocaleCode(): Code
    {
        return $this->code(
            __METHOD__,
            \WP_Translation_Controller::get_instance()->get_locale(),
        );
    }

    public function configuredLocaleCode(): Code
    {
        return $this->code(__METHOD__, get_locale());
    }

    /**
     * the list that the locale switcher of WordPress builds, read again:
     * the switcher keeps its own copy private.
     * a language pack whose name is no locale code names no locale
     */
    public function installedLocaleCodes(): array
    {
        $codes = [];

        foreach (self::installedNames() as $name) {
            $code = Code::tryFrom($name);

            if ($code !== null) {
                $codes[$code->text()] = $code;
            }
        }

        return array_values($codes);
    }

    /**
     * WordPress switches to a locale by the very name of its language pack,
     * so the name that the code stands for is found among the installed ones
     */
    public function switchLocale(Code $code): bool
    {
        foreach (self::installedNames() as $name) {
            if (Code::tryFrom($name)?->equals($code) === true) {
                return switch_to_locale($name);
            }
        }

        return false;
    }

    public function restoreLocale(): void
    {
        restore_previous_locale();
    }

    /**
     * @param string $functionName the method that read the name
     */
    private function code(string $functionName, string $name): Code
    {
        $code = Code::tryFrom($name);

        if ($code !== null) {
            return $code;
        }

        $this->failureReports->reportOnce(
            $functionName,
            Failure::WordPressGaveNoLocaleCode,
            $name,
        );

        return Code::from(Code::DEFAULT);
    }

    /**
     * the names of the locales that WordPress may switch to:
     * the one it is written in, which needs no language pack,
     * and those of the installed language packs
     *
     * @return list<string>
     */
    private static function installedNames(): array
    {
        return [
            Code::DEFAULT,
            ...array_values(get_available_languages()),
        ];
    }
}
