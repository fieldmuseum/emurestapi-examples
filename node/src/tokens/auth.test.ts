/**
 * Usage examples for signing in and out, exercised against a mocked
 * fetch so that they run without a live EMu installation. The equivalent tests
 * against a real tenant are in auth.integration.test.ts.
 */

import { headerSent, mockFetch, requestSent, useFakeEnv } from "../testHelpers"
import { getAuthToken, getAuthTokenWithPasscode, signIn, signOut, tokenId } from "./auth"

/** A token shaped like the API's: a JWT whose payload carries the given claims. */
function fakeToken(claims: object): string {
  const segment = (value: object) => Buffer.from(JSON.stringify(value)).toString("base64url")

  return `Bearer ${segment({ alg: "HS256", typ: "JWT" })}.${segment(claims)}.signature`
}

const token = fakeToken({ jti: "emu:/mymuseum/tokens/ca343114-7aa2-45a5-b3cf-9cfb1213a84e" })

beforeEach(useFakeEnv)
afterEach(() => jest.restoreAllMocks())

test("getAuthToken() reads the Bearer token from the Authorization response header", async () => {
  // The token comes back in a header, not in the body.
  const fetchMock = mockFetch({ headers: { Authorization: "Bearer header.payload.signature" } })

  const authToken = await getAuthToken("username", "password")

  expect(authToken).toBe("Bearer header.payload.signature")

  // Check the request the example actually sent.
  const { url, init } = requestSent(fetchMock)
  expect(url).toBe("http://emu.example.test:8080/mymuseum/tokens")
  expect(init.method).toBe("POST")
  expect(headerSent(fetchMock, "Content-Type")).toBe("application/json")
  // No timeout is sent unless one is asked for, so the tenant's default applies.
  expect(JSON.parse(init.body as string)).toEqual({
    username: "username",
    password: "password",
    renew: true,
  })
})

test("getAuthToken() passes the timeout and renew options through", async () => {
  const fetchMock = mockFetch({ headers: { Authorization: "Bearer abc" } })

  await getAuthToken("username", "password", 5, false)

  expect(JSON.parse(requestSent(fetchMock).init.body as string)).toMatchObject({
    timeout: 5,
    renew: false,
  })
})

test("getAuthToken() rejects missing credentials", async () => {
  await expect(getAuthToken("", "password")).rejects.toThrow("no username provided!")
  await expect(getAuthToken("username", "")).rejects.toThrow("no password provided!")
})

test("getAuthToken() complains when the tenant is not configured", async () => {
  process.env.EMUAPI_TENANT = ""

  await expect(getAuthToken("username", "password")).rejects.toThrow("missing EMUAPI_TENANT!")
})

test("getAuthToken() reports the status and body of a failed request", async () => {
  mockFetch({ status: 401, body: '{"error":"invalid credentials"}' })

  await expect(getAuthToken("username", "wrong-password")).rejects.toThrow(
    /error getting auth token: HTTP 401.*invalid credentials/,
  )
})

test("getAuthToken() complains when the response has no Authorization header", async () => {
  mockFetch({})

  await expect(getAuthToken("username", "password")).rejects.toThrow(
    "Authorization header missing from the token response!",
  )
})

test("getAuthToken() omits the port when none is configured", async () => {
  delete process.env.EMUAPI_PORT
  const fetchMock = mockFetch({ headers: { Authorization: "Bearer abc" } })

  await getAuthToken("username", "password")

  expect(requestSent(fetchMock).url).toBe("http://emu.example.test/mymuseum/tokens")
})

test("getAuthTokenWithPasscode() sends the passcode in place of a username and password", async () => {
  const fetchMock = mockFetch({ headers: { Authorization: "Bearer header.payload.signature" } })

  const authToken = await getAuthTokenWithPasscode("bXlwYXNzY29kZQ==")

  expect(authToken).toBe("Bearer header.payload.signature")

  const { url, init } = requestSent(fetchMock)
  expect(url).toBe("http://emu.example.test:8080/mymuseum/tokens")
  expect(init.method).toBe("POST")
  expect(JSON.parse(init.body as string)).toEqual({ passcode: "bXlwYXNzY29kZQ==", renew: true })
})

