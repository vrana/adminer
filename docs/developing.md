# Notes for Developers

Jakub Vrána

## Request Lifecycle

Adminer loads a database driver based on a URL parameter (e.g., `pgsql=`).
The drivers live in [adminer/drivers/](/adminer/drivers/) and [plugins/drivers/](/plugins/drivers/).
The driver consists of the class [`Driver`](/adminer/include/driver.inc.php) and a set of functions that ideally belong in `Driver` but remain separate due to historical reasons.

A driver also creates the [`Db`](https://github.com/vrana/adminer/blob/v5.5.0/adminer/drivers/mysql.inc.php#L58) class based on available PHP extensions.
There is no `DriverMysql` or `DbMysqlPdo`; there is always up to one `Driver` and one `Db`.

If the URL contains `username=`, Adminer attempts to authenticate that user.
If authentication fails, a login form is displayed at the same URL, and POST data is stored in hidden form fields.
If the user authenticates using the same credentials, the action is performed.

All state-changing actions (primarily data modifications, as well as language change or logout) are performed using POST with a CSRF token present.
Adminer sets cookies as SameSite which adds a second protection but not for vulnerabilities on the same site.
As a third protection, Adminer rejects POST requests where the browser sends a cross-site `Sec-Fetch-Site` header.
If a POST action succeeds, Adminer redirects the browser to a GET request to prevent accidental re-submission.
An unsuccessful POST displays the same page with pre-filled form fields.
Refreshing the page attempts the action again, which is useful when errors were resolved in another browser tab.

Then, the request is routed based on other URL parameters.
For example, if the URL contains `indexes=`, then [adminer/indexes.inc.php](/adminer/indexes.inc.php) is loaded.
The table name is extracted from this parameter, resulting in simpler URLs (e.g., `indexes=customers` instead of `action=indexes&table=customers`).

The PHP session is stopped before rendering begins.
This prevents modifying `$_SESSION` later in the code but allows multiple Adminer pages to be opened simultaneously, even if one has a long-running query.

Database identifiers, such as column names, can be arbitrary, so they are never transferred in URLs or POST requests directly.
They are always wrapped (e.g., `fields[col]`), which requires escaping the name as described in [Escaping](#escaping).

Adminer often checks for empty strings using `$table != ""` instead of `!$table`, since table names can be `0`, and `!$table` would fail in such cases.

## Driver Capabilities

A driver announces which features it supports by `support()`, called with one of these keys:

- `check` - CHECK constraints on the table structure page
- `columns` - columns can be defined when creating and altering a table
- `comment` - comments of tables and columns
- `concurrent_indexes` - creating and dropping indexes concurrently (PostgreSQL)
- `copy` - copying a table including its data
- `cursor` - rows are paged by a cursor so the number of the following rows is unknown (Redis, SimpleDB)
- `database` - creating, altering and dropping databases
- `deferrable` - deferrable foreign keys (PostgreSQL)
- `descidx` - descending index columns
- `drop_col` - dropping a column
- `dump` - export in the SQL format
- `event` - scheduled events (MySQL)
- `extension` - installed extensions (PostgreSQL)
- `fast_status` - table_status() is cheap so the table list is printed at once instead of by a background request
- `indexes` - listing and altering indexes
- `kill` - killing a process
- `materializedview` - materialized views (PostgreSQL)
- `move_col` - a column can be added in the middle of a table
- `partial_indexes` - index condition (PostgreSQL)
- `privileges` - the Privileges page
- `procedure` - procedures in addition to functions
- `processlist` - the Process list page
- `routine` - stored functions
- `routine_default` - default values of routine parameters
- `scheme` - schemas inside a database
- `sequence` - sequences (PostgreSQL)
- `single_db` - there is only one database so the user is taken to it and the database select is not printed (Elasticsearch)
- `single_table` - there is only one table in each database so the user is taken to it (Redis)
- `sql` - the SQL command page and running multiple queries
- `status` - the Status page
- `table` - tables have a fixed structure, other drivers just select all columns
- `transaction_ddl` - DDL is transactional so an object can be dropped and recreated atomically
- `trigger` - triggers of tables
- `type` - user defined types (PostgreSQL)
- `variables` - the Variables page
- `view` - creating, altering and dropping views
- `view_trigger` - triggers of views (SQLite, MS SQL)

Other capabilities are declared by defining an optional driver function, detected by `function_exists()`:
- `alter_table()` - creating and altering tables
- `db_status()` - sizes of the whole database at once (SQLite)
- `drop_sql()` - the export drops all tables at the beginning (PostgreSQL)
- `drop_tables()` - dropping the selected tables
- `foreign_keys_sql()` - the export adds foreign keys after creating all tables
- `move_tables()` - moving the selected tables to another database
- `truncate_all_sql()` - the export truncates all tables by a single command (PostgreSQL)
- `truncate_tables()` - truncating the selected tables
- `use_schema_sql()` - the export creates and selects the schema (PostgreSQL, MS SQL)

## Classes, Functions, Variables, Constants

There are 4 main classes: `Driver`, `Db`, `Adminer` and `Plugins`.

Adminer defines many functions which are namespaced to prevent collisions.

There are no global variables.
Some data is stored in static class variables.
These variables are minified during compilation into random strings, making them inaccessible externally (e.g., by plugins).
Plugins can access some of them using helper functions like `Adminer\driver()`.

Adminer also defines constants in its namespace.
A key example is `JUSH`, which represents a syntax highlighting ID (e.g., `pgsql` for PostgreSQL).
Simple conditional checks may use `JUSH`, but for complex logic, methods in `Driver` are preferred.

## Backwards Compatibility

Adminer is highly conservative regarding PHP version requirements.
Source codes require PHP 8.0 to take advantage of type declarations and attributes.
These type declarations are stripped and attributes are moved to their own lines during compilation to be compatible with PHP 5.4.
PHP 5.4 is still supported because some users cannot upgrade their servers.
Compatibility is checked by `php54 -l` on the compiled files, which reports the syntax, and by `composer compat`, which reports the rest - a function or a constant missing in PHP 5.4.
It uses [PHPCompatibility](https://github.com/PHPCompatibility/PHPCompatibility) configured in [conf/phpcompat.xml](/conf/phpcompat.xml) and compiles both files itself.
The release script runs the same check next to `php -l` over the release builds, passing them on the command line, which overrides the files in the ruleset.
It runs separately from `composer check` because it is slow and because it can't see the guards - a newer function may be called if `function_exists()` or `PHP_VERSION_ID` allows it, so the ruleset lists every such call as an exclusion.
Adding a call to a newer function therefore means either guarding it, or verifying that the guard is elsewhere and excluding it there.
This is not theoretical: 6.0.0 shipped `oci_set_call_timeout()` unguarded, which is available since PHP 7.2.13.
The required PHP version is only increased if it significantly improves the code.
Older PHP versions had bugs that required workarounds, but modern versions primarily introduce new features.

The same philosophy applies to database systems.
Even unsupported database versions are still supported because they remain in use.
Support for an old version is only dropped if maintaining it would overly complicate the code.
For instance, MySQL 4 lacks `information_schema`, making generated column support impractical, so support for MySQL 4 was removed.

Adminer aims for backward compatibility, particularly for plugins.
Only significant improvements, such as adding namespaces, justify breaking changes.

## Extending Functionality

Besides driver classes, Adminer provides the [`Adminer`](/adminer/include/adminer.inc.php) class for customization.
This class enables Adminer and Adminer Editor (which lacks DDL support) to share functionality.
Developers can extend this class to implement customizations, as I do for my projects.

A more common method for extending Adminer is the [`Plugins`](/adminer/include/plugins.inc.php) class.
A plugin is simply a class defining any methods from [`Adminer`](/adminer/include/adminer.inc.php).
The `Plugins::__call` method calls all registered plugins until one of them returns non-null.
Some hooks (`dumpFormat`, `dumpOutput`, `editRowPrint`, `editFunctions`, `config`, `backwardKeys`) don't short-circuit but append the results of all plugins instead.
The built-in `Adminer` class is registered as the last plugin, providing the default behavior.

The syntax highlighter of a driver is loaded from `adminer/static/jush/modules/jush-<driver>.js` in the repository and in the source archive, the same for the bundled drivers and for the plugins in [plugins/drivers/](/plugins/drivers/).
A deployed driver plugin is a single file with no submodule next to it, so the released copy carries the module inline instead - minified by JsShrink and compressed, the same as the modules merged into `jush.js`.
The release script fills in the `Driver::jushModule()` stub, which returns an empty string everywhere else, and the core prints the returned code in an inline `<script>` wrapped in `addEventListener('DOMContentLoaded', ...)` because `jush.js` is deferred and would otherwise run later.

The autocomplete of the query `<textarea>` is created by `Driver::jushAutocomplete()`, which returns an empty string in drivers whose queries are not SQL (e.g. Redis).

## Code Style

Adminer follows a strict [coding style](/conf/phpcs.xml), though some choices may seem unusual.
For instance, doc-comments are not indented by one space because some editors (e.g., VS Code) insert a space when pressing Enter after `*/`.

There is no enforced rule on `"` vs. `'`.
Most code uses `"` because it's more flexible (e.g., embedding variables).
Even in cases where variable interpolation is unlikely (e.g., `$_GET["table"]`), I still use `"`.
`'` is primarily used for regular expressions and is required for extracting translations in `lang()`.

I avoid `"{$var}"` because it is longer.
In rare cases where `$var` cannot be used directly within a string, I prefer splitting the string (`"prefix$var" . "suffix"`).

Never use `$_REQUEST`.
Decide where the parameter belongs and access it accordingly.

PHP global functions use `snake_case`, so I use it for functions and variables.
MySQLi’s `Db` class extends `mysqli`, so it also uses `snake_case`.
However, I prefer `camelCase` for method names and parameters so I use it in other classes.
This inconsistency sometimes results in passing `$table_status` to a method expecting `$tableStatus`.
Some pages use uppercase for main object (e.g., `$TABLE`), but I dislike this despite its visibility.
Return values of functions are usually constructed into variables named `$return`.

Code within `if` statements and loops must always be wrapped in `{}` blocks.
These are removed during minification.
`else if` is forbidden; use `elseif` instead.

I use empty lines sparingly to separate code blocks.
Lines containing only `}` naturally divide the code visually.

Well-used ternary operators enhance readability, but they are sometimes overused in Adminer.

```php
// Preferred
$title = ($update
    ? lang('Save and continue editing')
    : lang('Save and insert next')
);

// Less desirable
if ($update) {
    $title = lang('Save and continue editing');
} else { // If you change else to elseif in the future then $title may stay uninitialized
    $title = lang('Save and insert next');
}
```

Adminer has a generous line length limit of 200 characters.
Shorter lines are preferable but wrapping them at arbitrary points is unacceptable.
Proper line wrapping often requires refactoring, which has caused bugs in the past, so I hesitate to make changes purely for line length.

Lines are wrapped at the boundaries the expression already has, never at an arbitrary column:
before a `.`, `?` or `:` operator, which starts the continuation line indented by one more tab;
or by putting each argument or array element on its own line.
Trailing comments that make the line too long move above the statement.
Long queries are wrapped inside the string, with the continuation of a clause indented by one tab.
`lang('...')` must not be split between `lang(` and the closing `'` – `compile.php` matches it as text.

## Comments

All functions have doc-comments, but redundancy is avoided.
For example, `Db` methods are documented only in [`db.inc.php`](/adminer/include/db.inc.php), not in the drivers.
`@param` tags include only params with type [more specific](https://phpstan.org/writing-php-code/phpdoc-types) than the native type declaration or with a comment.
The doc-comments use [aliases](/conf/phpstan.neon) for complex arrays.
Doc-comments are imperative ("Get" instead of "Gets"), start with a capital letter, and do not end with a period.

Inline comments are useful for linking specifications but are generally avoided for explaining self-explanatory code.
They start with a lowercase letter and do not end with a period.

Comments starting with `//!` mean TODO.
Comments starting with `//~` are meant for debugging.

## Error Handling

Adminer strictly initializes all variables before use, which is [verified](/conf/phpstan.neon).
However, Adminer relies on the default value of uninitialized array items.
This approach leads to more readable code.
Consider the following examples:

```php
// Adminer style
if (extension_loaded("mysqli") && $_GET["ext"] != "pdo")

// Explicit isset
if (extension_loaded("mysqli") && (!isset($_GET["ext"]) || $_GET["ext"] != "pdo"))

// Possible since PHP 7.0
if (extension_loaded("mysqli") && ($_GET["ext"] ?? "") != "pdo")

// With idx() explained later
if (extension_loaded("mysqli") && idx($_GET, "ext") != "pdo")
```

Adminer [silences](/adminer/include/errors.inc.php) these errors, but only for undefined array keys - accessing an offset on null or using an undefined variable is still reported.
For cases where the whole array may be missing, Adminer defines [`idx()`](/adminer/include/functions.inc.php).
It uses `array_key_exists()` because `isset()` would make `idx(array(null), 0, '')` return an incorrect value.

Using `isset` can introduce bugs, such as in this case: `isset($rw["name"])`.
Here, I intended to check if `$row` contains `name`, but a typo in the variable name is silently ignored.
The same is true for `??`.
`idx()` doesn't have this problem because PHP reports an error for an undefined variable passed to it.
`empty()` is even worse and should be avoided in most cases.

Adminer uses `@` only where an error is unavoidable, such as when writing to files.
Even if you check whether a file is writable, a race condition exists between the check and the actual write operation.

## Escaping

Adminer does not implement automatic escaping.
When printing untrusted data (including e.g. table names), you must use `h()`, which escapes HTML special characters including `"` and `'` (it uses `str_replace` because it is much faster than `htmlspecialchars`).
Translations are an exception - they are trusted and printed unescaped, so they can contain HTML (a few of them do) and `lang()` must never be wrapped in `h()`.
To keep them usable elsewhere, `lang_format()` replaces `'` by `’` so that it can't break out of an attribute and also looks nicer; [compile.php](/compile.php) does the same replacement for single language versions, where `lang_format()` is not called.
HTML attributes containing a translation should therefore be delimited by `'`, and a translation printed inside a JavaScript string should still use `js_escape()` because the replacement doesn't cover `\` or newlines.
While a templating system would be useful, it would need to support streaming.
Adminer prints data immediately to display partial results when a query is slow.

When constructing SQL queries, use `q()` for strings and `idf_escape()` for identifiers.
Adminer requires full control when constructing queries, making the use of additional helpers challenging.

Query strings are escaped by `url_escape()`, which is deliberately much weaker than `urlencode()`.
Only `%`, `&`, `+`, `=`, `?` and `#` are significant in a query string.
`"`, `'`, `<`, `>`, space and everything outside printable ASCII are rewritten by the browser anyway, so escaping them keeps the generated URL byte-identical to the one the browser sends back - `remove_from_uri()` matches URLs as text and `redirect()` keys the flash messages by them.
Tabs and newlines must be escaped for a different reason: the browser removes them from an URL instead of escaping them.
Everything else stays verbatim, which makes URLs both shorter and readable: `where[0][col]=name` instead of `where%5B0%5D%5Bcol%5D=name`.
A space becomes `+` because it is two characters shorter than `%20`.
The hexadecimal digits are upper case to match the browser.
The escaped set is extended by `arg_separator.input` because a host can set it to e.g. `&;`; it can only be read, never set at runtime.

`url_escape()` is only for Adminer's own query string.
Path segments, an URL authority and external APIs (e.g. the AWS signature in [simpledb.php](/plugins/drivers/simpledb.php)) still need the strict `urlencode()` or `rawurlencode()`.
This is also why the function is not named `urlencode()` - the namespace fallback would silently retarget every unqualified call in the `Adminer` namespace, including the drivers.

Brackets stay verbatim in an URL but a parameter *name* is a different matter.
PHP decodes a parameter name once and only then parses the brackets, so a name must not contain `[`, `]` or `=` after that single decoding.
This is exactly what `bracket_escape()` is for, including a whole query string used as a name - `$unique_idf` in `val[...]` in [select.inc.php](/adminer/select.inc.php) - which is read back by `bracket_escape($idf, true)`.
The browser escapes the name once more when submitting the form and PHP undoes only that one layer.
`urlencode()` would work there too but it is longer, and this identifier is repeated in every cell of the result table.

## Values and Binary Data

A value makes a round trip: the database returns it, Adminer prints it to HTML and to URLs, the browser sends it back, and Adminer builds a condition from it.
Several helpers take part in this and it is easy to reach for the wrong one, because some of them are driven by the column type and some by the value itself.

`convert_field()` returns an SQL expression converting a column in the select so that the extension returns something PHP can work with; `unconvert_field()` is the inverse and wraps an already quoted SQL expression.
Whatever is read through `convert_field()` must be written back through `unconvert_field()`, and the value traveling in `where[]` is then encoded (hexadecimal in MySQL), not raw bytes.

`Driver::unconvertFunction()` is the display counterpart: it returns the HTML label printed in front of the edit input so that the user knows which function will be applied to the entered value.
It is never used to build a query, so adding a conversion means editing both - `unconvert_field()` performs it and `unconvertFunction()` announces it.

`Driver::value()` converts the fetched value in PHP instead of in SQL, where the extension itself returns an encoded form - PostgreSQL returns `bytea` as the text `\x...`.
It is applied when displaying a value, so the value carried in `where[]` is still the one the extension returned; call it explicitly where the actual bytes are needed, as [select.inc.php](/adminer/select.inc.php) does before hashing a long binary value by `MD5()`.

`q()` quotes a string for SQL and `Driver::quoteBinary()` quotes a byte string as a binary literal.

`is_blob()` asks about the column, `is_utf8()` asks about the value.
`is_blob()` matches `blob`, `bytea`, `raw` and `file`, plus `binary` and `image` in MS SQL; `binary` and `varbinary` are not matched elsewhere because MySQL converts them to hexadecimal instead.
`is_utf8()` is stricter than valid UTF-8 - it also rejects control characters, because its result is usually printed.
It answers "can this be treated as text", not "is this column binary".

Ask both questions before using `quoteBinary()`:

```php
is_blob($field) && !is_utf8($val) ? driver()->quoteBinary($val) : q($val)
```

Never decide by the value alone.
A binary literal is not a drop-in replacement for a string literal: `text = '\x616263'` is false in PostgreSQL because the literal is text there, and `'ABC' = X'616263'` is false in MySQL because a binary literal forces binary collation.
The type test also keeps the two encoded forms on the `q()` path where they belong - PostgreSQL `bytea` arrives as the ASCII `\x...` which is already a valid literal, and MySQL `binary` arrives hexadecimal and goes back through `unconvert_field()`.

SQLite is the exception.
It is dynamically typed, `x'...'` is a value and not a type specific literal, so `Db::quote()` returns it for any string failing `is_utf8()`; `PDO::quote()` even throws on a null byte, so both extensions need this.
`quoteBinary()` is therefore only useful there when the column is binary but the value is text, such as a text file uploaded to a `blob` column, which should be stored as a BLOB and not as TEXT.

`select_value()` shows the display side of the same distinction.
It calls `value()`, then replaces a value failing `is_utf8()` by `"\0"` so that it can't break the page, and `selectVal()` prints the number of bytes instead.

A column of a result of a query written by the user has no `Field`, so [print_select_result()](/adminer/include/editing.inc.php) asks the same questions through `Driver::typeName()`.
`Result::fetch_field()` reports the name used by the database in `native_type` and a driver overrides `typeName()` when its extensions report something else - MySQLi the type numbers of the protocol, PDO the names of its own dialect.

## Minimalism

Adminer is minimalist in every aspect - if something is unnecessary, it should not be included.
This philosophy extends to the UI, which remains as uncluttered as possible.
For example, index names are usually irrelevant compared to the columns they reference, so Adminer displays index names only in `title=""`.
The same principle applies to the code; for instance, `public` visibility is the default, so it does not need to be explicitly specified.
Many closing HTML tags are optional (e.g., `</li>` or `</html>`) and Adminer obviously doesn't print them.

The sizes of the releases are recorded in [versions.csv](/docs/versions.csv) by [versions.php](/docs/versions.php), which compiles the working tree before a release and, with `--all`, also the versions missing in the file.

If a feature can be implemented as a plugin, it is only added to the core if it benefits almost everyone.
For example, [sticky table headers](https://github.com/vrana/adminer/issues/918) are useful to all users and have been included, whereas a [dark mode switcher](https://github.com/vrana/adminer/issues/926) would clutter the UI and is only useful for some, so it remains a plugin.

## Dependencies

Adminer uses [Git submodules](https://git-scm.com/docs/git-submodule) for dependencies, predating [Composer](https://getcomposer.org/) and other package managers.
Submodules simplify development - for example, I can add a feature to the syntax highlighter, commit the change, and immediately use it in Adminer.
Adminer commits simply reference the current HEAD of the submodule, avoiding the need for frequent version releases, lock file updates, or other package management tasks.
Because many developers expect Composer to bootstrap a checkout, `composer install` initializes the submodules too - it just runs `git submodule update --init --recursive` (also available as `composer submodules`).
The dependencies are optional, so the command only prints a warning if it fails.
Each submodule sits where it is used: the syntax highlighter in [adminer/static/jush/](/adminer/static/jush/) so that the `adminer/` directory is self-contained, the two minifiers used only by [compile.php](/compile.php) in [conf/](/conf/).

Composer manages no runtime dependency but it does install the development tools - PHP_CS and PHPStan as `require-dev`, ESLint and Playwright by running `npm install` with [package.json](/package.json).
The packages are pinned to exact versions because the lock files are not committed: the constraints in [composer.json](/composer.json) and [package.json](/package.json) are what keep every checkout and CI on the same build, so updating a linter is a deliberate commit.
`composer outdated --direct` and `npm outdated` list the newer versions.
PHPCompatibility has no release supporting PHP_CodeSniffer 4 yet so it is pinned to a commit of its `develop` branch, which works the same way.
Use `composer install --no-dev` to bootstrap a checkout without them - the `submodules` script checks `COMPOSER_DEV_MODE` and skips the npm packages too, so only the submodules are always initialized.

## Tests

Adminer includes almost no unit tests ([tests/unit/](/tests/unit/) holds the few exceptions) but has extensive [end-to-end tests](/tests/) driven by [Playwright](https://playwright.dev/) in a headless browser.
[tests/README.md](/tests/README.md) describes how to run them and which database servers they need.
These tests verify correct behavior, including UI functionality, which is otherwise difficult to test.
They help detect even JavaScript errors in real-world use cases.

Code coverage is collected by Xdebug in every request, so it works with the tests as well as with clicking through Adminer by hand.
Open [tests/coverage.php](/tests/coverage.php) in a browser, click "Start new coverage", run the tests and reload the page - the report accumulates until it is started anew.
PHP must run with `xdebug.mode=coverage`, set in `php.ini` or by starting the development server by `php -d xdebug.mode=coverage -d opcache.enable=0 -S 127.0.0.1:8000`.
The page refuses to start a new coverage without it, because Xdebug would then only print a warning in every request, which is sent before the headers and breaks the pages.
OPcache must be disabled, otherwise it serves the cached files without compiling them, which is when Xdebug marks the not executed lines - all files would be reported as fully covered.
Adminer disables it itself when the coverage runs, the option only makes it explicit.
The files compiled before the coverage starts are always reported as fully covered: `adminer/index.php`, `editor/index.php` and `adminer/include/{bootstrap,coverage}.inc.php`.

The screenshots for the website are still recorded by [Katalon Recorder](https://katalon.com/katalon-recorder-ide) in [tests/screenshots.html](/tests/screenshots.html) because they need a manually prepared database.

The unit tests run from the command line by `composer test`.
They print the found errors and exit with a non-zero status, so they run also in CI.

## JavaScript

Adminer functions without JavaScript but is more user-friendly when JavaScript is enabled.
It does not rely on any framework but includes simple helpers like `qsa()`, a shorthand for `document.querySelectorAll()`, along with small functions that call these helpers.

Previously, these functions were bound directly in HTML (`<a onclick="tableClick()">`), but strict CSP enforcement made this impossible.
Adminer then registered event handlers using a short `<script>` element immediately following the relevant tag, typically using `qsl()` (query selector last).
That works but puts a `<script>`, each with its own `nonce`, all over the page.

Handlers are now registered by a `data-on<event>` attribute printed by `on()`:

```php
echo "<a href='#$id'" . on('click', 'showRow', $id) . ">" . lang('Warnings') . "</a>";
```

```html
<a href='#warnings' data-onclick='showRow("warnings")'>Warnings</a>
```

The handler can be any function declared by Adminer or by a plugin, in any file and in any `<script>`; no registration is needed (the delegated events are listed in [functions.js](/adminer/static/functions.js)).
A name which is not defined is reported by `console.error()` - the element would do nothing at all otherwise, which is easy to miss.
A show/hide link needs no handler: `bodyClick()` calls `toggle()` for every clicked `class='toggle'` link.

The attribute looks like a call but it is never executed as one: `delegateEvent()` in [functions.js](/adminer/static/functions.js) splits it by a regular expression and decodes the arguments by `JSON.parse()` after wrapping them in `[]`.
It walks from the event target up to the `<html>` element and calls the handler named by each `data-on<event>` attribute on the way.
The handler gets the arguments from the attribute followed by the event, which is the same signature as `partial()` produces, so the same function still works when registered by `qsl()`.
Returning anything means that the handler handled the event, so the handlers on ancestor elements are not called; returning false also prevents the default action (`addEventListener()` ignores the return value, unlike the `onclick` property).

The listener is registered on `document` by [functions.js](/adminer/static/functions.js) in `<head>`, so handlers work even for elements which are not parsed yet - unlike a `<script>`, which activates the handler only when the parser reaches it.
Prefer the attribute over a `<script>`; register a handler on a common ancestor only when the number of elements grows with the number of rows, like `tableClick` on the whole result table.
One-shot code (e.g. `tableCheck()`) still uses `script()`, as do plugins, which can keep using `qsl()`.

This is not a way around CSP: the attribute is data that the browser never executes and nothing is passed to `eval()` or `new Function()`.
`delegateEvent()` resolves the name only to an own non-configurable property of `window` holding a function, which is what a `function` declaration creates but no built-in is - don't widen this lookup, and don't use enumerability instead (`setTimeout` and `alert` are enumerable).
The arguments are decoded by `JSON.parse()`, so an injected `handler("x");alert(1)` is rejected there instead of running.
Don't put URLs in the arguments if the element can carry them in `href`.

`urlEscape()` is the counterpart of PHP's `url_escape()` and both must produce the same output for the same input.
GET forms are therefore sent by JavaScript: the browser would serialize them with full escaping, putting `where%5B0%5D%5Bcol%5D` back in the URL.
`bodySubmit()` serializes the form by `formData()` and navigates to the result instead; `ajaxForm()` reuses `formData()` for its request.
This is only an enhancement - without JavaScript the browser submits the form itself and everything works, just with a longer URL.

JavaScript code is split into [functions.js](/adminer/static/functions.js) (common utilities), [editing.js](/adminer/static/editing.js) (specific to Adminer or Adminer Editor) and [jump.js](/adminer/static/jump.js) (the Ctrl+K search box).
These files are concatenated during compilation since they depend on each other.

JavaScript code follows the coding style defined in [eslint.config.mjs](/conf/eslint.config.mjs), which `composer check` verifies by ESLint.
`composer install` fetches ESLint by npm, together with `@eslint/js`, `@stylistic/eslint-plugin` and `globals`, which ESLint doesn't ship but the config needs.
The formatting is checked by the preset of `@stylistic/eslint-plugin` with the options and overrides matching our style, except in the jush submodule which has its own style.
Run it by `npx eslint -c conf/eslint.config.mjs`, which prefers the local installation over a global one.
The config prepends the counterpart file to each of them by a processor, so ESLint sees the same code as the browser and shifts the reported line numbers back.

The code must not use anything newer than ES6, which the config pins by `ecmaVersion`.
Newer syntax is not just unsupported in older browsers, it is a parse error, so a single modern token disables all of Adminer's JavaScript instead of only the feature using it.
The bundled syntax highlighter [JUSH](https://github.com/vrana/jush) holds the same baseline.
Newer built-ins (e.g. `Object.entries()`) fail only at runtime but are avoided too, and ESLint doesn't report them.

Browser APIs are held to the same generation (April 2018 or newer), roughly Safari 10, Chrome 54 and Firefox 50 - `append()` and `replaceWith()` set that floor and are not worth trading back for `appendChild()`.
ESLint checks none of this, so newer APIs slip in easily: `classList.replace()` (Chrome 61) broke showing and hiding elements for three releases.
Where a newer API has an older equivalent, use the older one instead of feature-detecting: the version check goes through `ajax()`, which sends `X-Requested-With` only to our own origin so the cross-origin request stays simple and needs no preflight.
Feature-detect only when there is no alternative - the `insecure` class on `<html>` hides the copy icon when `navigator.clipboard` is missing, which covers both old browsers and insecure connections.

## Styles

Adminer generates simple HTML and styles it with basic CSS, respecting user preferences for dark mode.
Users can customize styles via `adminer.css`.
If styling an element without a class name is difficult, I generally accept patches that add meaningful class names.

## Translations

All user-visible strings should be translatable using `lang('')`.
This extracts them for translation and applies translations if available.

Translations are updated via [lang.php](/lang.php), which also checks for style consistency, such as matching punctuation.
Plurals are stored as arrays, with selection logic handled in [lang.inc.php](/adminer/include/lang.inc.php).
A translation may contain HTML only if the English string does.

Some keys are not messages but localization data: `'#,##0'` describes the digit grouping, `'0123456789'` the digits, `'$1-$3-$5'` and `'[yyyy]-mm-dd'` the date format in Editor.
The grouping uses the CLDR number pattern without the decimals, so `'#,##,##0'` formats 1234567 as 12,34,567.

Some translations are machine-translated by an AI model.
They are marked with a trailing comment naming the model, e.g. `'Condition' => 'Bedingung', // Claude Fable 5`.
Human translators are supposed to verify such translations and remove the comment.

Plugins extending [`Adminer\Plugin`](/adminer/include/plugin.inc.php) must ship their own translations in `$translations = array('en' => array('' => 'Plugin description'))` and use `$this->lang()`.
They cannot reuse Adminer translations, not even for a string which already exists in Adminer.
Plugins are not compiled but the identifiers in `lang()` are converted to numbers during compilation, so `Adminer\lang('Some string')` returns the untranslated English string in the compiled version.

The website translations are managed at https://www.adminer.org/en/translations/.

## Compilation

Adminer’s source code is divided into a manageable number of reasonably small files.
For simpler deployment, these files are bundled into a single `*.php` file by inlining `include` files.
Static files (`*.js`, `*.css`, images) are also inlined and served via the `?file=` route.
Their URL contains the version with a checksum of the files, e.g. `?file=functions.js&version=6.1.0-dev+1a2b3c4d`, so each build has its own URL, even a `-dev` one.
They are sent with a year-long expiration but some hosts forbid caching anything their interface generates, so a service worker ([`worker.js`](/adminer/static/worker.js)) keeps them in the Cache Storage, which those headers don't reach.
It is registered only by the compiled version and unregistered after the last logout, the development version unregisters it on every page in case a compiled version was served from the same URL.

Includes in Adminer start with `./` to bypass `include_path`, which is unrelated to compilation.

Code used only in one of the versions is marked by a condition on the `Adminer\DIR` constant, which the compiled file doesn't define.
`if (!defined('Adminer\DIR'))` marks code used only in the compiled version, `if (defined('Adminer\DIR'))` code used only in the development version, and the `else` branch of `if (defined('Adminer\DIR'))` code used only in the compiled version next to its development counterpart.
[compile.php](/compile.php) resolves these conditions instead of evaluating them at runtime, so they cost nothing in the compiled file, and it fails if any of them survives.
[adminer/index.php](/adminer/index.php) uses `!defined('Adminer\DIR')` in its plain meaning, so that the tests can define the constant before including the file; `compile.php` removes that block before resolving the rest.

Compilation also [shrinks](https://github.com/vrana/PhpShrink) PHP code by removing whitespace, comments, and shortening variable names.
Compressed data is encoded to a 93-character alphabet (newline and printable ASCII except space, `'` and `\`), so it doesn't need escaping in single-quoted PHP strings.
This makes the compiled file valid UTF-8 which also survives stripping trailing whitespace.

Translations used to occupy a large portion of the compiled file.
In the source code, translations map English strings to localized versions.
During compilation, identifiers are converted to numbers, and translations are deflate-compressed to save space.
Every language except English is compressed with the English translation as a preset dictionary, which saves 13% of their size, so English is decompressed first to serve as the dictionary.
This data is decompressed into a session variable at runtime to improve performance.
A single-language compilation is also possible to create even smaller files.

`compile.php` outputs the compiled file to the current directory, but it does not need to be run from Adminer’s directory.
I often run it from a separate directory to prepare releases (32 files) or test versions of Adminer.

## Version Check

Adminer checks for new versions via [adminer.org/version/](https://www.adminer.org/version/).
However, this means that adminer.org has access to the IP addresses of Adminer installations.
I do not review logs with this information, and no one else has access to the server.
A [plugin](/plugins/version-noverify.php) disables version checks, but users should verify versions by other means to ensure security updates.
There's also a [plugin](/plugins/version-github.php) checking for new versions [from GitHub](https://github.com/vrana/adminer/releases).

The check runs once a day.
A security release can be announced in advance: the response then contains its time in `next` (Unix timestamp) and `next_release()` displays a countdown next to the version.
The result of the check expires at that time, so the new version is noticed right after its release. If the release is late then the check repeats hourly.
The announcement is also published as a GitHub pre-release tagged `announcement-YYYY-MM-DD-HHMM` (UTC), which puts it in the RSS and which the plugin reads.

The list of loaded plugins marks official plugins not matching the current Adminer version.
This check is fully offline: Adminer ships with checksums of its plugins in `Plugins::officialChecksums()` (crc32 computed after removing `\r` and the `$translations` property, so translations don't outdate a plugin), and nothing about the used plugins is ever transmitted.
The uncompiled version computes the checksums from the `plugins/` directory, `compile.php` inlines them into the compiled file, so they never need to be regenerated by hand.

The used `adminer.css` and `adminer-dark.css` are checked the same way in `official_design_checksums()`.
Because all designs share these filenames, they are identified by the `/* Adminer design <name> */` comment which every design in `designs/` starts with; designs without it are never reported.

## Commits

Every commit should do only one thing and be as small as possible.
An [example](https://github.com/peterpp/jush/commit/2de4bac) of a poor commit in a related project describes one useful change in the description but actually does three things:

- Adds dark mode, which is desired.
- Randomly changes some colors in light mode.
- Changes indentation in some files, making them inconsistent with everything else.

This commit should be split into three, and I would accept only the change that is actually described.

If a change modifies Adminer’s behavior for end users, it should be documented in [CHANGELOG](/CHANGELOG.md) in the same commit.
This is quite important - I often blame lines in the changelog to see what they actually modified.
Changes that are invisible to users (such as refactorings) shouldn’t be documented here; the commit log is sufficient for them.

Commit messages should start with a capital letter, and the first line shouldn’t end with a period.
There is no strict line length limit, but be reasonable.
If the commit is specific to a particular area (e.g., SQLite or CSS), the message should be formatted as `Area: Message`.
A detailed description is rarely used, except when linking to other commits (use the first seven characters of the SHA in this case).

If a commit addresses a bug, it should be marked as `(bug #n)` or `(fix #n)` if it fixes the bug.

Always diff your changes before committing.
This helps catch errors, such as forgotten debug code.
