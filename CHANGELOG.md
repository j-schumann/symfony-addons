# Changelog
All notable changes to this project will be documented in this file.

This project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added
* `RefreshDatabaseTrait` supports `DB_PURGE_MODE=delete` on PostgreSQL, to avoid the new files that
  each `TRUNCATE` creates for a table and its indexes. The default there is still `truncate`. When
  you already set `DB_PURGE_MODE=delete` on PostgreSQL, where it was ignored until now, the database
  user must be a superuser or be allowed to set `session_replication_role`, see README.md for details

## [4.2.0] - 2026-12-21

### Changed
* The Twig filter `formatBytes` formats the number for the current locale when ext-intl is
  available, e.g. `9,77 KiB` instead of `9.77 KiB` for `de`. If the `IntlExtension` of
  `twig/intl-extra` is registered, its number formatter prototype applies

### Fixed
* `ArrayUtil::hasDuplicates()` compares scalars strictly, so strings like `"1e3"` and `"1000"`, and
  also `1` and `"1"`, don't count as duplicates
* The cron commands and `ApiPlatformTestCase` use the
  `Symfony\Contracts\EventDispatcher\EventDispatcherInterface` service alias, Symfony 8.2 deprecates
  the alias of the `Symfony\Component` interface

## [4.1.0] - 2026-10-17

### Added
* `ApiPlatformTestCase::JSON_MEDIA_TYPE` and `ApiPlatformTestCase::LD_JSON_MEDIA_TYPE` for the
  `contentType` argument of `testOperation()`
* `ParameterFilterTrait` as base for custom filters used with `#[QueryParameter]`
* `ContainsFilter` matches records that contain at least one of multiple values with
  `combination: ContainsFilter::OR`
* `HtmlUtil::stripHtml()` as normalizer for the `Length` and `NotBlank` constraints, to validate the
  text length of HTML fields. Replaces `NormalizerHelper::stripHtml()` of `vrok/doctrine-addons`.
  Unlike that, it accepts no `null`, keeps text like `I <3 PHP` that `strip_tags()` removes, decodes
  HTML5 entities and also trims non-breaking spaces and invisible characters like zero width spaces

### Changed
* `SimpleSearchFilter`, `ContainsFilter` and `JsonExistsFilter` used through the unsupported
  `#[ApiFilter]` attribute throw a `LogicException` on every request to the operation, instead of
  returning all records

### Fixed
* `ContainsFilter` ignores and logs values that are no valid UTF-8, contain a null character or a
  number with an exponent of five or more digits or a run of 5000 or more digits, instead of
  causing a database error
* `JsonExistsFilter` and `SimpleSearchFilter` ignore and log values that are no valid UTF-8 or
  contain a null character, instead of causing a database error or ignoring the rest of the value
* `ContainsFilter`, `JsonExistsFilter` and `SimpleSearchFilter` support API Platform's `OrFilter`
* `SimpleSearchFilter` matches `%` and `_` (and `[` on SQL Server) in the search term literally
  instead of as wildcards, ignores the case of non-ASCII letters like umlauts, except on SQLite, and
  supports parameter keys with characters like `-`

## [4.0.0] - 2026-10-13
All BC breaks are explained in UPGRADE.md.

### Added
* `ApiPlatformTestCase::testOperation()` has a new `cookies` argument
* `JsonExistsFilter` supports multiple values, combined with AND (default) or OR, see README.md for
  details
* `QueryBuilderHelper::getJoinAlias()` and `addJoin()` accept the alias of a joined entity, to join
  its relations

### Changed
* BC break: `ApiPlatformTestCase::testOperation()` compares the `contentType` exactly
* BC break: the `AtLeastOneOf` constructor types `$constraints` as `array|Constraint|null` and
  accepts `includeInternalMessages`
* BC break: `CronDailyCommand`, `CronHourlyCommand` and `CronMonthlyCommand` take the event
  dispatcher before the logger
* BC break: `FormatBytesExtension` moved to `Vrok\SymfonyAddons\Twig` and uses `#[AsTwigFilter]`,
  requires `twig/twig` >= 3.21