test("getAuthTokenWithPasscode() passes the timeout and renew options through", async () => {
  const fetchMock = mockFetch({ headers: { Authorization: "Bearer abc" } })

  await getAuthTokenWithPasscode("bXlwYXNzY29kZQ==", 5, false)

  expect(JSON.parse(requestSent(fetchMock).init.body as string)).toMatchObject({
    timeout: 5,
    renew: false,
  })
})

test("getAuthTokenWithPasscode() rejects a missing passcode without sending anything", async () => {
  const fetchMock = mockFetch()

  await expect(getAuthTokenWithPasscode("")).rejects.toThrow("no passcode provided!")
  expect(fetchMock).not.toHaveBeenCalled()
})

test("getAuthTokenWithPasscode() reports a refused passcode", async () => {
  // An expired passcode, or one missing from passcodes.accept, gets a 403.
  mockFetch({ status: 403, body: '{"error":"passcode refused"}' })

  await expect(getAuthTokenWithPasscode("bXlwYXNzY29kZQ==")).rejects.toThrow(
    /error getting auth token: HTTP 403.*passcode refused/,
  )
})

test("signIn() uses EMUAPI_PASSCODE when it is set", async () => {
  process.env.EMUAPI_PASSCODE = "bXlwYXNzY29kZQ=="
  const fetchMock = mockFetch({ headers: { Authorization: "Bearer abc" } })

  await signIn()

  expect(JSON.parse(requestSent(fetchMock).init.body as string)).toEqual({
    passcode: "bXlwYXNzY29kZQ==",
    renew: true,
  })
})

test("signIn() uses EMUAPI_USER and EMUAPI_PASSWORD when there is no passcode", async () => {
  const fetchMock = mockFetch({ headers: { Authorization: "Bearer abc" } })

  await signIn()

  expect(JSON.parse(requestSent(fetchMock).init.body as string)).toEqual({
    username: "username",
    password: "password",
    renew: true,
  })
})

test("signIn() says what is missing when there is neither", async () => {
  delete process.env.EMUAPI_USER
  const fetchMock = mockFetch()

  await expect(signIn()).rejects.toThrow("missing EMUAPI_USER!")
  expect(fetchMock).not.toHaveBeenCalled()
})

test("tokenId() reads the token's id from its jti claim", () => {
  expect(tokenId(token)).toBe("ca343114-7aa2-45a5-b3cf-9cfb1213a84e")
})

test("tokenId() rejects something that is not a JWT, or has no jti", () => {
  expect(() => tokenId("Bearer abc")).toThrow("expected a JWT")
  expect(() => tokenId("Bearer abc.%%%.def")).toThrow("could not read the claims")
  expect(() => tokenId(fakeToken({ sub: "emu:/mymuseum/users/barney" }))).toThrow("no jti claim")
})

test("signOut() deletes the token by its id, authorised by the token itself", async () => {
  const fetchMock = mockFetch({ status: 200 })

  await signOut(token)

  const { url, init } = requestSent(fetchMock)
  expect(url).toBe(
    "http://emu.example.test:8080/mymuseum/tokens/ca343114-7aa2-45a5-b3cf-9cfb1213a84e",
  )
  expect(init.method).toBe("DELETE")
  expect(headerSent(fetchMock, "Authorization")).toBe(token)
})

test("signOut() rejects a missing token without sending anything", async () => {
  const fetchMock = mockFetch()

  await expect(signOut("")).rejects.toThrow("no authToken provided!")
  expect(fetchMock).not.toHaveBeenCalled()
})

test("signOut() reports a token that has already expired or been signed out", async () => {
  // The API answers 401 for a token it no longer knows.
  mockFetch({ status: 401 })

  await expect(signOut(token)).rejects.toThrow(/error signing out: HTTP 401/)
})
