# offer the operations of zminna through a service

## context

plugins and themes need operations of zminna: to replace the tags of a text that they show outside
the display filters ([0012](0012-replace-tags-in-the-texts-that-a-site-names.md)) or of the data
that they return, and to announce that the values of a source changed
([0004](0004-register-sources-through-a-lazy-action.md)). a caller holds its texts in whatever its
code works with: a string, an array of the fields of a record, an object that it encodes as JSON. a
filter that a caller applies returns its value as it is when zminna is not active, so the caller
cannot tell a text without tags from a text that nothing replaced; it passes values of any type and
names no operation that a wrong use could be reported for. an action that a source fires is heard in
the order of the priorities of its listeners, and in the order they were added within one priority,
so a listener that runs before the remembered values are invalidated reads them.

## decision

the operations for plugins and themes are the methods of the interface `Polunich\Zminna\Zminna`; the
points where a site, a plugin or a theme is asked, as for its sources or its texts, stay hooks.

* the function `zminna()` returns the service. it exists only while zminna is active, so a caller
  checks for it with `function_exists( 'zminna' )` where it calls it, on `plugins_loaded` or later,
  since WordPress may include another plugin before zminna. the main file of the plugin includes the
  file that declares it once it knows that it is the first active copy of the plugin, since a second
  declaration ends the request with a fatal error, and not through the autoloader of the package,
  which Composer includes in the autoloader of a site that installs plugins as packages, active or
  not.
* the service shares its objects with the callbacks of the hooks, so a change that it announces
  reaches the results that they remember.
* `replace()` replaces the tags of the data that it is given, a text or every string of an array or
  a `stdClass` at any depth, each as its kind asks
  ([0006](0006-escape-a-value-by-the-kind-of-its-text.md)). the data is all that a call must name.
  its kind is HTML where the call names none, since a value escaped for HTML makes no markup
  wherever the string is printed; a call names another kind for the data, and for the values that a
  JSONPath selects, where it needs one. a text of HTML replaced inside a call of a display filter
  hands its placeholders to that call, as a call inside it does.
* the service reads no string as a JSON document: a value put into the text of a document could
  end a string of it or add a member to it, so a caller passes the document decoded.
* `replacePlaceholders()` puts the values at once in place of the placeholders of data whose texts
  WordPress has rendered, and takes the data and the kinds as `replace()` does, for a text that
  leaves the site where no placeholder is replaced
  ([0019](0019-sign-the-tag-into-its-placeholder.md)). it leaves the tags of the text as written,
  and in a request for the admin it gives each tag back in place of its placeholder.
* `announceChange()` invalidates the results of the change, then fires `zminna_values_changed` with
  the source and its argument sets, objects of `ArgumentSet`, or `null` for every value of the
  source; every listener reads the new values, whatever its priority. the built-in sources announce
  their changes the same way ([0009](0009-read-the-fields-and-the-meta-of-an-object-as-stored.md)).
  identical argument sets are announced once, and an empty list announces nothing.
* `tagText()` gives the text of a tag made of its parts: the name of its source, its arguments, its
  formatter with its arguments, and whether it opens a fallback. it takes them as a `Tag` gives them
  ([0016](0016-find-the-tags-of-a-text-for-an-editor.md)), so that an editor writes a found tag
  again with one part changed. it writes as a character reference each character that would mean
  something else in a value ([0001](0001-write-a-tag-as-a-source-and-named-arguments.md)), so that
  no caller repeats the grammar of a tag. it reads no source: the preview of a tag tells whether it
  has a value ([0015](0015-preview-a-tag-in-the-context-of-a-visitor.md)).
* a use case gathers the wrong uses that it finds in what it is given, and the service reports
  each through `_doing_it_wrong()` for the method of `Zminna` that was called. a change with a
  wrong name or a wrong entry is not announced, and a tag with a wrong part is not written; data
  is replaced apart from a string or a value that is wrong, and not at all where an entry of its
  text kinds is wrong (0006).
* no other code implements `Zminna`.

## status

accepted.

## consequences

* a minor release may add methods to `Zminna`
  ([0008](0008-grow-the-public-api-in-minor-releases.md)), so a test double of it comes from a
  mocking library, which implements every method, and never from a class that implements it by
  hand.
* a caller answers for the data that it passes: a tag in a part that a visitor filled in shows its
  value, unless the call gives that part the kind verbatim or leaves it out.
* a plugin never fires `zminna_values_changed`; it listens to it.
