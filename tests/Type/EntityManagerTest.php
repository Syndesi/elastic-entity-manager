<?php

declare(strict_types=1);

namespace Syndesi\ElasticEntityManager\Tests\Type;

use Elastic\Elasticsearch\ClientInterface;
use Syndesi\ElasticEntityManager\Contract\EntityManagerInterface;
use Syndesi\ElasticEntityManager\Tests\ProphesizeTestCase;
use Syndesi\ElasticEntityManager\Type\EntityManager;

class EntityManagerTest extends ProphesizeTestCase
{
    /**
     * The client class is final and can't be mocked, so getClient() must be typed as the interface for downstream
     * tests to be able to stub it.
     */
    public function testGetClientCanReturnAMockedClientInterface(): void
    {
        $client = $this->prophet->prophesize(ClientInterface::class)->reveal();
        $entityManager = $this->prophet->prophesize(EntityManager::class);
        $entityManager->getClient()->willReturn($client);

        $this->assertSame($client, $entityManager->reveal()->getClient());
    }

    public function testGetClientOfTheInterfaceCanReturnAMockedClientInterface(): void
    {
        $client = $this->prophet->prophesize(ClientInterface::class)->reveal();
        $entityManager = $this->prophet->prophesize(EntityManagerInterface::class);
        $entityManager->getClient()->willReturn($client);

        $this->assertSame($client, $entityManager->reveal()->getClient());
    }
}
