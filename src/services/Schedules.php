<?php

namespace urgesta\publishlater\services;

use Craft;
use craft\base\Component;
use craft\db\Query;
use craft\elements\Entry;
use craft\elements\User;
use craft\errors\InvalidElementException;
use craft\helpers\Db;
use craft\helpers\DateTimeHelper;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;
use urgesta\publishlater\jobs\ApplyDraftJob;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;

/** Schedules, runs and lists. Every check is Craft's own check for applying a draft, made for the scheduling user. */
class Schedules extends Component
{
    public const TABLE = '{{%urgesta_publishlater}}';

    /** Schedules a saved draft of a live entry. Replaces any time already waiting for the same draft. */
    public function schedule(Entry $draft, User $user, DateTimeImmutable $runAt): int
    {
        if (!$draft->getIsDraft() || $draft->getIsUnpublishedDraft() || $draft->isProvisionalDraft || !$draft->id) {
            throw new BadRequestHttpException('Publish Later works on a saved draft of an entry that is already live.');
        }
        $this->assertMayApply($draft, $user);

        $now = Db::prepareDateForDb(new \DateTime());
        $runAtDb = Db::prepareDateForDb(\DateTime::createFromImmutable($runAt));
        $db = Craft::$app->getDb();
        $transaction = $db->beginTransaction();
        try {
            $db->createCommand()->update(self::TABLE, [
                'status' => Rules::CANCELLED,
                'message' => 'Replaced by a new time.',
                'dateUpdated' => $now,
            ], ['draftId' => $draft->id, 'status' => Rules::PENDING])->execute();
            $db->createCommand()->insert(self::TABLE, [
                'draftId' => $draft->id,
                'canonicalId' => $draft->getCanonicalId(),
                'siteId' => $draft->siteId,
                'userId' => $user->id,
                'runAt' => $runAtDb,
                'status' => Rules::PENDING,
                'dateCreated' => $now,
                'dateUpdated' => $now,
                'uid' => \craft\helpers\StringHelper::UUID(),
            ])->execute();
            $id = (int)$db->getLastInsertID();
            $transaction->commit();
        } catch (Throwable $e) {
            $transaction->rollBack();
            throw $e;
        }
        $this->pushJob($id, $runAt->getTimestamp());
        return $id;
    }

    private function pushJob(int $id, int $runAt): void
    {
        Craft::$app->getQueue()
            ->delay(Rules::delaySeconds($runAt, time()))
            ->push(new ApplyDraftJob(['scheduleId' => $id, 'runAt' => $runAt]));
    }

    /** Called by the queue job. Never throws: the outcome is written on the row. */
    public function run(int $id, int $jobRunAt): void
    {
        $row = (new Query())->from(self::TABLE)->where(['id' => $id])->one();
        if (!$row) {
            return;
        }
        $rowRunAt = $this->toTimestamp($row['runAt']);
        if ($row['status'] === Rules::PENDING && $rowRunAt === $jobRunAt && time() < $rowRunAt) {
            $this->pushJob($id, $rowRunAt); // woke early: wait again
            return;
        }
        if (!Rules::shouldRun((string)$row['status'], $rowRunAt, $jobRunAt, time())) {
            return;
        }
        try {
            [$status, $message] = $this->apply($row);
        } catch (Throwable $e) {
            Craft::error('Publish Later schedule ' . $id . ' failed: ' . $e->getMessage(), __METHOD__);
            [$status, $message] = [Rules::FAILED, 'Craft stopped with an error: ' . $e->getMessage()];
        }
        $this->finish($id, $status, $message);
    }

    /** @return array{0:string,1:string} */
    private function apply(array $row): array
    {
        $user = Craft::$app->getUsers()->getUserById((int)$row['userId']);
        if ($user === null || $user->getStatus() !== User::STATUS_ACTIVE) {
            return [Rules::SKIPPED, 'The person who scheduled this can no longer sign in, so it was not applied.'];
        }
        $draft = Entry::find()->id((int)$row['draftId'])->drafts()->provisionalDrafts(null)->siteId((int)$row['siteId'])->status(null)->one();
        if ($draft === null || !$draft->getIsDraft() || (int)$draft->getCanonicalId() !== (int)$row['canonicalId']) {
            return [Rules::SKIPPED, 'The draft is gone (applied by hand, deleted or merged), so there was nothing to apply.'];
        }
        try {
            $this->assertMayApply($draft, $user);
        } catch (ForbiddenHttpException) {
            return [Rules::SKIPPED, 'The person who scheduled this may no longer apply drafts to this entry, so it was not applied.'];
        }

        // Craft records who applied a draft, so act as the person who scheduled it.
        $userComponent = Craft::$app->getUser();
        $before = $userComponent->getIdentity(false);
        $userComponent->setIdentity($user);
        try {
            $elements = Craft::$app->getElements();
            if ($draft->enabled && $draft->getEnabledForSite()) {
                $draft->setScenario(\craft\base\Element::SCENARIO_LIVE);
            }
            $draft->applyingDraft = true;
            if (!$elements->saveElement($draft)) {
                return [Rules::FAILED, 'The draft does not pass Craft\'s checks: ' . implode(' ', $draft->getFirstErrors())];
            }
            $draft->applyingDraft = false;

            $lockKey = 'element:' . $draft->getCanonicalId();
            $mutex = Craft::$app->getMutex();
            if (!$mutex->acquire($lockKey, 15)) {
                return [Rules::FAILED, 'Craft was busy saving this entry. Schedule it again.'];
            }
            try {
                $canonical = Craft::$app->getDrafts()->applyDraft($draft);
            } catch (InvalidElementException) {
                return [Rules::FAILED, 'The draft does not pass Craft\'s checks.'];
            } finally {
                $mutex->release($lockKey);
            }
            $elements->invalidateCachesForElement($canonical);
        } finally {
            $userComponent->setIdentity($before);
        }
        return [Rules::DONE, 'Applied to "' . $canonical->title . '".'];
    }

