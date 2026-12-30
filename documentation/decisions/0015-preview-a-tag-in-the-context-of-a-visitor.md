# preview a tag in the context of a visitor

## context

an author wants to see the value of a tag before a visitor does. the value depends on the context of
the visitor: a source reads in the locale of the request and with its request data, and the built-in
formatters take the separators of numbers and the names of months from the translation that
WordPress loads for the locale ([0011](0011-format-typed-values-through-formatters.md)). a request
of the admin runs in the locale of its user and holds the query of the editor, so a value read there
differs from the one that a visitor sees. `switch_to_locale()` of WordPress switches the locale of a
request and the translation of its numbers and dates; it does nothing for the current locale and
refuses one that is not installed. a page in a locale that WordPress does not translate, as one
that a plugin translates after WordPress renders it, formats its values from the data of ICU
([0018](0018-show-values-in-the-locale-of-the-page.md)).

## decision

`tagPreview()` of the service ([0013](0013-offer-the-operations-of-zminna-through-a-service.md))
reads a tag in a context that its caller describes.

* it takes a text that is exactly one self-closing or opening tag, the locale of the visitor, and
  the request data that the source needs, scalars under the keys that `sources()` lists. the locale
  is one of the locales of the site that `locales()` lists: a `SiteLocale`, its `Locale`, or a text
  that names it ([0022](0022-model-a-locale-after-the-unicode-locale-identifier.md)); of a
  `SiteLocale` the locale counts. a text names the locale that it is a Unicode locale identifier
  of, such as `de-DE` or `de_DE`, and where the site has no such locale, the first locale whose
  name in WordPress it is, as written. a site of several locales passes the locale of the post.
* for a locale that WordPress translates, it reads inside `switch_to_locale()` with the language
  pack of that locale, as a page in it is translated, and restores only a switch that it made, also
  when a source throws. for another locale it reads without a switch, as a page in it is read. the
  request data of the call stand in place of those of `zminna_request_data`; a source that needs a
  key that they lack gives `request_data_missing`. the caller writes every key, one that a site
  derives from a session included, so a source takes none of them for a proof of who asks.
* it reads by the rules of the sources
  ([0005](0005-refuse-the-values-a-built-in-source-may-not-read.md),
  [0009](0009-read-the-fields-and-the-meta-of-an-object-as-stored.md)) and of the formatters,
  whether or not the request keeps its tags, and gives the `Result`: text that is not escaped,
  which a tool shows as text, or the reason that the tag has no value.
* a text that is not exactly one self-closing or opening tag, request data that are no scalars under
  string keys, a call before the end of `init` and a locale that is none of the locales of the site,
  or a text that names no locale, are wrong uses: the service reports them and gives null. the
  report of a locale names the locales of the site and the filter `zminna_locales`, through which an
  unsupported translation plugin adds its own.

## status

accepted.

## consequences

* an author sees the value that a visitor in the locale sees, without a preview of the whole post,
  but for the words that a plugin translates in the finished page, which show untranslated
  ([0021](0021-show-the-words-of-a-value-in-the-locale-of-the-page.md)).
* a source and a formatter may read in a request of the admin, with the locale switched to that of
  the preview where WordPress translates it.
* the results of a preview are remembered under its locale and its request data, so that no page in
  another context takes them.
