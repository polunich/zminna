# model a locale after the Unicode locale identifier

## context

a value shows in the locale of its page ([0018](0018-show-values-in-the-locale-of-the-page.md)),
and each side that names that locale writes it in a notation of its own. WordPress names a locale
by the name of a language pack, such as `de_DE_formal` or `pt_PT_ao90`. a translation plugin gives
such a name or a language tag, such as `pt-br`. the data of ICU, which the formatters read
([0011](0011-format-typed-values-through-formatters.md)), take an identifier that may carry
keywords, as for a calendar, a numbering system or a currency. a text of one notation is not a text
of another: `ao90` is no variant subtag of a language tag, whose subtags `-` joins where `_` joins
the parts of a name of WordPress.
[UTS #35](https://www.unicode.org/reports/tr35/#Unicode_locale_identifier) defines the Unicode
locale identifier: its parts, its canonical syntax, and its BCP 47 and CLDR forms.

## decision

a locale is an object, and a text that names it is one of its identifiers.

* a `Locale` holds the parts of a Unicode locale identifier, under the names of UTS #35: the
  language, the script, the region and the variants, the attributes and the keywords of the
  extension `u`, the language and the fields of the extension `t`, the other extensions and the
  private use. it holds every part, those that zminna does not read included, since a locale from
  outside may carry any of them.
* a `Locale` is a value, made only from a well-formed identifier and written in one form, whichever
  way it was named: two are equal where their identifiers are. no registry is asked whether a subtag
  exists, and no subtag is replaced by another, which would take the data of CLDR: `iw` and `he` are
  two locales.
* an `IdentifierStandard` names the standard of a text: `Bcp47`, the Unicode BCP 47 locale
  identifier; `Cldr`, the Unicode CLDR locale identifier; and `WordPress`, the name of a language
  pack. `Locale::fromIdentifier()` reads a text by its standard, and `identifier()` writes one;
  each takes `Bcp47` where none is named. a `Locale` has no public constructor: it is made from an
  identifier, or from another locale, as by `withUnicodeKeyword()`.
* the notation of WordPress is defined in one place. a name is read as a Unicode locale identifier
  with two additions: a variant in the spelling of WordPress is the registered one, `ao1990` for
  `ao90`, and a part after the language, the script, the region and the variants that starts no
  extension goes, with all after it, to the private use, so that such a name names a locale and
  loses no part. a name is written as the language, the script, the region, the variants and the
  private use, since it has no place for an extension.
* what WordPress knows about a locale is no part of the locale: a `PageLocale` holds a locale and
  whether WordPress loaded it for the request, a `SiteLocale` a locale and whether WordPress
  translates its pages.
* each place where a locale passes as text names the standard of the other side: WordPress and the
  plugins that take its names get `WordPress`, and intl gets `Bcp47`. the REST API
  ([0017](0017-offer-the-operations-of-zminna-over-a-rest-api.md)) gives the identifier of a locale
  in every standard, and takes any of them. what a formatter does otherwise than the locale says,
  as the Gregorian calendar, ASCII digits or the currency of an amount, it sets as a keyword of the
  locale.

## status

accepted.

## consequences

* a locale written in two notations is one locale: `pt_PT_ao90` of WordPress and `pt-PT-ao1990`
  are equal, and intl gets an identifier that its data hold.
* a source, a formatter and a filter get the parts of a locale and ask for its identifier in the
  standard of the system that they call; none of them parses a text.
* a withdrawn code stays what it is: an integration with a plugin that writes one, as that of
  GTranslate, replaces it itself.
* a locale with an extension, such as `de-DE-u-nu-latn`, has the name of WordPress that the locale
  without it has. so the translations under that name serve both
  ([0021](0021-show-the-words-of-a-value-in-the-locale-of-the-page.md)), and a read of that name
  gives the locale without the extension. a text that names a locale of the site for a preview is
  therefore not read as a name of WordPress: it names the locale that it is a Unicode locale
  identifier of, or else the first locale of the site whose name in WordPress it is.
