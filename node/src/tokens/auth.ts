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
 * header from request to request. See retrieve.ts and search.ts for how that is done.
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

import { REQUEST_TIMEOUT_MS, httpError, tenantUrl } from "../config"

/**
 * Gets an auth token from your tenant.
 *
 * @param user EMu username
 * @param password EMu password
 * @param timeout Idle time in minutes before the token expires. Leave it out to
 *   use the tenant's default (`timeout` in tenants.conf). The server does not
 *   cap it, so keep it short.
 * @param renew Whether new tokens should be generated with each request
 *
 * @returns The value of the Authorization response header, e.g. "Bearer eyJ..."
 */
export async function getAuthToken(
  user: string,
  password: string,
  timeout?: number,
  renew: boolean = true,
): Promise<string> {
  if (!user) throw new Error("no username provided!")
  if (!password) throw new Error("no password provided!")

  // Send a timeout only when one was asked for, so the tenant's default applies.
  const body = { username: user, password: password, renew: renew, timeout: timeout }

  const response = await fetch(tenantUrl("tokens"), {
    method: "POST",
    headers: {
      "Content-Type": "application/json",
      Prefer: "representation=minimal",
    },
    // JSON.stringify drops a property whose value is undefined.
    body: JSON.stringify(body),
    signal: AbortSignal.timeout(REQUEST_TIMEOUT_MS),
  })

  if (!response.ok) {
    throw await httpError("error getting auth token", response)
  }

  // The token is in the response header, not the body.
  const authToken = response.headers.get("Authorization")
  if (!authToken) throw new Error("Authorization header missing from the token response!")
  if (!authToken.includes("Bearer")) {
    throw new Error(`expected a Bearer token in the Authorization header, got: ${authToken}`)
  }

  return authToken
}

/**
 * Reads a token's id from its `jti` claim, e.g. "emu:/mymuseum/tokens/ca34...7a2"
 * => "ca34...7a2". That id is what DELETE /{tenant}/tokens/{id} takes.
 *
 * A JWT is three base64url segments, header.payload.signature, and the payload
 * is plain JSON. Nothing here checks the signature; that is the API's job.
 *
 * @param authToken An Authorization header value, e.g. "Bearer eyJ..."
 */
export function tokenId(authToken: string): string {
  const payload = authToken.replace(/^Bearer\s+/i, "").split(".")[1]
  if (!payload) throw new Error("expected a JWT (header.payload.signature) in the auth token")

  let claims: { jti?: unknown }
  try {
    claims = JSON.parse(Buffer.from(payload, "base64url").toString("utf8"))
  } catch {
    throw new Error("could not read the claims in the auth token")
  }

  const jti = claims.jti
  if (typeof jti !== "string" || !jti.includes("/tokens/")) {
    throw new Error("the auth token has no jti claim naming its id")
  }

  return jti.slice(jti.lastIndexOf("/") + 1)
}

/**
 * Signs out: deletes the token on the server, which ends its EMu session and
 * frees that session for someone else. The token stops working straight away.
 *
 * Pass the most recent token you have. With renew enabled each response hands
 * back a new token, so that is the one from your last request.
 *
 * Only ever delete a token by its id. The API also has DELETE /{tenant}/tokens,
 * with no id, which deletes all of the caller's tokens, and when the caller is
 * the tenant's admin account, every token in the tenant: it signs out every
 * user at once.
 * @link https://help.emu.axiell.com/emurestapi/latest/04-Resources-Tokens.html#delete
 *
 * @param authToken An Authorization header value from getAuthToken(), or from a
 *   later response when the token was created with renew enabled
 */
export async function signOut(authToken: string): Promise<void> {
  if (!authToken) throw new Error("no authToken provided!")

  const response = await fetch(tenantUrl("tokens", tokenId(authToken)), {
    method: "DELETE",
    headers: {
      Authorization: authToken,
      Prefer: "representation=minimal",
    },
    signal: AbortSignal.timeout(REQUEST_TIMEOUT_MS),
  })

  if (!response.ok) {
    throw await httpError("error signing out", response)
  }
}
