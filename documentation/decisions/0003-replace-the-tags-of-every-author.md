# replace the tags of every author

## context

a tag can show any value that a source reads: a built-in source reads what WordPress shows a visitor
([0005](0005-refuse-the-values-a-built-in-source-may-not-read.md)), and a source of a plugin reads
what the plugin decides. every role that edits posts can write tags. of the default roles of
WordPress, the roles administrator, editor and author publish their own posts, while the post of a
contributor reaches visitors only once a user who may publish publishes it. plugins add roles of
their own, and a plugin may publish the text that visitors send through `wp_insert_post()`, which
checks no right to publish. text also reaches the fields of a post without a save: through SQL, as
`wp search-replace` writes it.

## decision

zminna replaces the tags of the stored title, content and excerpt of a post wherever they stand as
text, whoever wrote them and however they were stored. it changes no text that an author saves and
stores nothing. whoever publishes a post answers for its tags, as for the rest of its text.

## status

accepted.

## consequences

* a contributor sees the values of the tags of a draft in its preview, before a user who may publish
  reviews it: the values that every visitor sees, and those that the sources of plugins give.
* a plugin that publishes the text of visitors without a review shows the values of their tags to
  everyone.
* text changed through SQL or while zminna is inactive shows the values of its tags like any other.
* deleting the plugin leaves nothing of it in the database but the placeholders in texts that other
  code cached.
