# give a tag a fallback

## context

a value may be missing: its object is gone, its field is empty, its source failed. an author shows
text of their own in its place, with formatting and with other tags, such as `Unknown` in place of
the name of a pet. the text of a post passes through the block editor, which writes the attributes
of a block as JSON in a comment, and through filters that wrap its lines in paragraphs. this record
amends [0002](0002-replace-tags-where-wordpress-renders-posts.md) for the tags with a fallback.

## decision

an opening tag, which ends in `))`, opens a fallback, and the closing tag `((/zminna))` closes it:
`((zminna source=petstore/pet id=1 field=name))Unknown((/zminna))`.

* the fallback shows when the tag has no value or its value is empty; otherwise the value shows in
  place of the tag and its fallback together.
* the fallback is text of the kind of the text around it, as the author wrote it, with its
  formatting and its tags, which are replaced where it shows; it is not escaped.
* an opening and a closing tag match only when they stand in one text sink
  ([0006](0006-escape-a-value-by-the-kind-of-its-text.md)): in HTML, the text of one element up to a
  comment or a stray end tag directly in it, one comment, or the value of one attribute that shows a
  value; a plain text is one as a whole. a closing tag matches the nearest opening tag before it in
  its text sink that is not yet closed; in the comment that delimits a block, only without `"`
  between them, which ends a string of its JSON.
* a tag without a matching one stays as written, and so do all of them before the end of `init`,
  when no source may be read ([0004](0004-register-sources-through-a-lazy-action.md)).
* the tag of a fallback is read where the text is set aside, at the priority of 0002, and the
  fallback is set aside with it when the value hides it, so that the tags of a hidden fallback are
  never set aside, shown or reported; they may be read with the other tags of the text. in a text
  that a request for the admin renders inside a display filter, both tags are set aside, and the
  fallback is decided where values are put in their place.

## status

accepted.

## consequences

* `((zminna ...))((/zminna))`, an empty fallback, shows nothing in place of a missing value, as a
  self-closing tag does.
* a fallback in HTML cannot span elements, such as the paragraphs and blocks of the block editor, or
  attributes: its tags stand in different text sinks and stay as written. in text that `wpautop`
  wraps in paragraphs later, as the classic editor stores it, a fallback may hold a blank line.
* a tag written without its `/` before a closing tag in the same text sink is an opening tag: it
  opens a fallback that ends at that closing tag, as an element of XML without its end-tag would
  take the text up to an end-tag of its name. with another opening tag between them, the closing tag
  matches that one, and the first stays as written.
* `zminna_tag_unresolved` fires for a tag with a fallback where the fallback is decided, and for a
  self-closing tag where its value is put back.
* an author of a fallback in a post writes HTML: `<` and `&` stand for markup and entities, as
  anywhere in a post.
