<?php

declare(strict_types=1);

namespace Syndesi\ElasticEntityManager\Contract\Event;

use Syndesi\ElasticDataStructures\Contract\DocumentInterface;

interface DocumentPreMergeEventInterface extends PreMergeEventInterface
{
    #[\Override]
    public function getElement(): DocumentInterface;
}
