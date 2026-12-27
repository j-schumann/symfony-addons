<?php

namespace Vrok\SymfonyAddons\Tests\PHPUnit;

use Doctrine\DBAL\Connections\PrimaryReadReplicaConnection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Platforms\SQLServerPlatform;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Vrok\SymfonyAddons\PHPUnit\RefreshDatabaseTrait;
use Vrok\SymfonyAddons\Tests\Fixtures\Entity\Child;
use Vrok\SymfonyAddons\Tests\Fixtures\Entity\CircularEntityA;
use Vrok\SymfonyAddons\Tests\Fixtures\Entity\CircularEntityB;
use Vrok\SymfonyAddons\Tests\Fixtures\Entity\Inheritance\AssignedIdEntity;
use Vrok\SymfonyAddons\Tests\Fixtures\Entity\Inheritance\CompositeKeyEntity;
use Vrok\SymfonyAddons\Tests\Fixtures\Entity\Inheritance\JoinedChildA;
use Vrok\SymfonyAddons\Tests\Fixtures\Entity\Inheritance\JoinedChildB;
use Vrok\SymfonyAddons\Tests\Fixtures\Entity\Inheritance\ReservedWordEntity;
use Vrok\SymfonyAddons\Tests\Fixtures\Entity\Inheritance\SelfReferencingEntity;
use Vrok\SymfonyAddons\Tests\Fixtures\Entity\Inheritance\SingleTableChildA;
use Vrok\SymfonyAddons\Tests\Fixtures\Entity\Inheritance\SingleTableChildB;
use Vrok\SymfonyAddons\Tests\Fixtures\Entity\Inheritance\SuperclassChildA;
use Vrok\SymfonyAddons\Tests\Fixtures\Entity\Inheritance\SuperclassChildB;
use Vrok\SymfonyAddons\Tests\Fixtures\Entity\TestEntity;
use Zalas\PHPUnit\Globals\Attribute\Env;

final class RefreshDatabaseTraitTest extends KernelTestCase
{
    use RefreshDatabaseTrait;

    public static function setUpBeforeClass(): void
    {
        // the tests count the records they created themselves
        self::$fixtureGroups = [];
    }

    #[Env('DB_CLEANUP_METHOD', 'purge')]
    public function testCleanupWithPurge(): void
    {
        self::bootKernel();

        $em = self::getContainer()->get('doctrine')->getManager();
        self::assertSame(0, $em->getRepository(TestEntity::class)->count());

        $record = new TestEntity();
        $em->persist($record);
        $em->flush();
        self::assertSame(1, $em->getRepository(TestEntity::class)->count());

        self::bootKernel();
        $em = self::getContainer()->get('doctrine')->getManager();
        self::assertSame(0, $em->getRepository(TestEntity::class)->count());
    }

    #[Env('DB_CLEANUP_METHOD', 'purge')]
    #[Env('DB_PURGE_MODE', 'truncate')]
    public function testCleanupWithPurgeAndTruncate(): void
    {
        self::bootKernel();

        $em = self::getContainer()->get('doctrine')->getManager();
        self::assertSame(0, $em->getRepository(TestEntity::class)->count());

        $record = new TestEntity();
        $em->persist($record);
        $em->flush();
        self::assertSame(1, $em->getRepository(TestEntity::class)->count());

        self::bootKernel();
        $em = self::getContainer()->get('doctrine')->getManager();
        self::assertSame(0, $em->getRepository(TestEntity::class)->count());
    }

    #[Env('DB_CLEANUP_METHOD', 'dropSchema')]
    public function testCleanupWithDropSchema(): void
    {
        self::bootKernel();

        $em = self::getContainer()->get('doctrine')->getManager();
        self::assertSame(0, $em->getRepository(TestEntity::class)->count());

        $record = new TestEntity();
        $em->persist($record);
        $em->flush();
        self::assertSame(1, $em->getRepository(TestEntity::class)->count());

        self::bootKernel();
        $em = self::getContainer()->get('doctrine')->getManager();
        self::assertSame(0, $em->getRepository(TestEntity::class)->count());
    }

    #[Env('DB_CLEANUP_METHOD', 'dropDatabase')]
    public function testCleanupWithDropDatabase(): void
    {
        self::bootKernel();

        $em = self::getContainer()->get('doctrine')->getManager();
        self::assertSame(0, $em->getRepository(TestEntity::class)->count());

        $record = new TestEntity();
        $em->persist($record);
        $em->flush();
        self::assertSame(1, $em->getRepository(TestEntity::class)->count());

        self::bootKernel();
        $em = self::getContainer()->get('doctrine')->getManager();
        self::assertSame(0, $em->getRepository(TestEntity::class)->count());
    }

