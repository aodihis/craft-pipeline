<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Mcp;

use aodihis\craftpipeline\Data\CacheTargets;

/**
 * Trigger and step settings schemas returned by pipeline_schema for MCP clients.
 */
final class NodeSchemas
{
    /** @var array<string, array<string, mixed>> */
    private const array ENTRY_TRIGGER_SETTINGS = [
        'sections' => [
            'type' => 'integer[]',
            'required' => false,
            'description' => 'Craft section IDs from sections[].id. Omit or pass [] to match all sections.',
        ],
        'entryTypes' => [
            'type' => 'integer[]',
            'required' => false,
            'description' => 'Craft entry type IDs from entryTypes[].id. Omit or pass [] to match all entry types.',
        ],
        'sites' => [
            'type' => 'integer[]',
            'required' => false,
            'description' => 'Craft site IDs from sites[].id. Omit or pass [] to match all sites.',
        ],
    ];

    /** @var array<string, array<string, mixed>> */
    private const array ENTRY_SAVED_TRIGGER_SETTINGS = [
        ...self::ENTRY_TRIGGER_SETTINGS,
        'changedFields' => [
            'type' => 'string[]',
            'required' => false,
            'description' => 'Optional list of Craft entry attribute or custom field handles (e.g. ["title", "summary"]). When non-empty, only fires if at least one listed field changed on save.',
        ],
    ];

    /** @var array<string, array<string, mixed>> */
    private const array ASSET_TRIGGER_SETTINGS = [
        'volumes' => [
            'type' => 'integer[]',
            'required' => false,
            'description' => 'Craft asset volume IDs from volumes[].id. Omit or pass [] to match all volumes.',
        ],
    ];

    /** @var array<string, array<string, mixed>> */
    private const array USER_SAVED_TRIGGER_SETTINGS = [
        'groups' => [
            'type' => 'integer[]',
            'required' => false,
            'description' => 'Craft user group IDs from userGroups[].id. Omit or pass [] to match all users.',
        ],
        'changedFields' => [
            'type' => 'string[]',
            'required' => false,
            'description' => 'Optional list of Craft user attribute or custom field handles (e.g. ["fullName", "company"]). Sensitive credential and lockout attributes are stripped and ignored.',
        ],
    ];

    /** @var array<string, array<string, mixed>> */
    private const array SCHEDULE_TRIGGER_SETTINGS = [
        'frequency' => [
            'type' => 'string',
            'required' => true,
            'enum' => ['once', 'hourly', 'daily', 'weekly', 'monthly', 'cron'],
            'description' => 'Schedule interval.',
        ],
        'runAt' => [
            'type' => 'string',
            'required' => false,
            'description' => 'Required when frequency is "once". Future date-time string, e.g. "2026-12-31 09:00".',
        ],
        'time' => [
            'type' => 'string',
            'required' => false,
            'description' => 'Required when frequency is "daily", "weekly", or "monthly". 24-hour "HH:MM", e.g. "09:30".',
        ],
        'dayOfWeek' => [
            'type' => 'integer',
            'required' => false,
            'description' => 'Required when frequency is "weekly". Integer 0 (Sunday) through 6 (Saturday).',
        ],
        'dayOfMonth' => [
            'type' => 'integer',
            'required' => false,
            'description' => 'Required when frequency is "monthly". Integer 1 through 31.',
        ],
        'cron' => [
            'type' => 'string',
            'required' => false,
            'description' => 'Required when frequency is "cron". Standard 5-field cron expression, e.g. "0 9 * * 1-5".',
        ],
    ];

    /** @var array<string, mixed> */
    private const array RUN_IF_SETTING = [
        'type' => 'string',
        'required' => false,
        'description' => 'Optional sandboxed Twig condition (without {{ }}). When false, this step is skipped (output: { skipped: true }) and later steps continue.',
    ];

