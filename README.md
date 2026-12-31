# Publish Later, for Craft

Publish Later lets an author choose a date and time for a draft of a live entry. At that time Craft's queue applies the draft, so the changes go live without anyone being at a keyboard. A list in the control panel shows what is scheduled and what happened to the ones that ran.

Craft's own Post Date only decides when a brand new entry goes live. It does not apply a draft's changes to an entry that is already live at a later time. This plugin does that one job.

Needs Craft 5 and PHP 8.2 or newer.

Tested on MySQL 8.0, MariaDB 10.11 and PostgreSQL 16.

## Install

```
composer require urgesta/craft-publish-later
php craft plugin/install urgesta-publish-later
```

## Use it

1. Open a saved draft of an entry that is already live.
2. In the sidebar, find the **Publish Later** box, pick a date and time, and press **Schedule**. The time is read in your browser's time zone.
3. Leave the draft as it is. When the time comes, the draft is applied and the entry's caches are cleared.

To change the time, pick a new one and press **Change the time**. To cancel, use the **Publish Later** list in the control panel menu and press **Cancel** on the row.

You can pick a time from one minute to five years from now. A draft has one waiting time at a time.

## The queue must be running

Publish Later uses Craft's own queue, like any plugin that does work later. The draft is applied when the queue next runs after the chosen time. If you run the queue with a daemon (`php craft queue/listen`) or a cron job (`php craft queue/run` every minute), that is within a minute or so. If you rely on Craft's default of running the queue when someone visits the control panel, the draft is applied at the first visit after the time.

## Who may schedule, and who is checked when it runs

Publish Later asks Craft the two questions Craft asks when someone presses **Apply draft**: may this person save this draft, and may this person save the live entry. If either answer is no, the box does not show and a direct request is refused.

The same two questions are asked again when the time comes, for the person who scheduled it. A person who has lost the right in the meantime, or whose account is suspended or gone, does not get their draft applied. The row is marked **Skipped** and the draft stays as a draft. The same happens if the draft was applied by hand, merged or deleted first.

The control panel list shows only entries the person may view. Anyone who scheduled a draft can cancel it, and so can an admin or anyone who may save the live entry.

Craft's revisions record the person who scheduled it as the one who applied it.

## What it stores

One table of its own with the draft, the entry, the person, the time, the outcome and a short note. No IP address, no cookies, no call to an outside server and no analytics. The table is removed when you uninstall the plugin.

## What it does not do

It does not schedule an expiry (Craft's Expiry Date does that), it does not apply drafts of anything other than entries, it does not email anyone, and it does not publish a draft of a brand new entry that has never been live. It applies a draft as Craft would; if the draft does not pass Craft's checks at that time, the row says **Failed** with the reason and the draft is kept.
