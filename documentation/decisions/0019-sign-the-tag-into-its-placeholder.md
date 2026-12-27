# sign the tag into its placeholder

## context

while a display filter runs, a placeholder stands for each tag
([0002](0002-replace-tags-where-wordpress-renders-posts.md)). code that runs in the filter may keep
a text apart from what it returns: a shortcode that caches the title of a post, a page builder that
stores the HTML of its elements for a day, a plugin that writes the title into a mail. a placeholder
that only the request that wrote it can read leaves such a text without its values in every later
request, and nobody changes that code for zminna. this record amends 0002 and
[0012](0012-replace-tags-in-the-texts-that-a-site-names.md) for what a placeholder is and for where
its value is put in its place.

## decision

a placeholder names its tag by itself: `ZmInNa`, a signature of 11 digits, the tag and its site in a
code of letters and digits, and `Z`. no list of placeholders is kept: any request reads the tag from
the placeholder, checks the signature, and puts the value of the tag in its place.

* the key of the signature is derived from the salt `auth` of WordPress, which every site has, so
  that nothing is stored and nobody but the site writes a placeholder. the signature holds 11 digits
  of base 60 of an HMAC-SHA-512, about 65 bits: NIST SP 800-107 discourages a tag of a MAC shorter
  than 64 bits, and each further digit leaves fewer tags a placeholder of their length. what is
  signed holds, beside the code, the version of the encoding and a digest of its tables, so that a
  placeholder which another encoding wrote stands for nothing, and never for another tag.
* a placeholder holds letters and digits alone, with the tag as a code and not in its words, and one
  tag of one site gets the same placeholder in every request, so that what code makes of one, such
  as the `id` of a heading, stays the same address, and a cache keyed by the text is found again;
  that of a tag with a fallback changes where its value comes or goes.
* a placeholder is as long as the part of the text that it replaces wherever its code fits there,
  and longer by the rest of its code.
* a string that starts with `ZmInNa` and is cut, changed or signed with another key stands for
  nothing: it shows nothing where a reader sees text, and is reported once in a request. where no
  reader sees it, and in a post that code saves or a response for the admin, it stays as it is: it
  may be the author's own text.
* a string that starts with those letters in another case stands for nothing as well where it starts
  as a placeholder that the request wrote or read does, with its whole signature: code brought that
  placeholder to another case. any other such string is a word of its author and stays as written,
  since the word `zminna` starts words, addresses and names of files.
* a request remembers the placeholders that it wrote or read until code flushes the cache of
  WordPress, as it does the results of sources
  ([0004](0004-register-sources-through-a-lazy-action.md)): a placeholder is read again from
  itself.
* the values take the place of the placeholders of a text, or the tags do in a request for the
  admin, where the text leaves the site:
  * at the end of the outermost call of a display filter, of `the_content` and of
    `widget_block_content` (0002, 0012);
  * in the HTML of the outermost block or shortcode that WordPress renders outside such a call;
  * in the strings of the stores of the Interactivity API that the filter
    `zminna_interactivity_texts` names, where WordPress prints them for the scripts of blocks: a
    script shows such a string as text, and nothing tells any other from an address or from code;
  * in the subject and the message of a mail of `wp_mail()`, as HTML or as plain text by its
    content type, and in the name of its sender, never in another header, where a value could
    change who sends the mail or who gets it. a mail holds the values in a request for the admin
    as well, since its reader stands outside the admin, and its tags stay as written;
  * in the title, the content and the excerpt of a post that code saves, of a type that the admin
    or the REST API shows;
  * in the data of a response of the REST API in a request for the admin.
* for a text that leaves the site another way, the service gives the values through
  `replacePlaceholders()` ([0013](0013-offer-the-operations-of-zminna-through-a-service.md)). it
  leaves the tags of the text as written, since a rendered text may hold what a visitor wrote.

## status

accepted.

## consequences

* a text that code keeps shows the value of each tag as it is at each later view, in any request.
  a tag whose value is gone, or whose site is, shows its fallback or nothing.
* the code of a tag is the shortest for words in small letters and for a single site or the first
  site of a network; an ID in letters of both cases, a text of many capitals or signs or of several
  alphabets, and another site of a network make it longer, and such a tag may get a placeholder
  longer than itself: by a few characters for an ID or a plain address, and by dozens for a long
  value of many signs, such as a percent-encoded address. spaces inside a tag give its placeholder
  room. a callback that unserializes PHP with a tag reads its text only where the placeholder has
  the length of the tag. an opening and a closing tag that are set aside before the end of `init`,
  or in a request for the admin inside a display filter, get two placeholders, which are longer
  together than the two tags unless the opening tag is long enough to make room for the placeholder
  of the closing one.
* whoever holds a placeholder that the site wrote can write it into a text that the site renders, in
  a comment for instance: it shows the value of its tag, escaped for where it stands. a placeholder
  reaches a visitor only in a text that leaves the site where no placeholder is replaced, or in a
  text that code keeps with its letters in another case and shows in a request that meets no whole
  copy of the same placeholder.
* after the secret keys of the site change, or after an update of zminna that changes the
  encoding, a kept text shows nothing in place of its placeholders until its cache is rebuilt.
* to learn whether the message of a mail is HTML before WordPress decides it, the filter
  `wp_mail_content_type` is applied for it, at most twice for a mail whose message holds a
  placeholder or a character reference that a value brought into HTML in the request. a callback of
  that filter that removes itself at its first call no longer decides the type of such a mail.
* WordPress gives the salt only after it has included the plugins. until then no placeholder is
  written or read: a text keeps its tags as written, and a kept text its placeholders.
* a string of a response of the REST API that a site does not name keeps its placeholders in a
  request for the site, and so does a text that code writes into a file or a log, sends to another
  service or prints by itself: that code calls the service.
* the memory of a request grows with the number of its different tags until code flushes the cache
  of WordPress. a flush while a text is rendered leaves its placeholders as readable as those of an
  earlier request: a tag that is given back holds `source` first, then the arguments of the source
  and those of the formatter, each in the order of their names, and a copy in another case is not
  told from a word.