* BC break: `JsonExistsFilter` uses the DQL functions `JSON_CONTAINS_ALL_TEXT` and
  `JSON_CONTAINS_ANY_TEXT` of `vrok/doctrine-addons` >= 3.1 and no longer ignores multiple values,
  `normalizeValue()` declares `?array` as return type

### Fixed
* `ApiPlatformTestCase`: `testOperation()` keeps the default options of the client, e.g. the
  JSON-LD content type, when `email` is given, the `dispatchedMessages` callbacks receive an empty
  array for a response without content, `tearDownAfterClass()` calls the parent method
* `AtLeastOneOf`, `NoHtml`, `NoLineBreaks`, `NoSurroundingWhitespace` and `PasswordStrength` accept
  options in YAML/XML on Symfony 7.4, `AtLeastOneOf` keeps a configured `message`
* `AtLeastOneOfValidator` skips nested constraints of other validation groups and reports
  violations of nested `AtLeastOneOf`, `Sequentially` or `All` on Symfony 7.4 and 8.0
* `ContainsFilter` searches values that are no valid JSON as strings instead of causing a database
  error
* `NamedArgumentsFromArrayRector` converts configured functions and static methods, also via
  subclasses, `self::` and `static::`, instance methods only of the configured class, skips already
  named arguments and compares names case-insensitively
* `RefreshDatabaseTrait` recreates the database of a primary/replica connection with the parameters
  of the primary connection
* `WrapNamedMethodArgumentsFixer` keeps the indentation of indented calls, ignores ternaries, return
  types and commas in strings, handles attributes, `${…}` and trailing commas and wraps every call
  of a long file in one run

### Removed
* Support for API Platform 4
* Support for doctrine/dbal < 4.5
* Support for friendsofphp/php-cs-fixer < 3.95.5 in the `WrapNamedMethodArgumentsFixer`
* `ApiPlatformTestCase::PROBLEM_CONTENT_TYPE`
* `ApiPlatformTestCase::HYDRA_PROBLEM_*` constants
* The `prepare` argument of `ApiPlatformTestCase::testOperation()`
* The internal `BaseApiTestCase`
* Support for the `#[ApiFilter]` attribute in `SimpleSearchFilter`, `ContainsFilter` and
  `JsonExistsFilter`
* Constructor arguments of `SimpleSearchFilter`, `ContainsFilter` and `JsonExistsFilter`, except
  the `combination` of the `JsonExistsFilter`
* `AutoSenderSubscriber`
* `ResetLoggerSubscriber`

## [3.8.0] - 2026-10-12
### Deprecated
Everything listed here is removed in 4.0, see its UPGRADE.md for the replacements.
* Support for API Platform 4 and doctrine/dbal < 4.5
* Using `SimpleSearchFilter`, `ContainsFilter` and `JsonExistsFilter` with the `#[ApiFilter]`
  attribute, use `#[QueryParameter]`
* The `properties` constructor argument of these filters, name the properties with the
  `#[QueryParameter]`. Also their `managerRegistry`, `logger` and `nameConverter` arguments,
  API Platform sets these
* The `searchParameterName` constructor argument of `SimpleSearchFilter`, the key of the
  `#[QueryParameter]` names the search parameter
* `ApiPlatformTestCase::testOperation()` ignoring a `charset` when comparing the `contentType`
* The internal `BaseApiTestCase`, extend `ApiPlatform\Test\ApiTestCase`
* `FormatBytesExtension` extending Twig's `AbstractExtension`, it moves to
  `Vrok\SymfonyAddons\Twig\FormatBytesExtension` in 4.0
* `AutoSenderSubscriber`, use the `framework.mailer.headers` config
* `ResetLoggerSubscriber`, Messenger's `ResetServicesListener` resets the loggers after each message

## [3.7.0] - 2026-10-09
### Added
* Support for API Platform 5
* `SimpleSearchFilter`, `ContainsFilter` and `JsonExistsFilter` can be used with the
  `#[QueryParameter]` attribute, see README.md.

### Changed
* `ApiPlatformTestCase` extends `ApiPlatform\Test\ApiTestCase` with API Platform 5. If you use the
  split API Platform 5 packages instead of `api-platform/core`, you must require `api-platform/test`
  (e.g. as dev dependency), it is not installed automatically.
