/**
 * Runs only the tests that hit a real EMu REST API. They skip themselves unless
 * node/.env holds working credentials.
 *
 * Use `npm run test:integration`.
 */

/** @type {import('ts-jest').JestConfigWithTsJest} **/
module.exports = {
  ...require("./jest.config"),
  testPathIgnorePatterns: ["/node_modules/"],
  testMatch: ["**/*.integration.test.ts"],
  testTimeout: 30_000,
  // One file at a time. Each test holds an EMu session until it signs out, and
  // the server's licence caps concurrent sessions (ours allows 5), so running
  // the files in parallel can use up the licence on its own.
  maxWorkers: 1,
}
