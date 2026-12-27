# refuse the values a built-in source may not read

## context

the built-in sources `post`, `term`, `comment` and `user` read a field or a meta key of an object by
its ID, and WordPress hands any of them to any code without a check of a capability. every role that
edits posts can write tags, the preview of a draft shows them to an author who may not publish, and
a plugin may publish the text of visitors unchecked
([0003](0003-replace-the-tags-of-every-author.md)). other plugins keep the data of people in meta,
such as the phone of a customer. a value must not depend on who reads the page, or a cache of pages
keyed by their address serves the values of one reader to another.

## decision

a built-in source reads by default only what WordPress shows a visitor who is not logged in, as its
REST API shows it in the context `view`; the check is on the object and the name, never on the
reader.

* the object: a post that `is_post_publicly_viewable()` accepts, an attachment by the status of its
  parent; a term of a taxonomy that `is_taxonomy_viewable()` accepts; an approved comment of such a
  post without a password, since whether a visitor entered the password is a cookie of the visitor,
  and no note of the block editor nor a reaction to one, which the REST API shows only to users who
  can edit the post; a user with a published post of a type that the REST API shows.
* the field: the fields of the schemas of the REST API in the context `view`, by the features of the
  post type and the hierarchy of the type or the taxonomy. `post`, `page` and `attachment` have the
  features that the REST API gives them, whatever they declare. the content of a post is not read:
  WordPress shows it through blocks and shortcodes, which may depend on the reader, and its raw form
  holds the markup of blocks. the excerpt of a post with a password is not read.
* the meta: a key registered with `show_in_rest` for the type of the object or its subtype whose
  stored value the REST API gives a visitor: its schema does not leave `view` out of its `context`,
  it has no `prepare_callback`, which may hide a part of the value, and the post type has the
  feature `custom-fields`. and a key that WordPress does not register, but whose stored value the
  REST API shows as a field of its own: the biographical info of a user, the alternative text of an
  attachment, the template of a post, and the featured image of a post whose type has the feature
  `thumbnail`.
* the filter `zminna_is_object_value_readable` gets the default decision with the source, the
  object, the argument, `field` or `meta`, and the name, and returns the decision of the site: it
  may open a value or refuse one, by the object and the name alone, as the default does.
* the sensitive fields of WordPress stay refused after the filter, for `field` and for `meta` alike
  and in every case of their letters, so that a filter that opens everything opens no password:
  `user`: `user_login`, `user_pass`, `user_email` and `user_activation_key`; `post`:
  `post_password`; `comment`: `comment_author_email`, `comment_author_IP` and `comment_agent`.
* a value that is an array or an object is refused: it cannot stand in text, and WordPress keeps
  secrets such as the tokens of sessions and the application passwords of a user as arrays of meta.
  a refused value gives the reason `value_refused`.
* a change of a post announces the objects whose visibility follows it: its approved comments, the
  authors that it has while it is published, and its attachments, which take its status. a change of
  the status or the parent of an attachment announces its approved comments and its own attachments,
  and a change of its password its approved comments. the changes that WordPress makes through SQL,
  without an action of an update, count as well: posts that pass to another author as their author
  is deleted or leaves the site, a type that `set_post_type()` writes, media that the media library
  attaches or detaches, and media that XML-RPC attaches. while the cleaning of the caches is
  suspended, the type and the media of the media library are not announced.

## status

accepted.

## consequences

* a tag shows no value that a visitor does not see through WordPress, whoever wrote it and whoever
  reads the page.
* a site shows the data of another plugin only by opening its keys through the filter, or by
  registering them for the REST API.
* a plugin that needs a sensitive field of WordPress in text writes a source of its own.
