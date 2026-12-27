# offer the operations of zminna over a REST API

## context

the service ([0013](0013-offer-the-operations-of-zminna-through-a-service.md)) is PHP, while the
tools of an editor run as scripts in the browser and reach the site only over HTTP, and so does an
outside system that changes the values of a source, such as the one through which a store sells its
pets. an application password authenticates a request as its user with every capability of that
user, and WordPress offers application passwords only over HTTPS or in a local environment. the
library `polunich/wp-jsonapi` serves JSON:API 1.1 on the REST API of WordPress, with endpoints,
permissions and an OpenAPI 3.1.2 contract built from one declaration. two plugins that bundle two
versions of it share the classes of the one that loads first, unless each prefixes its namespace.

## decision

`RestApi` declares one route under `zminna/v1` for each method of the service, on
`polunich/wp-jsonapi`, and the composition root registers it over the objects that the service
uses, so that a route and its method run the same use case.

* each route is an endpoint that takes and gives a document of top-level `meta`. the input and the
  result of an operation are no resource, which JSON:API identifies by a type and an id, while the
  primary data of a document are resources, their identifiers or null; `meta` is the top-level
  member that holds them. a source is no resource either, since its name holds a `/`, which a
  segment of a route of the library never matches. a `GET` route takes a small input in the query; a
  route that takes a text or data, and the announcement, take it by `POST`. the members are
  camel-cased, as JSON:API recommends.
* one thing has one name in a tag, on the service and on its routes, such as `source`, the name of a
  source, so that whoever knows it from one of them knows it on the others. JSON:API keeps the names
  of a-z alone for the query parameters that it may define, but not for the members inside a query
  parameter, so a `GET` route takes its whole input as the members of one, `operationInput`.
* the announcement checks the capability `zminna_announce_changes`, which no role holds, so that an
  outside system logs in as a user of a role with this capability alone. every other route lets
  through a user who can edit posts, as `zminna_keeps_tags` defines one.
* a wrong use that the service reports is refused with an error object of its own code, the message
  of the service as its detail and the input that caused it as its source: 400 for a query
  parameter, 422 for a member of the body, and 500 for a call before the end of `init`. an input
  outside the schema of its route never reaches the service, and is refused with a code and a
  message of the library.
* `documentation/openapi.json` is the contract of the routes, which `composer openapi` writes from
  the declaration and `composer openapi:check` compares with it.
* the routes grow as the classes that [0008](0008-grow-the-public-api-in-minor-releases.md) lets
  grow: a minor release may add a route, an input with a default, a member of a result, a value of
  an enumeration and a code of an error, so a client ignores a member and a code that it does not
  know.
* the package of the plugin ships the library, `psr/container` and `psr/log` under a prefix of its
  own.

## status

accepted.

## consequences

* a tool of an editor reads the sources, the suggestions and the tags of a text with what the page
  does with them, and gets the text of a tag to insert, and an outside system announces changed
  values, without code of its own on the site.
* a script of the admin calls the routes with `apiFetch()` of WordPress, whose query parameter
  `_locale=user` the library lets through, so WordPress translates a response in the locale of the
  user. the script sends the document of a `POST` route in the media type of JSON:API, which the
  `data` of `apiFetch()` does not.
