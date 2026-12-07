# EMu REST API examples

Working examples of talking to [Axiell's EMu REST API][docs], in PHP and in
TypeScript. Each example is a small, self-contained function with the API's
quirks documented inline; the tests alongside them double as usage examples.
[Usage](#usage) shows them chained together into a script.

[docs]: https://help.emu.axiell.com/emurestapi/latest/

## What's covered

| Operation | PHP | Node |
| --- | --- | --- |
| Authorization (JWT) | [`src/Tokens/Auth.php`](php/src/Tokens/Auth.php) | [`src/tokens/auth.ts`](node/src/tokens/auth.ts) |
| Retrieve a single record | [`src/Texpress/Retrieve.php`](php/src/Texpress/Retrieve.php) | [`src/texpress/retrieve.ts`](node/src/texpress/retrieve.ts) |
| Search a module | [`src/Texpress/Search.php`](php/src/Texpress/Search.php) | [`src/texpress/search.ts`](node/src/texpress/search.ts) |

Not implemented yet, in either language:

- Insert (no key), Insert/Replace
- Edit
- Delete

## Three things worth knowing

These cost us time, so they are called out here as well as in the code.

1. **The auth token comes back in a response header, not the response body.**
   Read `Authorization` off the response to the `POST /{tenant}/tokens` request.

2. **A search is a POST, not a GET.** The [Texpress documentation][search] is
   unclear on this. Send a `POST` with `X-HTTP-Method-Override: GET` and a
   form-encoded body; a plain `GET` will not do what you want. See the
   [Override appendix][override].

3. **Tokens renew themselves.** When a token is created with `renew` enabled
   (the default in these examples), every subsequent response carries a fresh
   `Authorization` header with an updated expiry. Pass it to the next request
   instead of authenticating again — the retrieve and search examples return it
   alongside the data for exactly this reason.

[search]: https://help.emu.axiell.com/emurestapi/latest/04-Resources-Texpress.html#search
[override]: https://help.emu.axiell.com/emurestapi/latest/05-Appendices-Override.html

## Setup

Both examples read their settings from a `.env` file in their own directory.

```bash
cp php/.env.example php/.env     # then fill it in
cp node/.env.example node/.env   # then fill it in
```

`EMUAPI_PORT` can be left empty if your API is served on the default port.
Credentials are only needed for the integration tests; see below.

## PHP

Requires PHP 8.2 or newer and [Composer](https://getcomposer.org/).

```bash
cd php
composer install
composer test
```

| Command | What it does |
| --- | --- |
| `composer test` | Runs the mocked tests. No credentials needed. |
| `composer test:integration` | Runs the tests that hit a real EMu. |
| `composer test:all` | Both. |
| `composer example` | Runs [`example.php`](php/example.php) end to end against your tenant. |
| `composer lint` | Checks formatting with [Pint](https://laravel.com/docs/pint). |
| `composer lint:fix` | Fixes formatting. |

## Node

Requires Node 18 or newer, for native `fetch` and `AbortSignal.timeout`.

```bash
cd node
npm install
npm test
```

| Command | What it does |
| --- | --- |
| `npm test` | Runs the mocked tests. No credentials needed. |
| `npm run test:one -- <path> [-t <name>]` | Runs one file, or one test, with each test name printed. |
| `npm run test:integration` | Runs the tests that hit a real EMu. |
| `npm run test:one:integration -- <path> [-t <name>]` | Same as `test:one`, for the integration tests. |
| `npm run example` | Runs [`src/index.ts`](node/src/index.ts) end to end against your tenant. |
| `npm run typecheck` | Typechecks without emitting. |
| `npm run lint` | Lints with ESLint. |
| `npm run format` / `npm run format:fix` | Checks / applies Prettier formatting. |

## Usage

Each example makes a single request. A real script chains them: authenticate
once, then pass the token that each response hands back to the next request
(point 3 above). The scripts below do that in each language: get a token, search
`eparties` for people named Smith, then retrieve the first match.

### PHP

This is [`example.php`](php/example.php), less its header comment. Run it from
the `php` directory with `composer example`.

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Dotenv\Dotenv;
use EMuRestApi\Config;
use EMuRestApi\Texpress\Retrieve;
use EMuRestApi\Texpress\Search;
use EMuRestApi\Tokens\Auth;

// Report a failure as one line rather than an uncaught-exception stack trace.
set_exception_handler(function (Throwable $e): void {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
});

// Nothing in src/ reads .env for you, so load it before calling anything.
Dotenv::createImmutable(__DIR__)->load();

// 1. Authenticate. setToken() also takes a timeout in minutes (default 30)
//    and renew (default true).
$auth = new Auth();
$auth->setToken(Config::required('EMUAPI_USER'), Config::required('EMUAPI_PASSWORD'));
$authToken = $auth->token();

// 2. Search a module. The form parameters go in as an array.
$found = (new Search())->resource($authToken, 'eparties', [
    'filter' => '{"AND":[{"data.NamLast":{"exact":{"value": "Smith"}}}]}',
    'sort' => '[{"data.NamFirst":{"order":"asc"}}]',
    'limit' => 5,
]);
$authToken = $found['authToken'];
echo "search matched {$found['data']['hits']} record(s)\n";

$irn = $found['data']['matches'][0]['data']['irn']['id'] ?? null;
if ($irn === null) {
    exit("nothing to retrieve; try a different filter\n");
}

// 3. Retrieve that record, passing along the token the search handed back.
//    Pass [] instead of a field list to get the whole record.
$retrieved = (new Retrieve())->record($authToken, 'eparties', $irn, ['id', 'data.NamFullName']);
print_r($retrieved['data']);

// $retrieved['authToken'] is the token for your next request.
```

`Search::resource()` and `Retrieve::record()` both return an array with two
keys: `data`, the decoded JSON response, and `authToken`, the token for the next
request. They throw `InvalidArgumentException` when an argument is missing, and
`RuntimeException` when the API can't be reached or returns an error status.

### Node

This is a trimmed-down [`src/index.ts`](node/src/index.ts), which you can run
as it is with `npm run example`. To write your own, put it in `node/src` so the
imports resolve, and run it from the `node` directory with
`npx ts-node src/<your-file>.ts`; the `.env` file is read from the directory
you run it in.

```ts
import { credentials } from "./config"
import { getRecord } from "./texpress/retrieve"
import { search } from "./texpress/search"
import { getAuthToken } from "./tokens/auth"

async function main(): Promise<void> {
  // 1. Authenticate. getAuthToken() also takes a timeout in minutes
  //    (default 30) and renew (default true).
  const { user, password } = credentials()
  let authToken = await getAuthToken(user, password)

  // 2. Search a module. Each form parameter is a { key, value } pair of strings.
  const found = await search(authToken, "eparties", [
    { key: "filter", value: '{"AND":[{"data.NamLast":{"exact":{"value": "Smith"}}}]}' },
    { key: "sort", value: '[{"data.NamFirst":{"order":"asc"}}]' },
    { key: "limit", value: "5" },
  ])
  authToken = found.authToken
  console.log(`search matched ${found.results.hits} record(s)`)

  const irn = found.results.matches[0]?.data.irn.id
  if (!irn) {
    console.log("nothing to retrieve; try a different filter")
    return
  }

  // 3. Retrieve that record, passing along the token the search handed back.
  //    Pass [] instead of a field list to get the whole record.
  const retrieved = await getRecord(authToken, "eparties", irn, ["id", "data.NamFullName"])
  console.log(JSON.stringify(retrieved.record, null, 2))

  // retrieved.authToken is the token for your next request.
}

main().catch((error: unknown) => {
  console.error(error)
  process.exitCode = 1
})
```

`search()` resolves to `{ results, authToken }` and `getRecord()` to
`{ record, authToken }`. The shapes of `results` and `record` are declared in
[`src/texpress/types.ts`](node/src/texpress/types.ts) but not checked at
runtime; add the fields you use there. Both functions throw an `Error` when an
argument is missing or the API returns an error status, with the status and
response body in the message. An unreachable host shows up as `fetch failed`,
with the detail on `error.cause`.

## How the tests are organised

The tests are the usage examples, so they are written to be read:

- **`*.test.ts` and `tests/Unit`** mock the HTTP layer. They run on a fresh
  clone with no credentials and no EMu installation, and they assert on the
  exact request each example sends — method, URL, headers and body — which is
  usually the part you want to copy. These are what CI runs.

- **`*.integration.test.ts` and `tests/Integration`** send real requests. They
  skip themselves unless `.env` holds working credentials, so they are safe to
  leave in place. `EMUAPI_TEST_IRN` points the retrieve test at a record that
  exists in your tenant.

### Running one test

In `node`, `test:one` takes a file and an optional test name, and prints each
test name as it runs:

```bash
npm run test:one -- src/tokens/auth.test.ts                          # one file
npm run test:one -- src/tokens/auth.test.ts -t "omits the port"      # one test
```

The path is a regex matched against the file path rather than a literal path, so
`npm run test:one -- tokens` runs everything under that directory. `-t` matches
on a substring of the test name; the other tests in the file are reported as
skipped. Note that `test:one` uses the default config, so it will not find an
integration test; those have their own script:

```bash
npm run test:one:integration -- src/tokens/auth.integration.test.ts
```

In `php`, Pest takes a path, and `--filter` narrows to one test:

```bash
./vendor/bin/pest tests/Unit/AuthTest.php
./vendor/bin/pest tests/Unit/AuthTest.php --filter="rejects missing credentials"
```

## License

MIT. See [LICENSE](LICENSE).
