<?php

declare(strict_types=1);

namespace App;

use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\Schedule as SymfonySchedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * The daily tasks, run by the production worker (docs/production.md): each is declared on its command
 * (#[AsPeriodicTask], #[AsCronTask]).
 */
#[AsSchedule]
final readonly class Schedule implements ScheduleProviderInterface
{
    public function __construct(
        private CacheInterface $cache,
    ) {
    }

    public function getSchedule(): SymfonySchedule
    {
        return new SymfonySchedule()
            // The worker restarts every hour: a task missed meanwhile runs at the next start, once.
            ->stateful($this->cache)
            ->processOnlyLastMissedRun(true);
    }
}
