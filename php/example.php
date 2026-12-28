<?php

/**
 * A runnable end-to-end example: get a token, search a module, read one of the
 * records that came back, passing the refreshed token along as you go, then
 * sign out.
 *
 * Copy .env.example to .env and fill it in, then run: composer example
 */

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