* The filters no longer extend the `AbstractFilter` deprecated in API Platform 4.4, this can be a
  backwards compatibility break if you extend the filters or check for `instanceof AbstractFilter`.
* `SimpleSearchFilter::getDescription()` returns an empty array instead of throwing an exception
  when no properties are set

### Fixed
* `SimpleSearchFilter` ignores array values (e.g. `?pattern[]=foo`) and logs a notice, like API
  Platform does for invalid filter values
* `JsonExistsFilter` no longer documents the `property[]` parameter in the OpenAPI specification, it
  supports only a single value
* `SimpleSearchFilter` on Postgres: also casts columns with the `jsonb`, `json_object` and
  `jsonb_object` types of DBAL >= 4.5 to text before searching them

## [3.6.0] - 2026-09-25
### Added
* `ApiPlatformTestCase::PROBLEM_MEDIA_TYPE`

### Fixed
* `ApiPlatformTestCase::testOperation()`: the `contentType` assertion now ignores a `charset=utf-8`
  parameter on the expected and the received value, as ApiPlatform >= 4.4 no longer sends it for
  JSON based content types
* deprecations

### Deprecated
* `ApiPlatformTestCase::PROBLEM_CONTENT_TYPE`, use `PROBLEM_MEDIA_TYPE` instead.

## [3.5.0] - 2026-09-07
### Added
* new ENV option to that the "purge" mode in RefreshDatabaseTrait, using DELETE instead of truncate,
  see README.md for details & suggestions on the test setup

## [3.4.0] - 2026-03-18
### Added
* Support for SqlServer in the RefreshDatabaseTrait

### Fixed
* RefreshDatabaseTrait: Handling of foreign keys with DB_CLEANUP_METHOD=purge on MySQL/MariaDB

## [3.3.1] - 2026-02-01
### Added
* Fix Support for Symfony 8

## [3.3.0] - 2025-12-02
### Added
* Support for Symfony 8

### Removed
* Removed support for PHP < 8.4
* Removed support for Symfony < 7.4
* Removed support for doctrine/doctrine-bundle < 3.1
* Removed support for doctrine/orm < 3.4

## [3.2.1] - 2025-11-10
### Changed
* Fix APIP deprecation in filter description

## [3.2.0] - 2025-11-03
### Changed
* Allow DoctrineBundle ^3

## [3.1.0] - 2025-07-21
### Added
* `RefreshDatabaseTrait` can now automatically create missing test database(s)
* `RefreshDatabaseTrait` now supports `dropDatabase` as DB_CLEANUP_METHOD, test in your setup if it
  is faster than `dropSchema`

## [3.0.0] - 2025-06-16
### Changed
* `ApiPlatformTestCase` no longer uses the `AuthenticatedClientTrait` but its own `getJWT` and
  allows to customize the User class via the static `$userClass`.

### Removed
* Removed support for PHP <= 8.2, Symfony <= 7.1, ApiPlatform <= 4.0, Doctrine DataFixtures <= 1,
  Doctrine Persistence <= 3, Doctrine FixturesBundle <= 3
* Giving options as array to the `NoHtml`, `NoLineBreaks`, `NoSurroundingWhitespace` and
  `PasswordStrength` constraints was removed, as this is deprecated in Symfony 7.3, use named
  arguments instead.
* If you previously used the `NoHtml` or `PasswordStrength` constraint by giving options not as
  array (first argument) but as non-named arguments, e.g. `new NoHtml(null, ['validationGrp'])` this
  will no longer work as the argument order changed by allowing `message` (and `minStrength`) as
  arguments.
* If you previously used the `NoLineBreaks` or `NoSurroundingWhitespace` constraint with the `match`
  option to invert the behavior this will no longer work, it is now fixed to always match the
  constraint name.
* The ApiPlatformTestCase no longer reboots the kernel on each call to `testOperation()`, instead
  the kernel is only booted when required.  
  The `skipRefresh` option was removed as this is now the default behavior. If you still want to
  force a DB refresh between calls to `testOperation()` in a single test you have to call
  `static::bootKernel()` yourself.
