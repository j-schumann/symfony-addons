<?php

namespace Vrok\SymfonyAddons\PHPUnit;

use Doctrine\Bundle\FixturesBundle\Loader\SymfonyFixturesLoader;
use Doctrine\Common\DataFixtures\Executor\ORMExecutor;
use Doctrine\Common\DataFixtures\FixtureInterface;
use Doctrine\Common\DataFixtures\Purger\ORMPurger;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Platforms\SQLServerPlatform;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\SQLiteSchemaManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Idea from DoctrineTestBundle & hautelook/AliceBundle: We want to force the test DB to have the
 * current schema and load all test fixtures (group=test) so the DB is in a known state for each
 * test (meaning each time the kernel is booted).
 *
 * static::$fixtureGroups can be customized in setUpBeforeClass()
 *
 * The cleanup method for the database can be overridden by setting the ENV DB_CLEANUP_METHOD (e.g.
 * in phpunit.xml.dist).
 *
 * "purge" will update the DB schema once and afterward only purges all tables and resets the
 * identities. The ENV DB_PURGE_MODE ("delete" or "truncate") selects how the tables are emptied on
 * MySQL/MariaDB, where DELETE is the default, and on PostgreSQL, where TRUNCATE is the default. It
 * has no effect on SQLite and SQLServer, which always use DELETE: SQLite has no TRUNCATE, on
 * SQLServer it does not work with foreign keys.
 *
 * DELETE on PostgreSQL sets session_replication_role for the purge, to disable the foreign key
 * checks. This requires a superuser, like the default user of the official Docker image, or, since
 * PostgreSQL 15, "GRANT SET ON PARAMETER session_replication_role TO <user>". Without it the purge
 * fails with "permission denied to set parameter". Replica mode also skips ordinary triggers, rules
 * and ON DELETE actions, so rows in tables that are not mapped in Doctrine are kept, as on
 * MySQL/MariaDB. Triggers and rules set to ENABLE ALWAYS or ENABLE REPLICA still fire.
 *
 * "dropSchema" will drop all tables (and indices) and recreate them before each test, use this when
 * a test requires a genuinely fresh schema.
 *
 * "dropDatabase" will drop the entire database and recreate it before each test.
 */
trait RefreshDatabaseTrait
{
    /**
     * @var string[] allowed values for the ENV DB_CLEANUP_METHOD
     */
    private const array CLEANUP_METHODS = ['purge', 'dropSchema', 'dropDatabase'];

    /**
     * @var string[] allowed values for the ENV DB_PURGE_MODE
     */
    private const array PURGE_MODES = ['delete', 'truncate'];

    /**
     * @var array<string> fixture group(s) to apply
     */
    protected static array $fixtureGroups = ['test'];

    /**
     * @var array<FixtureInterface>|null fixture cache
     */
    protected static ?array $fixtures = null;

    /**
     * Cache for the tables that have an auto-increment column.
     *
     * @var array<string, array{name: string, column: string}>|null
     */
    private static ?array $identityTables = null;

    /**
     * @var bool Flag whether the db setup is done (db exists, schema is up to date)
     */
    protected static bool $setupComplete = false;

