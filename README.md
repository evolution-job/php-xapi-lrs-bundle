LRS Bundle
==========

This Symfony bundle helps to generate a Learning Record Store, as defined by the xAPI (or Tin Can API).

The configuration guide proposed below uses **Doctrine** ORM.

Installation
------------

- COMPOSER: add repositories and requirements into `composer.json` of your project
```
    "repositories": [
        {
            "type": "git",
            "url": "https://github.com/evolution-job/php-xapi-lrs-bundle.git"
        },
        {
            "type": "git",
            "url": "https://github.com/evolution-job/php-xapi-exception.git"
        },
        {
            "type": "git",
            "url": "https://github.com/evolution-job/php-xapi-json-test-fixtures.git"
        },
        {
            "type": "git",
            "url": "https://github.com/evolution-job/php-xapi-model.git"
        },
        {
            "type": "git",
            "url": "https://github.com/evolution-job/php-xapi-repository-api.git"
        },
        {
            "type": "git",
            "url": "https://github.com/evolution-job/php-xapi-repository-doctrine.git"
        },
        {
            "type": "git",
            "url": "https://github.com/evolution-job/php-xapi-repository-doctrine-orm.git"
        },
        {
            "type": "git",
            "url": "https://github.com/evolution-job/php-xapi-serializer.git"
        },
        {
            "type": "git",
            "url": "https://github.com/evolution-job/php-xapi-symfony-serializer.git"
        },
        {
            "type": "git",
            "url": "https://github.com/evolution-job/php-xapi-test-fixtures.git"
        }
    ],
    "require": {
        ...,
        "php-xapi/lrs-bundle": "^0.7"
    }
```

- launch `composer install -W` to download required libraries
- **ADD BUNDLE:** to `app/AppKernel.php` in your application
```
    $bundles = [
        ...
        new XApi\LrsBundle\XApiLrsBundle(),
    ];
```

- **BUNDLE CONFIGURATION**: add `xapi.yaml` to `./config/packages/`
```
    xapi_lrs:
        type: orm
        object_manager_service: doctrine.orm.entity_manager
        allowed_origins:
            - 'https://activities.mydomain.com' # exact origin, without wildcard
        # optional, default values:
        document_content_types:
            - 'application/json'
            - 'application/octet-stream'
            - 'application/x-www-form-urlencoded'
            - 'text/plain'
        launch_token:
            mode: disabled # disabled, report or enforce
            lifetime: 43200 # in seconds
            revocation_checker: ~ # optional service, to refuse a token before its expiration
            secret: '%kernel.secret%'
```

  `document_content_types` lists the media types accepted for State and Profile
  documents. Other types are refused with a `415` response. Only add the types
  your activities need.

  `allowed_origins` lists the websites that run the activities. They can read the
  responses, and use the alternate request syntax (`?method=PUT`). This syntax is
  refused with a `403` response from any other website, except the host of the LRS.

  `launch_token`: see [Launch tokens](#launch-tokens).

- **ROUTING**: Add this to your routes ( `./config/routes.yaml` )
```
    xapi:
        resource: "@XApiLrsBundle/Resources/config/routing.yaml"
        prefix:   /lrs
```

- **ACCESS CONTROL**: by default, the bundle accepts every request. Protect the
  prefix of the routes with a firewall of your application, or with the
  [launch tokens](#launch-tokens) in `enforce` mode.

- **AUTHORITY**: the `authority` of the statements sent by the clients is ignored, and
  no other one is stored.

- **LOGS**: the unexpected errors (`500` responses) use the Monolog channel `xapi`.

- **DOCTRINE ORM CONFIGURATION**: add to `./config/packages/doctrine.yaml`
```
    doctrine:
        orm:
            auto_generate_proxy_classes: true
            naming_strategy: doctrine.orm.naming_strategy.underscore_number_aware
            auto_mapping: true
            quote_strategy: 'xapi_lrs.doctrine.orm.quote.strategy'
            mappings:
                XApiLrsBundle:
                    mapping: true
                    type: xml
                    dir: '%kernel.root_dir%/../vendor/php-xapi/repository-doctrine-orm/metadata'
                    is_bundle: false
                    prefix: XApi\Repository\Doctrine\Mapping
```

- Update your **database schema** to include the mappings and indexes from
  `php-xapi/repository-doctrine-orm`. For development, compare the schema with
  `php bin/console doctrine:schema:update --dump-sql`.

  Applying database changes is the responsibility of the application that
  integrates this bundle. For existing databases and production deployments,
  create, review, and execute a migration using the application's migration
  workflow; do not rely on automatic schema updates. In particular, new ORM
  mapping indexes, the `xapi_profile` table, and the nullable `xapi_state.updated_at` and
  `xapi_state.content_type` columns are not added to an existing database
  until that application deploys the corresponding migration. The nullable
  `updated_at` column is updated whenever a State document is created or
  replaced, and is required for
  `GET /activities/state?since=...` filtering. Existing rows with a null
  timestamp are omitted from since-filtered results until their timestamp is
  backfilled or they are updated. Existing rows have no recoverable
  Content-Type metadata; the bundle falls back to its legacy representation
  behavior for those records until they are replaced.

Launch tokens
-------------

An activity sends the value of its `auth` launch parameter back in the
`Authorization` header. With `launch_token`, this value is a signed token that
expires, and that is limited to one agent and one registration.

Create one each time an activity is launched, with
`XApi\LrsBundle\LaunchToken\LaunchTokenManager`:

```php
$query = http_build_query([
    'endpoint'     => $endpoint,
    'auth'         => $launchTokenManager->create($registration, $accountName, agentHomePage: $accountHomePage),
    'actor'        => $actor,
    'registration' => $registration,
], encoding_type: PHP_QUERY_RFC3986);
```

- The agent must be identified by an account: `$accountName` is the name of this account,
  and `$accountHomePage` its home page, exactly as in `actor`. The home page is optional:
  without it, only the name is checked.
- Encode the token with RFC 3986 (`rawurlencode()`, `url_encode` in Twig): activities
  don't always read a `+` as a space.
- `report` accepts every request, and logs those that `enforce` would refuse. Use it
  first, to check your activities.
- `enforce` answers `401` without a valid token, and `403` for another agent or
  registration.
- With a token, the activity profiles are read-only, because all the agents share them,
  and an activity can only void the statements of its own agent and registration.
- The logs use the Monolog channel `xapi_auth`. They never contain the token.
- `/about` and the `OPTIONS` requests stay public.
- A token is valid until its expiration, unless your application refuses it earlier: set
  `revocation_checker` to the identifier of a service that implements
  `XApi\LrsBundle\LaunchToken\LaunchTokenRevocationCheckerInterface`. It is called for each
  request with a valid token. For example, refuse the tokens of a registration that was
  removed. To revoke the tokens already created, and not the next ones, store
  `LaunchTokenManager::getExpiration()` and refuse the tokens that expire until this date
  (`$launchToken->expiresAt`).

Endpoints
---------

- /lrs/about
- /lrs/agents
- /lrs/agents/profile
- /lrs/activities
- /lrs/activities/profile
- /lrs/activities/state
- /lrs/statements

`GET /lrs/statements?format=canonical` uses the configured Activity repository
for canonical Activity definitions and the Verb repository for canonical Verb
displays. Applications using a custom or in-memory repository configuration
must provide both repository services (`xapi_lrs.repository.activity` and
`xapi_lrs.repository.verb`) and the Activity serializer service
(`xapi_lrs.activity.serializer`) to support canonical format. The bundle
selects one language from each canonical language map according to the
request's `Accept-Language` header.
