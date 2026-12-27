# declare the public API

## context

sites store tags in their posts and show what the built-in sources give for them, plugins register
sources and listen to hooks, and themes pass text to the service: a change to any of these breaks
them. Semantic Versioning asks a project to declare its public API, in the code or in its
documentation, precisely and comprehensively. the rest of the code has to stay free to change in any
release.

## decision

releases of zminna follow Semantic Versioning 2.0.0. the public API is:

* the tags: their form and grammar, the fallback, the built-in sources and formatters with their
  parameters, the names without a namespace, which are kept for the built-in ones, and the starts
  that [0001](0001-write-a-tag-as-a-source-and-named-arguments.md) keeps for tags, as `README.md`
  describes them;
* the hooks that the table of `README.md` lists, with their arguments;
* the function `zminna()`
  ([0013](0013-offer-the-operations-of-zminna-through-a-service.md)) and the PHP elements that
  carry `@api` under `Polunich\Zminna\`, with the names of the parameters of their methods,
  since PHP lets a caller name them;
* the routes under `zminna/v1` ([0017](0017-offer-the-operations-of-zminna-over-a-rest-api.md)) as
  `documentation/openapi.json` declares them, their permissions as `README.md` gives them, and the
  codes of their errors;
* what the decision records say these do, but of
  [0009](0009-read-the-fields-and-the-meta-of-an-object-as-stored.md) only what an argument set of a
  built-in source gives, a value or a reason, and after which changes the built-in sources announce
  a change.

every other class, interface and enumeration of `source/` carries `@internal`, and no element
carries both. a public method of a class with `@api` is public API, and its constructor only where
the constructor carries `@api` as well. a member that carries `@internal` is not public API, and a
class with `@internal` has no member that is. no public member names a class of `source/` that is
not public. how a built-in source loads its objects is not public. a release may add to the names
that [0005](0005-refuse-the-values-a-built-in-source-may-not-read.md) refuses when WordPress stores
a sensitive value under a new name.

## status

accepted.

## consequences

* each element of the code says itself whether it is public, and rules of PHPStan in
  `tools/PublicApi/` check the markers and the types that a public member names.
* the registry, the scanner and the replacement can change their shape in a minor release.
* a minor release keeps what `field` and `meta` give for each argument set that gives a value or a
  reason in 1.0.0, except where [0008](0008-grow-the-public-api-in-minor-releases.md) lets an
  argument set that gives `arguments_invalid` become valid, and where the release refuses a name
  under which WordPress stores a new sensitive value.
* a plugin or a theme that drops its cache on `zminna_values_changed` drops it after every change
  that 0009 names.
* `tests/Unit/PublicApiTest.php` lists the elements that carry `@api`, the functions, the hooks and
  the values of the enumerations, and compares the lists with the code, and the hooks with the table
  of `README.md`, both ways.