    /**
     * Called on each test that calls bootKernel() or uses createClient().
     *
     * @param array<string, mixed> $options
     */
    protected static function bootKernel(array $options = []): KernelInterface
    {
        static::ensureKernelTestCase();

        $kernel = parent::bootKernel($options);
        $container = static::getContainer();
        /** @var ManagerRegistry $doctrine */
        $doctrine = $container->get('doctrine');
        /** @var EntityManagerInterface $entityManager */
        $entityManager = $doctrine->getManager();
        $executor = static::getExecutor($entityManager);

        $cleanupMethod = $_ENV['DB_CLEANUP_METHOD'] ?? 'purge';
        if (
            !\is_string($cleanupMethod)
            || !\in_array($cleanupMethod, self::CLEANUP_METHODS, true)
        ) {
            $given = \is_string($cleanupMethod) ? $cleanupMethod : get_debug_type($cleanupMethod);
            $allowed = implode(', ', self::CLEANUP_METHODS);
            throw new \InvalidArgumentException("Unknown DB_CLEANUP_METHOD '$given', allowed values are: $allowed");
        }

        switch ($cleanupMethod) {
            case 'dropDatabase':
                static::recreateDatabase($entityManager, true);
                static::updateSchema($entityManager);
                break;

            case 'dropSchema':
                if (!static::$setupComplete) {
                    static::recreateDatabase($entityManager);
                    static::$setupComplete = true;
                }

                static::updateSchema($entityManager, true);
                break;

            case 'purge':
                // only on the first test: make sure the db exists and the schema is up to date
                if (!static::$setupComplete) {
                    static::recreateDatabase($entityManager);
                    static::updateSchema($entityManager);
                    static::$setupComplete = true;
                }

                $connection = $executor->getObjectManager()->getConnection();
                $platform = $connection->getDatabasePlatform();
                $isMysql = $platform instanceof AbstractMySQLPlatform;
                $isPostgres = $platform instanceof PostgreSQLPlatform;
                $purgeMode = static::getPurgeMode($platform);

                // SQLServer has no choice: TRUNCATE does not work with foreign keys there, and
                // "EXEC sp_MSforeachtable 'ALTER TABLE ? NOCHECK CONSTRAINT ALL'" does not help
                // either. On MySQL/MariaDB it is a preference: TRUNCATE is a DDL operation, InnoDB
                // drops and recreates the tablespace file for each table and each test, which is
                // usually more expensive than emptying the tables with DELETE, so DELETE is the
                // default and DB_PURGE_MODE=truncate opts out of it. PostgreSQL creates new files
                // for each truncated table and its indexes, and the ORMPurger's TRUNCATE ...
                // CASCADE per table truncates the referencing tables again each time. The old files
                // are only removed at the next checkpoint, so a large test suite piles up millions
                // of them. DELETE creates none, but needs the privilege to disable the foreign key
                // checks, so it has to be enabled with DB_PURGE_MODE=delete. DELETE always keeps
                // the identity counters, so they have to be reset afterward.
                $purgeWithDelete = $platform instanceof SQLServerPlatform
                    || ('delete' === $purgeMode && ($isMysql || $isPostgres));
                if ($purgeWithDelete) {
                    $purger = $executor->getPurger();
                    \assert($purger instanceof ORMPurger);
                    $purger->setPurgeMode(ORMPurger::PURGE_MODE_DELETE);
                }

                // Disable the foreign key checks, as the automatic table ordering does not help
                // with tables that reference each other, and on MySQL/MariaDB, which check row by
                // row, not even with a table that references itself. PostgreSQL implements them as
                // triggers, which do not fire for a replica; TRUNCATE ... CASCADE does not need
                // this. Row-level security filters a DELETE but not a TRUNCATE, so it is turned
                // off to make the DELETE fail instead of silently keeping rows.
                [$disableChecks, $enableChecks] = match (true) {
                    $isMysql                        => [
                        ['SET FOREIGN_KEY_CHECKS = 0'],
                        ['SET FOREIGN_KEY_CHECKS = 1'],
                    ],
                    $isPostgres && $purgeWithDelete => [
                        ['SET session_replication_role = replica', 'SET row_security = off'],
                        ['SET session_replication_role = DEFAULT', 'SET row_security = DEFAULT'],
                    ],
                    default                         => [[], []],
                };
                try {
                    foreach ($disableChecks as $statement) {
                        $connection->executeStatement($statement);
                    }

                    // Purge even when no fixtures are defined, e.g., for tests that require an
                    // empty database, like import tests. Purge separately from inserting the
                    // fixtures, as execute() would wrap the TRUNCATE in a transaction which MySQL
                    // auto-commits when DDL queries are executed, which throws an exception in the
                    // entityManager ("There is no active transaction",
                    // @see https://github.com/doctrine/migrations/issues/1104) because it does not
                    // check if a transaction is still open before calling commit().
                    $executor->purge();

                    // A TRUNCATE on MySQL/MariaDB is the only purge that resets the identity
                    // generators for us. PostgreSQL keeps its sequences unless the TRUNCATE says
                    // RESTART IDENTITY, SQLite empties the tables with DELETE whatever the purge
                    // mode says, and where we purged with DELETE there was no TRUNCATE to reset
                    // anything. So everywhere else we do it ourselves, as tests may rely on the
                    // generated IDs (e.g. when asserting on IRIs like /items/1).
                    $purgeResetIdentities = $isMysql && !$purgeWithDelete;
                    if (!$purgeResetIdentities) {
                        static::resetIdentities($entityManager, $platform);
                    }
                } finally {
                    // Restore the default: the checks were only disabled for the purge, the
                    // fixtures and the test itself should run with the same settings as the
                    // application, e.g. for tests that assert that a foreign key violation occurs.
                    // Also after a failed purge, as a persistent connection keeps the session.
                    foreach ($enableChecks as $statement) {
                        $connection->executeStatement($statement);
                    }
                }

                break;
        }

        $fixtures = static::getFixtures($container);
        if ([] !== $fixtures) {
            $executor->execute($fixtures, true);
        }

        return $kernel;
    }