    /** @var array<string, array{settings: array<string, array<string, mixed>>, outputs: list<string>}> */
    private const array BUILT_IN_STEPS = [
        'continueIf' => [
            'settings' => [
                'expression' => [
                    'type' => 'string',
                    'required' => true,
                    'description' => 'Sandboxed Twig expression (without {{ }}) or Twig template evaluating to truthy/falsy, e.g. "entry_saved.data.entry.status == \'live\'". Stops the run (or skips the loop iteration) when false.',
                ],
            ],
            'outputs' => ['passed'],
        ],
        'loopStart' => [
            'settings' => [
                'items' => [
                    'type' => 'string',
                    'required' => true,
                    'description' => 'Sandboxed Twig expression returning a list/range (e.g. "find_entries.data.entries", "1..5") or a Twig template rendering a JSON array. Must be paired with a later loopEnd step; nested loops are not allowed.',
                ],
                'maxIterations' => [
                    'type' => 'integer',
                    'required' => false,
                    'description' => 'Positive integer cap on iterations (up to 1000 or plugin default). Omit to use the plugin default.',
                ],
            ],
            'outputs' => ['items', 'count'],
        ],
        'loopEnd' => [
            'settings' => [],
            'outputs' => ['iterations', 'skipped'],
        ],
        'transform' => [
            'settings' => [
                'value' => [
                    'type' => 'string',
                    'required' => true,
                    'description' => 'Sandboxed Twig template producing text (read by later steps as {{ <handle>.data }}), or valid JSON when outputFormat is "json" (read as {{ <handle>.data.<key> }} for objects or {{ <handle>.data }} for arrays).',
                ],
                'outputFormat' => [
                    'type' => 'string',
                    'required' => false,
                    'enum' => ['text', 'json'],
                    'description' => 'Defaults to "text" ({{ <handle>.data }} is a string). Use "json" to parse the rendered string into structured data ({{ <handle>.data.<key> }} for objects, or {{ <handle>.data }} for arrays).',
                ],
            ],
            'outputs' => [],
        ],
        'delay' => [
            'settings' => [
                'amount' => [
                    'type' => 'integer|string',
                    'required' => false,
                    'description' => 'Positive integer duration (or Twig expression resolving to one) paired with unit. Required when until is omitted. Cannot be used inside a loopStart..loopEnd block.',
                ],
                'unit' => [
                    'type' => 'string',
                    'required' => false,
                    'enum' => ['seconds', 'minutes', 'hours', 'days'],
                    'description' => 'Duration unit for amount (defaults to "seconds").',
                ],
                'until' => [
                    'type' => 'string',
                    'required' => false,
                    'description' => 'ISO-8601 future timestamp (Twig supported). When provided, overrides amount and unit. Must be at least 1 second in the future and within maxDelaySeconds.',
                ],
            ],
            'outputs' => ['seconds', 'resumeAt', 'delayed', 'resumedAt', 'note'],
        ],
        'runPipeline' => [
            'settings' => [
                'pipeline' => [
                    'type' => 'integer|string',
                    'required' => true,
                    'description' => 'Target pipeline numeric ID, UID, or Twig expression resolving to an ID or UID (from pipelines[]). Dispatched asynchronously.',
                ],
                'triggerHandle' => [
                    'type' => 'string',
                    'required' => false,
                    'description' => 'Optional manual trigger handle on the target pipeline (from pipelines[].manualTriggers). Defaults to the target pipeline\'s first manual trigger.',
                ],
                'entryId' => [
                    'type' => 'integer|string',
                    'required' => false,
                    'description' => 'Optional Craft entry ID or Twig expression forwarded to the child pipeline run.',
                ],
                'siteId' => [
                    'type' => 'integer|string',
                    'required' => false,
                    'description' => 'Optional Craft site ID or Twig expression forwarded to the child pipeline run.',
                ],
                'input' => [
                    'type' => 'object|string',
                    'required' => false,
                    'description' => 'Optional key-value map or JSON object string (Twig supported) forwarded as trigger data ({{ <trigger_handle>.data.<key> }}).',
                ],
            ],
            'outputs' => ['pipelineId', 'pipelineName', 'triggerHandle', 'runId', 'status', 'dispatched'],
        ],
        'clearCache' => [
            'settings' => [
                'targets' => [
                    'type' => 'string[]',
                    'required' => false,
                    'enum' => CacheTargets::ALLOWED,
                    'description' => 'Curated safe Craft 6 cache targets to clear: template, graphql, elements, transformIndexes, compiledTemplates, or compiledViews. At least one target or tag is required.',
                ],
                'tags' => [
                    'type' => 'string|string[]',
                    'required' => false,
                    'description' => 'Optional custom Craft cache tags (Twig-supported comma-separated string or list; max 50 tags, max 255 characters each). At least one target or tag is required.',
                ],
            ],
            'outputs' => ['targets', 'tags', 'cleared'],
        ],
        'findEntries' => [
            'settings' => [
                'limit' => [
                    'type' => 'integer',
                    'required' => true,
                    'description' => 'Maximum entries to return (required positive integer, 1–1000).',
                ],
                'sections' => [
                    'type' => '(integer|string)[]',
                    'required' => false,
                    'description' => 'Section IDs or handles from sections to filter by.',
                ],
                'entryTypes' => [
                    'type' => '(integer|string)[]',
                    'required' => false,
                    'description' => 'Entry type IDs or handles from entryTypes to filter by.',
                ],
                'siteId' => [
                    'type' => 'integer',
                    'required' => false,
                    'description' => 'Site ID from sites[].id.',
                ],
                'status' => [
                    'type' => 'string',
                    'required' => false,
                    'description' => 'Entry status (e.g. "live", "disabled", "pending", "expired", or "any" for all statuses).',
                ],
                'criteria' => [
                    'type' => 'object',
                    'required' => false,
                    'description' => 'Map of allowlisted query keys (id, search, slug, title, authorId, relatedTo, postDate, expiryDate, dateCreated, dateUpdated, orderBy, offset, or non-Matrix custom field handles) to Twig-rendered values.',
                ],
                'criteriaTwig' => [
                    'type' => 'string',
                    'required' => false,
                    'description' => 'Twig expression or JSON template evaluating to an object of allowlisted query criteria (overrides criteria when non-empty).',
                ],
            ],
            'outputs' => ['entries', 'ids', 'count'],
        ],
        'createEntry' => [
            'settings' => [
                'section' => [
                    'type' => 'integer|string',
                    'required' => true,
                    'description' => 'Target Channel or Structure section ID or handle from sections. Single sections cannot create entries.',
                ],
                'entryType' => [
                    'type' => 'integer|string',
                    'required' => false,
                    'description' => 'Entry type ID or handle allowed in the chosen section (from sections[].entryTypeIds / entryTypes). Defaults to the section\'s first entry type.',
                ],
                'siteId' => [
                    'type' => 'integer',
                    'required' => false,
                    'description' => 'Target site ID from sites[].id. Defaults to the triggering entry\'s site or the primary site.',
                ],
                'authorId' => [
                    'type' => 'integer',
                    'required' => false,
                    'description' => 'Author user ID from authors[].id. Omit to save without an author.',
                ],
                'publish' => [
                    'type' => 'boolean',
                    'required' => false,
                    'description' => 'Defaults to false (saves a draft). Set true only when explicitly asked to publish live.',
                ],
                'title' => [
                    'type' => 'string',
                    'required' => false,
                    'description' => 'Twig template for the entry title.',
                ],
                'enabled' => [
                    'type' => 'boolean',
                    'required' => false,
                    'description' => 'Whether the created entry is enabled.',
                ],
                'fields' => [
                    'type' => 'object',
                    'required' => false,
                    'description' => 'Map of custom field handle (from entryTypes[].fields[].handle) to Twig-rendered value.',
                ],
            ],
            'outputs' => ['entryId', 'draftId'],
        ],
        'updateEntry' => [
            'settings' => [
                'entry' => [
                    'type' => 'integer|string',
                    'required' => false,
                    'description' => 'Single target entry ID or Twig template resolving to an entry ID. Omit (with entries omitted) to target the triggering entry.',
                ],
                'entries' => [
                    'type' => 'string|integer[]',
                    'required' => false,
                    'description' => 'Earlier step handle (e.g. "find_entries") whose output contains ids/entries, or an array of entry IDs to update multiple entries.',
                ],
                'siteId' => [
                    'type' => 'integer',
                    'required' => false,
                    'description' => 'Target site ID from sites[].id. Defaults to the triggering entry\'s site.',
                ],
                'authorId' => [
                    'type' => 'integer',
                    'required' => false,
                    'description' => 'Draft author user ID from authors[].id when saving drafts.',
                ],
                'publish' => [
                    'type' => 'boolean',
                    'required' => false,
                    'description' => 'Defaults to false (creates a draft). Set true only when explicitly asked to overwrite the live entry.',
                ],
                'title' => [
                    'type' => 'string',
                    'required' => false,
                    'description' => 'Twig template for the updated entry title.',
                ],
                'enabled' => [
                    'type' => 'boolean',
                    'required' => false,
                    'description' => 'Whether the entry is enabled.',
                ],
                'fields' => [
                    'type' => 'object',
                    'required' => false,
                    'description' => 'Map of custom field handle (from entryTypes[].fields[].handle) to Twig-rendered value.',
                ],
            ],
            'outputs' => ['entryId', 'draftId', 'entryIds', 'draftIds', 'count', 'results'],
        ],
        'deleteEntry' => [
            'settings' => [
                'entry' => [
                    'type' => 'integer|string',
                    'required' => false,
                    'description' => 'Target entry ID or Twig template resolving to an entry ID. Omit to target the triggering entry.',
                ],
                'siteId' => [
                    'type' => 'integer',
                    'required' => false,
                    'description' => 'Optional Craft site ID.',
                ],
                'hardDelete' => [
                    'type' => 'boolean',
                    'required' => false,
                    'description' => 'Defaults to false (soft-delete/trash). Set true to permanently delete.',
                ],
            ],
            'outputs' => ['entryId', 'hardDelete', 'deleted'],
        ],
        'updateAsset' => [
            'settings' => [
                'asset' => [
                    'type' => 'integer|string',
                    'required' => false,
                    'description' => 'Target asset ID or Twig template resolving to an asset ID. Omit on assetSaved triggers to target the triggering asset.',
                ],
                'title' => [
                    'type' => 'string',
                    'required' => false,
                    'description' => 'Optional Twig template for the asset title.',
                ],
                'alt' => [
                    'type' => 'string',
                    'required' => false,
                    'description' => 'Optional Twig template for the asset alt text.',
                ],
                'fields' => [
                    'type' => 'object',
                    'required' => false,
                    'description' => 'Optional map of asset custom field handle to Twig-rendered value.',
                ],
            ],
            'outputs' => ['assetId', 'title', 'alt', 'filename', 'url'],
        ],
        'findUsers' => [
            'settings' => [
                'limit' => [
                    'type' => 'integer',
                    'required' => true,
                    'description' => 'Maximum users to return (required positive integer, 1–1000).',
                ],
                'groups' => [
                    'type' => '(integer|string)[]',
                    'required' => false,
                    'description' => 'User group IDs or handles from userGroups to filter by.',
                ],
                'status' => [
                    'type' => 'string',
                    'required' => false,
                    'enum' => ['active', 'pending', 'suspended', 'locked', 'inactive', 'credentialed', 'any'],
                    'description' => 'User status filter ("active", "pending", "suspended", "locked", "inactive", "credentialed", or "any").',
                ],
                'admin' => [
                    'type' => 'boolean',
                    'required' => false,
                    'description' => 'Optional boolean to filter only admin users (true) or only non-admin users (false).',
                ],
                'criteria' => [
                    'type' => 'object',
                    'required' => false,
                    'description' => 'Map of allowlisted query keys (id, search, username, email, fullName, firstName, lastName, affiliatedSiteId, relatedTo, dateCreated, dateUpdated, lastLoginDate, orderBy, offset, or non-Matrix user custom field handles) to Twig-rendered values.',
                ],
                'criteriaTwig' => [
                    'type' => 'string',
                    'required' => false,
                    'description' => 'Twig expression or JSON template evaluating to an object of allowlisted user query criteria (overrides criteria when non-empty).',
                ],
            ],
            'outputs' => ['users', 'ids', 'count'],
        ],
        'updateUser' => [
            'settings' => [
                'user' => [
                    'type' => 'integer|string',
                    'required' => false,
                    'description' => 'Single target user ID or Twig template resolving to a user ID. Omit on userCreated/userSaved triggers to target the triggering user.',
                ],
                'fullName' => [
                    'type' => 'string',
                    'required' => false,
                    'description' => 'Optional Twig template for the user\'s full name.',
                ],
                'firstName' => [
                    'type' => 'string',
                    'required' => false,
                    'description' => 'Optional Twig template for the user\'s first name.',
                ],
                'lastName' => [
                    'type' => 'string',
                    'required' => false,
                    'description' => 'Optional Twig template for the user\'s last name.',
                ],
                'groups' => [
                    'type' => '(integer|string)[]',
                    'required' => false,
                    'description' => 'Optional replacement list of user group IDs or handles from userGroups (Craft Pro). Pass [] to remove all groups; omit to leave groups unchanged.',
                ],
                'status' => [
                    'type' => 'string',
                    'required' => false,
                    'enum' => ['activate', 'deactivate', 'suspend', 'unsuspend', 'unlock'],
                    'description' => 'Optional account status action. Suspending or deactivating admin users is rejected.',
                ],
                'fields' => [
                    'type' => 'object',
                    'required' => false,
                    'description' => 'Optional map of user custom field handle (from userFields[].handle) to Twig-rendered value. Credentials, email, username, admin and permissions cannot be updated.',
                ],
            ],
            'outputs' => ['userId', 'username', 'email', 'fullName', 'status', 'groups'],
        ],
        'agent' => [
            'settings' => [
                'prompt' => [
                    'type' => 'string',
                    'required' => true,
                    'description' => 'Non-empty Twig template sent as the user prompt.',
                ],
                'instructions' => [
                    'type' => 'string',
                    'required' => false,
                    'description' => 'Optional Twig template sent as system instructions.',
                ],
                'attachments' => [
                    'type' => 'string|integer[]',
                    'required' => false,
                    'description' => 'Optional Craft asset ID, comma-separated IDs, array of IDs, or Twig expression (e.g. "{{ asset_saved.data.asset.id }}") attached as multimodal image/document inputs (up to 5 files, 10 MiB each).',
                ],
                'provider' => [
                    'type' => 'string',
                    'required' => false,
                    'description' => 'AI text provider handle from ai.text.providers[].handle. Omit to use Craft\'s default text provider.',
                ],
                'model' => [
                    'type' => 'string',
                    'required' => false,
                    'description' => 'Model ID from ai.text.providers[].models[].value. Omit to use the default model.',
                ],
                'outputFormat' => [
                    'type' => 'string',
                    'required' => false,
                    'enum' => ['text', 'json'],
                    'description' => 'Defaults to "text". Use "json" to parse the reply into data.json (ignored when schema is set).',
                ],
                'schema' => [
                    'type' => 'object',
                    'required' => false,
                    'description' => 'Structured output schema: either a map of { fieldName: { type: "string"|"integer"|"number"|"boolean"|"array", required?: bool, description?: string, enum?: [...], min?: number, max?: number, minLength?: int, maxLength?: int, items?: "string"|"integer"|"number"|"boolean" } } or a JSON Schema object ({ type: "object", properties: {...}, required: [...] }). When set, each declared field is exposed directly on {{ <handle>.data.<fieldName> }} (not data.json).',
                ],
            ],
            'outputs' => ['text', 'json'],
        ],
        'aiImage' => [
            'settings' => [
                'prompt' => [
                    'type' => 'string',
                    'required' => true,
                    'description' => 'Non-empty Twig template describing the image to generate.',
                ],
                'volume' => [
                    'type' => 'integer|string',
                    'required' => true,
                    'description' => 'Target Craft asset volume ID or handle from volumes.',
                ],
                'folder' => [
                    'type' => 'string',
                    'required' => false,
                    'description' => 'Subfolder path within the volume (Twig supported; no "." or ".." segments).',
                ],
                'filename' => [
                    'type' => 'string',
                    'required' => false,
                    'description' => 'Asset filename without extension (Twig supported; defaults to "ai-image").',
                ],
                'filenameFormat' => [
                    'type' => 'string',
                    'required' => false,
                    'enum' => ['auto', 'png', 'jpg', 'webp'],
                    'description' => 'Output image format (defaults to "auto").',
                ],
                'size' => [
                    'type' => 'string',
                    'required' => false,
                    'enum' => ['1:1', '3:2', '2:3'],
                    'description' => 'Image aspect ratio ("1:1" square, "3:2" landscape, or "2:3" portrait). Omit for the provider default.',
                ],
                'quality' => [
                    'type' => 'string',
                    'required' => false,
                    'enum' => ['low', 'medium', 'high'],
                    'description' => 'Image generation quality.',
                ],
                'provider' => [
                    'type' => 'string',
                    'required' => false,
                    'description' => 'AI image provider handle from ai.image.providers[].handle. Omit to use Craft\'s default.',
                ],
                'model' => [
                    'type' => 'string',
                    'required' => false,
                    'description' => 'Image model ID from ai.image.providers[].models[].value. Omit to use the default.',
                ],
            ],
            'outputs' => ['assetId', 'filename', 'volume', 'folder', 'url'],
        ],
        'httpRequest' => [
            'settings' => [
                'url' => [
                    'type' => 'string',
                    'required' => true,
                    'description' => 'Valid http:// or https:// URL (supports Twig expressions and $ENV_VAR tokens).',
                ],
                'method' => [
                    'type' => 'string',
                    'required' => false,
                    'enum' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'],
                    'description' => 'HTTP method (defaults to "GET").',
                ],
                'auth' => [
                    'type' => 'object',
                    'required' => false,
                    'description' => 'Authentication config: { type: "none" }, { type: "bearer", token: "$ENV_OR_TOKEN" }, { type: "apiKey", header?: "X-API-Key", value: "$ENV_OR_KEY" }, or { type: "basic", username: "...", password: "..." }. Supports $ENV_VAR values.',
                ],
                'headers' => [
                    'type' => 'object|array',
                    'required' => false,
                    'description' => 'Map of { "Header-Name": "value" } or list of { name, value } pairs. Header values support $ENV_VAR parsing.',
                ],
                'body' => [
                    'type' => 'object|string',
                    'required' => false,
                    'description' => 'Object (Twig-rendered recursively and sent as JSON, or as multipart fields when fileAssetId is set) or raw Twig string body.',
                ],
                'fileAssetId' => [
                    'type' => 'integer|string',
                    'required' => false,
                    'description' => 'Optional Craft asset ID or Twig template resolving to an asset ID to upload as a multipart file (up to 10 MiB).',
                ],
                'fileField' => [
                    'type' => 'string',
                    'required' => false,
                    'description' => 'Multipart form field name for fileAssetId (defaults to "file").',
                ],
                'followRedirects' => [
                    'type' => 'boolean',
                    'required' => false,
                    'description' => 'Defaults to false. When true, follows up to 5 HTTP redirects with SSRF validation on every hop and strips credentials on cross-origin redirects.',
                ],
                'failOnError' => [
                    'type' => 'boolean',
                    'required' => false,
                    'description' => 'Defaults to true. Set false to return 4xx/5xx status, headers, and body without failing the step.',
                ],
            ],
            'outputs' => ['status', 'headers', 'body'],
        ],
        'sendEmail' => [
            'settings' => [
                'to' => [
                    'type' => 'string|string[]',
                    'required' => true,
                    'description' => 'Comma-separated recipient email addresses or array of emails (Twig supported).',
                ],
                'subject' => [
                    'type' => 'string',
                    'required' => true,
                    'description' => 'Non-empty email subject line (Twig supported).',
                ],
                'body' => [
                    'type' => 'string',
                    'required' => false,
                    'description' => 'Email body template (Twig supported).',
                ],
                'cc' => [
                    'type' => 'string|string[]',
                    'required' => false,
                    'description' => 'Optional CC recipient email addresses (Twig supported).',
                ],
                'bcc' => [
                    'type' => 'string|string[]',
                    'required' => false,
                    'description' => 'Optional BCC recipient email addresses (Twig supported).',
                ],
                'html' => [
                    'type' => 'boolean',
                    'required' => false,
                    'description' => 'Defaults to false (plain text). Set true to send HTML email.',
                ],
            ],
            'outputs' => ['to', 'cc', 'bcc', 'subject', 'sent'],
        ],
    ];