* Old ApiPlatformTestCase constants with (Hydra) error responses from APIP < 3.2 were removed.
* Because the `files` argument of `testOperation` now defaults to an empty array, the "ContentType:
  multipart/form-data" header is no longer added automatically.
* Specifying both `iri` and `uri` as arguments for `testOperation` now throws an exception.
* `AuthenticatedClientTrait` was removed

## [2.16.0] - 2025-06-12
### Changed
* The `NoHtml` constraint now has a custom error code and sets the "{{ value }}" parameter.
* The `PasswordStrength` constraint now has a custom error code.
* The `NoHtml`, `NoLineBreaks` and `NoSurroundingWhitespace` constraints now support options as
  single (named) arguments instead of only as array.

### Deprecated
* Giving options as array to the `NoHtml`, `NoLineBreaks`, `NoSurroundingWhitespace` and
  `PasswordStrength` constraints will be removed in v3, as this is deprecated in Symfony 7.3, use
  named arguments instead.
* Using the `skipRefresh` option for `ApiPlatformTestCase::testOperation`, this will be the default
  behavior in 3.0 and the option will be removed.
* Using the old error constants for APIP < 3.2 in `ApiPlatformTestCase`, they will be removed in
  3.0.

### Backwards incompatibility
* If you previously used the `NoHtml` or `PasswordStrength` constraint by giving options not as
  array (first argument) but as non-named arguments, e.g. `new NoHtml(null, ['validationGrp'])` this
  will no longer work as the argument order changed by allowing `message` (and `minStrength`) as
  arguments.
* If you previously used the `NoLineBreaks` or `NoSurroundingWhitespace` constraint with the `match`
  option to invert the behavior this will no longer work, it is now fixed to always match the
  constraint name.

## [2.15.0] - 2025-02-12
### Changed
* ApiPlatformTestCase now throws an error when unsupported parameters are supplied, to allow
  spotting skipped tests e.g. because of typos.

## [2.14.0] - 2024-12-12
### Added
* SimpleSearchFilter can search in relations

## [2.13.1] - 2024-10-16
### Fixed
* APIP error constant

## [2.13.0] - 2024-10-15
### Changed
* config loading
* Tests for PHPUnit 11

### Fixed
* deprecations in tests
* CS

### Removed
* support for Symfony <= 6
* support for Doctrine ORM <= 2

## [2.12.0] - 2024-07-11
### Added
* ApiPlatformTestCase::testOperation now has a 'dispatchedEvents' option

## [2.11.0] - 2024-06-15
### Added
* ArrayUtils::hasDuplicates

### Fixed
* ArrayUtils::mergeValues should keep equal arrays on different keys

## [2.10.0] - 2024-05-17
### Added
* ContainsFilter allows multiple values

## [2.9.0] - 2024-05-16
### Added
* ContainsFilter for filtering by JSON elements

## [2.8.1] - 2024-03-29
### Fixed
* compatibility w/ ApiPlatform >= 3.2.19

## [2.8.0] - 2024-01-30
### Added
* ApiPlatformTestCase now has constants for RFC 7807 problem responses
* ApiPlatformTestCase::testOperation now has a 'postFormAuth' option
* `FormDecoder` to decode 'application/x-www-form-urlencoded' requests
* Support Symfony 7

### Updated
* Setting the `message` for the `AtLeastOneOf` constraint to the empty string now behaves the same
  as `NULL` previously, meaning if the message is empty the last failing constraints message is
  returned.

### Removed
* Support for Symfony 6.2

## [2.7.0] - 2023-09-11
### Added
* `ArrayUtil` class with `mergeValues` to merge 2 or more arrays and keep all values instead of
  skipping/overwriting and not produce duplicates

## [2.6.0] - 2023-08-11
### Added
* ApiPlatformTestCase now supports file uploads
* ApiPlatformTestCase documentation in README

## Updated
* Unittests for ApiPlatformTestCase

## [2.5.0] - 2023-07-20
### Added
* `PropertyMarkingStore`, `WorkflowHelper` for use with Symfony workflows
* `FormatBytesExtension` for Twig
* `MultipartDecoder` for file uploads (with ApiPlatform)