    /**
     * @return string the ENV DB_PURGE_MODE, or the default for the platform
     */
    protected static function getPurgeMode(AbstractPlatform $platform): string
    {
        $default = $platform instanceof AbstractMySQLPlatform ? 'delete' : 'truncate';
        $purgeMode = $_ENV['DB_PURGE_MODE'] ?? $default;
        if (!\is_string($purgeMode) || !\in_array($purgeMode, self::PURGE_MODES, true)) {
            $given = \is_string($purgeMode) ? $purgeMode : get_debug_type($purgeMode);
            $allowed = implode(', ', self::PURGE_MODES);
            throw new \InvalidArgumentException("Unknown DB_PURGE_MODE '$given', allowed values are: $allowed");
        }

        return $purgeMode;
    }

    protected static function ensureKernelTestCase(): void
    {
        // @phpstan-ignore function.alreadyNarrowedType (always true in the ApiPlatformTestCase, but the trait can be used elsewhere)
        if (!is_a(static::class, KernelTestCase::class, true)) {
            throw new \LogicException(\sprintf('The test class must extend "%s" to use "%s".', KernelTestCase::class, static::class));
        }
    }

    /**
     * (Drops and re-) creates the (test) database if it does not exist. This code tries to
     * duplicate the behavior of the doctrine:database:drop / doctrine:schema:create commands in the
     * DoctrineBundle.
     *
     * @param bool $drop if true, the method deletes an existing database before recreating it, else
     *                   the database is only created when it does not exist
     */
    protected static function recreateDatabase(
        EntityManagerInterface $em,
        bool $drop = false,
    ): void {
        $connection = $em->getConnection();
        $params = $connection->getParams();
        $params = $params['primary'] ?? $params;

        // name will already contain the dbname_suffix (and the TEST_TOKEN) if any is configured
        $dbName = $params['path'] ?? $params['dbname'] ?? false;
        if (!$dbName) {
            throw new \RuntimeException("Connection does not contain a 'dbname' or 'path' parameter, don't know how to proceed, aborting.");
        }

        unset($params['dbname'], $params['path']);
        $platform = $connection->getDatabasePlatform();
        if ($platform instanceof PostgreSQLPlatform) {
            // @phpstan-ignore nullCoalesce.offset (the doctrine-bundle passes its default_dbname option, DBAL's type omits it)
            $params['dbname'] = $params['default_dbname'] ?? 'postgres';
        } elseif ($platform instanceof AbstractMySQLPlatform) {
            // DBAL requires a database to introspect the database names on MySQL/MariaDB
            $params['dbname'] = 'information_schema';
        }

        $tempConnection = DriverManager::getConnection($params, $connection->getConfiguration());
        $schemaManager = $tempConnection->createSchemaManager();

        // SQLite does not support checking for existing / dropping / creating databases via
        // Doctrine -> special handling here
        if ($schemaManager instanceof SQLiteSchemaManager) {
            if ($drop && file_exists($dbName)) {
                unlink($dbName);
            }

            // the database file will be automatically created on first use, no need to create now
            return;
        }

        $dbExists = array_any(
            $schemaManager->introspectDatabaseNames(),
            static fn (UnqualifiedName $n): bool => $n->getIdentifier()->getValue() === $dbName,
        );

        if ($drop && $dbExists) {
            // close the current connection in the em, it would be invalid anyway after the drop
            $connection->close();

            // For Postgres, closing the old connection is not enough to prevent: 'ERROR: database
            // "db_test" is being accessed by other users'
            if ($tempConnection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
                $tempConnection->executeStatement(
                    'SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = ? AND pid <> pg_backend_pid()',
                    [$dbName]
                );
            }

            if ($tempConnection->getDatabasePlatform() instanceof SQLServerPlatform) {
                $tempConnection->executeStatement(
                    "USE master; ALTER DATABASE $dbName SET SINGLE_USER WITH ROLLBACK IMMEDIATE"
                );
            }

            $schemaManager->dropDatabase($dbName);

            $dbExists = false;
        }

        if (!$dbExists) {
            $schemaManager->createDatabase($dbName);
        }

        $tempConnection->close();
    }

