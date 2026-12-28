<?php

/**
 * Usage example for EMuRestApi\Tokens\Auth, exercised against a mocked API so
 * that it runs without a live EMu installation. The equivalent tests against a
 * real tenant are in tests/Integration/AuthTest.php.
 */

use EMuRestApi\Tokens\Auth;
use GuzzleHttp\Psr7\Response;

afterEach(fn () => resetEmuApi());

/**
 * A token shaped like the API's: a JWT whose payload carries the given claims.
 */
function fakeToken(array $claims): string
{
    $segment = fn (array $value) => rtrim(strtr(base64_encode(json_encode($value)), '+/', '-_'), '=');

    return 'Bearer ' . $segment(['alg' => 'HS256', 'typ' => 'JWT']) . '.' . $segment($claims) . '.signature';
}

const TOKEN_JTI = 'emu:/mymuseum/tokens/ca343114-7aa2-45a5-b3cf-9cfb1213a84e';

test('setToken() reads the Bearer token from the Authorization response header', function () {
    // The token comes back in a header, not in the body.
    $sent = mockEmuApi([
        new Response(200, ['Authorization' => 'Bearer header.payload.signature']),
    ]);

    $auth = new Auth();
    $auth->setToken('username', 'password');

    expect($auth->token())->toBe('Bearer header.payload.signature');

    // Check the request the example actually sent.
    $request = $sent[0]['request'];
    expect($request->getMethod())->toBe('POST');
    expect((string) $request->getUri())->toBe('http://emu.example.test:8080/mymuseum/tokens');
    expect($request->getHeaderLine('Content-Type'))->toBe('application/json');
    // No timeout is sent unless one is asked for, so the tenant's default applies.
    expect(json_decode((string) $request->getBody(), true))->toBe([
        'username' => 'username',
        'password' => 'password',
        'renew' => true,
    ]);
});

test('setToken() passes the timeout and renew options through', function () {
    $sent = mockEmuApi([new Response(200, ['Authorization' => 'Bearer abc'])]);

    (new Auth())->setToken('username', 'password', timeout: 5, renew: false);

    expect(json_decode((string) $sent[0]['request']->getBody(), true))
        ->toMatchArray(['timeout' => 5, 'renew' => false]);
});

test('token() is null until a token has been fetched', function () {
    expect((new Auth())->token())->toBeNull();
});

test('setToken() rejects missing credentials', function () {
    fakeEmuEnv();

    expect(fn () => (new Auth())->setToken('', 'password'))
        ->toThrow(InvalidArgumentException::class, 'no username provided!');
    expect(fn () => (new Auth())->setToken('username', ''))
        ->toThrow(InvalidArgumentException::class, 'no password provided!');
});

test('setToken() complains when the tenant is not configured', function () {
    fakeEmuEnv();
    $_ENV['EMUAPI_TENANT'] = '';

    expect(fn () => (new Auth())->setToken('username', 'password'))
        ->toThrow(RuntimeException::class, 'missing EMUAPI_TENANT!');
});

test('setToken() reports an API error rather than swallowing it', function () {
    mockEmuApi([new Response(401, [], '{"error":"invalid credentials"}')]);

    expect(fn () => (new Auth())->setToken('username', 'wrong-password'))
        ->toThrow(RuntimeException::class, 'Error getting emurestapi auth token');
});

test('setToken() complains when the response has no Authorization header', function () {
    mockEmuApi([new Response(200)]);

    expect(fn () => (new Auth())->setToken('username', 'password'))
        ->toThrow(RuntimeException::class, 'Authorization header missing');
});

test('setTokenWithPasscode() sends the passcode in place of a username and password', function () {
    $sent = mockEmuApi([
        new Response(200, ['Authorization' => 'Bearer header.payload.signature']),
    ]);

    $auth = new Auth();
    $auth->setTokenWithPasscode('bXlwYXNzY29kZQ==');

    expect($auth->token())->toBe('Bearer header.payload.signature');

    $request = $sent[0]['request'];
    expect($request->getMethod())->toBe('POST');
    expect((string) $request->getUri())->toBe('http://emu.example.test:8080/mymuseum/tokens');
    expect(json_decode((string) $request->getBody(), true))->toBe([
        'passcode' => 'bXlwYXNzY29kZQ==',
        'renew' => true,
    ]);
});

