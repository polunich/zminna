# write a tag as a source and named arguments

## context

an author puts a tag into the title, the content or the excerpt of a post, and zminna replaces it
with a value stored apart, such as the status of a pet in a meta field or in the repository of
another plugin. the tag names where the value comes from and which value it is, may hold the text to
show when the value is missing ([0010](0010-give-a-tag-a-fallback.md)), and has to come as written
through what WordPress and the block editor do to text and to the attributes of blocks.

## decision

a tag is `((zminna`, then arguments of the form `name=value`, one of them `source`, and it is
closed: `/))` ends a self-closing tag, and `))` ends an opening tag, which opens a fallback that the
closing tag `((/zminna))` closes. the grammar is the one that `README.md` gives.

* every tag is closed, as every element of XML is, so that a self-closing tag and an opening tag
  never read alike.
* `source` names where the value comes from. a built-in source is one word. a source that a plugin
  or a theme registers is `namespace/name`, as WordPress names the sources of block bindings and the
  abilities that others register, so that a source that a later release adds never meets one that a
  site registered. the value of `format` has the same two forms.
* the other arguments tell the source which value, by name, in any order, each name once, so that
  every source reads its tags by one rule and may take more arguments later. `format` and the names
  that start with `format_` are kept for the formatter of the value
  ([0011](0011-format-typed-values-through-formatters.md)) and never reach the source.
* the value of any other argument is a text of one line, not empty and without a control character,
  so that a tag can name what a source reads: the name of a city, a pattern of a date, a meta key of
  another plugin. it stands without quotes, which `wptexturize` changes and an attribute of a block
  escapes. a word and `=` start an argument, so a value ends before whitespace, a word and `=`, or
  where the tag ends, and needs no mark of its end.
* a character that would mean something else in a value is written as a character reference of HTML.
  a tag reads a reference, however often its `&` is escaped, and an escape of JSON as the character,
  so that a value stays the same in the text of an element, in an attribute and in the attributes
  that a block keeps in its comment. a reference to punctuation outside ASCII, to a multiplication
  sign or to a trademark sign is refused, since WordPress writes it in place of a quote, hyphens,
  dots, `x` or `(tm)`, and nothing tells what stood there.
* the built-in sources `post`, `term`, `comment` and `user` take `id` and one of `field` or `meta`:
  `field` a field of the object, `meta` its metadata, as WordPress's own sources `core/post-data`
  and `core/post-meta` part them, so that a field and a meta key of one name stay apart.
* the name of a source or a formatter holds no `--`, which `wptexturize` turns into a dash; no
  product of two numbers such as `2x3`, whose `x` it turns into a multiplication sign; and no
  `Wordpress`, which `capital_P_dangit` rewrites and which a value holds only with a character
  reference in it. a tag of words then reads alike in text, in the attribute of a block and in a
  text that a plugin or a theme passes after those filters. the other sequences that these filters
  rewrite may stand in a value, since the tags of a post are set aside before the filters run.
* every text that starts with `((zminna`, `(( zminna`, `((/zminna` or `(( /zminna` is reserved for
  tags: a later minor release may give it more syntax, while text that does not start so never
  becomes a tag.

## status

accepted.

## consequences

* a source gets text that an author typed, and checks it before it puts it into a query, a path or
  an address.
* an author who forgets a name, as in `id=616 status`, makes the word a part of the value before it.
* a tag cannot name a meta key that is not in UTF-8 or that holds a control character, a no-break or
  a zero-width space, two spaces in a row, a space at an end or a character reference.
* a value with quotes, hyphens in a row, dots in a row or a product of numbers, typed as it is, is
  read in the places, and may stay as written in a text that code passes through `wptexturize`
  before it passes the text to the service. written with references, as the service writes a tag, it
  reads alike there.
