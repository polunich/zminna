# register sources through a lazy action

## context

four sources are built in: `post`, `term`, `comment` and `user`. other values live elsewhere, such
as the pets of a store in the repository of another plugin, which a site registers as a source by
hand. a list of pets shows one status per pet, and such a repository reads many pets in one call. a
request that replaces no tag should run no code of any source.

## decision

the first time a request needs a source or a formatter, the action `zminna_register` fires once,
with a `Registry` that registers both, as WordPress builds its registry of abilities on first use
and `customize_register` registers several kinds of things through one object.

* a source needed before the end of `init` is refused with `_doing_it_wrong()`, and the text stays
  as it is; up to it plugins and the theme add their listeners, some of them in a callback of `init`
  itself.
* the registry refuses a name that is not `namespace/name`, a name already registered, and a
  registration outside the action. a name without a namespace is that of a built-in one. sources and
  formatters have names of their own: a source and a formatter may share one.
* a source reads all the argument sets of its tags in one call: it gets a lookup of the argument
  sets, each once, with the locale and the request data under the keys it named, and returns one
  result for each argument set, in the same order: a value, as text or typed, or no value with a
  reason.
* the request data are the query parameters of the request that the visitor made, such as the
  status that a visitor filters the pets by, and never those of a request that the site dispatches
  itself while it answers. a shared cache keys a response by its address, which holds the query. the
  filter `zminna_request_data` gets the parameters, and a plugin or a theme adds what it derives
  from elsewhere, such as a cookie, and then answers for the header `Vary`. the request data are
  input of whoever asks: a visitor writes the query, and the caller of a preview
  ([0015](0015-preview-a-tag-in-the-context-of-a-visitor.md)) every key. a source whose values
  belong to one person decides by the user that WordPress gives, never by a key.
* the locale is that of the page ([0018](0018-show-values-in-the-locale-of-the-page.md)),
  taken at each read of tags: a translation plugin may choose it after the first values of a
  request are read, and a mail may be built in another one through `switch_to_locale()`.
* the tags of all the texts that are replaced at once are collected, and each source is read once
  for them. each result is remembered by source, arguments, locale, request data and site, until the
  request ends or code flushes the cache of WordPress. a process that runs for long, such as one
  that indexes every post for a search, calls `wp_cache_flush_runtime()` between the parts of its
  work to free its memory and to read anew what other processes changed, and both hold for the
  values of tags as well.
* a source that throws, or returns anything else, makes the reason `source_failed` for its own
  argument sets; the other tags are replaced. so does a read of tags inside a read of the same tags,
  as a source that shows a text with its own tag would never end otherwise. a listener of the action
  that throws ends the action: what was registered until then stays, and the sources and formatters
  of the listeners after it are missing for the rest of the request.
* a plugin announces through the service
  ([0013](0013-offer-the-operations-of-zminna-through-a-service.md)) that the values of its source
  changed, with the argument sets that changed, or with `null` for every value. every result of that
  source whose arguments hold every argument of one of them is invalidated, then
  `zminna_values_changed` fires, on which a plugin or a theme drops what it cached;
  `new ArgumentSet(['id' => '10'])` stands for every value of the pet 10.

## status

accepted.

## consequences

* a request that needs no source and no formatter runs no code of those that plugins and themes
  register, and a list of a hundred pets costs one call of the source of the pets.
* a listener that is added to `zminna_register` after the action fired never runs, and nothing
  reports that its sources are missing. a registration outside the action, through a `Registry` that
  a listener kept, is refused with a notice that names the action.
