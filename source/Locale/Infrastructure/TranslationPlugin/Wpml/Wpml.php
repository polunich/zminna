<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\Wpml;

use Polunich\Zminna\Locale\Application\ObjectTranslation\ObjectReadTranslationPlugin;
use Polunich\Zminna\Locale\Application\ObjectTranslation\ObjectTranslationPlugin;
use Polunich\Zminna\Locale\Application\ObjectTranslation\TranslationChange;
use Polunich\Zminna\Locale\Application\ObjectTranslation\TranslationChangeListener;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginLocales;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\ReadFilterValues;
use Polunich\Zminna\Shared\Application\HookCallbacks;
use Polunich\Zminna\Shared\Domain\ObjectIds;
use Polunich\Zminna\Shared\Domain\ObjectType;
use Polunich\Zminna\Shared\Infrastructure\Database;

/**
 * WPML, through its hooks:
 * its locales are those of the languages of `wpml_active_languages`,
 * each named by its `default_locale`,
 * and the locale of the page is that of the one
 * that `wpml_current_language` names.
 *
 * WPML does not document whether it sets the locale of WordPress;
 * its locales count as translated by WordPress, as those of the plugins
 * that keep their translations in WordPress do.
 *
 * it translates a post or a term by another one (see `Element`).
 * as WordPress reads a term, WPML gives the translation of it
 * to the locale of the request in its place
 *
 * @internal
 */
final readonly class Wpml implements ObjectReadTranslationPlugin, ObjectTranslationPlugin
{
    /**
     * has a read get the term of the ID, not its translation
     */
    private ReadFilterValues $readFilterValues;

    public function __construct(private HookCallbacks $hookCallbacks)
    {
        $this->readFilterValues = new ReadFilterValues(
            $hookCallbacks,
            ['wpml_disable_term_adjust_id' => true],
        );
    }

    /**
     * adds the filters that `readIn()` needs
     */
    public function addHooks(): void
    {
        $this->readFilterValues->addHooks();
    }

    public function isActive(): bool
    {
        return has_filter('wpml_current_language') !== false;
    }

    public function pageLocaleCode(): ?Code
    {
        // the filter is the API of WPML
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
        $language = apply_filters('wpml_current_language', null);
        $languages = self::activeLanguages();

        if (
            !is_string($language)
            || !is_array($languages[$language] ?? null)
        ) {
            return null;
        }

        return Code::tryFrom(
            $languages[$language]['default_locale'] ?? null,
        );
    }

    public function locales(): ?array
    {
        return PluginLocales::fromEntries(
            'default_locale',
            self::activeLanguages(),
        );
    }

    /**
     * WPML gives the translations of one element at a time
     */
    public function translations(ObjectType $type, array $ids): array
    {
        return Database::current()->resultOf(function () use (
            $type,
            $ids,
        ): array {
            $codes = self::codesByLanguage();
            $translations = [];

            foreach ($ids as $id) {
                $idsByLanguage = $this->element($type, $id)?->idsByLanguage();

                foreach ($idsByLanguage ?? [] as $language => $translatedId) {
                    if (isset($codes[$language])) {
                        $translations[$id][$codes[$language]] = $translatedId;
                    }
                }
            }

            return $translations;
        });
    }

    /**
     * WPML tells of a changed group afterwards and names the new one alone,
     * so the listener hears of the former one beforehand:
     * as WordPress begins to update an object, which WPML may regroup then,
     * and before the action by which other code has WPML regroup one
     */
    public function addChangeListener(TranslationChangeListener $listener): void
    {
        $tellOfUpdate = function (
            ObjectType $type,
            mixed $objectId,
        ) use ($listener): void {
            $id = ObjectIds::idFrom($objectId);
            $element = $id === null ? null : $this->element($type, $id);

            if ($element !== null) {
                $listener->onTranslationsChanging(self::change($element));
            }
        };
        $this->hookCallbacks->add(
            'pre_post_update',
            static fn(mixed $id) => $tellOfUpdate(ObjectType::Post, $id),
            PHP_INT_MIN,
        );
        $this->hookCallbacks->add(
            'edit_terms',
            static fn(mixed $id) => $tellOfUpdate(ObjectType::Term, $id),
            PHP_INT_MIN,
        );
        $this->hookCallbacks->add(
            'wpml_set_element_language_details',
            static function (mixed $details) use ($listener): void {
                foreach (self::changes($details) as $change) {
                    $listener->onTranslationsChanging($change);
                }
            },
            PHP_INT_MIN,
        );
        $this->hookCallbacks->add(
            'wpml_translation_update',
            static fn(mixed $details) => self::tellOf($details, $listener),
        );
    }

    public function readIn(
        Code $locale,
        ObjectType $type,
        \Closure $read,
    ): mixed {
        return $this->readFilterValues->during($read);
    }

    private function element(ObjectType $type, int $id): ?Element
    {
        return $this->readFilterValues->during(
            static fn(): ?Element => Element::ofObject($type, $id),
        );
    }

    /**
     * tells of what WPML says that it has done or, for a deletion,
     * is about to do. what it says without a type leaves every group as it is
     */
    private static function tellOf(
        mixed $details,
        TranslationChangeListener $listener,
    ): void {
        $type = is_array($details) ? $details['type'] ?? null : null;

        if ($type === null) {
            return;
        }

        foreach (self::changes($details) as $change) {
            if ($type === 'before_delete') {
                $listener->onTranslationsChanging($change);
            } else {
                $listener->onTranslationsChanged($change);
            }
        }
    }

    /**
     * the changes that the details of a hook of WPML name:
     * of the group of one element, or of any object of a type
     * where they name no element
     *
     * @return list<TranslationChange>
     */
    private static function changes(mixed $details): array
    {
        $details = is_array($details) ? $details : [];
        $element = Element::fromDetails($details);

        return $element !== null
            ? [self::change($element)]
            : array_map(
                TranslationChange::ofAnyObject(...),
                Element::objectTypes($details),
            );
    }

    private static function change(Element $element): TranslationChange
    {
        return new TranslationChange(
            $element->objectType,
            $element->key(),
            static fn(): array => Database::current()
                ->resultOf($element->objectIds(...)),
        );
    }

    /**
     * the code of the locale of each active language, by its own code
     *
     * @return array<array-key, string>
     */
    private static function codesByLanguage(): array
    {
        $codes = [];

        foreach (self::activeLanguages() ?? [] as $language => $entry) {
            $name = is_array($entry) ? $entry['default_locale'] ?? null : null;
            $code = Code::tryFrom($name);

            if ($code !== null) {
                $codes[$language] = $code->text();
            }
        }

        return $codes;
    }

    /**
     * the active languages by their codes, or null for no list;
     * those without a translation of the current page are among them
     *
     * @return array<mixed>|null
     */
    private static function activeLanguages(): ?array
    {
        $languages = apply_filters(
            // the filter is the API of WPML
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
            'wpml_active_languages',
            null,
            ['skip_missing' => 0],
        );

        return is_array($languages) ? $languages : null;
    }
}
