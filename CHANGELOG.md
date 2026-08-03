### Update

1.0.0 - Initial release: Cavok REST API client (authorization, directories, assets, two-stage search, server-side actions) plus a PHPUnit test suite driven by Guzzle's MockHandler. Cavok error 1002 ("Session invalid") is now surfaced as `NotAuthorizedException` so a dead session triggers a re-login instead of being mistaken for a transport failure
