# escape a value by the kind of its text

## context

a value comes from a field or a source that its own users fill: an author can add meta to their own
post, a subscriber writes the description of their profile, and a source reads whatever its system
holds. the same title is stored in two forms: kses stores `cats & dogs` of an author as
`cats &amp; dogs`, while an editor's stays as written.

the text that a tag stands in is HTML in a post, and elsewhere often not: a plugin holds plain text
that it prints with `esc_attr()` or encodes as JSON, and an address or a keyword, where no value may
show. data, such as that of a REST response or the attributes of a block, holds texts of several
kinds side by side: the Button block holds its text as HTML, its title as text for a reader, and its
address and its `rel` as values for the browser.

a browser reads the text of an element and the value of an attribute such as `title` as text, and an
address, a style, an event handler, the document of a frame and an attribute `data-*`, which scripts
read, often as JSON, as code, unless the script of a block is known to show a string of it as text.
the attribute `value` of a form control or of `data` is no text for a reader either: a form sends it
or a script reads it, and WordPress writes the address of an archive in the `value` of an `option`
that it opens on a change. escaping for HTML makes a value safe as text, and in the value of an
attribute only between quotes. a shortcode or a block may print an attribute of its own anywhere in
a page, escaped for where it prints it: where the attribute holds a tag, it escapes the placeholder,
not the value.

## decision

the tags of a text are replaced by its kind, which the code that passes the text names: HTML, plain
text, or verbatim. a source returns text, not HTML, whether it is a built-in or a custom one.

* in HTML, every value passes through `esc_html()` before it is inserted, but one in the attribute
  `data-wp-context` (see below). `esc_html()` leaves the entities already in a value alone, so both
  forms of `cats & dogs` read alike. in the comment that delimits a block, which holds the
  attributes of the block as JSON, the result is escaped for a string of that JSON as well, as
  WordPress writes it: a backslash or a line break of a value would end the string or decode to
  markup. the title, the content and the excerpt of a post are HTML; a site names the kind of each
  other text whose tags are replaced ([0012](0012-replace-tags-in-the-texts-that-a-site-names.md)),
  and so does a plugin or a theme that passes a text to the service
  ([0013](0013-offer-the-operations-of-zminna-through-a-service.md)). in a value that is escaped so,
  `[`, `]` and the word `zminna` are written with a character reference, as KSES of WordPress writes
  a bracket: a browser shows the same characters, and code that reads the HTML again finds no
  shortcode and no tag in a value.
* in plain text, every tag shows its value as it is, for the code that outputs the text to encode it
  for where it goes: escaped for HTML there, the value would reach a reader with entities in it. the
  tags of a fallback match anywhere in the text.
* in a verbatim text, the tags stay as written.
* data is a text, or an array or a `stdClass` with strings at any depth, as JSON holds them. the
  data has a kind, and so has each value in it that a JSONPath selects with a kind of its own. a
  kind holds for every string inside its value, and the nearest of these values around a string
  gives the string its kind, so that a part of data is named at once, whatever its depth.
* a JSONPath is one of RFC 9535 that selects by names, indices and wildcards, such as
  `$[*].meta['note']`, or `$..url` for a name at any depth. a slice and a filter are unsupported.
* the data that a plugin or a theme passes to the service is HTML where the call names no kind
  ([0013](0013-offer-the-operations-of-zminna-through-a-service.md)); the data of a response of a
  route is verbatim, so that only the texts that a site names show a value (0012).
* a value that a JSONPath selects as verbatim stays as written with every string inside it, whatever
  others select there, so that a wildcard may leave a part out and a part that a visitor filled in
  stays whole at any depth.
* the strings inside an object that is no `stdClass`, and inside an array or a `stdClass` where it
  stands inside itself, are not replaced: such a value stays as it is, and is reported through
  `_doing_it_wrong()` unless its kind is verbatim. a value selected both as HTML and as plain text
  is reported as well, and the strings that take their kind from it stay as written. with an
  unsupported JSONPath or an entry that is no kind under a JSONPath, which are reported too, nothing
  of the data is replaced: the entry may have been to keep a string as written.

in HTML, a value shows only in a text sink, a part of the page where a browser reads it as text, by
the tokens that the tag processor of WordPress finds:

* in the text of an element, but not in the text of `iframe`, `noembed`, `noframes`, `script`,
  `style`, `textarea`, `title` or `xmp`;
* in a comment, where a block writes its attributes;
* in the quoted value of an attribute that holds text for a reader: `abbr`, `alt`,
  `aria-braillelabel`, `aria-brailleroledescription`, `aria-colindextext`, `aria-description`,
  `aria-label`, `aria-placeholder`, `aria-roledescription`, `aria-rowindextext`, `aria-valuetext`,
  `label`, `placeholder` or `title`, those of the HTML standard that hold text to show or to read
  out and those of WAI-ARIA whose value is a string to read out, the draft of WAI-ARIA 1.3
  included: a browser that does not know an attribute ignores it. of an attribute written twice,
  the browser reads the first. the filter `zminna_text_attributes` may narrow the list and never
  widen it;
* in a string of the attribute `data-wp-context` that the filter `zminna_interactivity_texts` names
  as one that a script shows as text, by default those in which the block Image keeps the texts of
  its lightbox before WordPress 6.7. the attribute holds JSON and the script reads the string as
  text, so the value is escaped for a string of that JSON alone.

the text sink of a tag is checked where the tag is set aside, and that of its placeholder where the
value is put back ([0002](0002-replace-tags-where-wordpress-renders-posts.md)). a tag in no text
sink stays as written, and a placeholder in none shows nothing. where nothing tells the text sinks
of an HTML text, since the tag processor does not tell where its tokens stand or PHP gives up a
search by a regular expression, no tag of the text shows a value: a tag stays as written and a
placeholder stays as it is, since the text around it could make markup without it, and a warning is
given once in a request.

## status

accepted.

## consequences

* no one who fills a value can add markup or script to a page through a tag in HTML.
* HTML in a value shows as text in HTML, and as it is in plain text.
* a shortcode or a block that renders a tag of its attributes shows its value only where it prints
  it as text.
* a value that holds markup reaches a page as markup where code prints a plain text without escaping
  it.
* a plain text that code passes to the service shows its values at once, also inside a filter that
  renders HTML, whose later callbacks then see them; a text bound for the HTML of such a filter is
  passed as HTML, so that its values reach the page after them.
* nothing tells what a string of data is for: a string that code puts into an address, a style or a
  script shows a value there, unless a JSONPath selects it, or a value around it, as verbatim. a
  kind for a whole value holds for such strings in it as well, those that code adds to it later
  included.