    /** @var array<string, array<string, array<string, mixed>>> */
    private const array TRIGGER_SETTINGS_MAP = [
        'entryCreated' => self::ENTRY_TRIGGER_SETTINGS,
        'entrySaved' => self::ENTRY_SAVED_TRIGGER_SETTINGS,
        'entryRemoved' => self::ENTRY_TRIGGER_SETTINGS,
        'assetSaved' => self::ASSET_TRIGGER_SETTINGS,
        'userSaved' => self::USER_SAVED_TRIGGER_SETTINGS,
        'schedule' => self::SCHEDULE_TRIGGER_SETTINGS,
    ];

    /** @var array<string, list<string>> */
    private const array TRIGGER_OUTPUTS_MAP = [
        'entryCreated' => ['entry'],
        'entrySaved' => ['entry', 'changedFields'],
        'entryRemoved' => ['entry'],
        'assetSaved' => ['asset'],
        'userCreated' => ['user'],
        'userSaved' => ['user', 'changedFields'],
        'schedule' => [],
        'manual' => ['entry'],
    ];

    /** @var array<string, string> */
    private const array CUSTOM_FIELD_TYPES = [
        'checkbox' => 'boolean',
        'number' => 'number',
    ];

    /**
     * @param array{
     *     fields: list<array{
     *         key: string,
     *         label: string,
     *         type?: 'text'|'textarea'|'number'|'select'|'checkbox',
     *         options?: list<array{value: string, label: string}>,
     *         optional?: bool,
     *         help?: string,
     *     }>,
     *     outputs: list<string>,
     * }|null $customDefinition
     * @return array{settings: array<string, mixed>|object, outputs: list<string>}
     */
    public static function trigger(string $type, ?array $customDefinition = null): array
    {
        if (array_key_exists($type, self::TRIGGER_OUTPUTS_MAP)) {
            return [
                'settings' => self::TRIGGER_SETTINGS_MAP[$type] ?? (object) [],
                'outputs' => self::TRIGGER_OUTPUTS_MAP[$type],
            ];
        }

        $settings = self::customFieldsSchema($customDefinition, allowTwig: false);

        return [
            'settings' => $settings !== [] ? $settings : (object) [],
            'outputs' => $customDefinition['outputs'] ?? [],
        ];
    }

