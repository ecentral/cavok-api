# Changelog

All notable changes to `fairway/cavok-api` are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [1.0.0]

### Added

- `CavokClient` with session-based authentication: `authorize()` asks
  `GET /passwordInfo` for the password method (`CRYPTNONE`, `CRYPTMD5`,
  `CRYPTSHA3`), logs in via `POST /session` and sends the session id as a
  Bearer token afterwards.
- Endpoints for directories, assets (including server-side actions for
  move/rename/delete) and the two-stage search.
- Typed exceptions: `ConfigurationException`, `NotAuthorizedException`,
  `TransportException`, `InvalidResponseException`; every Cavok error envelope
  is parsed into `getCavokErrorCode()` / `getCavokErrorMessage()`.
- Cavok error 1002 ("Session invalid") is surfaced as `NotAuthorizedException`
  so a dead session triggers a re-login instead of being mistaken for a
  transport failure.
- PHPUnit test suite driven by Guzzle's `MockHandler` (no network access).