    #[Env('DB_CLEANUP_METHOD', 'unknownMethod')]
    public function testUnknownCleanupMethodFails(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs("Unknown DB_CLEANUP_METHOD 'unknownMethod', allowed values are: purge, dropSchema, dropDatabase");

        self::bootKernel();
    }

    #[Env('DB_CLEANUP_METHOD', 'purge')]
    #[Env('DB_PURGE_MODE', 'unknownMode')]
    public function testUnknownPurgeModeFails(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs("Unknown DB_PURGE_MODE 'unknownMode', allowed values are: delete, truncate");

        self::bootKernel();
    }

    /**
     * Exactly one entry per table that really has an identity column: mapped superclasses and
     * embeddables own no table, the children of a SINGLE_TABLE hierarchy share the table of their
     * root, the children of a JOINED hierarchy have their own table but no identity column in it,
     * and assigned / composite identifiers have no identity column at all.
     */
    #[Env('DB_CLEANUP_METHOD', 'purge')]
    public function testIdentityTablesAreDerivedFromTheMapping(): void
    {
        self::bootKernel();

        $em = self::getContainer()->get('doctrine')->getManager();
        $platform = $em->getConnection()->getDatabasePlatform();
        $tables = self::getIdentityTables($em, $platform);

        $expected = [
            'Child',
            'CircularEntityA',
            'CircularEntityB',
            'JoinedRoot',
            'SelfReferencingEntity',
            'SingleTableRoot',
            'SuperclassChildA',
            'SuperclassChildB',
            'TestEntity',

            // the quote character differs per platform, so does the sort order
            $platform->quoteSingleIdentifier('order'),
        ];
        sort($expected);

        $quotedNames = array_keys($tables);
        sort($quotedNames);
        self::assertSame($expected, $quotedNames);

        // the unquoted names are required to address the sequence / the identity column of a table
        self::assertSame(
            ['name' => 'order', 'column' => 'id'],
            $tables[$platform->quoteSingleIdentifier('order')]
        );
    }

    /**
     * All tables have to be emptied, including those that own no identity and are thus not part of
     * getIdentityTables().
     */
    #[Env('DB_CLEANUP_METHOD', 'purge')]
    public function testPurgeEmptiesAllMappedTables(): void
    {
        self::bootKernel();

        $em = self::getContainer()->get('doctrine')->getManager();
        $this->createOneOfEach($em);

        foreach ($this->countableClasses() as $class) {
            self::assertSame(1, $em->getRepository($class)->count(), $class);
        }

        self::bootKernel();
        $em = self::getContainer()->get('doctrine')->getManager();

        foreach ($this->countableClasses() as $class) {
            self::assertSame(0, $em->getRepository($class)->count(), $class);
        }
    }

    /**
     * The identity of every table has to be reset by the purge, on every platform and for every
     * class of an inheritance hierarchy. A JOINED child is the interesting case: it has its own
     * table, but the counter it uses sits in the table of the root.
     */
    #[Env('DB_CLEANUP_METHOD', 'purge')]
    public function testPurgeResetsIdentities(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get('doctrine')->getManager();

        // increase the counters first, a purge of tables that were never inserted into would be
        // trivial to pass
        $first = $this->generatedIds($this->createOneOfEach($em));
        self::assertNotSame([], $first);

        self::bootKernel();
        $em = self::getContainer()->get('doctrine')->getManager();

        $second = $this->generatedIds($this->createOneOfEach($em));

        self::assertSame($first, $second);
    }

    /**
     * PostgreSQL assigns a new file to a truncated table, so an unchanged one proves that the rows
     * were deleted.
     */
    #[Env('DB_CLEANUP_METHOD', 'purge')]
    #[Env('DB_PURGE_MODE', 'delete')]
    public function testPurgeWithDeleteKeepsTableFilesOnPostgres(): void
    {
        self::bootKernel();

        $em = self::getContainer()->get('doctrine')->getManager();
        if (!$em->getConnection()->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            self::markTestSkipped('Only PostgreSQL assigns new table files on TRUNCATE');
        }

        $firstIds = $this->generatedIds($this->createOneOfEach($em));
        $files = $this->tableFiles($em);

        self::bootKernel();
        $em = self::getContainer()->get('doctrine')->getManager();

        self::assertSame($files, $this->tableFiles($em));
        foreach ($this->countableClasses() as $class) {
            self::assertSame(0, $em->getRepository($class)->count(), $class);
        }

        self::assertSame($firstIds, $this->generatedIds($this->createOneOfEach($em)));
    }

    #[Env('DB_CLEANUP_METHOD', 'purge')]
    #[Env('DB_PURGE_MODE', unset: true)]
    public function testPurgeTruncatesByDefaultOnPostgres(): void
    {
        self::bootKernel();

        $em = self::getContainer()->get('doctrine')->getManager();
        if (!$em->getConnection()->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            self::markTestSkipped('Only PostgreSQL truncates by default');
        }

        $files = $this->tableFiles($em);

        self::bootKernel();
        $em = self::getContainer()->get('doctrine')->getManager();

        $unchanged = array_intersect_assoc($files, $this->tableFiles($em));
        self::assertSame([], $unchanged);
    }

