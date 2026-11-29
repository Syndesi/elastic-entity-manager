<?php

declare(strict_types=1);

namespace Syndesi\ElasticEntityManager\Tests\FeatureTest;

use Elastic\Elasticsearch\Client;
use Syndesi\ElasticDataStructures\Type\Document;
use Syndesi\ElasticEntityManager\Tests\FeatureTestCase;
use Syndesi\ElasticEntityManager\Type\EntityManager;

/**
 * A property which is null is not stored: merging it removes the field from the stored _source, creating a document
 * skips it.
 */
class DocumentNullPropertyFeatureTest extends FeatureTestCase
{
    /**
     * @return array<string, mixed>
     */
    private function getSource(string $index, string $identifier): array
    {
        // a get by id is realtime, so no refresh is needed
        $response = $this->container->get(Client::class)->get(['index' => $index, 'id' => $identifier]);

        return $response->asArray()['_source'];
    }

    public function testMergeWithNullPropertyRemovesTheStoredField(): void
    {
        $em = $this->container->get(EntityManager::class);
        $document = (new Document())->setIndex('test')->setIdentifier('1')->addProperty('keep', 'kept')->addProperty('remove', 'to be removed');
        $em->create($document);
        $em->flush();

        $document->addProperty('remove', null);
        $em->merge($document);
        $em->flush();

        $source = $this->getSource('test', '1');
        $this->assertArrayNotHasKey('remove', $source);
        $this->assertSame('kept', $source['keep']);
    }

    public function testMergeWithOnlyNullPropertiesRemovesThem(): void
    {
        $em = $this->container->get(EntityManager::class);
        $em->create((new Document())->setIndex('test')->setIdentifier('1')->addProperty('a', 'value')->addProperty('b', 'value'));
        $em->flush();

        $em->merge((new Document())->setIndex('test')->setIdentifier('1')->addProperty('a', null)->addProperty('b', null));
        $em->flush();

        $source = $this->getSource('test', '1');
        $this->assertArrayNotHasKey('a', $source);
        $this->assertArrayNotHasKey('b', $source);
    }

    public function testMergeRemovesFieldsWhichDoNotExistWithoutFailing(): void
    {
        $em = $this->container->get(EntityManager::class);
        $em->create((new Document())->setIndex('test')->setIdentifier('1')->addProperty('a', 'value'));
        $em->flush();

        $em->merge((new Document())->setIndex('test')->setIdentifier('1')->addProperty('never-existed', null));
        $em->flush();

        $this->assertSame(['a' => 'value'], $this->getSource('test', '1'));
    }

    public function testMergeStillDeepMergesObjects(): void
    {
        $em = $this->container->get(EntityManager::class);
        $em->create((new Document())->setIndex('test')->setIdentifier('1')->addProperty('object', ['a' => 1, 'b' => 2]));
        $em->flush();

        $em->merge((new Document())->setIndex('test')->setIdentifier('1')->addProperty('object', ['b' => 3])->addProperty('other', null));
        $em->flush();

        $this->assertSame(['a' => 1, 'b' => 3], $this->getSource('test', '1')['object']);
    }

    public function testMergeCreatingAMissingDocumentSkipsNullProperties(): void
    {
        $em = $this->container->get(EntityManager::class);

        $em->merge((new Document())->setIndex('test')->setIdentifier('1')->addProperty('a', 'value')->addProperty('b', null));
        $em->flush();

        $this->assertSame(['a' => 'value'], $this->getSource('test', '1'));
    }

    public function testMergeWithOnlyNullPropertiesCreatingAMissingDocumentDoesNotFail(): void
    {
        $em = $this->container->get(EntityManager::class);

        $em->merge((new Document())->setIndex('test')->setIdentifier('1')->addProperty('a', null));
        $em->flush();

        $this->assertSame([], $this->getSource('test', '1'));
    }

    public function testCreateSkipsNullProperties(): void
    {
        $em = $this->container->get(EntityManager::class);

        $em->create((new Document())->setIndex('test')->setIdentifier('1')->addProperty('a', 'value')->addProperty('b', null));
        $em->flush();

        $this->assertSame(['a' => 'value'], $this->getSource('test', '1'));
    }

    public function testFalsyValuesAreNotTreatedAsNull(): void
    {
        $em = $this->container->get(EntityManager::class);
        $document = (new Document())->setIndex('test')->setIdentifier('1')
            ->addProperty('zero', 0)->addProperty('empty', '')->addProperty('false', false)->addProperty('list', []);

        $em->create($document);
        $em->flush();
        $em->merge($document);
        $em->flush();

        $this->assertSame(['zero' => 0, 'empty' => '', 'false' => false, 'list' => []], $this->getSource('test', '1'));
    }
}