    /**
     * @param array{
     *     fields: list<array{
     *         key: string,
     *         label: string,
     *         type?: 'text'|'textarea'|'number'|'select'|'checkbox',
     *         options?: list<array{value: string, label: string}>,
     *         optional?: bool,
     *         plain?: bool,
     *         editor?: 'expression'|'template',
     *         help?: string,
     *     }>,
     *     outputs: list<string>,
     * }|null $customDefinition
     * @return array{settings: array<string, array<string, mixed>>|object, outputs: list<string>}
     */
    public static function step(string $type, ?array $customDefinition = null): array
    {
        if (array_key_exists($type, self::BUILT_IN_STEPS)) {
            $step = self::BUILT_IN_STEPS[$type];
            $settings = $step['settings'];

            if (!in_array($type, ['loopEnd', 'continueIf'], strict: true)) {
                $settings['runIf'] = self::RUN_IF_SETTING;
            }

            return [
                'settings' => $settings !== [] ? $settings : (object) [],
                'outputs' => $step['outputs'],
            ];
        }

        $settings = self::customFieldsSchema($customDefinition, allowTwig: true);
        $settings['runIf'] = self::RUN_IF_SETTING;

        return [
            'settings' => $settings,
            'outputs' => $customDefinition['outputs'] ?? [],
        ];
    }