    #[Env('DB_CLEANUP_METHOD', 'purge')]
    #[Env('DB_PURGE_MODE', unset: true)]
    public function testPurgeDeletesByDefaultOnMysqlAndMariadb(): void
    {
        self::bootKernel();

        $connection = self::getContainer()->get('doctrine')->getManager()->getConnection();
        $platform = $connection->getDatabasePlatform();
        if (!$platform instanceof MySQLPlatform && !$platform instanceof MariaDBPlatform) {
            self::markTestSkipped('Only MySQL/MariaDB delete by default');
        }

        // the purge ran on this connection, its session counts the statements
        $statements = $connection->fetchAllKeyValue(
            "SHOW SESSION STATUS WHERE Variable_name IN ('Com_delete', 'Com_truncate')"
        );
        self::assertSame('0', $statements['Com_truncate']);
        self::assertNotSame('0', $statements['Com_delete']);
    }

    /**
     * testPurgeResetsIdentities() with TRUNCATE instead of DELETE: on MySQL/MariaDB the identities
     * are then reset by the database itself, the result must not differ.
     */
    #[Env('DB_CLEANUP_METHOD', 'purge')]
    #[Env('DB_PURGE_MODE', 'truncate')]
    public function testPurgeWithTruncateResetsIdentities(): void
    {
        self::bootKernel();

        $em = self::getContainer()->get('doctrine')->getManager();
        $platform = $em->getConnection()->getDatabasePlatform();
        if (!$platform instanceof MySQLPlatform && !$platform instanceof MariaDBPlatform) {
            self::markTestSkipped('Only MySQL/MariaDB reset the identities with the TRUNCATE');
        }

        $first = $this->generatedIds($this->createOneOfEach($em));
        self::assertNotSame([], $first);

        self::bootKernel();
        $em = self::getContainer()->get('doctrine')->getManager();

        $second = $this->generatedIds($this->createOneOfEach($em));

        self::assertSame($first, $second);
    }

    #[Env('DB_CLEANUP_METHOD', 'purge')]
    #[Env('DB_PURGE_MODE', 'delete')]
    public function testPurgeWithDeleteEmptiesTablesReferencingEachOther(): void
    {
        self::bootKernel();

        $em = self::getContainer()->get('doctrine')->getManager();
        if ($em->getConnection()->getDatabasePlatform() instanceof SQLServerPlatform) {
            self::markTestSkipped(
                'The foreign key checks stay enabled on SQL Server, the purge would fail'
            );
        }

        $first = new CircularEntityA();
        $second = new CircularEntityB();
        $first->counterpart = $second;
        $second->counterpart = $first;
        $em->persist($first);
        $em->persist($second);
        $em->flush();

        self::bootKernel();
        $em = self::getContainer()->get('doctrine')->getManager();

        self::assertSame(0, $em->getRepository(CircularEntityA::class)->count());
        self::assertSame(0, $em->getRepository(CircularEntityB::class)->count());
    }

    /**
     * Guards MySQL/MariaDB, which check the foreign keys row by row. PostgreSQL checks them at the
     * end of the statement, there one DELETE empties the table anyway.
     */
    #[Env('DB_CLEANUP_METHOD', 'purge')]
    #[Env('DB_PURGE_MODE', 'delete')]
    public function testPurgeWithDeleteEmptiesSelfReferencingTable(): void
    {
        self::bootKernel();

        $em = self::getContainer()->get('doctrine')->getManager();
        $first = new SelfReferencingEntity();
        $second = new SelfReferencingEntity();
        $first->parent = $second;
        $second->parent = $first;
        $em->persist($first);
        $em->persist($second);
        $em->flush();

        self::bootKernel();
        $em = self::getContainer()->get('doctrine')->getManager();

        self::assertSame(0, $em->getRepository(SelfReferencingEntity::class)->count());
    }

    /**
     * The foreign key checks are disabled for the purge, they have to be enabled again afterward,
     * else the test itself would run without them.
     */
    #[Env('DB_CLEANUP_METHOD', 'purge')]
    #[Env('DB_PURGE_MODE', 'delete')]
    public function testPurgeRestoresForeignKeyChecks(): void
    {
        self::bootKernel();

        $connection = self::getContainer()->get('doctrine')->getManager()->getConnection();
        if ($connection->getDatabasePlatform() instanceof SQLitePlatform) {
            self::markTestSkipped('SQLite does not check foreign keys by default');
        }

        // no record exists after the purge
        $this->expectException(ForeignKeyConstraintViolationException::class);
        $connection->insert('Child', [
            'jsonColumn'    => '[]',
            'testEntity_id' => 1,
            'varcharColumn' => '',
        ]);
    }

