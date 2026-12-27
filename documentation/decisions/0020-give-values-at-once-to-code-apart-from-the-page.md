# give values at once to code apart from the page

## context

while a display filter runs, the code that it runs sees placeholders, so that no value is read as a
shortcode or a tag ([0002](0002-replace-tags-where-wordpress-renders-posts.md)). some of that code
renders a text for no page: a source that computes with the title of a post, a plugin that logs a
mistake that WordPress reports and writes the title beside it. a placeholder is useless to it. who
fired the hook that runs the code says nothing of where its text goes: one logger gets a report of
the plugin and one of WordPress through the same action. this record amends 0002 and
[0012](0012-replace-tags-in-the-texts-that-a-site-names.md) for the code that gets values.

## decision

where a text goes decides what it holds. inside a display filter a text holds placeholders, unless
the code that renders it uses it apart from the page:

* a callback of a hook of the public API, where the plugin applies or fires it;
* a source, a formatter and a translation plugin, in each answer that they are asked for;
* a callback of a hook that the filter `zminna_isolated_hooks` names, whoever fires it. the default
  names the hooks through which WordPress reports a mistake in code, such as `doing_it_wrong_run`
  and `wp_trigger_error_run`, those through which it determines and switches its locale, and
  `all`.

the stack of the running calls tells which of these runs, also inside a fiber and after an
exception. a text of such code has its values at once, and goes into no text of a filter that runs
around it. any other code gets a placeholder: a text that may go on into the page holds no value
until the page is done, but for a plain text that the code passes to the service
([0006](0006-escape-a-value-by-the-kind-of-its-text.md)).

* `zminna_isolated_hooks` is applied once, at the end of `init`. an entry that is no name, a display
  filter, `the_content`, `widget_block_content`, and a filter through which WordPress renders a
  shortcode or a block are left out and reported: their texts are those of the page.
* the names of the hooks of the public API are listed one by one, so that a filter of an add-on
  whose name starts alike is a display filter like any other (0012).

## status

accepted.

## consequences

* a plugin that logs the mistakes that WordPress reports writes the values, whoever caused the
  report.
* a callback of any other hook gets a placeholder inside a display filter, such as one of `query`,
  whose callbacks return SQL that goes on. a site whose logger listens to such a hook names it
  through `zminna_isolated_hooks`, and code that writes a line of a log passes the text to
  `replacePlaceholders()` of the service ([0019](0019-sign-the-tag-into-its-placeholder.md)).
* a source, a formatter and a translation plugin give the same answer wherever they are asked: in a
  request of the REST API, and where code calls the service inside a display filter.
* a site that names a hook whose callbacks print or return a text of the page lets a value into a
  text that later callbacks read, against 0002: the site answers for the names that it adds, as for
  the texts that it names.
