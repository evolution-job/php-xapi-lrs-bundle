CHANGELOG
=========

0.7.6
-----

- launch tokens: add the optional `revocation_checker` configuration, to refuse a token before its expiration, and `LaunchTokenManager::getExpiration()`
- require `php-xapi/repository-doctrine-orm` 0.7.4: each statement keeps its own context, **update the schema of your database**

0.7.5
-----

- accept a statement that is sent again: only what makes the statement is compared (agent, verb and object identifiers, result, registration, timestamp to the second, attachment hashes), not the names, displays, definitions and context details that the repository can share or shorten
- accept a voiding statement that is sent again
- fix the statements with `attachments=true` when an attachment only has a `fileUrl`
- require `php-xapi/repository-doctrine-orm` 0.7.3: binary attachments, **update the schema of your database**

0.7.4
-----

- launch tokens: add the optional `$agentHomePage` argument to `LaunchTokenManager::create()`, to also check the home page of the account
- launch tokens: activity profiles are read-only, and an activity can only void the statements of its own agent and registration
- refuse `offset` in the statement queries (not an xAPI parameter), the `more` links don't change
- ignore the `authority` of the statements sent by the clients
- keep the content of the attachments sent with the alternate request syntax, instead of a `fileUrl`
- refuse control characters in the `contentType` and `sha2` of the attachments
- require `php-xapi/repository-doctrine-orm` 0.7.2

0.7.3
-----

- refuse the alternate request syntax from the websites that are not in `allowed_origins`
- apply all the checks to the routes imported with a `name_prefix`
- log the unexpected errors, in the Monolog channel `xapi`
- require `php-xapi/repository-doctrine-orm` 0.7.1
- fix the route file and the `allowed_origins` example of the README, and document the access control

0.7.2
-----

- add the optional `launch_token` configuration: signed tokens for the `auth` launch parameter, limited to one agent and one registration, with a `report` and an `enforce` mode (`disabled` by default)

0.7.1
-----

- add the optional `document_content_types` configuration: content types accepted for State and Profile documents
- return `415 Unsupported Media Type` for State and Profile documents with another content type
- send `Content-Disposition` and `X-Content-Type-Options` headers with documents and attachments
- fix `X-Experience-API-Consistent-Through`: the timestamp is now always in UTC

0.7.0
-----

- accept native `multipart/mixed` Statement POST uploads and validate attachment hashes
- add HEAD requests for `ActivityGetController`, `StatementGetController` and `StateGetController`
- add `HeadersListener` as `OnKernelResponse` listener to handel proper headers on xAPI Responses
- add a new required configuration: array of `allowed-origin` uris
- add the mandatory About, Agents, Agent Profile, and Activity Profile resources
- persist Profile documents through the repository API and Doctrine-backed repository implementations
- assign missing Statement IDs during POST and reject failing batches before persisting them
- exclude voided Statements from statement-list results while retaining matching StatementRef results
- filter State ID lists by exclusive `since` timestamps and omit list bodies on HEAD
- fix `StatementGetController`: compliant with xAPI specs for pagination (require now `symfony/cache-contracts`)
- full Activity and Agent Profile routes: GET, HEAD, POST, PUT, DELETE, and OPTIONS.
- handle HTTP exceptions with xAPI bundled class that implements `XApiException`
- implement `format=canonical` using canonical Activity and Verb repository data
- include `X-Experience-API-Consistent-Through` on xAPI error responses
- merge top-level properties when POSTing application/json State documents
- omit multipart response bodies for HEAD requests
- persist State document Content-Type and return it with retrieved document bodies
- preserve raw State document response bodies and use SHA-1 ETags
- profile document listing, raw content retrieval, JSON POST merges, since filtering, ETags, and conditional write handling.
- query validation and xAPI response headers via existing listeners.
- reject State POST merges when the existing document has no Content-Type or is not a valid JSON object
- rename `XapiJsonResponse` to `JsonResponse`
- return `200 OK` for empty State ID lists and `204 No Content` for State PUT
- support State list and bulk-delete requests without `stateId`
- uploads now accept SHA-256, SHA-384, and SHA-512 hashes. For each attachment part, the deserializer verifies the hash against the raw bytes, checks the bytes’ length against the statement metadata, and—when supplied—checks the part’s Content-Type and Content-Length against the attachment data and metadata.
- validate Activity GET IRIs, reject unknown query parameters, and return an Activity object for unknown IDs
- validate State request query parameters and enforce supplied `If-Match` and `If-None-Match` preconditions on PUT
- use autowiring and modern service definition

0.6.3
-----

- add `X-Experience-API-Consistent-Through` with correct date format on each `XapiJsonResponse`
- add functional testings
- fix `StatementPostController`: handle multiple Statements request
- fix `StatementPostController`: response is always a collection of UUIDs
- fix `OPTIONS` requests: avoid validation data
- fix Response `status` on many controllers

0.6.2
-----

- fix `VersionListener`: requests with method OPTIONS don't need to include `X-Experience-API-Version` header

0.6.1
-----

- dropped `xapi_lrs.doctrine.orm.quote.strategy` service
- dropped support for `xapi/repository-doctrine-orm` < `0.5`

0.6.0
-----

- dropped support for Symfony < `7.4`

0.5.0
-----

- dropped support for PHP < `8.4`
- dropped support for Symfony < `7.3`

0.4.0
-----

- dropped support for PHP < `8.1`
- dropped support for Symfony < `6.4`

0.3.0
-----

- dropped support for PHP < `8.1`
- dropped support for Symfony < `5.4`
- added Service `xapi_lrs.doctrine.orm.quote.strategy` updated (`QuoteStrategy` from xapi/repository-doctrine-orm)
- All dependencies from php-xapi/* are now loaded from forks at `https://github.com/evolution-job/`

0.2.0
-----

- add old pull-requests from Jérôme Parmentier (Lctrs). Sources are from `php-xapi/*` repositories / Discussions

0.1.0
-----

- PHP `7.1`
- Symfony `4.4`
- Original files from `php-xapi/*` repositories
- Work with Doctrine ORM: `php-xapi/repository-doctrine-orm`
