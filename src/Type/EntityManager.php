<?php

declare(strict_types=1);

namespace Syndesi\ElasticEntityManager\Type;

use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\ClientInterface;
use Elastic\Elasticsearch\Exception\ClientResponseException;
use Elastic\Elasticsearch\Response\Elasticsearch;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Syndesi\ElasticDataStructures\Contract\DocumentInterface;
use Syndesi\ElasticDataStructures\Type\Document;
use Syndesi\ElasticEntityManager\Contract\EntityManagerInterface;
use Syndesi\ElasticEntityManager\Event\PostFlushEvent;
use Syndesi\ElasticEntityManager\Event\PreFlushEvent;
use Syndesi\ElasticEntityManager\Exception\ElasticEntityManagerException;
use Syndesi\ElasticEntityManager\Helper\LifecycleEventHelper;

class EntityManager implements EntityManagerInterface
{
    private Client $client;
    private ?LoggerInterface $logger;
    /**
     * @var ActionElasticElement[]
     */
    private array $queue = [];
    private EventDispatcherInterface $dispatcher;

    public function __construct(Client $client, EventDispatcherInterface $dispatcher, ?LoggerInterface $logger = null)
    {
        $this->client = $client;
        $this->dispatcher = $dispatcher;
        $this->logger = $logger;
    }

    #[\Override]
    public function add(ActionType $actionType, DocumentInterface $element): self
    {
        $actionElasticElement = new ActionElasticElement($actionType, $element);
        $this->queue[] = $actionElasticElement;

        return $this;
    }

    #[\Override]
    public function create(DocumentInterface $element): self
    {
        $this->add(ActionType::CREATE, $element);

        return $this;
    }

    #[\Override]
    public function merge(DocumentInterface $element): self
    {
        $this->add(ActionType::MERGE, $element);

        return $this;
    }

    #[\Override]
    public function delete(DocumentInterface $element): self
    {
        $this->add(ActionType::DELETE, $element);

        return $this;
    }

    #[\Override]
    public function flush(): self
    {
        $this->logger?->debug("Dispatching PreFlushEvent");
        $this->dispatcher->dispatch(new PreFlushEvent());
        foreach ($this->queue as $actionElasticElement) {
            $events = LifecycleEventHelper::getLifecycleEventForElasticActionElement($actionElasticElement, true);
            foreach ($events as $event) {
                $this->logger?->debug(sprintf("Dispatching %s", (new \ReflectionClass($event))->getShortName()));
                $this->dispatcher->dispatch($event);
            }

            $element = $actionElasticElement->getElement();
            $index = $element->getIndex();
            if (null === $index) {
                throw new ElasticEntityManagerException("Elastic action element must have property 'index' set to non null value.");
            }

            if (ActionType::CREATE === $actionElasticElement->getAction()) {
                $properties = $element->getProperties();
                unset($properties['_id']);
                $properties = $this->withoutNullProperties($properties);
                $this->logger?->debug(sprintf(
                    "Creating element of type %s",
                    get_class($element)
                ), [
                    'index' => $index,
                    'identifier' => $element->getIdentifier(),
                    'properties' => $properties,
                ]);
                /**
                 * @psalm-suppress ArgumentTypeCoercion
                 */
                $this->client->index([
                    'index' => $index,
                    'id' => (string) $element->getIdentifier(),
                    'body' => $properties,
                ]);
            }
            if (ActionType::MERGE === $actionElasticElement->getAction()) {
                $properties = $element->getProperties();
                unset($properties['_id']);
                $this->logger?->debug(sprintf(
                    "Updating element of type %s",
                    get_class($element)
                ), [
                    'index' => $index,
                    'identifier' => $element->getIdentifier(),
                    'properties' => $properties,
                ]);
                // a property which is null is not stored, it is removed from the document
                $nullPropertyNames = array_keys(array_filter($properties, static fn (mixed $value): bool => null === $value));
                /**
                 * @psalm-suppress ArgumentTypeCoercion
                 */
                $this->client->update([
                    'index' => $index,
                    'id' => (string) $element->getIdentifier(),
                    'body' => [
                        // an object is required, an empty array would be encoded as a list
                        'doc' => (object) $this->withoutNullProperties($properties),
                        'doc_as_upsert' => true,
                    ],
                ]);
                if (count($nullPropertyNames) > 0) {
                    // partial document updates can only set a field to null, removing it takes a script
                    /**
                     * @psalm-suppress ArgumentTypeCoercion
                     */
                    $this->client->update([
                        'index' => $index,
                        'id' => (string) $element->getIdentifier(),
                        'body' => [
                            'script' => [
                                'lang' => 'painless',
                                'source' => 'boolean changed = false; '.
                                    'for (def field : params.fields) { '.
                                    'if (ctx._source.containsKey(field)) { ctx._source.remove(field); changed = true; } '.
                                    '} '.
                                    'if (!changed) { ctx.op = "none"; }',
                                'params' => ['fields' => $nullPropertyNames],
                            ],
                        ],
                    ]);
                }
            }
            if (ActionType::DELETE === $actionElasticElement->getAction()) {
                $this->logger?->debug(sprintf(
                    "Deleting element of type %s",
                    get_class($element)
                ), [
                    'index' => $index,
                    'identifier' => $element->getIdentifier(),
                ]);
                /**
                 * @psalm-suppress ArgumentTypeCoercion
                 */
                $this->client->delete([
                    'index' => $index,
                    'id' => (string) $element->getIdentifier(),
                ]);
            }

            $events = LifecycleEventHelper::getLifecycleEventForElasticActionElement($actionElasticElement, false);
            foreach ($events as $event) {
                $this->logger?->debug(sprintf("Dispatching %s", (new \ReflectionClass($event))->getShortName()), [
                    'element' => $event->getElement(),
                ]);
                $this->dispatcher->dispatch($event);
            }
        }

        $this->clear();

        $this->logger?->debug("Dispatching PostFlushEvent");
        $this->dispatcher->dispatch(new PostFlushEvent());

        return $this;
    }

    /**
     * @param array<string, mixed> $properties
     *
     * @return array<string, mixed>
     */
    private function withoutNullProperties(array $properties): array
    {
        return array_filter($properties, static fn (mixed $value): bool => null !== $value);
    }

    public function getOneByIdentifier(string $index, string $identifier): ?DocumentInterface
    {
        try {
            /**
             * @psalm-suppress InvalidArgument
             */
            $res = $this->client->get([
                'index' => $index,
                'id' => $identifier,
            ]);
            if (!$res instanceof Elasticsearch) {
                throw new ElasticEntityManagerException(sprintf("Elastic returned response of the type '%s', expected type 'Elasticsearch'.", get_class($res)));
            }
            $res = $res->asArray();
        } catch (ClientResponseException $e) {
            return null;
        }

        if (0 === $res['found']) {
            return null;
        }

        return (new Document())
            ->setIndex($res['_index'])
            ->setIdentifier($res['_id'])
            ->addProperties($res['_source']);
    }

    #[\Override]
    public function clear(): self
    {
        $this->queue = [];

        return $this;
    }

    #[\Override]
    public function getClient(): ClientInterface
    {
        return $this->client;
    }
}