    /**
     * Brings the db schema to the newest version.
     *
     * @param bool $drop if true, the method drops the current schema first, e.g. to reset all data
     */
    protected static function updateSchema(
        EntityManagerInterface $em,
        bool $drop = false,
    ): void {
        $metadatas = $em->getMetadataFactory()->getAllMetadata();
        if ([] === $metadatas) {
            return;
        }

        $schemaTool = new SchemaTool($em);

        if ($drop) {
            // The method name is misleading; it only drops the elements within the database, not
            // the db itself...
            $schemaTool->dropDatabase();
        }

        $schemaTool->updateSchema($metadatas);
    }

    /**
     * Use a static fixture cache as we need them before each test.
     *
     * @return array<FixtureInterface>
     */
    protected static function getFixtures(ContainerInterface $container): array
    {
        if ([] === static::$fixtureGroups) {
            // the fixture loader returns all possible fixtures if called with an empty array ->
            // catch here
            return [];
        }

        if (\is_array(static::$fixtures)) {
            return static::$fixtures;
        }

        /** @var SymfonyFixturesLoader $fixturesLoader */
        $fixturesLoader = $container->get('doctrine.fixtures.loader');
        $fixtures = $fixturesLoader->getFixtures(static::$fixtureGroups);
        static::$fixtures = $fixtures;

        return $fixtures;
    }

    /**
     * Returns a new executor instance, we need it before each test execution.
     */
    protected static function getExecutor(EntityManagerInterface $em): ORMExecutor
    {
        $purger = new ORMPurger($em);
        $purger->setPurgeMode(ORMPurger::PURGE_MODE_TRUNCATE);

        // don't use a static Executor, it contains the EM which could be closed through (expected)
        // exceptions and would not work
        return new ORMExecutor($em, $purger);
    }