## Updated
* Bundle structure to new best practices

## [2.4.0] - 2023-06-17
### Fixed
* AtLeastOneOf validator with All() constraint
* SimpleSearchFilter without CAST, tested w/ MariaDB/Mysql/Postgres

### Updated
* Tests, CS
* database specific tests

### Removed
* Support for Symfony < 6.2

## [2.3.0] - 2023-06-12
### Added
- ApiPlatformTestCase: dispatched messages can be inspected with a callback
- QueryBuilderHelper: simplify parameter & join handling, e.g. for ApiPlatform QueryExtensions

### Fixed
- SimpleSearchFilter: usage of deprecated option w/ ApiPlatform 3

## [2.2.0] - 2023-03-30
### Added
- ApiPlatformTestCase: assert number of sent emails, dispatched messages,
- ApiPlatformTestCase: checking for specific log entries & dispatched messages

### Fixed
- ApiPlatformTestCase: selection of the correct schema to compare to

## [2.1.0] - 2023-03-15
### Added
- AtLeastOneOf constraint supports a custom message if set
- ApiPlatformTestCase supports PATCH w/ merge content type
- ApiPlatformTestCase now has a `getIriFromResource` method

## [1.10.0] - 2023-03-15
### Added
- AtLeastOneOf constraint supports a custom message if set

## [1.9.1 + 2.0.1] - 2023-02-16
### Fixed
- NoSurroundingWhitespace failed with linebreaks within the string

### Changed
- NoSurroundingWhitespace now also prohibits leading/trailing linebreaks

## [2.0.0] - 2023-01-24
### Fixed
- misc. deprecations

### Added
- support for ApiPlatform 3
- tests for ApiPlatform Filters
- improved docs for filters, traits etc.

### Changed
- `assertArrayHasNestedKeys` renamed to `assertDatasetHasKeys`

### Removed
- support for `basicAuth` from `ApiPlatformTestCase::testOperation` params, use
  `['requestOptions']['auth_basic']` instead, it's the default/existing way
- support for PHP7 + 8.0 + 8.1 (e.g. Monolog ^3.0 requires ^8.1)
- support for Symfony 5
- support for ApiPlatform 2
- support for validator annotations, use attributes instead
- `NoTlsTransport`: Most servers require TLS, just disable certificate validation in tests with
  `?verify_peer=0` in the MAILER_DSN

## [1.9.0] - 2022-12-22
### Added
- allow BasicAuth in ApiPlatformTestCase

## [1.8.0] - 2022-11-24
### Added
- ApiPlatformTestCase

## [1.7.0] - 2022-06-09
### Added
- AtLeastOneOfValidator

## [1.6.0] - 2022-06-08
### Added
- NoSurroundingWhitespaceValidator
- JsonExistsFilter
- SimpleSearchFilter
- MonologAssertsTrait

### Updated
- NoTlsTransport compatibility with EsmtpTransport
- GH workflow, added PHP 8.2 (currently failing because of PHPUnit dependency)

## [1.5.2] - 2022-02-08
### Fixed
- RefreshDatabaseTrait: purge even without fixtures

## [1.5.1] - 2022-02-02
### Updated
- dependencies

### Fixed
- typesafety / deprecations

## [1.5.0] - 2022-01-31
### Updated
- support PHP 8.1 + Symfony 6

## [1.4.3] - 2021-07-29
### Fixed
- RefreshDatabaseTrait for PHP8

## [1.4.2] - 2021-07-29
### Updated
- support PHP8

## [1.4.1] - 2021-05-06
### Fixed
- CronMonthlyCommand not available

## [1.4.0] - 2021-05-05
### Added
- CronMonthlyEvent + command

## [1.3.1] - 2021-05-03
### Updated
- Test cleanup function
- dependencies

## [1.3.0] - 2020-12-17
### Added
- PasswordStrengthValidator

## [1.2.0] - 2020-12-16
### Added
- NoHtmlValidator + constraint
- NoLineBreaks constraint

## [1.1.4] - 2020-12-07
### Fixed
- usage of deprecated SF method
