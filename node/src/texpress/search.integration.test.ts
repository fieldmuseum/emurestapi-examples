/**
 * Hits a real EMu REST API. Skipped unless node/.env holds working credentials.
 *
 * Run just these with: npm run test:integration
 */

import { hasLiveCredentials } from "../testHelpers"
import { getAuthToken, signOut } from "../tokens/auth"
import type { SearchParam } from "./types"
import { search } from "./search"

const describeLive = hasLiveCredentials() ? describe : describe.skip

describeLive("against a live EMu", () => {
  // Each token holds one of the EMu licence's concurrent sessions until it
  // expires, so every test signs out when it finishes, pass or fail.
  let authToken = ""
  afterEach(async () => {
    if (authToken) await signOut(authToken)
    authToken = ""
  })

  test("search() queries a resource for record data", async () => {
    authToken = await getAuthToken(
      process.env.EMUAPI_USER as string,
      process.env.EMUAPI_PASSWORD as string,
    )

    const query: SearchParam[] = [
      { key: "filter", value: '{"AND":[{"data.NamLast":{"exact":{"value": "Smith"}}}]}' },
      { key: "sort", value: '[{"data.NamFirst":{"order":"asc"}}]' },
      { key: "limit", value: "5" },
    ]

    const { results, authToken: nextToken } = await search(authToken, "eparties", query)
    authToken = nextToken

    expect(results.hits).toBeGreaterThan(0)
    expect(results.matches[0].data.NamBriefName).not.toEqual("")
    expect(results.matches[0].data.NamFullName).not.toEqual("")
    expect(nextToken).toMatch(/Bearer/)
  })
})