    /** @return array{trigger: string, stepOutput: string, loop: string} */
    public static function twigReference(): array
    {
        return [
            'trigger' => '{{ <trigger_handle>.data.entry.title }}, {{ <trigger_handle>.data.user.email }}, {{ <trigger_handle>.type }}, {{ <trigger_handle>.time }}',
            'stepOutput' => '{{ <step_handle>.data.<outputKey> }} (for transform steps, read {{ <step_handle>.data }} directly for text/arrays or {{ <step_handle>.data.<key> }} for JSON objects)',
            'loop' => '{{ loop.item }}, {{ loop.index }}, {{ loop.count }}, {{ loop.first }}, {{ loop.last }} (inside loopStart..loopEnd only)',
        ];
    }

    /**
     * @param array{
     *     fields: list<array{
     *         key: string,
     *         label: string,
     *         type?: 'text'|'textarea'|'number'|'select'|'checkbox',
     *         options?: list<array{value: string, label: string}>,
     *         optional?: bool,
     *         plain?: bool,
     *         editor?: 'expression'|'template',
     *         help?: string,
     *     }>,
     * }|null $customDefinition
     * @return array<string, array<string, mixed>>
     */
    private static function customFieldsSchema(?array $customDefinition, bool $allowTwig): array
    {
        $settings = [];

        foreach ($customDefinition['fields'] ?? [] as $field) {
            $settings[$field['key']] = self::customFieldSchema($field, $allowTwig);
        }

        return $settings;
    }

