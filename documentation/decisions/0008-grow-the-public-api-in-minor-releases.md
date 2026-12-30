# grow the public API in minor releases

## context

the domain reaches past the public API of 1.0.0 ([0007](0007-declare-the-public-api.md)): more kinds
of typed values and formatters, tags in URLs, in more texts and outside posts, an editor's interface
that inserts tags, values that are markup, values kept for a given time, more built-in sources, more
translation plugins. each has to arrive in a minor release, without breaking a site, a plugin or a
theme. an interface that others implement can gain neither a method nor a parameter without breaking
them, while a final class can gain both.

## decision

the public API grows through parameter objects and optional interfaces.

* `Source` keeps its three methods, `Formatter` its four, and `Describable` and `Searchable` their
  one ([0014](0014-describe-sources-and-search-them-for-suggestions.md)) in every 1.x release. a
  later capability is an interface of its own, which a source or a formatter implements beside its
  own, and which is found with `instanceof`.
* `results()` takes one `Lookup`, which the source does not build. a later release gives a source
  more through new methods of `Lookup` and `Context`, for what holds for the whole call, and of
  `ArgumentSet`, for what holds for one tag, such as the post it stands in, its place or the context
  it is escaped for.
* `ArgumentSet`, `Lookup`, `Context`, `Result`, `Registry`, `Decimal`, `Money`, `Formatting`,
  `Description`, `Parameter`, `Choice`, `ParameterSet`, `Search`, `RegisteredSource`,
  `RegisteredFormatter`, `Tag`, `Finding`, `DisplayFilter`, `RouteTexts`, `Locale`, `PageLocale`
  and `SiteLocale` are final. a later release may add methods and named constructors to them, and
  parameters with a default value to their methods.
* `Reason`, `RoundingMode`, `TextKind`, `Defect`, `FindingKind`, `KeptReason`, `PositionEncoding`
  and `IdentifierStandard` may gain cases, so code that matches one has a `default` arm
  ([0016](0016-find-the-tags-of-a-text-for-an-editor.md)).
* `Zminna`, which no other code implements, may gain methods and parameters with a default value
  ([0013](0013-offer-the-operations-of-zminna-through-a-service.md)).
* a hook may gain arguments after its last one, since WordPress passes a callback only as many
  arguments as it accepts; new hooks may come in any minor release.
* a text that starts as [0001](0001-write-a-tag-as-a-source-and-named-arguments.md) keeps for tags
  and is not a tag may become one, and an argument set that a built-in source answers with
  `arguments_invalid`, such as one with an argument more, may become valid. built-in sources may be
  added under names without a namespace.
* an integration with another translation plugin may be added to the eight of
  [0018](0018-show-values-in-the-locale-of-the-page.md). a site where one of the eight answers
  keeps its answer, and the filters `zminna_page_locale` and `zminna_locales` still decide last.
* the tags of a text beyond those of [0002](0002-replace-tags-where-wordpress-renders-posts.md) are
  replaced only where a site names it ([0012](0012-replace-tags-in-the-texts-that-a-site-names.md)):
  a site may hold text there, such as comments, that no user who may publish reviewed. a later
  release that replaces the tags of another kind of text brings a hook of its own for it.
* every value stays escaped in HTML by default; a later release may let a source give markup that
  a site trusts.

## status

accepted.

## consequences

* a plugin written against 1.0.0 works with every 1.x release.
* a source shows a new capability only by implementing another interface, which is checked at run
  time.
* `tests/Unit/PublicApiTest.php` fails when one of these classes is not final, and when `Source`,
  `Formatter`, `Describable` or `Searchable` has other methods than its own.