    /** Craft's two rules for applying a draft: the user may save this draft, and may save the live entry it belongs to. */
    private function assertMayApply(Entry $draft, User $user): void
    {
        $elements = Craft::$app->getElements();
        if (!$elements->canSave($draft, $user) || !$elements->canSaveCanonical($draft, $user)) {
            throw new ForbiddenHttpException('You may not apply drafts to this entry.');
        }
    }

    private function finish(int $id, string $status, string $message): void
    {
        Craft::$app->getDb()->createCommand()->update(self::TABLE, [
            'status' => $status,
            'message' => Rules::shortMessage($message),
            'dateUpdated' => Db::prepareDateForDb(new \DateTime()),
        ], ['id' => $id, 'status' => Rules::PENDING])->execute();
    }

    public function cancel(int $id, User $user): void
    {
        $row = (new Query())->from(self::TABLE)->where(['id' => $id])->one();
        if (!$row || $row['status'] !== Rules::PENDING) {
            throw new BadRequestHttpException('That schedule is not waiting any more.');
        }
        $canonical = Entry::find()->id((int)$row['canonicalId'])->siteId((int)$row['siteId'])->status(null)->one();
        $allowed = (int)$row['userId'] === (int)$user->id || $user->admin
            || ($canonical !== null && Craft::$app->getElements()->canSave($canonical, $user));
        if (!$allowed) {
            throw new ForbiddenHttpException('You may not cancel this schedule.');
        }
        $this->finish($id, Rules::CANCELLED, 'Cancelled by ' . ($user->username ?? 'a user') . '.');
    }

    /** The waiting schedule for a draft, or null. */
    public function pendingForDraft(int $draftId): ?array
    {
        $row = (new Query())->from(self::TABLE)->where(['draftId' => $draftId, 'status' => Rules::PENDING])->one();
        return $row ?: null;
    }

    /**
     * Rows for the control panel list: waiting ones first, then the last 50 results.
     * Only entries the user may view are listed.
     * @return array<int,array<string,mixed>>
     */
    public function listFor(User $user): array
    {
        $rows = array_merge(
            (new Query())->from(self::TABLE)->where(['status' => Rules::PENDING])->orderBy(['runAt' => SORT_ASC])->all(),
            (new Query())->from(self::TABLE)->where(['not', ['status' => Rules::PENDING]])->orderBy(['dateUpdated' => SORT_DESC])->limit(50)->all()
        );
        $out = [];
        foreach ($rows as $row) {
            $entry = Entry::find()->id((int)$row['canonicalId'])->siteId((int)$row['siteId'])->status(null)->one();
            if ($entry === null || !Craft::$app->getElements()->canView($entry, $user)) {
                continue;
            }
            $out[] = [
                'id' => (int)$row['id'],
                'status' => $row['status'],
                'statusLabel' => Rules::label((string)$row['status']),
                'runAt' => DateTimeHelper::toDateTime($row['runAt']),
                'message' => $row['message'],
                'title' => $entry->title,
                'entryUrl' => $entry->getCpEditUrl(),
                'draftUrl' => $this->draftUrl((int)$row['draftId'], (int)$row['siteId']),
                'by' => Craft::$app->getUsers()->getUserById((int)$row['userId'])?->getName() ?? 'a removed user',
                'canCancel' => $row['status'] === Rules::PENDING,
            ];
        }
        return $out;
    }

    private function draftUrl(int $draftId, int $siteId): ?string
    {
        $draft = Entry::find()->id($draftId)->drafts()->provisionalDrafts(null)->siteId($siteId)->status(null)->one();
        return $draft?->getCpEditUrl();
    }

    private function toTimestamp(mixed $dbDate): int
    {
        return (new DateTimeImmutable((string)$dbDate, new DateTimeZone('UTC')))->getTimestamp();
    }
}
