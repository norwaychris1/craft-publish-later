<?php

namespace urgesta\publishlater\controllers;

use Craft;
use craft\elements\Entry;
use craft\web\Controller;
use DateTimeImmutable;
use InvalidArgumentException;
use urgesta\publishlater\Plugin;
use urgesta\publishlater\services\Rules;
use yii\web\BadRequestHttpException;
use yii\web\Response;

/** Control panel only. Nothing here is reachable from the front end. */
class ScheduleController extends Controller
{
    protected array|int|bool $allowAnonymous = false;

    public function beforeAction($action): bool
    {
        $this->requireCpRequest();
        return parent::beforeAction($action);
    }

    public function actionIndex(): Response
    {
        $this->requireLogin();
        return $this->renderTemplate('urgesta-publish-later/index', [
            'rows' => Plugin::getInstance()->schedules->listFor(static::currentUser()),
        ]);
    }

    public function actionSave(): Response
    {
        $this->requirePostRequest();
        $this->requireLogin();
        $draftId = (int)$this->request->getRequiredBodyParam('draftId');
        $siteId = (int)$this->request->getRequiredBodyParam('siteId');
        $draft = Entry::find()->id($draftId)->drafts()->provisionalDrafts(null)->siteId($siteId)->status(null)->one();
        if ($draft === null) {
            throw new BadRequestHttpException('No draft was found.');
        }
        try {
            $runAt = Rules::parseRunAt((string)$this->request->getRequiredBodyParam('runAt'), new DateTimeImmutable());
        } catch (InvalidArgumentException $e) {
            return $this->asFailure($e->getMessage());
        }
        Plugin::getInstance()->schedules->schedule($draft, static::currentUser(), $runAt);
        return $this->asSuccess('Scheduled.', ['runAt' => $runAt->format('c')]);
    }

    public function actionCancel(): Response
    {
        $this->requirePostRequest();
        $this->requireLogin();
        Plugin::getInstance()->schedules->cancel((int)$this->request->getRequiredBodyParam('id'), static::currentUser());
        return $this->asSuccess('Schedule cancelled.', redirect: 'urgesta-publish-later');
    }
}
