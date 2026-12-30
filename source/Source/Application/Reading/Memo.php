<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Reading;

use Polunich\Zminna\Source\Domain\Lookup\Context;

/**
 * the results that sources gave in the request,
 * by source, site, locale, request data and argument set,
 * so that each is read once.
 * the locale and the request data are part of the key,
 * since one request may read in several contexts:
 * a translation plugin may choose the locale after the first values
 * are read, a mail may be built in another one,
 * and a read may be for a context other than that of the request.
 * a locale that WordPress loaded for the request
 * is told from the same one that it did not, which a source may read.
 * request data of different types are told apart:
 * `"1"`, `1`, `1.0` and `true` are four
 *
 * @internal
 */
final class Memo
{
    /**
     * by source, then by site, locale and request data,
     * then by the key of the argument set
     *
     * @var array<string, array<string, array<string, MemoEntry>>>
     */
    private array $entries = [];

    /**
     * the entry for the arguments, an empty one where the memo holds none
     *
     * @param Context $context the request data under the keys of the source
     * @param array<string, string> $arguments sorted by name
     */
    public function entry(
        string $source,
        int $siteId,
        Context $context,
        array $arguments,
    ): MemoEntry {
        $call = self::call($siteId, $context);

        return $this->entries[$source][$call][self::key($arguments)]
            ??= new MemoEntry($arguments);
    }

    /**
     * drops the entries of the source whose arguments hold every argument
     * of one of the argument sets, with the same value,
     * on every site, in every locale and for all request data;
     * all its entries when the argument sets are null.
     * an empty argument set is held by every entry
     *
     * @param list<array<string, string>>|null $argumentSets
     */
    public function invalidate(string $source, ?array $argumentSets): void
    {
        if ($argumentSets === null || !isset($this->entries[$source])) {
            unset($this->entries[$source]);

            return;
        }

        foreach ($this->entries[$source] as $call => $entries) {
            foreach ($entries as $key => $entry) {
                if (self::holdsAny($entry->arguments, $argumentSets)) {
                    unset($this->entries[$source][$call][$key]);
                }
            }
        }
    }

    /**
     * the key of the arguments, which are sorted by name
     *
     * @param array<string, string> $arguments
     */
    public static function key(array $arguments): string
    {
        return serialize($arguments);
    }

    /**
     * whether the arguments hold every argument of one of the argument sets
     *
     * @param array<string, string> $arguments
     * @param list<array<string, string>> $argumentSets
     */
    private static function holdsAny(
        array $arguments,
        array $argumentSets,
    ): bool {
        foreach ($argumentSets as $argumentSet) {
            $held = array_intersect_assoc($argumentSet, $arguments);

            if ($held === $argumentSet) {
                return true;
            }
        }

        return false;
    }

    private static function call(int $siteId, Context $context): string
    {
        $pageLocale = $context->pageLocale();

        return serialize([
            $siteId,
            $pageLocale->locale()->identifier(),
            $pageLocale->isLoadedByWordPress(),
            $context->requestData(),
        ]);
    }
}
