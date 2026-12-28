# read the fields and the meta of an object as stored

## context

the built-in sources `post`, `term`, `comment` and `user` read a field or a meta value of an object
by its ID. WordPress gives the field of an object in more than one way, and not every way gives the
field alone: `get_post_field()` falls back to the meta of a post, a comment gives the fields of its
post, a user gives its meta, and the display context runs the filters of a field, among them filters
that escape for HTML.

## decision

a built-in source reads the fields that the class of the object declares, as stored, and the meta
of `get_metadata()`. on a site of several locales the object may be the translation of the one
that the tag names, and a stored text that holds its translations gives one of them
([0021](0021-show-the-words-of-a-value-in-the-locale-of-the-page.md)).

* an argument set is `id`, digits without a leading zero, and one of `field` or `meta`, a name; any
  other argument set gives `arguments_invalid`.
* a source finds the object first, then decides whether it reads the name
  ([0005](0005-refuse-the-values-a-built-in-source-may-not-read.md)), then reads the value, so that
  the reason tells nothing of a value that a tag may not read.
* `field` reads a field in the context `raw`: a public property of `WP_Post`, `WP_Term` or
  `WP_Comment` but `filter`, which names the context of the object, or a column of the row of a
  user. no other name is a field.
* `meta` reads the first value of `get_metadata()`, a registered default included; no value gives
  `value_not_found`.
* a scalar becomes text as PHP converts it to a string, the form in which WordPress returns stored
  meta; `null` gives `value_not_found`.
* a source loads the objects of its lookup, with their meta, into the object cache at once, and
  what decides whether a visitor sees them: the posts of comments and the parents of attachments,
  and the number of the published posts of each user.
* the built-in sources announce a change
  ([0013](0013-offer-the-operations-of-zminna-through-a-service.md)) after WordPress changes a meta
  key, with the argument set of the key, and after it cleans the cache of an object, with the
  argument set of every value of the object, as a change of its status shows or hides its meta.
  while an import suspends that cleaning, the actions around the change of a post or a term name it
  instead, and the children of a post that WordPress deletes, and the posts of a user whom it
  deletes or removes from a site, are read before they take another parent or author. what an update
  changed is read from the database, before the update and after it, since the actions of an update
  give the post as the cache holds it. where the database fails at a read that would tell which
  objects a change reached, every value of each source that it may have reached is announced, since
  a value that is announced without need is only read again, and one that is not stays wrong in
  every cache.

## status

accepted.

## consequences

* `field` and `meta` never give each other's values, and the four sources read by one rule.
* a value does not depend on whether the object cache holds its object.
* a list of a hundred posts costs a query for the posts and one for their meta; a list of users
  costs one more for their posts, a list of comments one more for their posts, and a list of
  attachments one more for their parents.
* a field reads without the filters through which plugins change it for display, and is escaped
  once.
* a meta key deleted from every object invalidates every result of the source.
