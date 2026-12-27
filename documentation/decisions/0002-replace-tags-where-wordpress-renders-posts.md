# replace tags where WordPress renders posts

## context

the values have to reach every page, feed and REST response that shows a post, inserted on the
server, so that caches and search engines hold them as well. text that no author of the post wrote
reaches the same filters: the text of comments that blocks render into the content, the HTML of
other sites that embeds bring, the name of a term that a menu item shows as its title. WordPress
records no author of a meta value.

## decision

zminna replaces tags in the stored title, content and excerpt of a post, on the filters that render
them: `the_content` at priority 7, and `get_the_excerpt`, `the_title`, `single_post_title`,
`list_pages` and `render_block_core/page-list` at priority 9, before everything that WordPress
renders into the text. the last two show the titles of pages that WordPress does not pass through
`the_title`: those of `wp_dropdown_pages()` and of the block Page List. these are the default
display filters, which a site may change and add to
([0012](0012-replace-tags-in-the-texts-that-a-site-names.md)).

* at that priority each tag that stands where the browser reads text is set aside as a placeholder
  ([0019](0019-sign-the-tag-into-its-placeholder.md)); at the end of the same filter each
  placeholder that still stands where the browser reads text is put back as the escaped value of
  its tag, or as nothing, and every other one as nothing
  ([0006](0006-escape-a-value-by-the-kind-of-its-text.md)). the filters in between never see a
  value, so a value is never read as a tag, a shortcode, a block or markup, and text of other
  people that they render in is never read as a tag. a tag with a fallback is set aside with its
  fallback ([0010](0010-give-a-tag-a-fallback.md)). code whose text goes into no page gets the
  values at once ([0020](0020-give-values-at-once-to-code-apart-from-the-page.md)).
* a tag has the value of the site whose text it stands in, also where a page of a network shows the
  text of another site.
* WordPress renders blocks in `the_content` and in `widget_block_content`, the filter of a block
  widget, and then runs the shortcodes of the whole text. from the first callback of these filters
  to the last one, whether they are display filters or not, the values of the posts that the text
  shows are kept out of it and put back at the end, so that no value runs as a shortcode. where such
  a filter is no display filter, the tags of its own text stay as written.
* the tags of the posts of a query, in the fields that display filters show, wait from `the_posts`
  for the first value that the request shows on their site, and are read with it, one call for each
  source. a post that nothing holds by then is passed over, and a request that shows no value reads
  no source.
* any other text, such as a comment, a term, a user or a meta value, is replaced only where a site
  names it (0012), or where a plugin or a theme passes it to the service
  ([0013](0013-offer-the-operations-of-zminna-through-a-service.md)).
* in a request for the admin every tag stays as written, so that the admin, the block editor
  included, shows the tags that authors wrote: a text that the request shows keeps its tags, and no
  value is read for it. a text that code renders there inside a display filter, a block or a
  shortcode holds its placeholders, since the code may keep it for the pages of the site, and the
  end of the outermost of these gives the tags back in their place. a request is for the admin in
  three cases:
  * the REST request whose callbacks run, such as one of a batch, is in the context `edit` for a
    user who can edit posts, whoever dispatches it: a browser, a page of the site, WP-CLI or a cron
    job. the block editor reads posts in this context, and a save answers in it;
  * it renders a page of the admin other than `admin-post.php`, which handles a form;
  * it is a request of AJAX or REST of a user who can edit posts, whose `Referer` header names a
    page of the admin of the site.

  the last two cases never hold in a cron job: `ALTERNATE_WP_CRON` runs one in a page of the admin,
  and it sends trackbacks with the content of posts. a user who can edit posts is one who can edit
  the posts of a registered post type, by the capability that the type declares, as the REST API of
  WordPress checks it before it answers in the context `edit`: `edit_posts` of posts, `edit_pages`
  of pages, `edit_theme_options` of templates, or the capability of a type of a plugin. the
  parameter `context`, which any client may send to any route, decides nothing alone. the filter
  `zminna_keeps_tags` changes the answer for a text.

## status

accepted.

## consequences

* themes, block themes, feeds and the REST API show the values on the site; the admin, the block
  editor and the REST responses in the context `edit` for a user who can edit posts show the tags,
  and so do the `raw` fields of a response.
* a plugin that reads a post in the context `view` to write it back, such as one that copies posts
  through the REST API, gets the values; it reads in the context `edit`, where WordPress gives the
  text as stored, or returns true from `zminna_keeps_tags` while it reads.
* WP-CLI or a cron job without a user gets the values in the context `edit`, where the routes of
  WordPress refuse the request.
* code that reads `post_title` or `post_content` from the post itself, and not through these
  filters, gets the tags. so does the block Latest Posts for the full content of its posts, whose
  only filter gets the text after the texts of other people and the values are in it.
* a tag in a synced pattern or a template part is shown as written: WordPress renders them without
  `the_content`.
* `the_excerpt` texturizes the values of an excerpt, since they are put back at the end of
  `get_the_excerpt`.
* a request of AJAX or REST is known to come from the admin by its `Referer` header alone. where a
  plugin filters `admin_referrer_policy` to `no-referrer`, or where the address of the site and
  that of WordPress differ in host, so that the browser sends the origin alone, such a request
  shows the values, as the link suggestions of the block editor then do; the responses in the
  context `edit` keep the tags still. a resource that a response embeds is dispatched in the
  context `embed` after the response, and keeps its tags only through the header.
* a user of a role that edits the posts of any type, templates included, sees the tags in the
  requests of AJAX and REST of the admin. a post type of a plugin that declares a capability that
  every user holds, such as `read`, makes every user one who can edit posts, so every user sees the
  text of the tags where a route of a plugin shows a post without a check of its own.
* text that a request for the admin builds for readers outside it, such as a mail, keeps the tags,
  unless its plugin returns false from `zminna_keeps_tags` while it builds it.
* a response whose text depends on the `Referer` header reaches no shared cache: WordPress sends
  headers against caching in AJAX, and in REST for a logged-in user.
* the blocks Image, for its lightbox, and Playlist copy text into the state of the Interactivity
  API, which their scripts show, and Image before WordPress 6.7 into an attribute of its figure. the
  values are put there as well, as they are in the members that the scripts show as text, and
  nothing in the others (0019).
* code that calls the callbacks of these filters one by one, outside `apply_filters()` and
  `WP_Hook`, gets the tags as written, since nothing tells the end of such a run. code that removes
  every callback of a filter while the filter runs removes the one that puts the values back, and
  the text keeps its placeholders.
* a text that a call of these filters renders inside another call, and that code keeps apart from
  the text of the enclosing call, such as in a cache, keeps its placeholders, and gets its values
  where it leaves the site (0019).
* a plugin or a theme that caches pages or responses stores the values with them; the action
  `zminna_values_changed` tells it when to drop them.
