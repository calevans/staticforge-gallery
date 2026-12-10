<?php

declare(strict_types=1);

namespace Calevans\Gallery\Tests\Support;

use Calevans\Gallery\Events\CollectImagesEvent;

class CallbackListener
{
    /** @var list<CollectImagesEvent> */
    public array $received = [];

    /**
     * @param list<mixed> $add
     */
    public function __construct(private array $add = [])
    {
    }

    public function handle(CollectImagesEvent $event): void
    {
        // Snapshot of what the gallery handed over, before this listener appends.
        $this->received[] = clone $event;
        foreach ($this->add as $path) {
            $event->files[] = $path;
        }
    }
}
