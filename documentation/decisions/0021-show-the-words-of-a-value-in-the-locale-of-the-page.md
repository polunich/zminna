# show the words of a value in the locale of the page

## context

a number, a date or a price is written for the locale of the page by its formatter
([0018](0018-show-values-in-the-locale-of-the-page.md)). a word, such as the title of a product, has
to be translated, and the translation plugins keep translations in three ways. WP Multilang and
WPGlobus keep every translation in one text, between marks. Polylang, Bogo and WPML give each locale
a post or a term of its own, and those that translate each other are a translation group; Bogo
translates the names of terms, and WPML the terms, while WordPress reads them. Weglot,
TranslatePress and GTranslate translate the finished page. a value read as stored
([0009](0009-read-the-fields-and-the-meta-of-an-object-as-stored.md)) shows the marks of the first,
the wrong locale of the second, and to the third it is one more text of the page, whether it still
has to be translated or not.

## decision

each way is an ability of its own, a port that the integration of a plugin has or lacks, and a value
says whether it is in the locale of the page already.

* a `Result` made by `withLocalizedValue()` is localized: its text is made for the locale that was
  asked for. whoever makes the text says so, a source and a formatter alike. the built-in formatters
  do; the built-in sources, which give what is stored, do not. `zminna_value_text` changes the text
  and not whether it is localized.
* a text of any source that is not localized goes through the plugin that keeps the translations
  in one text, before a formatter gets it. where the text has no translation to the locale, the
  plugin decides what shows, as it does elsewhere on the page.
* the ID in a tag of a post or a term stands for the object and its translations. the source reads
  the one of the locale of the page, and the one of the ID where there is no translation to it or
  the translation gives no value. an empty text is a value. the decision whether a value may be read
  ([0005](0005-refuse-the-values-a-built-in-source-may-not-read.md)) is made for the object that is
  read, so a translation that is not published never shows.
* a translation serves every locale that has the same name in WordPress
  ([0022](0022-model-a-locale-after-the-unicode-locale-identifier.md)): the one to the equal locale
  shows, or else one to a locale that differs in its extensions alone. an extension says how a value
  is written, not in which words, and the plugins name their locales as WordPress does, without one.
  no other part of a locale is passed over: a page in `de-AT` shows no translation to `de-DE`.
* a translation group may hold several objects in one locale, as Polylang lets two languages name
  the same one: an object in the locale of the page shows itself, and for another object the first
  of them shows.
* a read of an object names the locale that it is for and never relies on the locale of the
  request, which differs in a preview
  ([0015](0015-preview-a-tag-in-the-context-of-a-visitor.md)) or in a mail. where a plugin
  translates an object while WordPress reads it, its integration has it do so in that locale, or not
  at all.
* only a value that holds nothing to translate is kept from the plugins that translate the finished
  page: a localized one, or a text without a letter, such as a stored number.
* a change of a post or a term is announced
  ([0013](0013-offer-the-operations-of-zminna-through-a-service.md)) for its translations as well,
  and a change of a translation group for the objects that were in it and those that are.

## status

accepted.

## consequences

* one tag serves a page in every locale, also where its text is copied into a translation. a tag
  has no way to ask for the object of one locale on the pages of all.
* a meta key that only the original holds, such as a price, shows on the pages of every locale.
* a value follows a translation group as the plugin keeps it, and the plugin decides who may join a
  post to one. where it lets an author join a post of their own to that of another, the words of
  that author show for the tags of both. a site refuses them through
  `zminna_is_object_value_readable`, which gets the object that is read.
* where the database fails to tell the translations of an object, its tags show the object that they
  name, and the failure is reported: a value in another locale is better than none.
* a source with translations of its own gives them by `withLocalizedValue()`, or Weglot translates
  them once more.
* the ports are internal: a site with a translation plugin that has no integration
  ([0018](0018-show-values-in-the-locale-of-the-page.md)) changes the text of a value through
  `zminna_value_text`.
* the integrations rest on functions, a class property and stored forms that some of the plugins do
  not document. the tests run the free ones at a fixed version. WPML is paid, so the tests run
  stand-ins made after its documentation and its code, and a change of WPML itself fails none.