    /**
     * The purge turns row-level security off, the test itself has to run with it again.
     */
    #[Env('DB_CLEANUP_METHOD', 'purge')]
    #[Env('DB_PURGE_MODE', 'delete')]
    public function testPurgeWithDeleteRestoresRowSecurityOnPostgres(): void
    {
        self::bootKernel();

        $connection = self::getContainer()->get('doctrine')->getManager()->getConnection();
        if (!$connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            self::markTestSkipped('Only PostgreSQL has row-level security');
        }

        self::assertSame('on', $connection->fetchOne('SHOW row_security'));
    }

    #[Env('DB_CLEANUP_METHOD', 'purge')]
    public function testRecreateDatabaseWithPrimaryReplicaConnection(): void
    {
        self::bootKernel();

        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get('doctrine')->getManager();
        $em->persist(new TestEntity());
        $em->flush();

        // the database name is only part of the primary's and the replica's parameters
        $params = $em->getConnection()->getParams();
        $connection = DriverManager::getConnection(
            [
                'driver'       => $params['driver'],
                'wrapperClass' => PrimaryReadReplicaConnection::class,
                'primary'      => $params,
                'replica'      => [$params],
            ],
            $em->getConfiguration(),
        );
        $em->getConnection()->close();

        self::recreateDatabase(new EntityManager($connection, $em->getConfiguration()), true);

        self::updateSchema($em);
        self::assertSame(0, $em->getRepository(TestEntity::class)->count());
    }

    /**
     * @return string[] entity classes of which createOneOfEach() creates exactly one record
     */
    private function countableClasses(): array
    {
        return [
            AssignedIdEntity::class,
            Child::class,
            CircularEntityA::class,
            CircularEntityB::class,
            CompositeKeyEntity::class,
            JoinedChildA::class,
            JoinedChildB::class,
            ReservedWordEntity::class,
            SelfReferencingEntity::class,
            SingleTableChildA::class,
            SingleTableChildB::class,
            SuperclassChildA::class,
            SuperclassChildB::class,
            TestEntity::class,
        ];
    }

    /**
     * Creates and flushes one record of every mapped entity.
     *
     * @return array<string, object> the created records, keyed by a stable label
     */
    private function createOneOfEach(EntityManagerInterface $em): array
    {
        $testEntity = new TestEntity();

        $child = new Child();
        $child->testEntity = $testEntity;

        $assigned = new AssignedIdEntity();
        $assigned->id = '3f2504e0-4f89-11d3-9a0c-0305e82c3301';

        $composite = new CompositeKeyEntity();
        $composite->keyPartOne = 'one';
        $composite->keyPartTwo = 'two';

        // on MySQL/MariaDB a record referencing itself can only be purged with the foreign key
        // checks disabled, no table order helps here
        $selfReferencing = new SelfReferencingEntity();
        $selfReferencing->parent = $selfReferencing;

        $records = [
            'assignedId'        => $assigned,
            'child'             => $child,
            'circularA'         => new CircularEntityA(),
            'circularB'         => new CircularEntityB(),
            'compositeKey'      => $composite,
            'joinedChildA'      => new JoinedChildA(),
            'joinedChildB'      => new JoinedChildB(),
            'reservedWord'      => new ReservedWordEntity(),
            'selfReferencing'   => $selfReferencing,
            'singleTableChildA' => new SingleTableChildA(),
            'singleTableChildB' => new SingleTableChildB(),
            'superclassChildA'  => new SuperclassChildA(),
            'superclassChildB'  => new SuperclassChildB(),
            'testEntity'        => $testEntity,
        ];

        foreach ($records as $record) {
            $em->persist($record);
        }

        $em->flush();

        return $records;
    }

    /**
     * @return array<string, int> file node numbers of the mapped tables on PostgreSQL
     */
    private function tableFiles(EntityManagerInterface $em): array
    {
        $connection = $em->getConnection();
        $platform = $connection->getDatabasePlatform();
        $quoteStrategy = $em->getConfiguration()->getQuoteStrategy();

        $files = [];
        foreach ($this->countableClasses() as $class) {
            $table = $quoteStrategy->getTableName($em->getClassMetadata($class), $platform);
            $files[$table] = $connection->fetchOne(
                'SELECT pg_relation_filenode(?::regclass)',
                [$table]
            );
        }

        return $files;
    }

    /**
     * @param array<string, object> $records
     *
     * @return array<string, int>
     */
    private function generatedIds(array $records): array
    {
        $ids = [];
        foreach ($records as $label => $record) {
            if (property_exists($record, 'id') && \is_int($record->id)) {
                $ids[$label] = $record->id;
            }
        }

        return $ids;
    }
}
