<?php

namespace urgesta\publishlater;

use Craft;
use craft\base\Element;
use craft\base\Plugin as BasePlugin;
use craft\elements\Entry;
use craft\events\DefineHtmlEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\web\UrlManager;
use craft\web\View;
use urgesta\publishlater\services\Schedules;
use yii\base\Event;

/**
 * Publish Later: apply a draft of a live entry at a date and time.
 *
 * @property-read Schedules $schedules
 */
class Plugin extends BasePlugin
{
    public string $schemaVersion = '1.0.0';
    public bool $hasCpSettings = false;
    public bool $hasCpSection = true;

    public static function config(): array
    {
        return ['components' => ['schedules' => Schedules::class]];
    }

    public function init(): void
    {
        parent::init();

        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_CP_URL_RULES, function (RegisterUrlRulesEvent $e) {
            $e->rules['urgesta-publish-later'] = 'urgesta-publish-later/schedule/index';
        });

        Event::on(Entry::class, Element::EVENT_DEFINE_SIDEBAR_HTML, function (DefineHtmlEvent $e) {
            /** @var Entry $draft */
            $draft = $e->sender;
            $user = Craft::$app->getUser()->getIdentity();
            if ($user === null || !$draft->getIsDraft() || $draft->getIsUnpublishedDraft() || $draft->isProvisionalDraft || !$draft->id) {
                return;
            }
            $elements = Craft::$app->getElements();
            if (!$elements->canSave($draft, $user) || !$elements->canSaveCanonical($draft, $user)) {
                return;
            }
            $pending = $this->schedules->pendingForDraft((int)$draft->id);
            if ($pending) {
                $pending['runAt'] = \craft\helpers\DateTimeHelper::toDateTime($pending['runAt']);
            }
            $e->html .= Craft::$app->getView()->renderTemplate('urgesta-publish-later/_sidebar', [
                'draftId' => (int)$draft->id,
                'siteId' => (int)$draft->siteId,
                'pending' => $pending,
            ], View::TEMPLATE_MODE_CP);
        });
    }

    public function getCpNavItem(): ?array
    {
        $item = parent::getCpNavItem();
        $item['label'] = 'Publish Later';
        return $item;
    }
}
