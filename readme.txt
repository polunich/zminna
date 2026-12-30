=== Zminna ===
tags: dynamic content, placeholders, custom fields, meta, variables
requires at least: 6.5
tested up to: 7.2
requires PHP: 8.3
stable tag: 1.0.0-rc.2
license: GPL-2.0-or-later
license URI: https://www.gnu.org/licenses/gpl-2.0.html

replaces tags in the text of posts with values stored elsewhere.

== description ==

write a tag in the title, the content or the excerpt of a post, and the site shows the value it
names in its place:

`status: ((zminna source=post id=616 meta=status /))`

a tag is `((zminna`, its arguments and `/))`. the argument `source` names where the value comes
from, and the others say which value. four sources come with the plugin: `post`, `term`, `comment`
and `user`. each takes `id` and one of two arguments:

* `field`, a field of the object, such as `((zminna source=user id=12 field=display_name /))`;
* `meta`, its metadata, such as `((zminna source=post id=616 meta=price /))`.

the value of an argument is a text of one line, without quotes around it, such as
`format_pattern=j F Y`, and ends where the next argument starts or the tag ends.

other plugins and themes register sources of their own, such as
`((zminna source=petstore/pet id=10 field=name /))`.

an opening tag, which ends in `))`, opens a fallback, which the closing tag `((/zminna))` closes:
the text between them shows when the tag has no value or an empty one, such as
`((zminna source=petstore/pet id=10 field=name))<em>unknown</em>((/zminna))`.

a tag may name a formatter that shows the value in the locale of the page, such as
`((zminna source=post id=616 meta=price format=number format_decimals=2 /))`. five come with the
plugin: `number`, with the separators of the locale; `date`, `time` and `datetime`, with the names
of its months, the time zone of the site and the date and time formats of its general settings; and
`currency`, with the currency symbol where PHP holds the data of the locale. other plugins and
themes register formatters of their own.

the values appear where WordPress shows a post on the site: in the theme, in feeds, in the blocks of
a page and in the responses of the REST API. the admin and the block editor show the tags as
written, and so do synced patterns and template parts. every value is escaped for where it stands
and shows only where a browser reads it as text: in the text of the page and in attributes such as
`alt` and `title`. a tag in the address of a link or an image, in a style or in a script stays as
written.

the tags of every author are replaced: whoever publishes a post answers for its tags.

the built-in sources read what WordPress shows a visitor who is not logged in: the public fields of
a published post, a public term, an approved comment and an author with published posts, the meta
that is registered for the REST API, and the meta that WordPress shows there itself, such as the
biographical info of an author, `((zminna source=user id=12 meta=description /))`, and the
alternative text of an image. a site may open or refuse a value through the filter
`zminna_is_object_value_readable`. the sensitive fields of WordPress, such as passwords, the email
addresses of users and commenters, and the keys that reset a password, stay refused whatever the
filter returns, and so does every value that is an array or an object.

== installation ==

1. install the plugin through the Plugins screen of WordPress, or upload the folder `zminna` to
   `/wp-content/plugins/`.
2. activate the plugin.
3. write a tag such as `((zminna source=post id=1 field=post_title /))` in a post and publish it.

== frequently asked questions ==

= why does a tag show nothing? =

a tag shows nothing when its source has no value for its arguments or when its source is not
registered, unless it has a fallback. the action `zminna_tag_unresolved` gives the reason for each
such tag.

= does zminna change what is stored in the database? =

no. the tags are replaced only in what the site shows: no text that an author saves is changed, and
nothing is stored in the database.

= how can a theme show a tag outside a post? =

`echo zminna()->replace( $text );` replaces every tag of the text as HTML, where
`function_exists( 'zminna' )` tells that zminna is active. a theme passes only text that an author
of the site wrote or reviewed, never a comment or a field that a visitor fills in.

= can zminna replace tags in other fields? =

yes: a plugin or a theme adds a filter that shows a text, such as `widget_title`, through
`zminna_display_filters`, and names the texts in the responses of a route of the REST API through
`zminna_rest_texts`. the README of the plugin's repository describes them.

= does zminna work with a translation plugin? =

yes: the values show in the locale of each page with Polylang, WPML, TranslatePress, Bogo, WP
Multilang, WPGlobus, Weglot and the paid plans of GTranslate. a tag that names a post or a term
shows its translation where the plugin has one. Weglot, TranslatePress and GTranslate translate
the words of a value with the rest of the page. a number, a date or a price that zminna has
formatted for the locale is kept from Weglot and from the machine translation of TranslatePress.
another plugin gives the locale of the page and the locales of the site through the filters
`zminna_page_locale` and `zminna_locales`. a page that the browser translates, as the free widget of
GTranslate does, shows its values in the locale of the site. a site of GTranslate names its locales
through `zminna_locales`: the values follow only a locale that the site has.

= can an author preview a tag before a visitor sees it? =

through a plugin that adds tools to the editor, which calls the service `zminna()` in PHP or the
REST API under `zminna/v1` in a script: the sources with their arguments, the values that a source
finds by a part of their labels, the text of a tag made of a source and its arguments, the locales
of the site, the value of a tag as a visitor in one of them sees it, and the tags of a text with
what the page does with each. zminna itself adds no tool to the editor.

= can another system tell the site that values changed? =

yes, through the REST API: it authenticates with an application password, over HTTPS, as a user
whose role holds the capability `zminna_announce_changes`, which no role holds by default, and names
the source and the values that changed. the README of the plugin's repository describes the routes.

= how does a plugin add a source? =

it registers a class that implements `Polunich\Zminna\Source\Application\Source` on the action
`zminna_register`, and may describe its parameters and search their values for the tools of an
editor. the README of the plugin's repository describes the source, the formatters, the hooks and
the public API.

== changelog ==

= 1.0.0-rc.2 =
* second release candidate of the first release.
* numbers, dates and money follow the numbering system that a locale names: `ar-EG-u-nu-latn`.
* each site of a network has its own list of locales.
* the PHP service and the REST API give the BCP 47, CLDR and WordPress identifiers of a locale.

= 1.0.0-rc.1 =
* release candidate of the first release.
