# vrok/symfony-addons

This is a library with additional classes for usage in combination with the Symfony framework.

[![CI Status](https://github.com/j-schumann/symfony-addons/actions/workflows/ci.yaml/badge.svg)](https://github.com/j-schumann/symfony-addons/actions)
[![Coverage Status](https://coveralls.io/repos/github/j-schumann/symfony-addons/badge.svg?branch=main)](https://coveralls.io/github/j-schumann/symfony-addons?branch=main)

## Validators

### AtLeastOneOf
Works like Symfony's own AtLeastOneOf constraint, but instead of returning a message like `This
value should satisfy at least ...` it returns the message of the last failed validation. Can be used
for optional form fields where only simple messages should be displayed when `AtLeastOneOf` is
used with `Blank` as first constraint. See `AtLeastOneOfValidatorTest` for examples.

### NoHtml
This validator tries to detect if a string contains HTML, to allow only plain text. See
`NoHtmlValidatorTest` for examples of allowed / forbidden values.

### NoLineBreaks
This validator raises a violation if it detects one or more linebreak characters in the validated
string. Detects unicode linebreaks, see `NoLineBreaksValidatorTest` for details.

### NoSurroundingWhitespace
This validator raises a violation if it detects trailing or leading whitespace or newline characters
in the validated string. Linebreaks and spaces are valid within the string. Uses a regex looking for
`\s` and `\R`, see `NoSurroundingWhitespaceValidatorTest` for details on detected characters.

### PasswordStrength
This validator evaluates the strength of a given password string by determining its entropy instead
of requiring something like "must contain at least one uppercase & one digit & one special char".
Allows to set a `minStrength` to vary the requirements. See
`Vrok\SymfonyAddons\Helper\PasswordStrength` for details on the calculation.

### HtmlUtil::stripHtml
Normalizer for the `Length` and `NotBlank` constraints, to validate the text length of HTML fields:
removes tags and comments, decodes entities and trims whitespace and invisible characters.
`<p>&nbsp;</p>` is blank, `I <3 PHP` keeps its `<3`. Limit the size of the stored HTML with a
separate `Length`.

```php
#[Assert\NotBlank(normalizer: [HtmlUtil::class, 'stripHtml'])]
#[Assert\Length(max: 500, normalizer: [HtmlUtil::class, 'stripHtml'])]
#[Assert\Length(max: 5000)]
public string $description = '';
```

## PHPUnit helpers

### Using the ApiPlatformTestCase

This class is used to test ApiPlatform endpoints by specifying input data and verifying the response
data. It combines the traits documented below to refresh the database before each test, optionally
create authenticated requests and check for created logs / sent emails / dispatched messages. It
allows to easily check for expected response content, allowed or forbidden keys in the data or to
verify against a given schema.

Requires `api-platform/core`, `symfony/browser-kit`, and `symfony/http-client` to be installed.
`schemaClass` additionally requires `justinrainbow/json-schema`, `email` requires
`lexik/jwt-authentication-bundle` unless `getJWT()` is overridden.

```php
<?php

use Vrok\SymfonyAddons\PHPUnit\ApiPlatformTestCase;

class AuthApiTest extends ApiPlatformTestCase
{
    public function testAuthRequiresPassword(): void
    {
        $this->testOperation(
            uri: '/authentication_token',
            method: 'POST',
            requestOptions: ['json' => ['username' => 'fakeuser']],
            responseCode: 400,
            contentType: ApiPlatformTestCase::JSON_MEDIA_TYPE,
            json: [
                'type'   => 'https://tools.ietf.org/html/rfc2616#section-10',
                'title'  => 'An error occurred',
                'detail' => 'The key "password" must be provided.',
            ],
        );
    }
}
```

<table>
<tr>
<th>Option</th>
<th>Usage</th>
<th>Example</th>
</tr>

<tr>
<td>uri</td>
<td>
the URI / endpoint to call
</td>
<td>

`uri: '/users'`

</td>
</tr>

<tr>
<td>iri</td>
<td>

an array of `[classname, [field => value]]` that is used to fetch a record from the database,
determine its IRI, which is then used as URI for the request

</td>
<td>

`iri: [User::class, ['email' => 'test@test.de']]`

</td>
</tr>

<tr>
<td>email</td>
<td>
if given, tries to find a User with that email and sends the token of `getJWT()` for this user as
Bearer, see "Authentication" below
</td>
<td>

`email: 'test@test.de'`

</td>
</tr>

<tr>
<td>postFormAuth</td>
<td>
if given (and 'email' is set) the token of `getJWT()` is sent as 'application/x-www-form-urlencoded'
request in a form field.<br /> This is used for download endpoints where the browser should present
the user with the file to download instead of loading it into memory via Javascript. (As we don't
want to supply the token via GET to prevent security issues and as we cannot set a cookie.)
</td>
<td>

`postFormAuth: 'bearer'`

</td>
</tr>

<tr>
<td>method</td>
<td>

HTTP method for the request, defaults to GET. If PATCH is used, the content-type header is
automatically set to `application/merge-patch+json` (if not already specified)

</td>
<td>

`method: 'POST'`

</td>
</tr>

<tr>
<td>requestOptions</td>
<td>
options for the HTTP client, e.g. query parameters or basic auth
</td>
<td>

```php
requestOptions: [
  'json' => [
    'username' => 'Peter',
    'email'    => 'peter@example.com',
  ],

  // or:
  'query' =>  [
    'order' => ['createdAt' => 'asc'],
  ],

  // or:
  'headers' => ['content-type' => 'application/json'],
]
```

</td>
</tr>

<tr>
<td>cookies</td>
<td>
cookies to send with the request, name => value
</td>
<td>

`cookies: ['BEARER' => $jwt]`

</td>
</tr>

<tr>
<td>files</td>
<td>

An array of one or more files to upload. The files will be copied to a temp file, and wrapped in an
`UploadedFile`, so the tested application can move/delete it as it needs to. If this option is used,
the content-type header is automatically set to `multipart/form-data` (if not already specified)

</td>
<td>

```php
files: [
  'picture' => [
    'path'         => '/path/to/file.png',
    'originalName' => 'mypicture.png',
    'mimeType'     => 'image/png',
  ]
]
```

</td>
</tr>

<tr>
<td>responseCode</td>
<td>
asserts that the received status code matches
</td>
<td>

`responseCode: 201`

</td>
</tr>

<tr>
<td>contentType</td>
<td>
asserts that the received content type header matches exactly, e.g.
`ApiPlatformTestCase::JSON_MEDIA_TYPE`, `LD_JSON_MEDIA_TYPE` or `PROBLEM_MEDIA_TYPE`
</td>
<td>

`contentType: ApiPlatformTestCase::LD_JSON_MEDIA_TYPE`

</td>
</tr>

<tr>
<td>json</td>
<td>
asserts that the returned content is JSON and contains the given array as subset
</td>
<td>

```php
json: [
  'username' => 'Peter',
  'email'    => 'peter@example.com',
]
```

</td>
</tr>

<tr>
<td>requiredKeys</td>
<td>
asserts the dataset contains the list of keys. Used for elements where the value is not known in
advance, e.g. ID, slug, timestamps. Can be nested.
</td>
<td>

```php
requiredKeys: ['member' => [['id', '@id']]]
```

</td>
</tr>

<tr>
<td>forbiddenKeys</td>
<td>
like requiredKeys, but the dataset may not contain those
</td>
<td>

```php
forbiddenKeys: ['member' => [['password', 'salt']]]
```

</td>
</tr>

<tr>
<td>schemaClass</td>
<td>
Asserts that the received response matches the JSON schema for the given class. If the `iri`
parameter is used or the request method is *not* GET, the item schema is used. Else the collection
schema is used.
</td>
<td>

```php
schemaClass: User::class,
```

</td>
</tr>

<tr>
<td>createdLogs</td>
<td>
array of entries, asserts the messages to be present (with the correct log level) in the monolog
handlers after the operation ran
</td>
<td>

```php
createdLogs: [
  ['Failed to validate the provider', Level::Error],
],
```

</td>
</tr>

<tr>
<td>emailCount</td>
<td>
asserts this number of emails to be sent via the mailer after the operation was executed
</td>
<td>

```php
emailCount: 2,
```

</td>
</tr>

<tr>
<td>messageCount</td>
<td>
asserts this number of messages to be dispatched to the message bus
</td>
<td>

```php
messageCount: 2,
```

</td>
</tr>

<tr>
<td>dispatchedMessages</td>
<td>
Array of message classes, asserts that at least one instance of each given class has been dispatched
to the message bus. An Element can also be an array of [FQCN, callable], in that case the callback
is called for each matching message with that message as first parameter and the JSON response as
second parameter (an empty array for a response without content), to trigger additional assertions
for the message.
</td>
<td>

```php
dispatchedMessages: [
  TenantCreatedMessage::class,

  [TenantCreatedMessage::class, function (object $message, array $data): void {
      self::assertSame($data['id'], $message->tenantId);
  }]
],
```

</td>
</tr>

<tr>
<td>dispatchedEvents</td>
<td>
Array of event names (may be class names), asserts that at least one instance of each given event
has been dispatched to Symfony's EventDispatcher.
</td>
<td>

```php
dispatchedEvents: [
  'kernel.response',
  ProjectPreCreateEvent::class,
],
```

</td>
</tr>

</table>

#### Authentication

With the `email` argument, `testOperation()` sends the token returned by `getJWT()`, which the
lexik/jwt-authentication-bundle creates by default. This tests the real authentication, including
the user checker and the claims of the token. Other ways:

* Different token issuer, e.g. OIDC: override `getJWT()` in your test case and return a token
  your authenticator accepts, e.g. signed with a test key that the `when@test` config trusts.
* Token as cookie: pass it with `cookies`, e.g. `cookies: ['BEARER' => $this->getJWT([...])]`.
* No token, e.g. to only test access rules: use the client directly:
  `$client = static::createClient(); $client->loginUser($user);` and then `$client->request(...)`.
  This skips the authenticator, the user checker and the claims, and only lasts for the first
  request of the client.

### Using the RefreshDatabaseTrait

Brings the DB schema up to date, removes existing data before each test and fills the tables with
predefined fixtures. Install `doctrine/doctrine-fixtures-bundle` and create fixtures, the trait uses
the _test_ group per default.

Just include the trait in your testcase and call `bootKernel()` or `createClient()`, e.g. in the
setUp method:
```php
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Vrok\SymfonyAddons\PHPUnit\RefreshDatabaseTrait;

class DatabaseTest extends KernelTestCase
{
    use RefreshDatabaseTrait;

    /**
     * @var \Doctrine\ORM\EntityManager
     */
    private $entityManager;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();

        $this->entityManager = $kernel->getContainer()
            ->get('doctrine')
            ->getManager();
    }

}
```

Optionally define which fixtures to use for this test class:

```php
protected static array $fixtureGroups = ['test', 'other'];
```

Redeclare the property in the test class instead of assigning it in `setUpBeforeClass()`: the
property is static, an assignment would change the groups for every other test class sharing it.
The trait caches the loaded fixtures in a static property too: if you use the trait in your own
base class instead of the `ApiPlatformTestCase`, call `static::fixtureCleanup()` in its
`tearDownAfterClass()`, so the next test class loads its own fixture groups.

Supports setting the cleanup method after tests via `DB_CLEANUP_METHOD`. Allowed values are _purge_,
_dropSchema_ and _dropDatabase_, for more details see the docblock of the `RefreshDatabaseTrait`.
Suggested method is _purge_ for all database platforms, see benchmark below. Results may vary
depending on your DB schema and/or server setup, so check if different settings work better for you.

On MySQL/MariaDB and PostgreSQL you can switch how _purge_ empties the tables, by setting the ENV
`DB_PURGE_MODE` to _delete_ (the default on MySQL/MariaDB) or _truncate_ (the default on
PostgreSQL). This setting has no effect on the other platforms. For details see the trait class.

Consider _delete_ on PostgreSQL when you have many tests: each `TRUNCATE` creates new files for the
table and all its indexes, and PostgreSQL removes the old ones only at the next checkpoint. A large
test suite leaves many thousands of files, which slow down that checkpoint and, after an unclean
shutdown, the crash recovery. _delete_ creates no new files.

To disable the foreign key checks for the purge, _delete_ sets `session_replication_role` on
PostgreSQL. This requires a superuser, like the default user of the official Docker image, or, since
PostgreSQL 15, `GRANT SET ON PARAMETER session_replication_role TO <user>`. Otherwise the purge fails
with "permission denied to set parameter". The setting also disables triggers and `ON DELETE` actions
during the purge, so rows in tables that are not mapped in Doctrine are kept, as on MySQL/MariaDB.

#### Benchmark

The numbers below come from the _Refresh Benchmark_ CI workflow (see `bin/benchmark.sh`) and are
median milliseconds per `bootKernel()` (200 iterations), on a GitHub-hosted Ubuntu runner
(**4 CPU, 16 GB RAM**), against this package's own test schema.

<table>
<thead>
<tr><th rowspan="3">platform</th><th colspan="4">on tmpfs</th><th colspan="4">on disk</th></tr>
<tr><th colspan="2" align="center">purge</th><th rowspan="2" align="right">dropSchema</th><th rowspan="2" align="right">dropDatabase</th><th colspan="2" align="center">purge</th><th rowspan="2" align="right">dropSchema</th><th rowspan="2" align="right">dropDatabase</th></tr>
<tr><th align="right">delete</th><th align="right">truncate</th><th align="right">delete</th><th align="right">truncate</th></tr>
</thead>
<tbody>
<tr><td>SQLite</td><td align="center" colspan="2"><strong>7.4</strong></td><td align="right">19.7</td><td align="right">12.0</td><td align="center" colspan="2">53.3</td><td align="right">153.9</td><td align="right">64.9</td></tr>
<tr><td>MariaDB 12</td><td align="right"><strong>12.1</strong></td><td align="right">13.1</td><td align="right">37.5</td><td align="right">25.9</td><td align="right">107.4</td><td align="right">54.8</td><td align="right">412.2</td><td align="right">376.5</td></tr>
<tr><td>MySQL 9</td><td align="right"><strong>23.4</strong></td><td align="right">25.1</td><td align="right">77.3</td><td align="right">61.9</td><td align="right">121.0</td><td align="right">309.4</td><td align="right">753.2</td><td align="right">521.6</td></tr>
<tr><td>PostgreSQL 18</td><td align="center" colspan="2"><strong>23.4</strong></td><td align="right">68.3</td><td align="right">78.5</td><td align="center" colspan="2">35.5</td><td align="right">162.9</td><td align="right">186.1</td></tr>
<tr><td>SQL Server 2022</td><td align="center" colspan="2"><strong>16.1</strong></td><td align="right">120.2</td><td align="right">dnf *</td><td align="center" colspan="2">40.0</td><td align="right">312.2</td><td align="right">dnf *</td></tr>
</tbody>
</table>

The bold cell of each row is the fastest method on tmpfs, which is the setup worth having.  
dnf: did not finish in the benchmark's limit of 600s per run.

`DB_PURGE_MODE` has no effect on SQLite and SQL Server, both purge modes run the same code there.
The _purge_ numbers for PostgreSQL were measured with _truncate_, there are none for _delete_ yet.

* DB_CLEANUP_METHOD=purge is usually the cheapest method everywhere, the DB_PURGE_MODE then varies
* Putting the database on tmpfs is worth far more than the choice of cleanup method.
* Using further optimizations like `--innodb-doublewrite=OFF --innodb-flush-log-at-trx-commit=2
  --skip-log-bin` for MySQL/MariaDB, `-c fsync=off -c synchronous_commit=off -c
  full_page_writes=off` for PostgreSQL or `ALTER DATABASE model SET DELAYED_DURABILITY = FORCED` for
  SQL Server produces no better results or performs even worse, so check before using them.

#### Running the databases on tmpfs

Test databases are throwaway by definition, so there is no reason to write them to disk. This is the
single largest speedup available and costs nothing but a few lines.

With docker compose:

```yaml
services:
  mysql:
    image: mysql:9
    tmpfs:
      - /var/lib/mysql:rw,size=2g

  mariadb:
    image: mariadb:12
    tmpfs:
      - /var/lib/mysql:rw,size=2g

  postgres:
    image: postgres:18
    tmpfs:
      - /var/lib/postgresql/18/docker:rw,size=2g

  mssql:
    image: kcollins/mssql:latest
    tmpfs:
      - /var/opt/mssql/data:rw,size=2g
```

In GitHub Actions, a service container takes no `command`, and `options` are passed to `docker
create`, so `--tmpfs` belongs there:

```yaml
    services:
      mysql:
        image: mysql:9
        env:
          MYSQL_ROOT_PASSWORD: root
          MYSQL_DATABASE: db_test
        options: >-
          --tmpfs /var/lib/mysql:rw,size=2g
          --health-cmd="mysqladmin ping"
          --health-interval=10s
          --health-timeout=5s
          --health-retries=5
        ports:
          - 3306:3306
```

For SQLite, point the DSN at a tmpfs path instead, e.g. `sqlite:////dev/shm/test.db` — four slashes,
three would make the path relative.

### Using the MonologAssertsTrait

For use with a Symfony project using the monolog-bundle. Requires `monolog/monolog` of v3.0 or
higher.

Include the trait in your testcase and call `prepareLogger` before triggering the action that should
create logs and use `assertLoggerHasMessage` afterwards to check if a log record was created with
the given message & severity:
```php
use Monolog\Level;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Vrok\SymfonyAddons\PHPUnit\MonologAssertsTrait;

class LoggerTest extends KernelTestCase
{
    use MonologAssertsTrait;

    public function testLog(): void
    {
        self::prepareLogger();

        $logger = static::getContainer()->get(LoggerInterface::class);
        $logger->error('Failed to do something');

        self::assertLoggerHasMessage('Failed to do something', Level::Error);
    }
}
```

## Workflow helpers

Require `symfony/workflow`.

### PropertyMarkingStore

Can be used instead of the default `MethodMarkingStore`, for entities & properties without
Setter/Getter.

workflow.yaml:
```yaml
framework:
  workflows:
    application_state:
      type: state_machine
      marking_store:
        # We need to use a service as there is no option to register a new "type"
        service: workflow.application.marking_store
```

services.yaml:
```yaml
    # When using the "service" option, all other settings like "property: state"
    # are ignored in the workflow.yaml -> That's why we need a service definition
    # with the correct arguments.
    workflow.application.marking_store:
      class: Vrok\SymfonyAddons\Workflow\PropertyMarkingStore
      arguments: [true, 'state']
```

### WorkflowHelper

Allows to get an array of available transitions and their blockers, can be used to show the user
what transitions are possible from the current state and/or why a transition is currently blocked.

```php
    public function __invoke(
        Entity $data,
        WorkflowInterface $entityStateMachine,
    ): array
    {
      $result = $data->toArray();

      $result['transitions'] = WorkflowHelper::getTransitionList($data, $entityStateMachine);

      return $result;
    }
```

```
'publish' => [
    'blockers' => [
        TransitionBlocker::UNKNOWN => 'Title is empty!',
    ],
],
```

## Cron events
Adding this bundle to the `bundles.php` registers three new CLI commands:
```php
    Vrok\SymfonyAddons\VrokSymfonyAddonsBundle::class => ['all' => true],
```
```shell
bin/console cron:hourly
bin/console cron:daily
bin/console cron:monthly
```

When these are called, they trigger an event (`CronHourlyEvent`, `CronDailyEvent`,
`CronMonthlyEvent`) that can be used by one or more event listeners/subscribers to do maintenance,
push messages to the messenger etc. It is your responsibility to execute these commands via crontab
correctly!

```php
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Vrok\SymfonyAddons\Event\CronDailyEvent;

class MyEventSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            CronDailyEvent::class => [
                ['onCronDaily', 100],
            ],
        ];
    }

    public function onCronDaily(CronDailyEvent $event): void
    {
        // e.g. remove outdated records
    }
}
```

## ApiPlatform Filters

The filters are used with the `#[QueryParameter]` attribute, the legacy `#[ApiFilter]` attribute
is not supported. The parameter names the property to filter, nested properties, e.g.
`children.content`, are supported. Without `property`, API Platform uses the key of the parameter
if it matches a property of the resource. Wrapped in API Platform's `OrFilter`, a filter combines
its condition with OR instead of AND. Invalid values are ignored and logged as notice.

### SimpleSearchFilter

Selects entities where the search term is found (case insensitive) in at least one of the specified
properties. The properties can also be of relations, e.g. `child.name`. All specified properties
must be string types (varchar, text etc.) or JSON fields (Postgres only), in that case the JSON is
cast to string first. `%` and `_` in the search term match literally. On SQLite, only ASCII letters
are case insensitive.

```php
#[GetCollection(parameters: [
    'pattern' => new QueryParameter(
        filter: new SimpleSearchFilter(),
        description: 'Search in the name, slug, description, parent and children',
        properties: ['description', 'name', 'slug', 'parent.title', 'children.content'],
    ),
])]
```

The filters set no OpenAPI description, use the `description` of the `#[QueryParameter]`.

Searching JSON columns on PostgreSQL requires CAST as defined Doctrine function, e.g. by
`vrok/doctrine-addons`:
```yaml
doctrine:
  orm:
    dql:
      string_functions:
        CAST: Vrok\DoctrineAddons\ORM\Query\AST\CastFunction
```

### ContainsFilter

Postgres-only: Filters entities by their jsonb fields, if they contain the search parameter, using
the `@>` operator. For example for filtering for numbers or strings in an array. Values that are
valid JSON are used as they are (`?numbers=5` finds the number 5, `?roles="5"` the string "5"),
other values are searched as strings (`?roles=ROLE_ADMIN`).

Multiple values (e.g. `?numbers[]=1&numbers[]=5`) must all be contained, with
`combination: ContainsFilter::OR` at least one of them.

```php
#[GetCollection(parameters: [
    // records with at least one of the given numbers
    'anyNumber' => new QueryParameter(
        filter: new ContainsFilter(combination: ContainsFilter::OR),
        property: 'numbers',
    ),

    // records with all the given numbers
    'numbers'   => new QueryParameter(filter: new ContainsFilter()),
])]
```

Requires CONTAINS as defined Doctrine function, provided by `vrok/doctrine-addons`:
```yaml
doctrine:
  orm:
    dql:
      string_functions:
        CONTAINS: Vrok\DoctrineAddons\ORM\Query\AST\ContainsFunction
```

### JsonExistsFilter

Postgres-only: Filters entities by their jsonb fields, if they contain the search values. For
example for filtering Users by their role, to prevent accidental matching with overlapping role
names (e.g. ROLE_ADMIN and ROLE_ADMIN_BLOG) when searching as text with
`WHERE roles LIKE '%ROLE_ADMIN%'`.

Multiple values (e.g. `?roles[]=ROLE_ADMIN&roles[]=ROLE_EDITOR`) are combined with AND by default
(`?&` operator), a record must contain all values. Set `combination` to `JsonExistsFilter::OR` to
match records that contain at least one of the values (`?|` operator). For a single value both
behave like the `?` operator.

```php
#[GetCollection(parameters: [
    // records with at least one of the given roles
    'anyRole' => new QueryParameter(
        filter: new JsonExistsFilter(combination: JsonExistsFilter::OR),
        property: 'roles',
    ),

    // records with all the given roles
    'role' => new QueryParameter(filter: new JsonExistsFilter(), property: 'roles'),
])]
```

Requires a DQL function of `vrok/doctrine-addons` >= 3.1, depending on the `combination` of the
filter. Register the functions for the combination(s) you use (this applies to single and multiple
values):

```yaml
doctrine:
  orm:
    dql:
      string_functions:
        # for JsonExistsFilter::AND, the default
        JSON_CONTAINS_ALL_TEXT: Vrok\DoctrineAddons\ORM\Query\AST\JsonContainsAllTextFunction

        # for JsonExistsFilter::OR
        JSON_CONTAINS_ANY_TEXT: Vrok\DoctrineAddons\ORM\Query\AST\JsonContainsAnyTextFunction
```

### ParameterFilterTrait

Base for custom Doctrine ORM filters used with `#[QueryParameter]`: implement `filterParameter()`,
it receives the `Parameter` holding the request value. The trait implements `apply()` and the
deprecated `getDescription()` of `FilterInterface`.

```php
use ApiPlatform\Doctrine\Orm\Filter\FilterInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Parameter;
use Doctrine\ORM\QueryBuilder;
use Vrok\SymfonyAddons\Filter\ParameterFilterTrait;

final class CurrentUserFilter implements FilterInterface
{
    use ParameterFilterTrait;

    protected function filterParameter(
        Parameter $parameter,
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        ?Operation $operation = null,
        array $context = [],
    ): void {
        // ...
    }
}
```

## MultipartDecoder

Adding this bundle to the `bundles.php` registers the `MultipartDecoder` to allow handling of file
uploads with additional data (e.g. in ApiPlatform):

```php
    Vrok\SymfonyAddons\VrokSymfonyAddonsBundle::class => ['all' => true],
```

The decoder is automatically called for `multipart` requests and simply returns all POST parameters
and uploaded files together. To enable this add the `multipart` format to your
`config/packages/api_platform.yaml`. The `formats` replace API Platform's default list, so keep the
formats you already use, the first one is the default:

```yaml
api_platform:
    formats:
        jsonld: ['application/ld+json']
        multipart: ['multipart/form-data']
```

## FormDecoder

Adding this bundle to the `bundles.php` registers the `FormDecoder` to allow handling HTML form data
in ApiPlatform:

```php
    Vrok\SymfonyAddons\VrokSymfonyAddonsBundle::class => ['all' => true],
```

The decoder is automatically called for `form` requests and simply returns all POST parameters. To
enable this add the `form` format to your `config/packages/api_platform.yaml`. The `formats`
replace API Platform's default list, so keep the formats you already use, the first one is the
default:

```yaml
api_platform:
    formats:
        jsonld: ['application/ld+json']
        form: ['application/x-www-form-urlencoded']
```

## Twig Extensions

Adding this bundle to the `bundles.php` together with the `symfony/twig-bundle` registers the new
extension:
```php
    Vrok\SymfonyAddons\VrokSymfonyAddonsBundle::class => ['all' => true],
```

### FormatBytes

Converts bytes to human-readable notation (supports up to TiB). This extension is auto-registered.
In your Twig template:
```
  {{ attachment.filesize|formatBytes }}
```

Outputs: 9.34 MiB

With ext-intl installed, the number is formatted for the current locale (`\Locale::getDefault()`,
which Symfony sets to the locale of the request), e.g. `9,34 MiB` for `de`. Without ext-intl the
decimal separator is always a point. The unit names are the same for all locales.

If the `IntlExtension` of `twig/intl-extra` is registered too, its number formatter prototype applies
as for `format_number`, including the locale of the prototype. The number is still rounded to the
given precision and has no thousands separator.

## Experimental / Additional Features
### NamedArgumentsFromArrayRector
This Rector allows migrating function calls that previously used an array of options (like
`ApiPlatformTestCase#testOperation`) to use named arguments instead.

This can be configured to target functions, static class methods or instance methods. Example
for the `rector.php`:
```php
use Vrok\SymfonyAddons\Rector\NamedArgumentsFromArrayRector;

return RectorConfig::configure()
    ->withConfiguredRule(NamedArgumentsFromArrayRector::class, [
        'targets' => [
            [ApiPlatformTestCase::class, 'testOperation'],
        ],
    ])
;
```

This converts

```php
$this->testOperation([
    'uri' => '/test',
    'requiredKeys' => [
        'success',
        'message',
    ],
    'dispatchedEvents' => ['failedEvent'],
]);
```

to

```php
$this->testOperation(uri: '/test', requiredKeys: [
    'success',
    'message',
], dispatchedEvents: ['failedEvent']);
```

### WrapNamedMethodArgumentsFixer

This Fixer for php-cs-fixer allows wrapping long lines of function calls with named arguments to
contain one argument per line, respecting multiline argument values like arrays. This can be used to
improve readability, e.g. after using the `NamedArgumentsFromArrayRector` which puts multiple
arguments on the same line.

It allows configuring the maximum number of arguments to keep on a single line, each call with more
named arguments will be wrapped.

Register the Fixer in your `.php-cs-fixer.dist.php` and add a rule:
```php
return $config
    ->registerCustomFixers([
        new Vrok\SymfonyAddons\PhpCsFixer\WrapNamedMethodArgumentsFixer(),
    ])
    ->setRules([
        "VrokSymfonyAddons/wrap_named_method_arguments" => [
            'max_arguments' => 2,
        ],

        // your custom formatting rules:
        '@Symfony'               => true,
        [...]
    ])
;
```

This converts
```php
$this->testOperation(uri: '/test', requiredKeys: [
    'success',
    'message',
], dispatchedEvents: ['failedEvent']);
```

to
```php
$this->testOperation(
    uri: '/test',
    requiredKeys: [
        'success',
        'message',
    ],
    dispatchedEvents: ['failedEvent']
);
```

Attention: Formatting (indentation) is only fixed after the arguments were wrapped, by your
specification of `method_argument_space` and `array_indentation` (or rulesets containing those, like
`@Symfony`).

## Developer Doc
### composer.json require

* _symfony/polyfill-mbstring_ >= 1.31 provides `mb_trim()` without ext-mbstring
* _symfony/yaml_ is required for loading the bundle & test config

### composer.json dev

* _doctrine/doctrine-fixtures-bundle_ is required for tests of the ApiPlatformTestCase
* _friendsofphp/php-cs-fixer_ checks the code style (`composer cs-check`, also in CI) and is
  required for the tests of the WrapNamedMethodArgumentsFixer
* _justinrainbow/json-schema_ is required for tests of the `schemaClass` of the ApiPlatformTestCase
* _rector/rector_ is required for the refactoring rules and the tests of the
  NamedArgumentsFromArrayRector
* _zalas/phpunit-globals_ sets ENV variables per test via attributes
* _symfony/browser-kit_ is required for tests of the MultipartDecoder
* _symfony/mailer_ is required for tests of the `emailCount` of the ApiPlatformTestCase
* _symfony/doctrine-messenger_ is required for tests of the `messageCount` of the
  ApiPlatformTestCase
* _symfony/monolog-bundle_ is required for tests of the MonologAssertsTrait
* _phpstan/phpstan_, _phpstan/phpstan-deprecation-rules_ and _phpstan/phpstan-doctrine_ run the
  static analysis (`composer phpstan`), also in CI. phpstan-doctrine checks the Doctrine code and
  the test entities against the mapping, `tests/Fixtures/app/object-manager.php` loads it
* _symfony/clock_ provides `DatePoint` for fixed dates in the tests
* _symfony/error-handler_ >= 7.4.17 / 8.1.5 restores the exception handler it registers, older
  versions make the kernel tests risky
* _symfony/polyfill-php85_ >= 1.33 is required by rector/rector on PHP 8.4 (`array_last()`), which
  does not require it itself
* _symfony/string_ is required for API Platform's inflector
* _symfony/twig-bundle_ is required for tests of the FormatBytesExtension
* _twig/intl-extra_ is required for tests of the FormatBytesExtension with a number formatter
  prototype
* _symfony/workflow_ is required for tests of the WorkflowHelper and PropertyMarkingStore
* _monolog/monolog_ must be at least v3 for `Monolog\Level`
* _api-platform/core_ and _vrok/doctrine-addons_ are required for testing the ApiPlatform filters

### Open ToDos
* remove the `jsonb` `mapping_types` from the test config when support for doctrine/dbal 4 is
  dropped, DBAL 5 maps jsonb columns to the jsonb type itself
* `testOperation()`: a parameter for finding the user by another field than `email`, e.g.
  `user: ['username' => 'alice']`, with `email` deprecated
* finish `DB_PURGE_MODE=delete` for PostgreSQL in the `RefreshDatabaseTrait`. Code, tests, README and
  CHANGELOG are changed but not committed, PHPUnit is green on all five platforms locally:
  * review the change
  * push and check the CI, the lowest dependencies and the other PHP versions were not tested locally
  * run the _Refresh Benchmark_ workflow for all platforms and replace the whole table with its result,
    numbers from different runs or machines are not comparable. Then remove the note about _delete_
  * release it as a minor version, and mention that projects that already set `DB_PURGE_MODE=delete`
    on PostgreSQL, where it was ignored, now get it
