# Users

Pipeline includes two steps for querying and updating Craft users.

> **Security guardrails:** **Update user** never modifies credentials, identity, or privilege fields (`email`, `username`, `password`, `admin`, `permissions`) and refuses to suspend or deactivate admin users. See [Security](../safety/security.md#users).

---

## Find users

Queries Craft users by user group, account status, admin flag, and allowlisted query criteria, with a required limit.

### Settings

- **Limit** *(required)*: maximum number of users to return (positive integer, `1`–`1000`).
- **Status** *(optional)*: filter by status — `active` (default when omitted), `pending`, `suspended`, `locked`, `inactive`, `credentialed`, or `any` for all statuses.
- **Admin** *(optional)*: filter to **Admins only** (`true`), **Non-admins only** (`false`), or **Any** (default).
- **User groups** *(optional, Craft Pro+)*: filter to users belonging to one or more Craft user groups (by ID or handle). On Craft Solo and Team editions, user groups are unavailable and the picker shows a Craft Pro hint.
- **Filters / Additional criteria** *(optional)*: configure via the visual **Filters** tab or switch to **Twig array** mode to pass a Twig hash or JSON template. Allowed criteria keys are `id`, `search`, `username`, `email`, `fullName`, `firstName`, `lastName`, `affiliatedSiteId`, `relatedTo`, `dateCreated`, `dateUpdated`, `lastLoginDate`, `orderBy`, `offset`, plus non-Matrix custom user field handles. Arbitrary query methods (such as `can` or `where`) and Matrix fields are rejected.

### Output

| Key | Description |
| :-- | :---------- |
| `users` | List of sanitized user objects (`id`, `uid`, `username`, `email`, `name`, `fullName`, `firstName`, `lastName`, `status`, `active`, `pending`, `suspended`, `locked`, `admin`, `affiliatedSiteId`, `groups`, `dateCreated`, `dateUpdated`, plus custom user fields) |
| `ids` | List of matched user IDs |
| `count` | Number of matched users |

Groups are eager-loaded on every matched user as `{ id, handle, name }`. To act on each matched user (for example, updating a field or sending an email), pass `find_users.data.users` or `find_users.data.ids` into a [Loop start](flow-control.md#loop-start--loop-end) block.

### Dry-run behavior

During a dry run, **Find users** executes the read-only query normally and returns matching `users`, `ids`, and `count` so downstream steps receive real preview data.

---

## Update user

Updates a **single** Craft user's profile names, custom user fields, user groups, or account status. To update multiple users returned by **Find users**, wrap **Update user** inside a [Loop start](flow-control.md#loop-start--loop-end) block and target `{{ loop.item.id }}`.

### Settings

- **User ID** *(optional on `User created` / `User saved`; required on all other triggers)*: target user ID or Twig expression (for example `{{ find_users.data.ids[0] }}`). When left blank on a `User created` or `User saved` trigger, targets the triggering user automatically.
- **Full name / First name / Last name** *(optional)*: Twig templates for profile name fields. Leave blank to keep the user's current value.
- **Account status** *(optional)*: run a Craft user status transition — **Activate** (`activate`), **Deactivate** (`deactivate`), **Suspend** (`suspend`), **Unsuspend** (`unsuspend`), or **Unlock** (`unlock`). Leave blank to keep the current status.
- **User groups** *(optional, Craft Pro+)*: choose one of three modes:
  - **Keep current groups** *(default — omit `groups` or set `null`)*: leaves group memberships untouched.
  - **Replace with selected groups**: replaces the user's group memberships with the selected groups.
  - **Remove all groups** (`[]`): removes the user from every group.
  - **Craft Solo & Team behavior:** user groups require Craft Pro. Leaving groups unchanged (or passing an empty list `[]`) succeeds without modifying groups, while attempting to assign groups raises an error.
- **Fields** *(optional)*: map Craft user custom fields using the field editor or Twig expressions.

### Admin Protection & Blocked Fields

- **Blocked fields:** Updating `email`, `username`, `password`, `newPassword`, `currentPassword`, `remember_token`, `admin`, `permissions`, or login/lockout attributes is rejected whether passed as top-level settings or inside `fields`.
- **Admin lockout protection:** Attempting to `suspend` or `deactivate` an admin user fails immediately on both live runs and dry runs.

> **Loop safety:** Saving a pipeline rejects `User saved` → `Update user` self-loops and cross-pipeline cycles (including cross-domain Entry ↔ User cycles). `User created` → `Update user` is allowed because updating an existing user does not re-fire `User created`. See [Loop Safety](../safety/loop-safety.md#3-save-time-conflict-guard).

### Output

**Live run:**

| Key | Description |
| :-- | :---------- |
| `userId` | ID of the updated user |
| `username` | User's username |
| `email` | User's email address |
| `fullName` | User's updated full name |
| `status` | User's resulting account status |
| `groups` | Resulting list of user groups (`id`, `handle`, `name`) |

### Dry-run behavior

During a dry run, **Update user** resolves the target user and validates all settings—including Craft Pro group resolution, blocked credential/privilege fields, and admin suspend/deactivate protection—**without** writing to Craft. It returns a preview payload with `dryRun: true`, `userId`, `username`, `email`, `fullName`, `status`, `groups`, and rendered `fields`.
