/**
 * Hits a real EMu REST API. Skipped unless node/.env holds working credentials.
 *
 * Run just these with: npm run test:integration
 */

import { hasLiveCredentials } from "../testHelpers"
import { getAuthToken, signOut } from "./auth"

const describeLive = hasLiveCredentials() ? describe : describe.skip

describeLive("against a live EMu", () => {
  // Each token holds one of the EMu licence's concurrent sessions until it
  // expires, so every test signs out when it finishes, pass or fail.
  let authToken = ""
  afterEach(async () => {
    if (authToken) await signOut(authToken)
    authToken = ""
  })

  test("Auth token contains Bearer", async () => {
    authToken = await getAuthToken(
      process.env.EMUAPI_USER as string,
      process.env.EMUAPI_PASSWORD as string,
    )

    expect(authToken).toMatch(/Bearer/)
  })

  test("signOut() ends the token's session", async () => {
    const token = await getAuthToken(
      process.env.EMUAPI_USER as string,
      process.env.EMUAPI_PASSWORD as string,
    )

    await signOut(token)

    // The token is gone, so even signing out again is refused.
    await expect(signOut(token)).rejects.toThrow(/HTTP 401/)
  })
})
