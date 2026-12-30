# format typed values through formatters

## context

values often need the rules of a locale: the separators of a number, the symbol and the digits of
a currency, the names of months and the time zone of a date. a source that formats its own values
repeats these rules, and two sources format alike values in two ways. a float does not hold a
decimal amount exactly, so an amount rounded through a float can differ by a cent from the one that
an author sees elsewhere. the text of a value also depends on the locale of the page, which a site
with several locales chooses late ([0018](0018-show-values-in-the-locale-of-the-page.md)).
WordPress holds the separators and the names of months of the locale that it loaded for the
request, and of no other; the extension intl holds the data of ICU, which a host may hold for some
locales only.

## decision

a source gives text, or a typed value that a formatter turns into text at each read, in the
locale of the read.

* a typed value is an object. the built-in formatters take `Decimal`, a decimal as text; `Money`, a
  `Decimal` and the code of a currency of ISO 4217; and `DateTimeInterface`.
* a `Formatter` has a name, the types it takes, a description of its parameters and a method that
  formats one value. it is registered as a source is
  ([0004](0004-register-sources-through-a-lazy-action.md)), and the filter `zminna_formatters`
  gives a site the last word on the list and its order.
* a tag names a formatter with `format` and gives it arguments with the prefix `format_`. a typed
  value without `format` takes the formatter whose type it matches most narrowly, the first of those
  of equal or unrelated types; a text without `format` shows as it is.
* these arguments of a tag are checked against the description of the formatter before it runs, so
  that a misspelled name gives `arguments_invalid` and never vanishes.
* a formatter that throws or breaks its contract, such as with a text that is no UTF-8, gives
  `formatter_failed`, a formatter that the tag names and no one registered
  `formatter_not_registered`, and a value that no formatter takes `value_not_formatted`.
* the filter `zminna_value_text` changes the text after the formatter, before it is escaped.
* the built-in formatters round on the digits of a decimal, never through a float, and a date
  keeps the time zone of the site and the Gregorian calendar.
* a date shows its day, its time or both through one of three formatters, `date`, `time` and
  `datetime`; `date` is the first of them, and so formats a typed date whose tag names none.
* `number` and the formatters of dates take the separators, the names of months and the formats of a
  date and a time from WordPress where it loaded the locale of the value for the request, as the
  rest of the page does. where the translation does not give both separators, WordPress joins those
  of English to it, so the number takes them from the data of ICU, in the digits that WordPress
  writes. elsewhere, as on a page that a plugin translates after WordPress renders it, they take
  them from the data of ICU of intl, where these hold the locale, and else from WordPress, which
  they report once in a request for each locale.
* `currency` puts the amount into the pattern of the data of ICU where these hold the locale: they
  give the symbol, its place, that of the sign and the count of digits. where WordPress loaded the
  locale for the request, the amount is the text of `number`, so that one page writes a number and a
  price alike; elsewhere it has the separators that the data give money. no float holds the amount,
  so its digits have no limit. without the data `currency` shows the number and the code of the
  currency, which it reports once in a request.
* a locale may name a numbering system without digits, such as Roman numerals. such a system writes
  the whole numbers of a date but no fraction, so numbers and money take the default system of the
  locale, which always has digits. where ICU does not know the system of a locale, dates take the
  default one too. the formatter reports either once in a request for each locale.

## status

accepted.

## consequences

* a source of prices gives a `Money` and leaves the locale to the formatter; a site changes the
  look of every price through one formatter.
* what a source gives is remembered and formatted again at each read, so the text follows the locale
  of each read and the filter `zminna_value_text`.
* the text of money, of numbers, dates and times in a locale that WordPress did not load for the
  request, and of numbers in one whose translation lacks a separator, depends on the data of ICU of
  the host, and so may differ between a web server and a command line.
* in a locale whose translation lacks a separator, a number differs from those that WordPress and
  other plugins print through `number_format_i18n()`.