    /**
     * @param array{
     *     key: string,
     *     label: string,
     *     type?: 'text'|'textarea'|'number'|'select'|'checkbox',
     *     options?: list<array{value: string, label: string}>,
     *     optional?: bool,
     *     plain?: bool,
     *     editor?: 'expression'|'template',
     *     help?: string,
     * } $field
     * @return array<string, mixed>
     */
    private static function customFieldSchema(array $field, bool $allowTwig): array
    {
        $normalized = array_merge([
            'type' => 'text',
            'optional' => false,
            'plain' => false,
            'help' => '',
            'options' => [],
        ], $field);

        $fieldType = (string) $normalized['type'];
        $help = trim((string) $normalized['help']);
        $options = $normalized['options'];

        $supportsTwig = !in_array(
            false,
            [
                $allowTwig,
                !(bool) $normalized['plain'],
                $options === [],
                in_array($fieldType, ['text', 'textarea'], strict: true),
            ],
            strict: true,
        );

        $description = implode('', [
            $field['label'],
            $help !== '' ? ": {$help}" : '',
            $supportsTwig ? ' (Twig supported).' : '',
        ]);

        return array_filter(
            [
                'type' => self::CUSTOM_FIELD_TYPES[$fieldType] ?? 'string',
                'required' => $fieldType !== 'checkbox' && !$normalized['optional'],
                'description' => $description,
                'enum' => array_values(array_column($options, 'value')),
            ],
            static fn(mixed $value): bool => $value !== [],
        );
    }
}
