# EMu REST API examples

Working examples of talking to [Axiell's EMu REST API][docs], in PHP and in
TypeScript. Each example is a small, self-contained function with the API's
quirks documented inline; the tests alongside them double as usage examples.
[Usage](#usage) shows them chained together into a script.

> [!IMPORTANT]
> **You must sign out every time you finish using the API.** Every token holds
> one of the EMu server's licensed sessions until it is signed out or expires,
> and those sessions are shared by everyone who uses the server. A script that
> signs in and never signs out can lock every other user out. Sign in once,
> reuse the token, and sign out with `DELETE /{tenant}/tokens/{id}` when you are
> done. Point 4 under [Four things worth knowing](#four-things-worth-knowing)
> has the details.

[docs]: https://help.emu.axiell.com/emurestapi/latest/

## What's covered

| Operation | PHP | Node |
| --- | --- | --- |
| Authorization (JWT) | [`src/Tokens/Auth.php`](php/src/Tokens/Auth.php) | [`src/tokens/auth.ts`](node/src/tokens/auth.ts) |
| Authorization with a passcode | [`src/Tokens/Auth.php`](php/src/Tokens/Auth.php) | [`src/tokens/auth.ts`](node/src/tokens/auth.ts) |
| Retrieve a single record | [`src/Texpress/Retrieve.php`](php/src/Texpress/Retrieve.php) | [`src/texpress/retrieve.ts`](node/src/texpress/retrieve.ts) |
| Search a module | [`src/Texpress/Search.php`](php/src/Texpress/Search.php) | [`src/texpress/search.ts`](node/src/texpress/search.ts) |
| Sign out (delete a token) | [`src/Tokens/Auth.php`](php/src/Tokens/Auth.php) | [`src/tokens/auth.ts`](node/src/tokens/auth.ts) |

Not implemented yet, in either language:

- Insert (no key), Insert/Replace
- Edit
- Delete

## Four things worth knowing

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

4. **You must sign out every time you finish.** Every token holds one of the
   EMu server's licensed concurrent sessions until it is signed out or expires,
   and the licence is shared by everyone who uses the server. A script that
   just stops keeps its session until the token times out; a few of those and
   every new sign-in fails with "All sessions are currently being used". The
   server grants whatever `timeout` a client asks for, so these examples leave
   it out and the tenant's default applies. Sign out with
   [`DELETE /{tenant}/tokens/{id}`][delete], which ends the session at once. The token's id is its `jti` claim, and it
   stays the same when `renew` hands you a new token, so sign out with the
   latest one. Never use the other form, `DELETE /{tenant}/tokens` with no id:
   it deletes all of the caller's tokens, and when the caller is the tenant's
   admin account it signs out every user of the tenant.

[search]: https://help.emu.axiell.com/emurestapi/latest/04-Resources-Texpress.html#search
[override]: https://help.emu.axiell.com/emurestapi/latest/05-Appendices-Override.html
[delete]: https://help.emu.axiell.com/emurestapi/latest/04-Resources-Tokens.html#delete
[passcode]: https://help.emu.axiell.com/emurestapi/latest/04-Resources-Tokens.html#passcode

## Setup

Both examples read their settings from a `.env` file in their own directory.

```bash
cp php/.env.example php/.env     # then fill it in
cp node/.env.example node/.env   # then fill it in
```

`EMUAPI_PORT` can be left empty if your API is served on the default port.

To sign in, set either `EMUAPI_PASSCODE`, or `EMUAPI_USER` and
`EMUAPI_PASSWORD`. When a passcode is set, the examples and the integration
tests use it. A [passcode][passcode] is a username, password and expiry time,
encrypted with the tenant's key; whoever runs your EMu REST API builds it for
you. The mocked tests need neither; see below.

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
(point 3 above), and sign out at the end (point 4). The scripts below do that
in each language: get a token, search `eparties` for people named Smith,
retrieve the first match, then sign out.

### PHP

This is [`example.php`](php/example.php), less its header comment. Run it from
the `php` directory with `composer example`.

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Dotenv\Dotenv;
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

// 1. Authenticate, with the passcode in .env if there is one, otherwise its
//    username and password. signIn() keeps the defaults: renew on, and the
//    tenant's own timeout. setToken() and setTokenWithPasscode() take both.
$auth = new Auth();
$auth->signIn();
$authToken = $auth->token();

try {
    // 2. Search a module. The form parameters go in as an array.
    $found = (new Search())->resource($authToken, 'eparties', [
        'filter' => '{"AND":[{"data.NamLast":{"exact":{"value": "Smith"}}}]}',
        'sort' => '[{"data.NamFirst":{"order":"asc"}}]',
        'limit' => 5,
    ]);
    $authToken = $found['authToken'];
    echo "search matched {$found['data']['hits']} record(s)\n";

    $id = $found['data']['matches'][0]['data']['irn']['id'] ?? null;
    if ($id === null) {
        echo "nothing to retrieve; try a different filter\n";
    } else {
        // 3. Retrieve that record, passing along the token the search handed back.
        //    The match's id is a URI such as "emu:/mymuseum/eparties/2361", so
        //    take the irn off the end of it. Pass [] instead of a field list to
        //    get the whole record.
        $irn = Retrieve::irnFromId($id);
        $retrieved = (new Retrieve())->record($authToken, 'eparties', $irn, ['id', 'data.NamFullName']);
        $authToken = $retrieved['authToken'];
        print_r($retrieved['data']);
    }
} finally {
    // 4. Sign out, even when something above failed. The token holds one of the
    //    EMu licence's concurrent sessions until it is signed out or expires, so
    //    a script that just stops keeps that session in use. (exit() would skip
    //    this block, which is why the "nothing to retrieve" case does not use it.)
    $auth->signOut($authToken);
    echo "signed out\n";
}
```

`Auth::signIn()` signs in with whatever `.env` holds. To pass a username and
password or a passcode yourself, or to set a timeout or renew, call
`setToken()` or `setTokenWithPasscode()` instead.

`Search::resource()` and `Retrieve::record()` both return an array with two
keys: `data`, the decoded JSON response, and `authToken`, the token for the next
request. A search match's `data.irn.id` is a URI such as
`emu:/mymuseum/eparties/2361`; `Retrieve::irnFromId()` gives the irn that
`record()` takes. `Auth::signOut()` takes the latest token. They all throw
`InvalidArgumentException` when an argument is missing, and `RuntimeException`
when the API can't be reached or returns an error status.

The sign-out goes in a `finally` block so that it runs even when a request
fails. Note that `exit()` skips `finally` blocks in PHP, so don't exit from
inside the `try`.

### Node

This is a trimmed-down [`src/index.ts`](node/src/index.ts), which you can run
as it is with `npm run example`. To write your own, put it in `node/src` so the
imports resolve, and run it from the `node` directory with
`npx ts-node src/<your-file>.ts`; the `.env` file is read from the directory
you run it in.

```ts
import { getRecord, irnFromId } from "./texpress/retrieve"
import { search } from "./texpress/search"
import { signIn, signOut } from "./tokens/auth"

async function main(): Promise<void> {
  // 1. Authenticate, with the passcode in .env if there is one, otherwise its
  //    username and password.
  let authToken = await signIn()

  try {
    // 2. Search a module. Each form parameter is a { key, value } pair of strings.
    const found = await search(authToken, "eparties", [
      { key: "filter", value: '{"AND":[{"data.NamLast":{"exact":{"value": "Smith"}}}]}' },
      { key: "sort", value: '[{"data.NamFirst":{"order":"asc"}}]' },
      { key: "limit", value: "5" },
    ])
    authToken = found.authToken
    console.log(`search matched ${found.results.hits} record(s)`)

    const id = found.results.matches[0]?.data.irn.id
    if (!id) {
      console.log("nothing to retrieve; try a different filter")
      return
    }

    // 3. Retrieve that record, passing along the token the search handed back.
    //    The id is a URI such as "emu:/mymuseum/eparties/2361"; irnFromId()
    //    takes the irn off the end. Pass [] instead of a field list to get the
    //    whole record.
    const irn = irnFromId(id)
    const retrieved = await getRecord(authToken, "eparties", irn, ["id", "data.NamFullName"])
    authToken = retrieved.authToken
    console.log(JSON.stringify(retrieved.record, null, 2))
  } finally {
    // 4. Sign out with the latest token, even when a request above failed.
    await signOut(authToken)
  }
}

main().catch((error: unknown) => {
  console.error(error)
  process.exitCode = 1
})
```

`signIn()` signs in with whatever `.env` holds and resolves to the token. To
pass a username and password or a passcode yourself, or to set a timeout or
renew, call `getAuthToken()` or `getAuthTokenWithPasscode()` instead.

`search()` resolves to `{ results, authToken }` and `getRecord()` to
`{ record, authToken }`; `signOut()` takes the latest `authToken`. A search
match's `data.irn.id` is a URI such as `emu:/mymuseum/eparties/2361`;
`irnFromId()` gives the irn that `getRecord()` takes. The shapes of `results`
and `record` are declared in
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
  leave in place. Each kind of sign-in is tested when `.env` holds what it
  needs, and the other tests sign in the way the examples do.
  `EMUAPI_TEST_IRN` points the retrieve test at a record that exists in your
  tenant.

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
