# zminna

a WordPress plugin that replaces tags in the text of posts with values stored elsewhere: a field or
a meta value of a post, a term, a comment or a user, or a value that another plugin or a theme
serves.

```text
status: ((zminna source=post id=616 meta=status /))
```

requires PHP 8.3 or later and WordPress 6.5 or later. released under the GPL, version 2 or later.

## tags

a tag is `((zminna`, its arguments and `/))`. each argument is a name, `=` and a value, in any
order, each name once. the argument `source` names where the value comes from, and the others tell
the source which value:

* `((zminna source=post id=616 field=post_title /))`: the field `post_title` of the post 616.
* `((zminna source=post id=616 meta=status /))`: the meta key `status` of the post 616.
* `((zminna source=petstore/pet id=10 field=name /))`: the arguments `id=10` and `field=name` of
  the source `petstore/pet`, which a plugin registers.

beside `source`, two kinds of argument never reach the source: `format` names the formatter that
turns the value into text, and an argument whose name starts with `format_` goes to that formatter,
under its name without the prefix (see [formatters](#formatters)):

```text
price: ((zminna source=post id=616 meta=price format=number format_decimals=2 /))
```

### grammar

* a name is lowercase letters, digits and `_`, and starts with a letter. what follows `format_` in a
  name is a name itself.
* a value is a text of one line in UTF-8, without quotes around it: `format_pattern=j F Y, H:i`. it
  is not empty and holds no tab or other control character. it ends where the tag ends, or where the
  next argument starts: at a space, a word and `=`. the spaces around it are no part of it, and
  several in a row count as one.
* the value of `source` and of `format` is a word of letters `A-Z` and `a-z`, digits, `_` and `-`,
  and is `namespace/name` for a source or a formatter that a plugin registers. it holds no `--`, no
  `Wordpress` and no product of numbers such as `2x3`, since WordPress rewrites them in some places
  and not in others.
* one space or more stands after `zminna` and between the arguments, and may stand before the end.
  no-break and zero-width spaces count too, a tab does not. one plain space may stand after `((`,
  and in a closing tag before `))` as well.

a few characters mean more than text where they stand in a value. there each is written as a
character reference of HTML, which is read as the character:

| in a value | written as |
| --- | --- |
| `=` after a space and a word, which would start an argument | `&#061;` |
| `(` right after another one, and `(` or `)` without its pair | `&#040;`, `&#041;` |
| `[` and `]`, which make a shortcode | `&#091;`, `&#093;` |
| `<` before a letter, `/`, `!` or `?`, which starts markup | `&#060;` |
| `\` before `\`, a quote, `/` or a code such as `u0041`, and in a block attribute | `&#092;` |
| `/` right before `))` | `&#047;` |
| `&` before the name of a character in HTML, as in `&copy=2` | `&#038;` |
| the word `Wordpress`, which WordPress respells | `Word&#112;ress` |

so `((zminna source=shop/price label=price a&#061;5 /))` gives the source the value `price a=5`. in
an editor that shows the post as a page an author types the reference as it is, and the editor saves
its `&` as `&amp;`. code that writes the HTML of a post writes `&amp;#061;` as well, since such an
editor turns `&#061;` into `=` when it saves the post; `tagText()` of the [service](#service) writes
a tag so. both forms are read as the character, so no value holds the text of a whole reference,
such as `&copy;`.

a tag with a reference to punctuation outside ASCII, such as `&#8211;`, to a multiplication sign or
to a trademark sign stays as written: WordPress puts such references in place of quotes, hyphens,
dots, `x` and `(tm)`, and the character itself needs none.

a tag that breaks a rule stays as written. every text that starts with `((zminna`, `(( zminna`,
`((/zminna` or `(( /zminna` is kept for tags: a later minor release may read as a tag what this one
leaves as text.

### fallback

a tag that ends in `))` instead of `/))` is an opening tag. the text between it and the closing tag
`((/zminna))` is its fallback, which shows when the tag has no value or an empty one. otherwise the
value shows in place of the tag and its fallback together.

```text
name: ((zminna source=petstore/pet id=10 field=name))<em>unknown</em>((/zminna))
```

the fallback keeps its formatting, and the tags in it show their values. the opening and the closing
tag must stand in the same text: that of one element, which a comment or a stray end tag directly in
the element ends; the value of one attribute; one comment; or one string of the attributes that a
block keeps in its comment. a blank line that `wpautop` turns into paragraphs later, as in the
classic editor, does not part them.

a closing tag matches the nearest opening tag before it in the same text that is not yet closed. an
opening or a closing tag without a matching tag stays as written. so a tag that an author leaves
without its `/` takes the text up to the closing tag that follows as its fallback, unless another
opening tag stands between them.

### built-in sources

the four built-in sources `post`, `term`, `comment` and `user` take `id` and one of `field`, a field
of the object, or `meta`, its metadata. by default they read what WordPress shows a visitor who is
not logged in, as its REST API shows it in the context `view`:

* the objects: a post that `is_post_publicly_viewable()` accepts, an attachment by the status of its
  parent; a term of a taxonomy that `is_taxonomy_viewable()` accepts; an approved comment of such a
  post without a password, other than the notes of the block editor and the reactions to them; and a
  user with a published post of a type that the REST API shows;
* the fields: those of the REST API, such as the title, the excerpt, the slug and the dates of a
  post, by the features of its type; the name, the slug and the description of a term; the name of
  the author, the address of their website and the text of a comment; and `display_name`, `user_url`
  and `user_nicename` of a user. not the content of a post, which WordPress shows through blocks and
  shortcodes, and not the excerpt of a post with a password;
* the meta: the keys registered with `show_in_rest` for the type of the object or its subtype. not a
  key whose schema leaves `view` out of its `context`, not a key with a `prepare_callback`, which
  may change the stored value, and no key of a post type without the feature `custom-fields`;
* the meta that no one registers and the REST API shows as fields of their own: `description` of a
  user, the biographical info; `_wp_attachment_image_alt` of an attachment, the alternative text;
  `_thumbnail_id` of a post, the ID of the featured image, where its type has the feature
  `thumbnail`; and `_wp_page_template` of a post, the file of its template.

the features of `post`, `page` and `attachment` are those that the REST API gives these types,
whatever they declare, `custom-fields` and `thumbnail` among them. the filter
`zminna_is_object_value_readable` changes the decision for a site. whatever it returns, each source
refuses its sensitive names, for `field` and for `meta` and in every case of their letters: `user`
refuses `user_login`, `user_pass`, `user_email` and `user_activation_key`; `post` refuses
`post_password`; and `comment` refuses `comment_author_email`, `comment_author_IP` and
`comment_agent`. every source refuses a value that is an array or an object too. the decision rests
on the object and the name, never on the reader.

where a translation plugin gives each locale a post or a term of its own, the `id` stands for the
object and its translations: a tag with the ID of an English post shows the title of the German one
on a German page, and the same tag works in both. it shows the object of its `id` where that has no
translation to the locale of the page, and where the translation has no value to show: it is not
public, such as a draft, or has no such field or meta key. an empty text is a value (see
[locales](#locales)). where the database fails to tell the translations, the tag shows the object of
its `id`, and the failure is reported once in a request through `wp_trigger_error()`.

### where a value shows

zminna replaces the tags in the title, the content and the excerpt of posts where WordPress passes
them through a filter to show them on the site: in themes, feeds, the blocks of a page and the
responses of the REST API. text that is printed without these filters shows its tags as written,
such as a synced pattern, a template part or the block Latest Posts with the full content of its
posts. the admin, the block editor included, shows the tags as written too. a plugin or a theme adds
the filters that show other texts (see [display filters](#display-filters)) and names the texts in
the responses of a route (see [texts of the REST API](#texts-of-the-rest-api)).

a value shows only where a browser reads it as text:

* escaped as HTML, in the text of an element, in a comment, and in the quoted value of `alt`,
  `title`, `placeholder`, `label`, `abbr`, `aria-label`, `aria-description`, `aria-placeholder`,
  `aria-roledescription`, `aria-valuetext`, `aria-braillelabel`, `aria-brailleroledescription`,
  `aria-colindextext` and `aria-rowindextext`, which the filter `zminna_text_attributes` may narrow;
* as it is, in the texts that blocks keep for their scripts and that the filter
  `zminna_interactivity_texts` names.

a tag anywhere else, such as in `href`, `src`, `style`, `value`, a script or a text area, stays as
written. a tag without a value and without a fallback is replaced with nothing. the tags of every
author are replaced, and no text that an author saves is changed: whoever publishes a post answers
for its tags.

### placeholders

while a [display filter](#display-filters) runs, from the priority at which its tags are set aside
to its end, a placeholder stands for each tag, together with the fallback that its value hides:
`ZmInNa`, letters and digits, and `Z`. at the end of the filter, or of the outermost one where one
runs inside another, each placeholder turns into the value of its tag where it stands as text, and
into nothing elsewhere. until then the code that the filter runs sees the placeholders, which follow
these rules:

* the same text gets the same placeholders at each view, as long as the same fallbacks show in it.
  what code makes of one, such as the `id` that `sanitize_title()` makes of a heading for a table of
  contents, stays the same and holds no value.
* a placeholder is as long as what it stands for wherever its code fits there, so that a block or a
  shortcode that unserializes an attribute with a tag reads it. a tag that holds an ID in letters of
  both cases, an address or another value of many signs, or that stands on a site of a network other
  than the first, may get a longer one: by a few characters for an ID or a plain address, by dozens
  for a long value of many signs, such as a percent-encoded address. an author who keeps such a tag
  in serialized PHP leaves it that room with spaces inside the tag.
* the repeats of values add at most 1,000,000 bytes to a text. a repeat beyond them shows nothing,
  which is reported.

a placeholder names its tag by itself, under a signature derived from the secret keys of WordPress,
those of `wp-config.php` or, where it sets none, of the database, so that it means the same in every
request. code that keeps a text of such a filter apart from what it returns, such as a shortcode
that caches the title of a post, keeps the placeholder, and the value takes its place wherever the
kept text leaves the site:

* at the end of the outermost call of a display filter, of `the_content` or of
  `widget_block_content`;
* in the HTML of a block or a shortcode that WordPress renders outside such a filter;
* in the texts that blocks keep for their scripts (see `zminna_interactivity_texts`);
* in the subject, the message and the name of the sender of a mail of `wp_mail()`. where one of them
  is plain text, the character references that values brought into HTML during the request, such as
  that of `[`, become their characters again, also where the author of the mail wrote the same
  reference. for a mail whose message holds a placeholder or such a reference the filter
  `wp_mail_content_type` is applied before WordPress applies it, to learn whether the message is
  HTML;
* in the title, the content and the excerpt of a post that code saves, of a type that the admin or
  the REST API shows; in a request for the admin the tag comes back in place of its placeholder;
* in a response of the REST API to the admin, which gets the tag back in place of its placeholder.

text that leaves the site another way keeps its placeholders, such as a line of a log, a file, a
request to another service, a string of a response of the REST API that `zminna_rest_texts` does not
name, or a text that PHP prints by itself: the code that writes it passes it to
`replacePlaceholders()` of the [service](#service).

a placeholder gives no value, which is reported, where:

* it is cut, as the automatic excerpt may cut it in a locale whose excerpts WordPress counts in
  characters, or it is changed or signed with other keys. it shows nothing where a reader sees text.
  after the secret keys change, or after an update of zminna that writes a tag into its placeholder
  another way, a kept text shows its values again once its cache is rebuilt.
* code brought it to another case. it shows nothing in the request that wrote or read the
  placeholder; in any other request, or once code flushes the cache of WordPress, nothing tells it
  from a word that starts as `zminna` does, so it stays as it is and is not reported. code changes
  the case of a text after `replacePlaceholders()` puts the values into it.
* its HTML text cannot be read, since the tag processor of WordPress does not tell where its tokens
  stand or PHP gives up a search by a regular expression at a limit of its configuration. the tags
  and the placeholders of that text stay as they are.

code whose text goes into no page gets the values at once in each text that it shows, also while
such a filter runs: a callback of one of the [hooks](#hooks) below, a source, a formatter, a
translation plugin, and a callback of a hook that `zminna_isolated_hooks` names. code that calls the
callbacks of such a filter one by one, outside `apply_filters()`, gets the tags as written. code
that calls `remove_all_filters()` for such a filter while it runs leaves the placeholders in the
text.

## sources

a plugin or a theme registers a source on the action `zminna_register`, which fires once in a
request, the first time a tag, or a list or a search for an editor, needs a source or a formatter.
the class of the source sits in a file of its own, here `src/PetSource.php` of a plugin. beside
`Source` it implements `Describable` and `Searchable`, through which a tool of an editor, such as a
panel of the block editor, offers the arguments of its tags and finds a pet by a part of its name:

```php
use Polunich\Zminna\Source\Application\Describable;
use Polunich\Zminna\Source\Application\Searchable;
use Polunich\Zminna\Source\Application\Source;
use Polunich\Zminna\Source\Domain\Description\Choice;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Description\Parameter;
use Polunich\Zminna\Source\Domain\Description\ParameterSet;
use Polunich\Zminna\Source\Domain\Description\Search;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;

final class PetSource implements Source, Describable, Searchable
{
    private const FIELDS = ['name', 'status', 'category'];

    public function __construct(private string $baseUrl) {}

    public function name(): string
    {
        return 'petstore/pet';
    }

    public function requestDataKeys(): array
    {
        return [];
    }

    public function results(Lookup $lookup): array
    {
        $pets = [];
        $results = [];

        foreach ($lookup->argumentSets() as $argumentSet) {
            $arguments = $argumentSet->toArray();
            $id = $arguments['id'] ?? '';
            $field = $arguments['field'] ?? '';

            if (
                count($arguments) !== 2
                || !ctype_digit($id)
                || !in_array($field, self::FIELDS, true)
            ) {
                $results[] = Result::withoutValue(Reason::ArgumentsInvalid);
                continue;
            }

            // one request for each pet, however many tags name it
            if (!array_key_exists($id, $pets)) {
                $pets[$id] = $this->pet($id);
            }

            $pet = $pets[$id];

            if ($pet === null) {
                $results[] = Result::withoutValue(Reason::ObjectNotFound);
                continue;
            }

            $value = $pet[$field] ?? null;

            if ($field === 'category') {
                $value = is_array($value) ? $value['name'] ?? null : null;
            }

            $results[] = is_string($value)
                ? Result::withValue($value)
                : Result::withoutValue(Reason::ValueNotFound);
        }

        return $results;
    }

    public function description(): Description
    {
        return new Description(
            __('pet', 'petstore'),
            [
                new Parameter('id', __('pet', 'petstore')),
                new Parameter('field', __('field', 'petstore'), [
                    new Choice('name', __('name', 'petstore')),
                    new Choice('status', __('status', 'petstore')),
                    new Choice('category', __('category', 'petstore')),
                ]),
            ],
            [new ParameterSet(['id', 'field'])],
        );
    }

    public function suggestions(Search $search): array
    {
        if ($search->parameter() !== 'id') {
            return [];
        }

        $choices = [];

        foreach ($this->availablePets() as $pet) {
            $id = $pet['id'] ?? null;
            $name = $pet['name'] ?? null;

            if (
                is_int($id)
                && $id >= 0
                && is_string($name)
                && stripos($name, $search->text()) !== false
            ) {
                $choices[] = new Choice((string) $id, $name);
            }
        }

        return array_slice($choices, 0, $search->count());
    }

    /**
     * the pet as the Petstore gives it, or null when it has no pet of the id
     *
     * @return array<mixed>|null
     */
    private function pet(string $id): ?array
    {
        $response = wp_remote_get(
            "{$this->baseUrl}/pet/{$id}",
            ['headers' => ['Accept' => 'application/json']],
        );

        if (is_wp_error($response)) {
            throw new RuntimeException($response->get_error_message());
        }

        $code = wp_remote_retrieve_response_code($response);

        if ($code === 404) {
            return null;
        }

        $pet = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200 || !is_array($pet)) {
            throw new RuntimeException(sprintf(
                'the Petstore must give a pet in JSON with the status 200; the status was %d.',
                $code,
            ));
        }

        return $pet;
    }

    /**
     * the pets of the status `available`, as the Petstore gives them
     *
     * @return list<array<mixed>>
     */
    private function availablePets(): array
    {
        $response = wp_remote_get(
            "{$this->baseUrl}/pet/findByStatus?status=available",
            ['headers' => ['Accept' => 'application/json']],
        );

        if (is_wp_error($response)) {
            throw new RuntimeException($response->get_error_message());
        }

        $code = wp_remote_retrieve_response_code($response);
        $pets = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200 || !is_array($pets)) {
            throw new RuntimeException(sprintf(
                'the Petstore must give a list in JSON with the status 200; the status was %d.',
                $code,
            ));
        }

        return array_values(array_filter($pets, is_array(...)));
    }
}
```

the main file of the plugin reads it when the action fires:

```php
use Polunich\Zminna\Source\Application\Registry\Registry;

add_action(
    'zminna_register',
    static function (Registry $registry): void {
        require_once __DIR__ . '/src/PetSource.php';
        $registry->registerSource(
            new PetSource('https://petstore3.swagger.io/api/v3'),
        );
    },
);
```

* the name of a custom source is `namespace/name` of lowercase letters, digits and `-`: the
  namespace names the plugin or the theme that registers the source, and the name the kind of object
  that it reads, as the built-in sources `post` and `term` do: `petstore/pet`. a name without a
  namespace is that of a built-in source.
* `results()` gets the arguments of the source's tags at once, each set once and without `source`,
  and returns one `Result` for each, in the same order. the value of an argument is any text of one
  line that an author typed, so a source checks it before it puts it into a query, a path or an
  address, as the source above does with `id`. `Lookup::pageLocale()` gives the locale of the page
  (see [locales](#locales)) at the moment of the call, since a translation plugin may choose it
  after the first values of a request are read; `requestData()` gives the request data under the
  keys of `requestDataKeys()`. they are input of whoever asks, never a proof of who that is: a
  visitor writes the query of the address, and whoever may edit posts writes the request data of a
  preview.
  a source whose values belong to one person, such as the orders of a customer, asks WordPress for
  the user, as by `get_current_user_id()`, and refuses the data of another one. each result is
  remembered by its arguments, the locale, the request data and the site, until the request ends or
  code flushes the cache of WordPress. a process that shows the tags of many posts, such as one that
  indexes them for a search, calls `wp_cache_flush_runtime()` between the parts of its work: it
  frees these results as well, and the values of tags are read anew.
* a result holds a value or the reason that there is none. a value is text in UTF-8, or a typed
  value, which a formatter turns into text (see [formatters](#formatters)). `Result::withValue()`
  takes a text as the source holds it, which the translation plugin of the site may translate for
  the page. `Result::withLocalizedValue()` takes a text that the source has made for the locale of
  the lookup, as from translations of its own: zminna keeps it from the translation of the finished
  page, where the plugin takes a list of texts to leave as they are (see [locales](#locales)).
* every argument set gets the reason `source_failed` when the source throws or returns anything but
  one `Result` for each. a single one gets it when its result holds a text that is no UTF-8, or a
  reason that a source may not give: `source_not_registered`, `formatter_not_registered`,
  `value_not_formatted` or `formatter_failed`.
* a source may show a text that holds tags, such as the title of a post. the text comes to the
  source with the values of its tags, also while a filter of post text runs. a tag in that text that
  leads back to its own read has no value there, with the reason `source_failed`, which is reported
  once in a request through `wp_trigger_error()`.
* the class of a source stays out of the main file of a plugin. PHP loads the interface `Source`
  only once WordPress has included `zminna.php`, and WordPress may include the plugin before it: a
  must-use plugin, a plugin active on the network when zminna is active on a site alone, or a plugin
  of the same list whose path sorts before `zminna/zminna.php`. an autoloader of the plugin may read
  the file in place of `require_once`.
* when the values of a source change, its plugin announces the change through `announceChange()` of
  the [service](#service).
* `description()` gives a label, the parameters and the parameter sets, each a set of arguments that
  a tag may give together. a parameter has a label and, where the source takes a closed list of
  values, its choices. a parameter set names the parameters that it requires and the optional ones.
  the labels are in the locale of the request, through the text domain of the plugin. no tag gives
  a source an argument named `source`, `format` or with the prefix `format_`: a source that
  describes a parameter of such a name is listed without its description, which is reported through
  `wp_trigger_error()`.
* `suggestions()` gets the parameter, the search text and the count, from 1 to 100 and 10 by
  default, and returns at most that many `Choice` values, each a value of the parameter with its
  label; none for a parameter that it does not search. a suggestion is a value that a tag stores, so
  a `Search` holds no request data. a search that throws or returns anything else gives no
  suggestions, which is reported through `wp_trigger_error()`.
* `Describable` and `Searchable` are optional: a source that implements neither is listed without a
  description and gives no suggestions (see [the tools of an editor](#the-tools-of-an-editor)).

a test of a source builds the lookup that the source gets:

```php
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;

$results = (new PetSource('http://localhost:8080/api/v3'))->results(
    new Lookup([new ArgumentSet(['id' => '10', 'field' => 'name'])]),
);
```

## formatters

a source gives a value as text, or as a typed value, an object that a formatter turns into text for
the locale of the page (see [locales](#locales)). the built-in formatters take a `Decimal`, a
decimal as text; a `Money`, a `Decimal` and the code of its currency, three capital letters of ISO
4217; and a `DateTimeInterface`. a formatter of a plugin or a theme may take any other class. a tag
shows text as it is, unless its argument `format` names a formatter. a typed value takes the
formatter that the tag names, or else the formatter whose type it matches most narrowly; of
formatters of equal or unrelated types, the first in the order of the filter `zminna_formatters`.
the built-in formatters round a value on its digits, never through a float.

* `number` takes a `Decimal`, or a decimal as text. in a locale that WordPress loaded for the
  request, the number has the separators of its translation and passes through the filter
  `number_format_i18n`, as the other numbers of the page do, but holds characters in place of
  entities such as `&nbsp;`. a translation may leave a separator out, where WordPress puts in the
  comma or the dot of English: `1,234,50` in `pl-PL`. such a number has the separators and the
  grouping of the data of ICU of the extension intl instead, `1234,50`, in the digits `0` to `9`,
  where the data hold the locale. in another locale it has the digits, the separators and the
  grouping that the data of ICU give the locale, such as `12,34,567` in `en-IN`, and `1234` in
  `pl-PL`, which groups a number from five digits. `format_decimals` sets the count of digits after
  the separator, from 0 to 100; by default it is that of the number. `format_rounding_mode` sets how
  a half rounds: `half_away_from_zero`, the default, as `round()` does; `half_towards_zero`;
  `half_even`, to an even digit; or `half_odd`, to an odd one.
* `date`, `time` and `datetime` take a `DateTimeInterface`, or a date as text: `2026-03-01` or
  `2026-03-01 10:30:00`, in the time zone of the site, or ISO 8601 with an offset, such as
  `2026-03-01T10:30:00Z`, also with a fraction of the second. a date without a time holds the start
  of its day, `00:00:00`. a time that the time zone of the site skips, at the start of daylight
  saving time, moves forward by what is skipped, as WordPress shows the date of a post that holds
  it. the date shows in the time zone of the site and the Gregorian calendar. a typed date whose tag
  names no formatter shows through `date`.

  in a locale that WordPress loaded for the request, `wp_date()` writes the date, with the names of
  months and days of its translation, in the formats of the general settings:

  | formatter | format of the general settings | example |
  | --- | --- | --- |
  | `date` | the date format | `March 1, 2026` |
  | `time` | the time format | `6:30 pm` |
  | `datetime` | both | `March 1, 2026 at 6:30 pm` |

  `datetime` joins the two as WordPress joins the date and the time of a comment, in the words of
  its translation; where the site leaves one of the two formats empty, the other one stands alone.
  in another locale the data of ICU give the names and the digits, and in place of the formats of
  the site, which belong to its locale, the long date of the locale, its time in hours and
  minutes, or both, joined as the locale joins them.

  `format_pattern` sets another format for each of the three, in the letters of the date format of
  PHP, such as `j F Y` or `H:i`; a letter after `\` stays as it is, as in `j \d\e F`. through ICU,
  `F` and `M` beside the day of the month, with no word between them, give the name of the month as
  a date holds it, such as the genitive case of Ukrainian; in any other place of the pattern they
  give it as it stands alone, the nominative case in a language that declines it, as `l` and `D`
  give the name of a day of the week. every number takes the numbering system of the locale, but
  for the letters of the time zone (`e`, `I`, `O`, `P`, `p`, `T`, `Z`) and of a whole date (`c`,
  `r`, `U`), which read the same in every locale.
* `currency` takes a `Money`, or a decimal as text with `format_currency`. where the data of ICU of
  the extension intl hold the locale, they give the symbol of the currency, its place and that of
  the sign: `$1,234.50`. in a locale that WordPress loaded for the request the amount is the one
  that `number` writes, so that a page writes a number and a price alike; in another locale it has
  the digits, the separators and the grouping that the data give money. elsewhere it shows as
  `number` writes the amount, with the code of the currency after a no-break space: `1,234.50 USD`.
  a locale outside the data is reported once in a request through `wp_trigger_error()`, since the
  text differs from that of a host with the data. `format_decimals` and `format_rounding_mode` work
  as for `number`, but the default count of digits is that of the currency where the data hold the
  locale.

a locale may name a numbering system by the keyword `nu`, as `ar-EG-u-nu-latn` does, and through the
data of ICU the values take it in place of the default one of the locale. a system without digits,
such as the Roman numerals of `roman`, serves dates alone: numbers and money show in the default
system of the locale. so do all values where ICU does not know the system. either is reported once
in a request for each locale through `wp_trigger_error()`.

where WordPress did not load the locale for the request, and the data of ICU do not hold the locale
or intl is not loaded, numbers, dates and times show in the translation of WordPress. that is
reported once in a request for each locale through `wp_trigger_error()`.

a tag whose value is not formatted shows its fallback, for one of these reasons:

* `formatter_not_registered`: `format` names no formatter;
* `value_not_formatted`: the formatter does not take the value, or no formatter takes a typed value;
* `formatter_failed`: the formatter throws, declares a type that is no class or interface, or
  returns a typed value, a text that is no UTF-8 or a reason that a formatter may not give:
  `source_not_registered`, `formatter_not_registered` or `formatter_failed`;
* `arguments_invalid`: the formatter describes no parameter for an argument or does not take its
  value; an amount as text comes without `format_currency`, or a `Money` with it; or a tag has
  `format_` arguments for a text and no `format`.

a plugin or a theme registers a formatter on the action `zminna_register`, under a name of the
grammar of a custom source, which a source may share:

```php
use Polunich\Zminna\Source\Application\Formatter;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Formatting\Formatting;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;

final class AgeFormatter implements Formatter
{
    public function name(): string
    {
        return 'petstore/age';
    }

    public function types(): array
    {
        return [DateTimeInterface::class];
    }

    public function description(): Description
    {
        return new Description(__('age in years', 'petstore'));
    }

    public function format(Formatting $formatting): Result
    {
        $birth = $formatting->value();

        if (!$birth instanceof DateTimeInterface) {
            return Result::withoutValue(Reason::ValueNotFormatted);
        }

        $years = $birth->diff(new DateTimeImmutable())->y;

        return Result::withValue(sprintf(
            /* translators: %d: a number of years */
            _n('%d year', '%d years', $years, 'petstore'),
            $years,
        ));
    }
}
```

```php
$registry->registerFormatter(new AgeFormatter());
```

* `types()` names the classes and interfaces of the typed values that the formatter takes; a
  formatter that a tag names takes text as well, as `Formatting::value()` gives it.
* `description()` gives the label and the parameters, each a `Parameter` with an optional list of
  `Choice` values, by their names without `format_`; the labels are in the locale of the
  request, through the text domain of the plugin.
* `format()` gets the value, the `format_` arguments and the locale of the page, a `PageLocale`
  that tells whether WordPress loaded its locale for the request: where it did not, `wp_date()` and
  the translations of the plugin give another locale. so the formatter above gives its text by
  `Result::withValue()`, and a plugin that translates the finished page still translates `5 years`.
  one that writes the text in the locale in every case, as the built-in ones do, gives it by
  `Result::withLocalizedValue()`. each formatter is asked for its types and its description once in
  a request.

## locales

a value shows in the locale of the page: a source reads in it, `Lookup::pageLocale()`, and a
formatter formats in it, `Formatting::pageLocale()`. each gets a `PageLocale`: its `locale()`, a
`Locale`, and `isLoadedByWordPress()`, whether WordPress loaded that locale for the request. the
locale of the page is found in three layers:

1. the translation plugin of the site, where it is not known to set the locale of WordPress:
   Weglot, the paid plans of GTranslate and WPML.
2. otherwise the locale that WordPress translates the request in, `determine_locale()`, which
   Polylang, TranslatePress, Bogo, WP Multilang and WPGlobus set.
3. the filter `zminna_page_locale`, through which a site decides last, such as one with a
   translation plugin of its own.

the locales of the site are those that its translation plugin gives, or else the locale of the site,
`en-US` and those of the installed core translations; the filter `zminna_locales` changes the list.
each is a `SiteLocale`: its `locale()`, and `isTranslatedByWordPress()`, whether WordPress
translates its pages itself or a plugin translates them after WordPress renders them. the tools of
an editor list the locales and preview a tag in one of them (see [the tools of an
editor](#the-tools-of-an-editor)).

each site of a network has a list of its own. WordPress runs the plugins of the site that serves the
request alone, so after `switch_to_blog()` its translation plugin and its callbacks of the filter
answer for the other site; `get_current_blog_id()` tells a callback whose list it gets.

a `Locale` holds the parts that a [Unicode locale
identifier](https://www.unicode.org/reports/tr35/#Unicode_locale_identifier) names: `language()`,
`script()`, `region()` and `variants()`, then the extensions: `unicodeAttributes()` and
`unicodeKeywords()`, with `unicodeType()` for the type of one key, such as `gregory` of `ca`;
`transformLanguage()` and `transformFields()`; `otherExtensions()` and `privateUse()`. two locales
are equal, `equals()`, where their identifiers are. `withUnicodeKeyword()` gives the locale with the
type of a key. no registry is asked whether a subtag exists, and no subtag is replaced by another:
`iw` and `he` are two locales.

the text that names a locale is its identifier in a standard, an `IdentifierStandard`.
`identifier()` writes it, and `Locale::fromIdentifier()` reads a text by the standard that the text
follows; each takes `Bcp47` where no standard is named:

| standard | identifier | examples |
| --- | --- | --- |
| `Bcp47` | the Unicode BCP 47 locale identifier | `de-DE`, `zh-Hant-TW`, `ar-EG-u-nu-latn` |
| `Cldr` | the Unicode CLDR locale identifier | `de_DE`, `zh_Hant_TW`, `ar_EG_u_nu_latn` |
| `WordPress` | the name of a language pack, as `get_locale()` gives it | `de_DE`, `pt_PT_ao90` |

* an identifier is written in one form, whichever way the locale was named: `de-DE` for `de_de` and
  `zh-Hant-TW` for `zh-hant-tw`. the two Unicode standards read `-` and `_` between the parts alike,
  letters of either case, and `root` for a locale without a language.
* the name of WordPress is read as a Unicode locale identifier, with two additions. a variant that
  WordPress spells in its own way is read as the registered one, so `pt_PT_ao90` and `pt-PT-ao1990`
  name one locale. a part after the language, the script, the region and the variants that starts
  no extension stands, with all after it, in the private use, as `de-DE-x-sie` for `de_DE_sie`. the
  name is written without the extensions, for which it has no place: `de_DE` for `de-DE-u-nu-latn`.
* `Locale::fromIdentifier()` throws an `InvalidArgumentException` for a text that is no identifier,
  such as `de DE`. where WordPress gives such a text as its locale, that is reported once in a
  request through `wp_trigger_error()`, and the values show as in `en-US`.

| plugin | locale of the page | locales of the site | words of a value |
| --- | --- | --- | --- |
| Polylang | WordPress | those of the plugin | the post or the term that translates |
| TranslatePress | WordPress | the published ones | translated in the page |
| Bogo | WordPress | the available ones | the post that translates; names of terms |
| WP Multilang | WordPress | the enabled ones | out of the text |
| WPGlobus | WordPress | the enabled ones | out of the text |
| Weglot | Weglot | that of the site, the public destinations | translated in the page |
| GTranslate, paid plans | header `X-GT-Lang` | none: `zminna_locales` | translated in the page |
| WPML | WPML | the active ones | the post or the term that translates |

the tests run the first seven. WPML is a paid plugin, so they run stand-ins for its hooks, written
after its documentation and, for the two that it does not document, `wpml_translation_update` and
`wpml_disable_term_adjust_id`, after the code of its version 4.6.13. the first active plugin in the
order of the table answers. where it gives no locale or no list, the next layer answers; Weglot
without a list of its destinations gives the locale of the site alone. a site of GTranslate names
its locales, which WordPress does not translate, but none that the list holds already, such as that
of an installed core translation. each is the locale that its page names in `X-GT-Lang`, such as
`zh-CN`, but `he` for `iw` and `jv` for `jw`, the codes of ISO 639:

```php
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\SiteLocale;

add_filter(
    'zminna_locales',
    static fn(array $locales): array => [
        ...$locales,
        new SiteLocale(
            Locale::fromIdentifier('de'),
            isTranslatedByWordPress: false,
        ),
        new SiteLocale(
            Locale::fromIdentifier('uk'),
            isTranslatedByWordPress: false,
        ),
    ],
);
```

anyone who sends a request can write `X-GT-Lang`, so the header counts only where it names a locale
of the site (on a network, of the site that serves the request); otherwise the values show in the
locale of WordPress. the header still lets a visitor choose among the locales of the site, on the
free plan of GTranslate as well, where no server of GTranslate sends it.

a text that a source gives by `Result::withValue()`, such as the title of a post, shows in the
locale of the page the way the plugin keeps its translations:

* Polylang, Bogo and WPML give each locale a post or a term of its own, and those that translate
  each other are a translation group: the built-in sources read the one of the locale of the page
  (see [built-in sources](#built-in-sources)). of several in that locale they read the one that the
  tag names, or else the first that the plugin gives. Bogo groups posts alone and translates the
  names of terms.
* WP Multilang and WPGlobus keep every translation in one text, as in
  `{:en}Blue mug{:}{:de}Blaue Tasse{:}`: the text of the locale of the page is taken out of the
  value of any source, before a formatter gets it. for a missing one it is what the plugin
  shows: the text of the default locale, or nothing where WP Multilang is set so.
* Weglot, TranslatePress and GTranslate translate the finished page, and with it the words of its
  values.

a page in `de-DE-u-nu-latn` shows the translations to `de-DE`: an extension says how a locale writes
its numbers and its dates, not which words it has. every other part of a locale counts, so a page in
`de-AT` shows none of them.

a translation group holds the posts that the plugin puts into it. with Polylang and Bogo an author
who publishes posts of their own, and may not edit those of others, can still make one of them the
translation of a post of someone else: the tags with the `id` of that post then show the title of
this one on the pages in its locale, wherever they stand. a site that does not leave this to every
author refuses the posts of those who may not edit the posts of others, and the tags show the post
of their `id`. a tag that names such a post itself, or a post without an author, then shows no
value:

```php
add_filter(
    'zminna_is_object_value_readable',
    static fn(bool $isReadable, string $source, object $object): bool => $isReadable
        && (!$object instanceof WP_Post
            || user_can((int) $object->post_author, 'edit_others_posts')),
    10,
    3,
);
```

a value that is localized, such as `1.234,50 $` of the formatter `currency`, is in the locale of
the page before a plugin translates that page. so zminna keeps it from the translation, and with it
each text without a letter, such as a stored `1234.5`:

* Weglot: zminna adds these values, as text and as HTML, to the words that Weglot preserves. Weglot
  translates a sentence with a mark in place of each such word, numbered from the start of the page,
  so a sentence with a changed value stays the same text for it only while as many preserved words
  stand before the sentence. Weglot preserves such a word wherever the same text stands on the page,
  and only in HTML: a value in a response of JSON goes to its translation. Weglot matches all the
  words of a page by one pattern of PCRE, which holds about 1,000 values of 30 Latin letters each:
  the shortest values are added first, as many as the pattern holds, and the number of the others,
  which go to the translation of Weglot, is reported once in a request through `wp_trigger_error()`.
* TranslatePress: zminna adds these values to the words that its machine translation excludes. its
  own translations take a sentence with a changed value for a new text; an element with the
  attribute `data-no-translation` keeps a tag out of them.
* GTranslate: an element of the class `notranslate` keeps a tag from its translation. while
  GTranslate is active, each page and each response of the REST API names `X-GT-Lang` in its header
  `Vary`, the routes under `zminna/v1` beside the `Accept` that their contract declares, so that a
  cache keeps each locale apart. a cache that ignores `Vary` gives a page in one locale to the
  visitors of another, so such a cache needs `X-GT-Lang` in its key.
* the free widget of GTranslate and Google Language Translator translate the page in the browser,
  which names no locale to the site, so the values show in the locale of the site.

## display filters

a display filter is a filter through which a text passes to be shown and whose tags zminna replaces.
the default ones are the filters of the title, the content and the excerpt of posts, each of
`TextKind::Html`: `the_content` at priority 7, and `get_the_excerpt`, `the_title`,
`single_post_title`, `list_pages` and `render_block_core/page-list` at priority 9. a title of
`the_title` or `single_post_title` that belongs to no post, such as the name of a term in a menu,
keeps its tags. a plugin or a theme adds a display filter, or leaves one out, through the filter
`zminna_display_filters`, which is applied once at the end of `init`:

```php
use Polunich\Zminna\Replacement\Domain\DisplayFilter;
use Polunich\Zminna\Replacement\Domain\TextKind;

add_filter('zminna_display_filters', static function (array $displayFilters): array {
    $displayFilters[] = new DisplayFilter('widget_title', 9, TextKind::Html);

    return $displayFilters;
});
```

* a `DisplayFilter` takes the name of the filter, the priority at which its tags are set aside as
  placeholders, before the callbacks that render the text, and the kind of the text that the filter
  returns. at the end of the filter each placeholder turns into the value of its tag: in
  `TextKind::Html` escaped and only where a browser reads it as text, as in a post; in
  `TextKind::PlainText` as it is, for the code that outputs the text to encode it for where it goes.
  a call inside that of another display filter leaves its placeholders to the outer one, whose kind
  counts. `widget_title` escapes its text with `esc_html()` at priority 10, so its text is HTML and
  its tags are set aside before that. none of the [hooks](#hooks) below can be a display filter.
* a filter that gives a stored value is no display filter: WordPress copies meta into a revision
  through `get_post_meta()`, so an entry for its filter `get_post_metadata` would store values
  there.
* a site adds a display filter only for text that an author of the site writes, never for a field
  that a visitor fills in.
* entries of one name that differ in their priority or their text kind leave the tags of the filter
  as written, which is reported through `_doing_it_wrong()`. a `DisplayFilter` built from wrong
  arguments throws an `InvalidArgumentException`.

## texts of the REST API

a text in a response of the REST API that passes through a [display filter](#display-filters), as
the rendered title, content and excerpt of a post do, has its tags replaced there. any other string
in the data of a response keeps its tags, since nothing tells a text from an address or an
identifier. a plugin or a theme names the texts of a route through the filter `zminna_rest_texts`,
which is applied once at the end of `init`:

```php
use Polunich\Zminna\Replacement\Domain\RouteTexts;
use Polunich\Zminna\Replacement\Domain\TextKind;

add_filter('zminna_rest_texts', static function (array $restTexts): array {
    $restTexts[] = new RouteTexts('/wp/v2/posts/(?P<id>[\d]+)', [
        '$.meta.subtitle' => TextKind::PlainText,
    ]);

    return $restTexts;
});
```

* a `RouteTexts` takes a route as WordPress registers it and, by JSONPath, the kind of the texts in
  the data of its responses: `TextKind::Html`, `TextKind::PlainText` or `TextKind::Verbatim`, which
  keeps the tags. a kind holds for the value that its JSONPath selects and for every string inside
  it, so that `'$.meta.card' => TextKind::PlainText` names every text of a card, however deep it
  stands. of several such values around a string the nearest gives its kind, but a value selected as
  `TextKind::Verbatim` stays as written with every string inside it, whatever others select there.
* a JSONPath is one of RFC 9535 that selects by names, indices and wildcards alone, such as
  `$[*].meta['note']`, or `$..url` for a name at any depth; it holds no slice and no filter.
* nothing tells what a string is for, so a kind for a whole value also holds for the addresses, the
  styles and the scripts in it: `'$..url' => TextKind::Verbatim` beside it keeps the tags of each
  `url`.
* the entries of one route add up, so each plugin names the texts of its own.
* the tags of each response that is no error are replaced after the callbacks of the route, whoever
  dispatches the request, and the response that the callback returned stays as it is.
* a site names only text that an author of the site writes, never a field that a visitor fills in.
* a `RouteTexts` built from wrong arguments throws an `InvalidArgumentException`.

## service

the function `zminna()` returns the service, whose methods are the operations for the code of
plugins and themes. the function exists only while zminna is active, and WordPress may include
another plugin before it (see [sources](#sources)), so a plugin or a theme checks for the function
where it calls it, on `plugins_loaded` or later:

```php
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;

if (function_exists('zminna')) {
    echo zminna()->replace(get_theme_mod('footer_text', ''));

    $pet = zminna()->replace($pet);

    fputcsv($file, zminna()->replace($row, TextKind::PlainText), escape: '');

    $card = zminna()->replace($card, textKinds: ['$.url' => TextKind::Verbatim]);

    $json = wp_json_encode(zminna()->replace(json_decode($json)));

    zminna()->announceChange('petstore/pet', [new ArgumentSet(['id' => '10'])]);

    error_log(zminna()->replacePlaceholders(
        'rendered ' . get_the_title(616),
        TextKind::PlainText,
    ));
}
```

* `replace()` replaces the tags of the data that it is given: of a text, and of every string of an
  array or a `stdClass` at any depth, as JSON holds them. it returns a copy, so that the data of
  the caller keeps its tags, and gives a number, a boolean and `null` back as they are.
* the second argument is the kind of every string of the data, `TextKind::Html` where the call names
  none, and a value shows in a string as a [display filter](#display-filters) of that kind shows it.
  inside a display filter, the values of HTML wait for the end of that filter, so that its callbacks
  never see them.
* the third argument gives another kind to the values that a JSONPath selects and to the strings
  inside them, as a [`RouteTexts`](#texts-of-the-rest-api) does: `['$..url' => TextKind::Verbatim]`
  keeps each address under the name `url` as written, at any depth, and
  `replace($data, TextKind::Verbatim, $textKinds)` replaces the tags of no string but those that
  `$textKinds` gives a kind.
* a theme passes only text that an author of the site wrote or reviewed: a tag in a comment or in a
  field that a visitor fills in would show its value. such a part of the data gets the kind
  `TextKind::Verbatim`, or is left out of the call. so is a string that the code puts into an
  address, a style or a script: nothing tells what a string of data is for, and a value would show
  there.
* `replace()` looks into no string: a JSON document is passed as `json_decode()` gives it, since a
  value put into the text of a document could break it or add a member to it. nor does it look into
  an object that is no `stdClass`, such as a `WP_Post`, or into an array or a `stdClass` where it
  stands inside itself: such a value stays as it is, which is reported unless its kind is
  `TextKind::Verbatim`.
* `replacePlaceholders()` puts the values at once in place of the placeholders of data whose texts
  WordPress has rendered, also inside a display filter, and takes the data and the kinds as
  `replace()` does. code calls it for a text that leaves the site where no placeholder is replaced
  (see [placeholders](#placeholders)), such as a line of a log that holds the title of a post. a tag
  of the text stays as written, since such a text may hold what a visitor wrote. a plain text that
  the result becomes a part of must go into no page: a callback behind it would read the value as a
  shortcode or a tag.
* `announceChange()` announces that values of a source changed. it invalidates every result of the
  source whose arguments hold every argument of one of the argument sets, then fires
  `zminna_values_changed`: `new ArgumentSet(['id' => '10'])` stands for every value of the pet 10.
  without the list of argument sets, or with `null` for it, every result of the source is
  invalidated; an empty list announces nothing.
* in a request for the admin `replace()` keeps the tags as written; inside a display filter, a block
  or a shortcode it gives placeholders, and the tags come back where the outermost of these ends.
  `replacePlaceholders()` gives each tag back in place of its placeholder (see `zminna_keeps_tags`).

### the tools of an editor

a tool of an editor reads the rest of the service in a request of a user who can edit posts:

```php
use Polunich\Zminna\Replacement\Domain\Finding\PositionEncoding;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Source\Domain\Description\Search;

$sources = zminna()->sources();
$locales = zminna()->locales();
$pets = zminna()->suggestions('petstore/pet', new Search('id', 'dog'));
$tagText = zminna()->tagText('petstore/pet', ['id' => '10', 'field' => 'name']);
$result = zminna()->tagPreview(
    '((zminna source=petstore/pet id=10 field=name /))',
    get_locale(),
);
$content = get_post_field('post_content', 616, 'raw');
$findings = zminna()->findTags($content, TextKind::Html, PositionEncoding::Utf16);
```

* `sources()` lists the built-in and the custom sources, each a `RegisteredSource` with its name,
  its description, the keys of its request data and whether it searches; `formatters()` lists the
  formatters, each a `RegisteredFormatter` with its name and its description. a source whose keys
  fail, and a formatter whose types or description fail, are left out, since their tags show no
  value.
* `suggestions()` gives the values that a source finds for a `Search`, and none for a source that
  does not search (see [sources](#sources)).
* `locales()` lists the locales of the site, each a `SiteLocale` with its locale and whether
  WordPress translates its pages itself (see [locales](#locales)).
* `tagText()` gives the text of a tag made of the name of its source and its arguments, and, where
  the caller passes them, of the name of its formatter, the arguments of the formatter by their
  names without `format_`, and whether it is an opening tag, whose fallback `((/zminna))` ends:

  ```php
  zminna()->tagText(
      'post',
      ['id' => '616', 'meta' => 'price'],
      format: 'number',
      formatArguments: ['decimals' => '2'],
      opensFallback: true,
  );
  ```

  these are the parts that a `Tag` of `findTags()` gives, so an editor changes one part of a tag and
  writes it again. a character that means more than text in a value becomes a character reference
  (see [grammar](#grammar)), so that the text goes as it is into the HTML of a post and into the
  text that an editor shows. no source is read to write a tag, so the call works before `init` as
  well, and for a source that is not registered: `tagPreview()` tells whether the tag has a value.
* `tagPreview()` gives the value of a text that is exactly one self-closing or opening tag as a
  visitor sees it, or the reason that it has none. the caller passes the locale of the visitor, such
  as the locale of the post: one of the locales of the site, as a `SiteLocale`, as its `Locale` or
  as a text that names it. a text names the locale that it is a Unicode locale identifier of, such
  as `de-DE` or `de_DE`. where the site has no such locale, the text names the first locale whose
  name in WordPress it is, as written: `de_DE` names `de-DE-u-nu-latn`, since the name leaves the
  extensions out. the caller passes as well the request data that the source needs, scalars under
  the keys that `sources()` lists; they stand in place of those of
  `zminna_request_data`, also under a key that a site derives itself, as from a session. for a
  locale that WordPress translates, the value is read and formatted inside `switch_to_locale()`, and
  for another as on a page in it, without a switch. a plugin that translates the finished page, such
  as Weglot, has no part in a preview, so the words that it would translate show untranslated. the
  preview gives the value as text that is not escaped, whether or not the request keeps its tags. a
  locale that is none of the locales of the site is reported with the identifiers of the locales of
  the site.
* `findTags()` gives a `Finding` for each self-closing, opening and closing tag, and for each text
  that starts as a tag and is none, in the order of the text. no source is read to find them. a
  finding holds:
  * its kind;
  * its start, and its end: the position after the last unit of a tag, or the one where the defect
    of a text that is no tag stands. both count in the `PositionEncoding` that the caller names:
    `Utf8` in bytes, `Utf16` in code units, as JavaScript counts a string, or `Utf32` in code
    points;
  * the `Tag` of a self-closing or an opening tag, or the `Defect` of a text that is no tag;
  * for an opening or a closing tag, the index of the finding of its matching tag, at the other end
    of the fallback, where it has one;
  * the reason that a page keeps a tag as written: `verbatim` in a text of that kind, `no_text_sink`
    where a browser reads no value as text, or `no_matching_tag` for an opening or a closing tag
    without the other.
* the bounds of a text of HTML count in the string as written, where an entity such as `&nbsp;`
  takes several units. an editor with a document model, which holds parsed text, passes the text of
  each node and the value of each attribute that `textAttributes()` lists as `TextKind::PlainText`,
  and the value of any other attribute as `TextKind::Verbatim`, and knows itself where each node
  stands. a tag that inline formatting splits stands in two nodes and is a tag in neither, as on a
  page: the node with its start gives a finding with a `Defect`.
* `textAttributes()` lists the attributes that show a value, as the site narrowed them through
  `zminna_text_attributes`.

### wrong uses

a wrong use, such as an unsupported JSONPath, a name that no source may have or a text that is no
tag, is reported through `_doing_it_wrong()` for the method of `Zminna` that was called:

* `replace()` and `replacePlaceholders()` replace nothing where a JSONPath or another entry of the
  text kinds is wrong, since it may have been to keep a string as written. where the text kinds give
  one value both the kind HTML and the kind plain text, the strings that take their kind from it
  stay as written, and the rest is replaced.
* `announceChange()` announces nothing.
* `tagText()` gives null for a name that no source, formatter or argument may have and for a value
  that no tag holds, such as an empty one, and `tagPreview()` for a text that is not one tag, for
  request data that are no scalars under string keys and for a locale that is none of the locales of
  the site.
* the other methods give an empty list.

no source is read before the end of `init`, since plugins and the theme register sources, load their
locales and narrow the attributes up to it. an earlier call that needs a source, the locales or
the attributes is a wrong use: `replace()` leaves the tags as written, `replacePlaceholders()` gives
each tag back in place of its placeholder, `tagPreview()` gives null, and `findTags()` of HTML and
the methods that list something give an empty list. while WordPress still includes the plugins,
before `plugins_loaded`, there is no key to read a placeholder with, and `replacePlaceholders()`
leaves the placeholder for whoever reads the text later.

the interface `Polunich\Zminna\Zminna` is not for other code to implement: a minor release may add
methods to it, so a test double of it comes from a mocking library, such as
`createStub(Zminna::class)` of PHPUnit, never from a class that implements it by hand.

## REST API

the routes under `zminna/v1` offer the methods of the service to code that reaches the site over
HTTP, such as a script of the block editor or an outside system. a request and a response are
JSON:API 1.1 documents of the media type `application/vnd.api+json` whose top-level `meta` holds the
input and the result. [`documentation/openapi.json`](documentation/openapi.json) is their OpenAPI
3.1.2 contract, with the schema of every input, result and error.

each route is the method of the service with its input and the member of `meta` that holds its
result:

* `GET /sources`, `sources()`, gives `sources`;
* `GET /formatters`, `formatters()`, gives `formatters`;
* `GET /locales`, `locales()`, gives `locales`;
* `GET /text-attributes`, `textAttributes()`, gives `textAttributes`;
* `GET /suggestions`, `suggestions()`, takes `source`, `parameter`, `text` and `count`, and gives
  `suggestions`;
* `GET /tag-texts`, `tagText()`, takes `source`, `arguments`, `format`, `formatArguments` and
  `opensFallback`, and gives `tagText`;
* `GET /tag-previews`, `tagPreview()`, takes `tagText`, `locale` and `requestData`, and gives
  `result`;
* `POST /findings`, `findTags()`, takes `text`, `textKind` and `positionEncoding`, and gives
  `findings`;
* `POST /replacements`, `replace()`, takes `data`, `textKind` and `textKinds`, and gives `data`;
* `POST /placeholder-replacements`, `replacePlaceholders()`, takes `data`, `textKind` and
  `textKinds`, and gives `data`;
* `POST /changes`, `announceChange()`, takes `source` and `argumentSets`, and responds with 204 and
  no content.

a `POST` route takes its input as members of `meta`, and a `GET` route as members of the query
parameter `operationInput`, each under the name that the service and a tag give it. JSON:API keeps
the names of a-z alone, such as `source`, for query parameters of its own, but not for the members
inside one. a member stands in brackets, as `operationInput[source]=post`, and an object in it takes
a bracket more, as `operationInput[arguments][id]=10`. `addQueryArgs()` of WordPress writes them
from an object of JavaScript:

```js
wp.apiFetch({
  path: wp.url.addQueryArgs('/zminna/v1/suggestions', {
    operationInput: { source: 'petstore/pet', parameter: 'id', text: 'dog' },
  }),
});
```

a text kind, a position encoding and a reason are written as the values of their enumerations, such
as `plain_text` and `utf-16`, a search without `count` gives at most 10 values, and `opensFallback`
is `true` or `false`, the latter when it is left out. `data` is any value of JSON, a replacement
without `textKind` takes `html`, and `textKinds` is an object of text kinds by JSONPath, as a
[`RouteTexts`](#texts-of-the-rest-api) takes them, which may be left out. the values of
`requestData` are strings, since a query string carries text without its type, while `tagPreview()`
of PHP takes numbers and booleans as well, and `locale` is any of the identifiers that
`GET /locales` gives for a locale of the site. a finding holds its tag as an object of the parts
that `tagText()` takes and its `text`, and a locale is an object of `isTranslatedByWordPress` and
its `identifiers`, each under the name of its standard: `bcp47`, `cldr` and `wordpress`.

```http
POST /wp-json/zminna/v1/replacements HTTP/1.1
Content-Type: application/vnd.api+json
Accept: application/vnd.api+json

{"meta": {
  "data": {"name": "((zminna source=petstore/pet id=10 field=name /))", "url": "/pets/10"},
  "textKind": "plain_text",
  "textKinds": {"$.url": "verbatim"}
}}
```

* every route but `/changes` lets through a user who can edit posts, as `zminna_keeps_tags` defines
  one. a script of the admin authenticates with the cookie of the session and the nonce of
  `wp_create_nonce('wp_rest')` in `X-WP-Nonce`.
* `/changes` lets through a user with the capability `zminna_announce_changes`, which no role holds
  by default, the administrator included, though a super administrator of a network has every
  capability: an outside system logs in as a user of a role that holds this capability alone, with
  an application password, so that a leaked password edits nothing. WordPress offers application
  passwords only over HTTPS, or on a site whose environment type is `local`. the PHP service asks
  for no capability, since the code of the site calls it.

```php
add_role(
    'petstore_announcer',
    'announcer of changed values',
    ['zminna_announce_changes' => true],
);
```

* a wrong use is refused with an error object whose `code` names it, such as `source_not_registered`
  or `unsupported_query`, whose `detail` is the message that the service reports, and whose `source`
  names the query parameter, such as `operationInput[arguments][id]`, or the member of the body that
  caused it: with 400 for a `GET` route and 422 for a `POST` route. an input outside the schema of
  its route, such as a `count` of 101 or a `parameter` that is no name of an argument, is refused
  before the service reads it, with the same statuses and a code and a message of the library of the
  routes, such as `pattern_mismatch`; a body that is no JSON or no such document gets 400. a call
  before the end of `init` that the service would report is refused with 500, as a fault of the code
  that served the request.
* `/replacements` and `/placeholder-replacements` refuse the whole request for a wrong use of the
  text kinds, also where they give a string both the kind HTML and the kind plain text, which the
  methods of the service report through `_doing_it_wrong()` while they replace the rest. a client of
  HTTP gets nothing but the response, and would take data with some tags left for the whole result.
* a request that a script of a page of the admin sends is one for the admin, so the two routes that
  replace answer it with tags in place of values (see `zminna_keeps_tags`).
* a script of the admin calls the routes with `apiFetch()` of WordPress, which sends the nonce and
  adds the query parameter `_locale=user`: WordPress then translates the request, the labels of a
  response included, in the locale of the user, which the values follow unless the translation
  plugin gives another locale (see [locales](#locales)). the script sends the document of a
  `POST` route as `body`, with `application/vnd.api+json` in `Content-Type`, since the routes refuse
  the `application/json` that `data` sends with 415. the value of `tagPreview()` follows the locale
  that the call names, not the locale of the request.

## hooks

| hook | kind | arguments |
| --- | --- | --- |
| `zminna_register` | action | `Registry $registry` |
| `zminna_formatters` | filter | `list<Formatter> $formatters` |
| `zminna_value_text` | filter | `$valueText, $value, $source, $argumentSet, $pageLocale` |
| `zminna_request_data` | filter | `array<string, scalar> $requestData`, the query by default |
| `zminna_tag_unresolved` | action | `string $tagText`, `Reason $reason` |
| `zminna_values_changed` | action | `string $source`, `?list<ArgumentSet> $argumentSets` |
| `zminna_is_object_value_readable` | filter | `$isReadable, $source, $object, $argument, $name` |
| `zminna_keeps_tags` | filter | `bool $keepsTags`, true for a text that the admin shows |
| `zminna_display_filters` | filter | `list<DisplayFilter> $displayFilters` |
| `zminna_rest_texts` | filter | `list<RouteTexts> $restTexts`, none by default |
| `zminna_isolated_hooks` | filter | `list<string> $isolatedHooks`, the hooks apart from the page |
| `zminna_interactivity_texts` | filter | `array<string, list<string>> $interactivityTexts` |
| `zminna_text_attributes` | filter | `list<string> $textAttributes`, those that show a value |
| `zminna_page_locale` | filter | `Locale $locale`, the locale found for the page |
| `zminna_locales` | filter | `list<SiteLocale> $locales`, those found for the site |

a wrong result, such as one of another type, is reported through `_doing_it_wrong()`, and the value
before the filter stays, but for two filters: after `zminna_request_data` the request data are
empty, and after `zminna_is_object_value_readable` the value is refused. an entry that a list may
not hold is left out and reported as well.

* `zminna_request_data`: what values depend on beyond their arguments, as scalars under string keys.
  a source names the keys it needs. by default the request data are the query parameters of the
  request that the visitor made, such as the status that a visitor filters the pets by, as strings
  without the slashes that WordPress adds: never those of a request that the site dispatches itself
  while it answers, such as one of `rest_do_request()`. a parameter written with brackets, or whose
  name is an integer, is left out. a plugin or a theme adds what it derives from elsewhere, such as
  a cookie, and answers for the header `Vary` that a value of a header or a cookie needs in a shared
  cache; the query is part of the address that a cache keys a page by.
* `zminna_formatters`: the formatters, the built-in ones then the custom ones, once in a request. a
  site may leave one out, add one or change their order, which decides between formatters of equal
  or unrelated types. each entry is a `Formatter` under a name of its own.
* `zminna_value_text`: changes the text of a value after its formatter, before it is escaped. it
  gets the text, the value that the source gave, as text or typed, the name of the source, the
  `ArgumentSet` of the tag and the `PageLocale`, and returns a string in UTF-8, an empty one to show
  the fallback. a text that was localized counts as localized after it, and any other as one that a
  plugin may translate (see [locales](#locales)).
* `zminna_tag_unresolved`: fires for each tag without a value where a text would show one, once for
  the same tag in a text or in data, for a site that logs them. a listener may show a text that
  holds the tag, such as the title of its post: that text comes with the values of its other tags,
  and the action does not fire for the tag in it. for a tag of a text that code kept from an earlier
  request, or from before a flush of the cache of WordPress, the text of the tag is written anew:
  `source` first, the other arguments of the source in the order of their names, then `format` and
  the arguments of the formatter in the order of theirs.
* `zminna_values_changed`: fires after the values of a source that changed are invalidated, with the
  argument sets of the change, or `null` for every value of the source, so that a plugin or a theme
  drops what it cached. it fires for each change that a plugin announces through the service and for
  each change of the built-in sources, several times for one of many objects, such as the comments
  of a post, each time with a part of them; a plugin never fires it. a change of a post or a term
  names its translations as well, since a tag of one shows another, and a change of a translation
  group names the objects that were in it and those that are. for the names of terms that Bogo
  translates it fires with `null` as the page of Bogo saves them, and not for a file of names that
  code writes. a change that a plugin makes through SQL fires it once the plugin cleans the cache of
  the object, as with `clean_post_cache()`, and for that object alone, not for those whose
  visibility follows it, such as its comments. while `wp_suspend_cache_invalidation()` suspends that
  cleaning, as in an import, it fires for each post and term that WordPress creates, updates or
  deletes, for the children of a deleted one, which take its parent, and for the posts that pass to
  another author as WordPress deletes their author or removes the author from a site. it does not
  fire for a type that `set_post_type()` writes meanwhile, nor for media that the media library
  attaches or detaches. where a read of the database fails that would tell which objects a change of
  a built-in source reached, it fires with `null` for each source that the change may have reached,
  and the failure is reported once in a request through `wp_trigger_error()`.
* `zminna_is_object_value_readable`: whether a built-in source reads a field or a meta key of an
  object. it gets the default decision, the name of the source, the `WP_Post`, `WP_Term`,
  `WP_Comment` or `WP_User`, the argument that names the value, `field` or `meta`, and the name, and
  returns a boolean. where a tag may show a translation of its object, it decides on each of the two
  by itself. a site may open a key that another plugin keeps public, or refuse what
  WordPress shows. the decision must not depend on the visitor, such as on whether the visitor is
  logged in, or a cache of pages serves the values of one visitor to another.
* `zminna_text_attributes`: the attributes of an element whose quoted value shows a value. a site
  may leave names out, never add one: nearly every other attribute holds an address, CSS, HTML or
  script, which escaping for HTML does not make safe, so a name that the default does not hold is
  left out.
* `zminna_display_filters`: the filters that show a text and whose tags are replaced
  (see [display filters](#display-filters)), read once at the end of `init`.
* `zminna_rest_texts`: the texts in the data of the responses of the REST API whose tags are replaced
  (see [texts of the REST API](#texts-of-the-rest-api)), read once at the end of `init`.
* `zminna_isolated_hooks`: the hooks whose callbacks use the texts that they render apart from the
  page, read once at the end of `init`. such a callback gets the values where any other code gets a
  placeholder, since nothing tells whether the text of that code goes on into the page (see
  [placeholders](#placeholders)). the default names the hooks through which WordPress reports a
  mistake in code, such as `doing_it_wrong_run` and `deprecated_function_run`, those through which
  it determines and switches its locale, and `all`, which tells of every hook. a site adds a hook
  whose callbacks neither print a text of the page nor return one, such as an action of its own that
  a logger listens to, or `query` where a plugin that logs queries writes texts beside them:

  ```php
  add_filter(
      'zminna_isolated_hooks',
      static fn(array $hooks): array => [...$hooks, 'query'],
  );
  ```

  a display filter, `the_content`, `widget_block_content` and a filter through which WordPress
  renders a shortcode or a block are left out: a value in a text of the page would be read as a
  shortcode or a tag.
* `zminna_interactivity_texts`: the strings that a block keeps for its script in a store of the
  Interactivity API and that the script shows as text, as `data-wp-text` does, by the namespace of
  the store and by JSONPath from `$.state`, `$.config` or `$.context`. a value shows in such a
  string as it is. a JSONPath that selects an array or an object names every string inside it, and a
  string outside each selected value shows no value, since nothing tells a title from an address or
  from code. in the state and the configuration values take the place of placeholders alone: a tag
  that code writes there stays as written. the default names the texts of the lightbox of the block
  Image and of the block Playlist. the author of a block adds its own:

  ```php
  add_filter('zminna_interactivity_texts', static function (array $texts): array {
      $texts['petstore/card'][] = '$.state.pets.*.name';

      return $texts;
  });
  ```

* `zminna_page_locale`: the locale of the page, once at each read of tags for the current request,
  after the translation plugin and WordPress (see [locales](#locales)). a site with an unsupported
  translation plugin returns the locale of the page: a `Locale`, a `SiteLocale` or an identifier of
  a locale, such as `de_DE` or `de-DE`. whether WordPress loaded that locale for the request is read
  from WordPress.
* `zminna_locales`: the locales of the current site, once in a request for each site of a network,
  after `init`. a site adds, removes or marks locales, each a `SiteLocale` of a locale of its own.
* `zminna_keeps_tags`: whether a text keeps its tags as written, applied for each text. by default a
  text keeps them where a request for the admin shows it and holds the values elsewhere, as in a
  log, and a text that becomes a part of another one shows what that one shows. a request for the
  admin is one of these:
  * a REST request in the context `edit` for a user who can edit posts, whoever dispatches it;
  * a request that renders a page of the admin other than `admin-post.php`, but no cron job;
  * a request of AJAX or REST of a user who can edit posts whose `Referer` header names a page of
    the admin, but no cron job.

  a user who can edit posts is one who can edit the posts of a registered post type, by the
  capability that the type declares, such as `edit_posts`, `edit_pages` or `edit_theme_options` of
  templates. a plugin that builds text in a request for the admin for readers outside it, such as a
  mail, returns `false` while it builds it. one that reads a post in the context `view` to write it
  back returns `true`.

## versioning

zminna follows Semantic Versioning 2.0.0. its public API is the form of the tags, the hooks above,
the function `zminna()`, the PHP elements marked `@api` in `Polunich\Zminna\`, the routes of the
REST API, and what the decision records say they do: [the public
API](documentation/decisions/0007-declare-the-public-api.md) and [how it
grows](documentation/decisions/0008-grow-the-public-api-in-minor-releases.md). everything else is
internal.

## development

see [CONTRIBUTING.md](CONTRIBUTING.md) and the [decision records](documentation/decisions/).
