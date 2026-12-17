<?php

/**
 * Hits a real EMu REST API. Skipped unless php/.env holds working credentials.
 *
 * Run just these with: ./vendor/bin/pest --group=integration
 */

use EMuRestApi\Tokens\Auth;

beforeEach(fn () => resetEmuApi());

// Each token holds one of the EMu licence's concurrent sessions until it
// expires, so every test signs out when it finishes, pass or fail.
afterEach(function () {
    if (!empty($this->authToken)) {
        (new Auth())->signOut($this->authToken);
    }
});

test('test that token() returns an Authorization bearer token', function () {
    $auth = new Auth();
    $auth->setToken($_ENV['EMUAPI_USER'], $_ENV['EMUAPI_PASSWORD']);
    $authToken = $this->authToken = $auth->token();

    expect($authToken)->not->toBeEmpty();
    expect($authToken)->toContain('Bearer');
})->group('integration')->skip(fn () => missingLiveCredentials(), NO_LIVE_CREDENTIALS);

test('test that signOut() ends the token\'s session', function () {
    $auth = new Auth();
    $auth->setToken($_ENV['EMUAPI_USER'], $_ENV['EMUAPI_PASSWORD']);
    $authToken = $auth->token();

    $auth->signOut($authToken);
    expect($auth->token())->toBeNull();

    // The token is gone, so even signing out again is refused.
    expect(fn () => (new Auth())->signOut($authToken))
        ->toThrow(RuntimeException::class, '401');
})->group('integration')->skip(fn () => missingLiveCredentials(), NO_LIVE_CREDENTIALS);
