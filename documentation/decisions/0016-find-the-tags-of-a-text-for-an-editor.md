# find the tags of a text for an editor

## context

a page keeps as written a text that starts as a tag and breaks its grammar
([0001](0001-write-a-tag-as-a-source-and-named-arguments.md)), an opening or a closing tag without a
matching one ([0010](0010-give-a-tag-a-fallback.md)), and a tag of HTML where a browser reads no
value as text ([0006](0006-escape-a-value-by-the-kind-of-its-text.md)); an author sees each only on
the site. a tool of an editor marks such a text where it stands, by its bounds, and counts them in
the units of its language: JavaScript counts a string in code units of UTF-16, where PHP counts
bytes. the Language Server Protocol 3.17, through which editors mark ranges of a text, names three
encodings of positions, `utf-8`, `utf-16` and `utf-32`, and makes `utf-16` the one that every server
supports, to stay compatible with its earlier versions.

## decision

`findTags()` of the service ([0013](0013-offer-the-operations-of-zminna-through-a-service.md)) finds
the tags of a text as a page treats them, and reads no source.

* it takes the text, its kind and a `PositionEncoding`: `utf-8` counts bytes, `utf-16` code units
  and `utf-32` code points, as the encodings of the Language Server Protocol. the caller names
  one; none is the default, since a wrong one gives wrong bounds in a text outside ASCII and no
  error.
* it gives a `Finding` for each tag in the order of the text: a self-closing, an opening or a
  closing tag, or a text that starts as one and is none, with its `Defect`. a finding holds its
  start and its end, past the last unit of a tag as the end of a range of the protocol, or where the
  defect stands; the `Tag` that it reads; the index of the finding of its matching tag; and the
  reason that a page keeps it as written: `verbatim` in a text of that kind, `no_text_sink` in HTML
  where a browser reads no value as text, `no_matching_tag` for an opening or a closing tag without
  the other.
* it runs the scanner, the search of the parts of HTML that show a value and the matching of the
  opening and closing tags that a page runs, so it gives what a page does with a text of the same
  kind.
* the bounds of a text of HTML count in the string as written, with its entities. a tool that
  holds a parsed document, in which an entity is one character, passes the text of each node and
  the value of each attribute that `textAttributes()` lists as `TextKind::PlainText`, and the
  value of any other attribute as `TextKind::Verbatim`.
* `textAttributes()` lists the attributes that show a value, as the site narrowed them. it and
  `findTags()` of HTML are wrong uses before the end of `init`, since a plugin or the theme may
  narrow the attributes up to its end, and the attributes are kept only from their first read after
  `init`.

## status

accepted.

## consequences

* a tool marks a tag that a page keeps, and a text that breaks the grammar, where it stands and with
  its reason, before a visitor sees it.
* a tag that inline formatting splits stands in two text nodes and is a tag in neither, as on a
  page, where markup inside a tag breaks its grammar: the node with its start gives a defect.
* a later release may read as a tag a text that this one finds as a defect
  ([0008](0008-grow-the-public-api-in-minor-releases.md)), and `Defect`, `FindingKind`,
  `KeptReason` and `PositionEncoding` may gain cases.
