# AS Managed Services Reporting

Author: AlphaSys  
Version: 1.9.22<br>
Status: Production

AS Managed Services Reporting provides managed-services account reporting, related-user access controls, Harvest CSV uploads, pasted report data, and optional AI-assisted classification and summaries.

For weekly reporting, choose the raw Harvest export in the account editor and save. New rows are classified and added. Overlapping entries are matched by occurrence count because the Harvest export has no timesheet entry ID. A changed row can appear as a new entry. The account report generates a summary from dated notes in the current WordPress calendar month and reuses it until the notes change.

## Installation

Upload `as-ms-reporting.zip` through **Plugins > Add New > Upload Plugin**, then activate it.

This plugin requires WordPress 7.0 or later. Configure an AI provider under **Settings > Connectors**. When the rAIven Connector is active with a key and selected model, this plugin uses rAIven first. If rAIven is unavailable, unconfigured, fails generation, or returns invalid classification JSON, it retries through the native OpenAI connector. The plugin does not accept or store either provider's API key itself.

The model can be overridden in `wp-config.php` before WordPress loads the plugin:

```php
define( 'ASMS_OPENAI_MODEL', 'your-approved-model' );
```

## Updates

Public GitHub releases provide native WordPress updates. The active plugin row includes **GitHub** and **Check for updates** links.

## Development

Run `scripts/build-plugin-zip.sh` from the repository root. The script creates both `dist/as-ms-reporting.zip` and the committed root-level `as-ms-reporting.zip`.

## Security

Never commit API keys or other credentials. If a key has previously appeared in a ZIP, repository, log, or chat output, revoke it before deploying this release.

## Controller integration — 1.4.16

Remove independent GitHub update checks and delegate updates to AlphaSys Update Controller. Keep Beta readiness and existing feature settings, package identity and domain restrictions. Previous standalone GitHub update instructions are superseded.
## Report entry storage

Saving a changed client role opens a weekly progress dialog for affected entries in the account's 12-month report. The editor runs the job one week at a time while the dialog is open. A failed week can be retried, and reopening the account resumes saved progress. The account's report display remains monthly.

Existing report entries migrate per account when an editor opens or saves it. The per-site InnoDB table becomes authoritative after the copied entries are verified. Until then, reports continue reading the existing post meta. The original JSON is retained as a snapshot from before cutover and does not include later imports. Backups should include the report entries table.
