<?php

/**
 * A runnable end-to-end example: get a token, search a module, then read one of
 * the records that came back, passing the refreshed token along as you go.
 *
 * Copy .env.example to .env and fill it in, then run: composer example
 */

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
