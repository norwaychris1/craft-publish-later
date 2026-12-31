<?php

namespace urgesta\publishlater\jobs;

use craft\queue\BaseJob;
use urgesta\publishlater\Plugin;

/** One scheduled draft. The schedule row is the truth: a job for a cancelled or moved schedule does nothing. */
class ApplyDraftJob extends BaseJob
{
    public int $scheduleId = 0;
    public int $runAt = 0;

    public function execute($queue): void
    {
        Plugin::getInstance()->schedules->run($this->scheduleId, $this->runAt);
    }

    protected function defaultDescription(): ?string
    {
        return 'Publish Later: applying a scheduled draft';
    }
}
