# show values in the locale of the page

## context

a site shows its pages in several locales through a translation plugin, and a value of a tag
shows in the locale of each page: its numbers, dates and money, its words
([0021](0021-show-the-words-of-a-value-in-the-locale-of-the-page.md)), and the text that a source
reads in it ([0004](0004-register-sources-through-a-lazy-action.md),
[0011](0011-format-typed-values-through-formatters.md)). the plugins give the locale in
different ways. Polylang, TranslatePress, Bogo, WP Multilang and WPGlobus set the locale of
WordPress, which then translates the page itself. Weglot leaves WordPress in the locale of the site
and translates the HTML of the response. the paid plans of GTranslate ask the site for the page as
WordPress shows it, name the locale of the visitor in the request header `X-GT-Lang` and translate
the response on their own servers. WPML documents filters that give its current locale and its
active ones, and does not document whether it sets the locale of WordPress. a site may also run a
translation plugin of its own. Weglot, TranslatePress and GTranslate translate the text of a
finished page, values included.

## decision

the locale of a page is found in three layers: WordPress, an integration with the translation
plugin, and the hooks through which a site decides last.

* a value is read and formatted in a `Locale`: its code, such as `de_DE`, and whether WordPress
  loaded it for the request. a locale of the site is a `SiteLocale`: its code, and whether WordPress
  translates its pages itself. the two facts differ: a request in one locale does not load another
  one whose pages WordPress translates.
* a code is letters, then parts of letters and digits after `_` or `-`, in any case, and has one
  form, that of WordPress and ICU: `de_DE` for `de-de`. a text that is no code names no locale;
  where WordPress names its locale by one, that is reported once in a request, and the values show
  as in `en_US`.
* the locale of the page is the one that the integration of the active plugin gives, where the
  plugin is not known to set the locale of WordPress: Weglot and WPML from their current locale, and
  GTranslate from `X-GT-Lang`. otherwise it is the locale that WordPress translates the request in,
  `determine_locale()`. the filter `zminna_page_locale` gets it and returns the locale of the page
  at each read: a `Locale`, a `SiteLocale` or a code; any other result keeps the one before the
  filter and is reported once in a request. whether WordPress loaded the locale of the page is read
  from WordPress: it did where that is the locale of the request and WordPress holds its core
  translation.
* a locale from a header of the request counts only where it is one of the locales of the site,
  since whoever sends the request writes the header. GTranslate offers a plugin no function that
  tells its paid plans, whose servers send the header, from its free one, so the header is not tied
  to a plan.
* the locales of the site are those that the active plugin gives, each code once, or else the locale
  of the site, `en_US` and those of the installed core translations; the filter `zminna_locales`
  gets them once in a request, after `init`, and returns the list. each tells whether WordPress
  translates its pages itself, which the locales of Weglot other than the one of the site, and those
  that a site adds for GTranslate, do not.
* an integration answers for one plugin: Polylang, TranslatePress, Bogo, WP Multilang, WPGlobus,
  Weglot, GTranslate and WPML, the first active one in this order. WPML comes last, since Polylang
  and TranslatePress answer its filters too. an integration calls the API of its plugin, the one
  that the plugin documents where it documents one, and gives no answer where a function is missing
  or returns another type, so that the next layer answers; Weglot without a list of the locales that
  it translates into gives the one of the site alone.
* while Weglot or TranslatePress is active, each value that shows in a response and holds nothing to
  translate ([0021](0021-show-the-words-of-a-value-in-the-locale-of-the-page.md)) is recorded, as
  text and as HTML, and the values are given to Weglot as words that it preserves and to
  TranslatePress as words that its machine translation excludes. while GTranslate is active, every
  page and every response of the REST API name `X-GT-Lang` in their header `Vary`, since their
  content depends on the header.
* `locales()` of the service ([0013](0013-offer-the-operations-of-zminna-through-a-service.md)) and
  `GET /locales` of the REST API ([0017](0017-offer-the-operations-of-zminna-over-a-rest-api.md))
  list the locales of the site for an editor, where an author previews a tag in one of them
  ([0015](0015-preview-a-tag-in-the-context-of-a-visitor.md)).

## status

accepted.

## consequences

* a value shows in the locale of the page with each of the eight plugins, and with a plugin of a
  site of its own through the two filters.
* a page that the browser translates, as the free widget of GTranslate does, shows its values in
  the locale of the site, since no request names another one.
* on a site of GTranslate the values follow the header only for the locales that the site names
  through `zminna_locales`, or that WordPress translates. the sender of a request chooses among
  them, so a cache that ignores `Vary` gives a page in one locale to the visitors of another.
* Weglot preserves a recorded value wherever the same text stands on the page, and only in HTML: a
  value in a response of JSON goes to its translation. its one pattern for all the words of a page
  holds the values up to a size; past it, the longest values go to its translation, and their number
  is reported. it translates a sentence with a numbered mark in place of each preserved word, so a
  sentence with a changed value is a new text for it once another count of preserved words stands
  before the sentence.
* TranslatePress takes a sentence with a changed value for a new text of its own translations, and
  GTranslate, which takes no list of words, translates a localized value too, unless an element of
  the class `notranslate` holds the tag.
* a change of an undocumented function of a plugin leaves its integration without an answer, with
  no error, and the next layer answers.
