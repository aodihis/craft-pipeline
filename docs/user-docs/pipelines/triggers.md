# Triggers

Every pipeline must have **at least one trigger**. You can add multiple triggers to a single pipeline (for example, running both on a schedule and manually on demand).

## Trigger Types

| Trigger | Source | Available settings |
| :------ | :----- | :----------------- |
| **Entry created** | First save of a new entry (`firstSave`) | Sections, entry types, sites |
| **Entry saved** | Any save of a matching entry | Sections, entry types, sites, changed fields |
| **Entry removed** | Entry deleted, or a save that disables the entry | Sections, entry types, sites |
| **Asset saved** | Any save of a matching Craft asset | Volumes |
| **User created** | First save of a new Craft user (`firstSave`) | None (see [User Triggers](#user-triggers)) |
| **User saved** | Any save of a matching Craft user | User groups (Craft Pro+), changed fields |
| **Schedule** | Laravel scheduler | One-off date & time, repeat interval, or cron expression |
| **Manual** | "Run now" button or Entries index bulk action | Optional target entry |

## Entry Triggers

**Entry created**, **Entry saved**, and **Entry removed** listen to Craft entry lifecycle events.

### Filtering

Each entry trigger can optionally filter by:

- **Sections**
- **Entry types**
- **Sites**
- **Changed fields** *(Entry saved only)*: optional comma-separated entry attributes or custom field handles (e.g. `title, summary`). When set, the pipeline only runs if at least one listed field changed on save. The list of changed handles is also exposed to steps as `{{ <trigger_handle>.data.changedFields }}`.

When no filter is selected for a dimension, the trigger matches **all** values in that dimension.

### Ignored Saves

To prevent accidental or infinite runs, entry triggers automatically ignore:

- Drafts and provisional drafts
- Revisions
- Multi-site propagation saves
- Bulk resaves (`resaving`)
- Any save made inside an active pipeline run (see [Loop Safety](../safety/loop-safety.md))

> **Note:** **Entry created** checks Craft's `firstSave` flag, so publishing a brand-new entry from an initial draft fires **Entry created** once as expected.

### Syncing Entry Removals

To sync deletions or unpublishes to an external system (such as a search index or webhook), use the **Entry removed** trigger with an [HTTP request](../steps/data-and-messaging.md#http-request) step. The queued job loads trashed entries so `{{ entry_removed.data.entry.id }}` and other fields remain available.

## Schedule

Schedule triggers run a pipeline automatically on a timetable powered by the Laravel scheduler. You can configure:

- **Date and time:** run once at a specific timestamp.
- **Repeat interval:** run periodically (`Hourly`, `Daily`, `Weekly`, or `Monthly`).
- **Cron expression:** standard 5-field cron schedule.

Pipeline claims due schedules atomically so multiple scheduler processes never start duplicate runs for the same tick, and skips a scheduled run if the previous run of that pipeline is still active.

> **Requirement:** Make sure your server executes `php artisan schedule:run` every minute.

## Asset Saved

**Asset saved** listens for Craft asset uploads and saves. Filter optionally by **Volumes** (leave on **All volumes** to match every volume). The saved Craft `Asset` is exposed as `{{ <trigger_handle>.data.asset }}` (for example `{{ asset_saved.data.asset.id }}`, `filename`, `title`, `alt`, `url`, `mimeType`), which pairs cleanly with multimodal **AI text** attachments and **Update asset** steps.

## User Triggers

**User created** and **User saved** listen to Craft user `ElementSaved` lifecycle events and expose a sanitized user object at `{{ <trigger_handle>.data.user.* }}` (excluding passwords, tokens, and login/lockout metadata).

### User Created

- Fires once when a new user is saved for the first time (`firstSave`).
- Default handle: `user_created`.
- **No user group filter:** Craft assigns default user groups *after* the initial `ElementSaved` event fires, so group membership is not yet attached when **User created** runs. If you need to filter by user group, use **User saved** instead.
- **Outputs:** `{{ user_created.data.user.* }}` (profile fields, status flags, `groups`, timestamps, and custom user fields).

### User Saved

- Fires when a matching user is saved.
- Default handle: `user_saved`.
- **User groups** *(optional, Craft Pro+)*: restrict the trigger to users in one or more Craft user groups. Leave unselected to match all users. On Craft Solo and Team editions, user groups are unavailable.
- **Changed fields** *(optional)*: comma-separated user attributes or custom field handles (for example `fullName, company`). When set, the pipeline only runs if at least one listed field changed on save. Sensitive security attributes (passwords, remember tokens, lockout/login counters) are automatically stripped and cannot be matched or recorded.
- **Outputs:** `{{ user_saved.data.user.* }}` and `{{ user_saved.data.changedFields }}`.

Like entry triggers, user triggers automatically ignore drafts, provisional drafts, revisions, multi-site propagation saves, bulk resaves (`resaving`), and saves triggered inside an active pipeline run (see [Loop Safety](../safety/loop-safety.md)).

## Manual

Manual triggers let editors run a pipeline on demand from:

- The **Run now** action in the pipeline editor.
- The **play button** in the Pipelines index table.
- The **Run pipeline: \<name\>** bulk element action on the Craft **Entries** index (available to users with `Manage pipelines` permission for every enabled, unpaused manual pipeline).

You can optionally supply a target entry so steps can reference `{{ manual.data.entry }}` (using the trigger's handle) during the manual run.

## Custom Triggers

Developers can register custom PHP triggers from a Craft plugin, module, or Laravel service provider to start pipelines from any application event (such as form submissions, commerce orders, or webhooks). Custom triggers appear directly in the editor's trigger picker with their own settings form, save-time validation, output keys for **Insert data**, and sample payloads for dry runs.

See [Custom Triggers](../developers/custom-triggers.md) to build and register your own trigger.
