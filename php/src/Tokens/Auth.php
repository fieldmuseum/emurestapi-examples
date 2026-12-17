<?php

/**
 * This file shows how to get a JWT for authentication to the EMu REST API.
 *
 * A key thing to note is that when you do a POST request to get the Bearer token,
 * you'll need to get the token from the "Authorization" response header. Don't look
 * in the response body.
 *
 * Check out your options for the auth token here, specifically the timeout and renew
 * options. If renew is set to true, then new auth tokens will be generated (with
 * updated expiry time) with each request and you can just pass the new Authorization
 * header from request to request. See Retrieve.php and Search.php for how that is done.
 *
 * You MUST sign out with signOut() every time you finish. Each token holds one
 * of the EMu server's licensed concurrent sessions until it is signed out or
 * expires, and the licence covers every user of the server, not just you. A
 * script that just stops keeps its session until the token times out, and a
 * few of those lock everyone out: every new sign-in fails with "All sessions
 * are currently being used".
 *
 * Leave the timeout out unless you have a reason to change it. The server
 * grants whatever you ask for, so a long timeout holds a session that long.
 * @link https://help.emu.axiell.com/emurestapi/latest/04-Resources-Tokens.html#username-password
 */

namespace EMuRestApi\Tokens;

use EMuRestApi\Config;
use GuzzleHttp\Exception\GuzzleException;
use InvalidArgumentException;
use RuntimeException;

class Auth
{
    /**
     * The Authorization Bearer token
     */
    protected ?string $authToken = null;

    /**
     * Gets the Authorization Bearer token, or null when setToken() has not run yet.
     */
    public function token(): ?string
    {
        return $this->authToken;
    }

    /**
     * Sets an authorization token from the emurestapi
     * @link https://help.emu.axiell.com/emurestapi/latest/04-Resources-Tokens.html
     *
     * @param string $username
     * @param string $password
     * @param int|null $timeout
     *   Idle time in minutes before the token expires. Leave it out to use the
     *   tenant's default (`timeout` in tenants.conf). The server does not cap
     *   it, so keep it short.
     * @param bool $renew
     *   Whether new tokens should be generated with each request
     *
     * @throws InvalidArgumentException When a username or password is missing
     * @throws RuntimeException When the API cannot be reached or rejects the request
     */
    public function setToken(string $username, string $password, ?int $timeout = null, bool $renew = true): void
    {
        if (empty($username)) {
            throw new InvalidArgumentException("no username provided!");
        }
        if (empty($password)) {
            throw new InvalidArgumentException("no password provided!");
        }

        $headers = [
            'Content-Type' => 'application/json',
            'Prefer' => 'representation=minimal',
        ];

        $bodyData = [
            'username' => $username,
            'password' => $password,
            'renew' => $renew,
        ];

        // Send a timeout only when one was asked for, so the tenant's default applies.
        if ($timeout !== null) {
            $bodyData['timeout'] = $timeout;
        }

        $endpoint = Config::tenantPath('tokens');

        try {
            $response = Config::client()->post($endpoint, [
                'headers' => $headers,
                'body' => json_encode($bodyData),
            ]);
        } catch (GuzzleException $e) {
            throw new RuntimeException('Error getting emurestapi auth token: ' . $e->getMessage(), 0, $e);
        }

        // The token is in the response header, not the body.
        $authToken = $response->getHeaderLine('Authorization');
        if (empty($authToken)) {
            throw new RuntimeException('Authorization header missing from the token response!');
        }

        $this->authToken = $authToken;
    }

    /**
     * Signs out: deletes the token on the server, which ends its EMu session and
     * frees that session for someone else. The token stops working straight
     * away, and token() returns null afterwards.
     *
     * Pass the most recent token you have. With renew enabled each response
     * hands back a new token, so that is the one from your last request.
     *
     * Only ever delete a token by its id. The API also has DELETE
     * /{tenant}/tokens, with no id, which deletes all of the caller's tokens,
     * and when the caller is the tenant's admin account, every token in the
     * tenant: it signs out every user at once.
     * @link https://help.emu.axiell.com/emurestapi/latest/04-Resources-Tokens.html#delete
     *
     * @param string $authToken
     *   An Authorization header value from token(), or from a later response
     *   when the token was created with renew enabled
     *
     * @throws InvalidArgumentException When the token is missing or has no id
     * @throws RuntimeException When the API cannot be reached or rejects the request
     */
    public function signOut(string $authToken): void
    {
        if (empty($authToken)) {
            throw new InvalidArgumentException("no auth token provided!");
        }

        $headers = [
            'Authorization' => $authToken,
            'Prefer' => 'representation=minimal',
        ];

        $endpoint = Config::tenantPath('tokens', self::tokenId($authToken));

        try {
            Config::client()->delete($endpoint, ['headers' => $headers]);
        } catch (GuzzleException $e) {
            throw new RuntimeException('Error signing out of emurestapi: ' . $e->getMessage(), 0, $e);
        }

        $this->authToken = null;
    }

    /**
     * Reads a token's id from its `jti` claim, e.g. "emu:/mymuseum/tokens/ca34...7a2"
     * => "ca34...7a2". That id is what DELETE /{tenant}/tokens/{id} takes.
     *
     * A JWT is three base64url segments, header.payload.signature, and the
     * payload is plain JSON. Nothing here checks the signature; that is the
     * API's job.
     *
     * @param string $authToken
     *   An Authorization header value, e.g. "Bearer eyJ..."
     *
     * @throws InvalidArgumentException When the token is not a JWT or has no jti claim
     */
    public static function tokenId(string $authToken): string
    {
        $segments = explode('.', preg_replace('/^Bearer\s+/i', '', $authToken));
        if (count($segments) !== 3) {
            throw new InvalidArgumentException('expected a JWT (header.payload.signature) in the auth token');
        }

        // base64url uses - and _ in place of + and /, and drops the padding.
        $json = base64_decode(strtr($segments[1], '-_', '+/'), true);
        $claims = $json === false ? null : json_decode($json, true);
        if (!is_array($claims)) {
            throw new InvalidArgumentException('could not read the claims in the auth token');
        }

        $jti = $claims['jti'] ?? null;
        if (!is_string($jti) || !str_contains($jti, '/tokens/')) {
            throw new InvalidArgumentException('the auth token has no jti claim naming its id');
        }

        return substr($jti, strrpos($jti, '/') + 1);
    }
}
