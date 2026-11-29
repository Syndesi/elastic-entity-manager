<?php

declare(strict_types=1);

namespace Syndesi\ElasticEntityManager\Contract\Event;

use Syndesi\ElasticDataStructures\Contract\DocumentInterface;

interface PreMergeEventInterface extends LifecycleEventInterface
{
    #[\Override]
    public function getElement(): DocumentInterface;
}