    /**
     * Resets the identity generators of all tables that have one, so the records created in the
     * tests always receive the same IDs.
     *
     * Must be called after the purge and before the fixtures are loaded.
     */
    protected static function resetIdentities(
        EntityManagerInterface $em,
        AbstractPlatform $platform,
    ): void {
        $identityTables = static::getIdentityTables($em, $platform);
        if ([] === $identityTables) {
            return;
        }

        $connection = $em->getConnection();

        if ($platform instanceof AbstractMySQLPlatform) {
            foreach (array_keys($identityTables) as $table) {
                // the value is clamped to MAX(id) + 1, so this is a no-op for a table that was
                // excluded from the purge and still has rows
                $connection->executeStatement("ALTER TABLE $table AUTO_INCREMENT = 1");
            }

            return;
        }

        if ($platform instanceof PostgreSQLPlatform) {
            // TRUNCATE keeps the sequences, only "TRUNCATE ... RESTART IDENTITY" would reset them
            foreach ($identityTables as $table => $meta) {
                // is_called = false lets the next record use the value itself. The table name is
                // passed quoted, as pg_get_serial_sequence treats its first argument as a
                // (potentially qualified) name and would lowercase an unquoted one.
                $connection->executeQuery(
                    'SELECT setval(pg_get_serial_sequence(?, ?), 1, false)',
                    [$table, $meta['column']]
                );
            }

            return;
        }

        if ($platform instanceof SQLServerPlatform) {
            foreach (array_keys($identityTables) as $table) {
                // DBCC CHECKIDENT makes the *next* record use RESEED + 1, but only for a table that
                // was inserted into before: for a table that was never used, the first record uses
                // the reseed value itself, which would be 0. So we only reseed tables that have a
                // current identity value.
                $connection->executeStatement(
                    'DECLARE @table NVARCHAR(776) = ?;
                     IF EXISTS (
                         SELECT 1 FROM sys.identity_columns
                         WHERE object_id = OBJECT_ID(@table) AND last_value IS NOT NULL
                     )
                         DBCC CHECKIDENT (@table, RESEED, 0) WITH NO_INFOMSGS',
                    [$table]
                );
            }

            return;
        }

        if ($platform instanceof SQLitePlatform) {
            // SQLite stores the counters of all AUTOINCREMENT columns in this table, it only exists
            // when at least one such column is used
            $sequenceTableExists = (bool) $connection->fetchOne(
                "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'sqlite_sequence'"
            );
            if (!$sequenceTableExists) {
                return;
            }

            foreach ($identityTables as $meta) {
                // the counters are stored with the unquoted table name
                $connection->executeStatement(
                    'DELETE FROM sqlite_sequence WHERE name = ?',
                    [$meta['name']]
                );
            }
        }
    }

    /**
     * Returns all tables that have an identity / auto-increment column, in the order in which the
     * mapping defines them.
     *
     * @return array<string, array{name: string, column: string}>
     */
    protected static function getIdentityTables(
        EntityManagerInterface $em,
        AbstractPlatform $platform,
    ): array {
        if (null !== self::$identityTables) {
            return self::$identityTables;
        }

        $quoteStrategy = $em->getConfiguration()->getQuoteStrategy();
        $tables = [];

        foreach ($em->getMetadataFactory()->getAllMetadata() as $meta) {
            if ($meta->isMappedSuperclass || $meta->isEmbeddedClass) {
                continue;
            }

            // Only the root class of a hierarchy owns the identity column: With SINGLE_TABLE the
            // children share the table of the root, with JOINED they have their own table, but its
            // primary key is a foreign key to the root and not auto-increment. The children inherit
            // generatorType = IDENTITY in both cases,
            // @see ClassMetadataFactory::inheritIdGeneratorMapping()
            if ($meta->name !== $meta->rootEntityName) {
                continue;
            }

            // the conditions under which the SchemaTool sets autoincrement=true
            $identifierFields = $meta->getIdentifierFieldNames();
            if (!$meta->isIdGeneratorIdentity() || 1 !== \count($identifierFields)) {
                continue;
            }

            // multiple entities can be mapped to the same table -> deduplicate
            $tables[$quoteStrategy->getTableName($meta, $platform)] = [
                'name'   => $meta->getTableName(),
                'column' => $meta->getColumnName($identifierFields[0]),
            ];
        }

        return self::$identityTables = $tables;
    }

    protected static function fixtureCleanup(): void
    {
        static::$fixtures = null;
    }
}
