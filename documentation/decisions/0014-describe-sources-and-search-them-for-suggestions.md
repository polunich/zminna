# describe sources and search them for suggestions

## context

an author types a tag by hand and learns of a mistake only on the site. a tool of an editor, such as
a panel of the block editor, can offer the sources, the arguments that each takes and the values of
an argument, but only a source knows its arguments and its values: the grammar of a tag
([0001](0001-write-a-tag-as-a-source-and-named-arguments.md)) tells neither, and a value such as the
ID of a pet is one of thousands that the source holds. a source whose tags no tool offers needs none
of this.

## decision

a source tells an editor what its tags take through two interfaces that it may implement beside
`Source`, and which are found with `instanceof`
([0008](0008-grow-the-public-api-in-minor-releases.md)).

* `Describable`: `description()` gives a `Description`: a label; the parameters, each with a label
  and, where the source accepts a closed list of values, its choices; and the parameter sets, each
  the parameters that a tag gives together, the required and the optional ones. a formatter
  describes its parameters with the same types, and always
  ([0011](0011-format-typed-values-through-formatters.md)).
* `Searchable`: `suggestions()` gives the values of one parameter that match a search text, each a
  `Choice` with its label, such as the pets whose names hold "dog", with their IDs. a `Search`
  holds the parameter, the text and the count, from 1 to 100 and 10 by default, as the REST API of
  WordPress pages a collection. it holds no request data: a suggestion is a value that a tag stores,
  the same for every visitor.
* a source gives its labels through the translations of its own plugin or theme; no language is set
  for them.
* the service lists the sources, each with its description, the keys of its request data and whether
  it searches, and the formatters with their descriptions, and gives the suggestions of a source
  ([0013](0013-offer-the-operations-of-zminna-through-a-service.md)). a source whose description
  throws, or describes a parameter of a reserved name, is listed without it. a source
  whose keys fail, and a formatter whose types or description fail, are left out, since their tags
  show no value.
* a search that throws, or gives anything but choices, at most the count of them, gives no
  suggestions and is reported as a failing source is.
* the built-in sources describe `id`, `field` and `meta`, and two parameter sets, `id` with `field`
  and `id` with `meta`. they list no values: the fields and the meta keys that they read depend on
  the object and on the rules of [0005](0005-refuse-the-values-a-built-in-source-may-not-read.md),
  and the preview of a tag ([0015](0015-preview-a-tag-in-the-context-of-a-visitor.md)) confirms
  them.

## status

accepted.

## consequences

* an editor offers the arguments of a tag from the description of its source, finds a value among
  thousands by a part of its label, and takes the text of the tag from the service
  ([0013](0013-offer-the-operations-of-zminna-through-a-service.md)).
* a source that implements neither interface shows its values all the same, and is listed without a
  description and without suggestions.
