<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\Tests\OrmFunctionalTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('GH-11880')]
class GH11880Test extends OrmFunctionalTestCase
{
    public function testIdentityIsNotTakenFromATriggerSequence(): void
    {
        $connection = $this->_em->getConnection();
        if (! $connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            self::markTestSkipped('This test requires PostgreSQL.');
        }

        $connection->executeStatement('CREATE TEMP TABLE gh11880_jobs (id SERIAL PRIMARY KEY, label TEXT)');
        $connection->executeStatement('CREATE TEMP SEQUENCE gh11880_log START WITH 900');
        $connection->executeStatement(<<<'SQL'
            CREATE FUNCTION pg_temp.gh11880_log_job() RETURNS trigger AS $$
            BEGIN
                PERFORM nextval('gh11880_log');
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
            SQL);
        $connection->executeStatement(<<<'SQL'
            CREATE TRIGGER log_job AFTER INSERT ON gh11880_jobs
            FOR EACH ROW EXECUTE FUNCTION pg_temp.gh11880_log_job()
            SQL);

        $job = new GH11880Job();
        $this->_em->persist($job);
        $this->_em->flush();

        self::assertSame(900, (int) $connection->fetchOne('SELECT lastval()'));
        self::assertSame(1, $job->id);
    }
}

#[ORM\Entity]
#[ORM\Table(name: 'gh11880_jobs')]
class GH11880Job
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    public int $id;

    #[ORM\Column]
    public string $label = 'job';
}
