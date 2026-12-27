# replace tags in the texts that a site names

## context

text that the authors of a site write lives beyond the title, the content and the excerpt of posts
([0002](0002-replace-tags-where-wordpress-renders-posts.md)): in meta and in the fields of custom
post types, which themes and plugins show through filters of their own and through the responses of
routes of the REST API, those of other plugins among them. only the site knows which of these texts
its authors write and which a visitor fills in.

WordPress reads a stored value to write it as well as to show it: when a post is updated, it copies
the meta keys registered with `revisions_enabled` into the revision through `get_post_meta()`,
whose filter `get_post_metadata` would put values into the revision, and restoring the revision
would write the values over the tags.

## decision

tags are replaced where a text is shown, never where a stored value is read. a site names the texts
through two filters, each applied once, at the end of `init`: `zminna_display_filters` for the
filters through which a text passes to be shown, by default those of 0002, each of HTML, and
`zminna_rest_texts` for the texts in the responses of the REST API, by default none. the two stand
apart, since a filter passes one text, so that two entries for it may contradict each other, while
the data of a route holds many, so that its entries add up.

* a `DisplayFilter` names a filter, the priority at which its tags are set aside and the kind of the
  text that the filter returns, HTML or plain text
  ([0006](0006-escape-a-value-by-the-kind-of-its-text.md)). a call of the filter sets the tags aside
  as placeholders at that priority and puts the values back at its end, escaped in HTML and as they
  are in a plain text. a call inside another hands its placeholders to the enclosing call, whose
  kind decides where they show and how. a call that code makes whose text goes into no page hands
  over nothing: its text goes to that code, with its values
  ([0020](0020-give-values-at-once-to-code-apart-from-the-page.md)). a hook of the public API cannot
  be a display filter, since a value is never read as a tag; a filter of an add-on can, whatever its
  name starts with. a title of `the_title` or `single_post_title` that belongs to no post keeps its
  tags.
* entries for one filter that differ in their priority or their kind leave its tags as written.
* a `RouteTexts` names a route as WordPress registers it, such as `/wp/v2/posts/(?P<id>[\d]+)`, and
  the kinds of the values in the data of its responses by JSONPath, as 0006 takes the kinds of the
  parts of data. a string outside each selected value stays as written: the code of others shapes a
  response and may add a string to it, such as an address, which then never shows a value. inside a
  selected value such a string shows one, unless a JSONPath selects it as verbatim. the tags of the
  data are replaced on `rest_request_after_callbacks`, which each dispatch that a route answers
  fires, that of `rest_do_request()` included, after the callbacks of plugins, in a copy of the
  response, and an error stays as it is. the entries of one route add up, as WordPress lets each
  plugin register fields of its own on one object.
* a request for the admin keeps the tags in all these texts (0002).
* entries that contradict each other are reported through `_doing_it_wrong()`, and so is an entry of
  another type.

## status

accepted.

## consequences

* a site answers for the texts that it names: a filter or a string that shows a field that a visitor
  fills in lets the visitor show any value that a source gives.
* the texts of a route are those of each method of the route.
* a callback that is added to one of the two filters after the end of `init` never runs. a setting
  by which a site names a text takes effect in the next request.
* the priority of a display filter of HTML stands before the callbacks that render the text, such as
  `esc_html()` at the default priority of `widget_title`: a callback before it sees the tag, and a
  callback after it sees a placeholder.