test('setTokenWithPasscode() passes the timeout and renew options through', function () {
    $sent = mockEmuApi([new Response(200, ['Authorization' => 'Bearer abc'])]);

    (new Auth())->setTokenWithPasscode('bXlwYXNzY29kZQ==', timeout: 5, renew: false);

    expect(json_decode((string) $sent[0]['request']->getBody(), true))
        ->toMatchArray(['timeout' => 5, 'renew' => false]);
});

test('setTokenWithPasscode() rejects a missing passcode without sending anything', function () {
    $sent = mockEmuApi([]);

    expect(fn () => (new Auth())->setTokenWithPasscode(''))
        ->toThrow(InvalidArgumentException::class, 'no passcode provided!');
    expect($sent)->toHaveCount(0);
});

test('setTokenWithPasscode() reports a refused passcode', function () {
    // An expired passcode, or one missing from passcodes.accept, gets a 403.
    mockEmuApi([new Response(403, [], '{"error":"passcode refused"}')]);

    expect(fn () => (new Auth())->setTokenWithPasscode('bXlwYXNzY29kZQ=='))
        ->toThrow(RuntimeException::class, 'Error getting emurestapi auth token');
});

test('signIn() uses EMUAPI_PASSCODE when it is set', function () {
    $sent = mockEmuApi([new Response(200, ['Authorization' => 'Bearer abc'])]);
    $_ENV['EMUAPI_PASSCODE'] = 'bXlwYXNzY29kZQ==';

    (new Auth())->signIn();

    expect(json_decode((string) $sent[0]['request']->getBody(), true))->toBe([
        'passcode' => 'bXlwYXNzY29kZQ==',
        'renew' => true,
    ]);
});

test('signIn() uses EMUAPI_USER and EMUAPI_PASSWORD when there is no passcode', function () {
    $sent = mockEmuApi([new Response(200, ['Authorization' => 'Bearer abc'])]);

    (new Auth())->signIn();

    expect(json_decode((string) $sent[0]['request']->getBody(), true))->toBe([
        'username' => 'username',
        'password' => 'password',
        'renew' => true,
    ]);
});

test('signIn() says what is missing when there is neither', function () {
    $sent = mockEmuApi([]);
    unset($_ENV['EMUAPI_USER']);

    expect(fn () => (new Auth())->signIn())
        ->toThrow(RuntimeException::class, 'missing EMUAPI_USER!');
    expect($sent)->toHaveCount(0);
});

test('tokenId() reads the token\'s id from its jti claim', function () {
    expect(Auth::tokenId(fakeToken(['jti' => TOKEN_JTI])))
        ->toBe('ca343114-7aa2-45a5-b3cf-9cfb1213a84e');
});

test('tokenId() rejects something that is not a JWT, or has no jti', function () {
    expect(fn () => Auth::tokenId('Bearer abc'))
        ->toThrow(InvalidArgumentException::class, 'expected a JWT');
    expect(fn () => Auth::tokenId('Bearer abc.%%%.def'))
        ->toThrow(InvalidArgumentException::class, 'could not read the claims');
    expect(fn () => Auth::tokenId(fakeToken(['sub' => 'emu:/mymuseum/users/barney'])))
        ->toThrow(InvalidArgumentException::class, 'no jti claim');
});

test('signOut() deletes the token by its id, authorised by the token itself', function () {
    $token = fakeToken(['jti' => TOKEN_JTI]);
    $sent = mockEmuApi([
        new Response(200, ['Authorization' => $token]),
        new Response(200),
    ]);

    $auth = new Auth();
    $auth->setToken('username', 'password');
    $auth->signOut($auth->token());

    $request = $sent[1]['request'];
    expect($request->getMethod())->toBe('DELETE');
    expect((string) $request->getUri())
        ->toBe('http://emu.example.test:8080/mymuseum/tokens/ca343114-7aa2-45a5-b3cf-9cfb1213a84e');
    expect($request->getHeaderLine('Authorization'))->toBe($token);

    // The token is gone on the server, so Auth forgets it too.
    expect($auth->token())->toBeNull();
});

test('signOut() rejects a missing token without sending anything', function () {
    $sent = mockEmuApi([]);

    expect(fn () => (new Auth())->signOut(''))
        ->toThrow(InvalidArgumentException::class, 'no auth token provided!');
    expect($sent)->toHaveCount(0);
});

test('signOut() reports a token that has already expired or been signed out', function () {
    // The API answers 401 for a token it no longer knows.
    mockEmuApi([new Response(401)]);

    expect(fn () => (new Auth())->signOut(fakeToken(['jti' => TOKEN_JTI])))
        ->toThrow(RuntimeException::class, 'Error signing out of emurestapi');
});
