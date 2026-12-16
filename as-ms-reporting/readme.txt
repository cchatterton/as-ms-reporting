=== AS Managed Services Reporting ===
Contributors: alphasys
Tags: reporting, managed services, accounts, analytics, ai
Requires at least: 7.0
Tested up to: 7.0
Stable tag: 1.9.40
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Managed-services account reports, access controls, data imports, and optional AI-assisted summaries.

== Description ==

AS Managed Services Reporting provides account reports, related-user access controls, Harvest CSV uploads, pasted data imports, and optional AI-assisted task classification and monthly summaries.

The plugin supports native WordPress updates from its public GitHub releases.

== Installation ==

1. Upload `as-ms-reporting.zip` through Plugins > Add New > Upload Plugin.
2. Activate AS Managed Services Reporting.
3. Configure OpenAI under Settings > Connectors.
4. Optionally install and configure rAIven Connector 0.2.0 or later, including a selected rAIven model. When ready, rAIven is tried first and OpenAI is the fallback.

== External services ==

This plugin sends new task descriptions and mapped staff roles through the native WordPress AI Client when an editor imports data. It sends dated month-to-date notes when an authorised viewer opens the report and a summary needs generating. Legacy manual notes may be sent when an editor saves them. A configured rAIven provider is attempted first. The same request may then be sent to OpenAI if rAIven is unavailable, fails, or returns invalid classification data. Each connector manages its own credentials. This data is used to classify work and create report summaries.

rAIven (AlphaSys): https://raiven.alphasys.com/

rAIven privacy policy: https://alphasys.com.au/privacy-policy/

rAIven service terms are supplied with the applicable AlphaSys account agreement.

OpenAI API terms: https://openai.com/policies/service-terms/

OpenAI privacy policy: https://openai.com/policies/privacy-policy/

== Changelog ==

= 1.9.40 =

* Show a spinner beside Committed only while Pace updates.

= 1.9.39 =

* Show the count of open MS accounts in Portfolio.

= 1.9.38 =

* Switch between contracted revenue and assumed renewals with Committed only.

= 1.9.37 =

* Match both Service Breakdown tables to the Plan vs Actual month column widths.

= 1.9.36 =

* Use the selected Usage Month and agreement terms for revenue pace.

= 1.9.35 =

* Keep Plan vs Actual columns at a consistent width for shorter agreements.

= 1.9.34 =

* Search and select multiple related users to add together.

= 1.9.33 =

* Set agreement durations of 1 to 12 months and use them in finance and portfolio reporting.

= 1.9.32 =

* Show Balanced Transfered on home page agreement tiles when the Month 13 variation is nonzero.

= 1.9.31 =

* Label the Month 13 variation row Balanced Transfered.

= 1.9.30 =

* Show Balanced Transfered for settled Month 13 transfers.

= 1.9.29 =

* Align the month controls in Monthly AI Summaries and Report Entries.

= 1.9.28 =

* Use Month 13 for closing variations and show settled balances in Pace Guidance.

= 1.9.27 =

* Start reports in the earlier of the publication month and the first imported entry month.

= 1.9.26 =

* Match the Report Entries month controls to Monthly AI Summaries.

= 1.9.25 =

* Use the WordPress publication month as Month 1 of each agreement report.

= 1.9.24 =

* Default new variation rows to the current month.

= 1.9.23 =

* Edit variations with a month dropdown and an optional comment.

= 1.9.22 =

* Make the entire portfolio filter cell clickable, including the space around the text.

= 1.9.21 =

* Click a Recent Monthly Variations total to show accounts with a variation in that month.

= 1.9.20 =

* Make the full header and count cells in MS Agreement Age and Pace Guidance clickable.

= 1.9.19 =

* Add Delete month to Monthly AI Summaries so editors can clear and re-upload a report month.

= 1.9.18 =

* Show net monthly variations for the same 12 months as Recent Monthly Usage.

= 1.9.17 =

* Align the usage note to the left of the Usage month selector.

= 1.9.16 =

* Add a footnote to the Usage Run Rate row.

= 1.9.15 =

* Include closed agreements in historical monthly usage and Usage Run Rate.

= 1.9.14 =

* Transfer unused balances and overruns to renewal drafts using equal and opposite variations.

= 1.9.13 =

* Renew a published account into a new draft, copying its name, people and roles, related users and monthly plan.

= 1.9.12 =

* Add space below the last client tile on the portfolio page.

= 1.9.11 =

* Calculate all portfolio analytics from all open published agreements regardless of tile assignments.

= 1.9.10 =

* Match the client search heading to the report headings and add space after the search field.

= 1.9.9 =

* Move portfolio reporting above the cards and limit reports, search, and card edit controls to AlphaSys users.
* Open the report directly when the viewer has exactly one report tile.

= 1.9.8 =

* Restore closed agreement cards in their original report-month groups while keeping Portfolio totals open-only.

= 1.9.7 =

* Update Usage Run Rate in place when changing months and remove the open-agreement summary.

= 1.9.6 =

* Search client names as you type above the client cards.
* Show Measure and Value headings in Portfolio.

= 1.9.5 =

* Use open agreements only for the Portfolio cards and totals, and calculate revenue run rate from the same TCV.

= 1.9.4 =

* Place the Portfolio and Pace titles above their cards.

= 1.9.3 =

* Restore the report card table styling on the aligned Portfolio and Pace panels.

= 1.9.2 =

* Add agreement status controls, show the open TCV behind Revenue Run Rate, and allow selection of a completed usage month.

= 1.9.1 =

* Align Portfolio and Pace rows, annualise suggested delivery pace, and remove the analytics captions.

= 1.9.0 =

* Split portfolio analytics into Portfolio and Pace panels.
* Show revenue and usage run rates, suggested delivery pace, and 12 completed months of recorded usage.

= 1.8.4 =

* Click a Pace Guidance category or count to filter account cards.

= 1.8.3 =

* Click an MS Agreement Age month to filter account cards, or clear the filter to restore all cards.

= 1.8.2 =

* Exclude closed agreements from Month 12 in the MS Agreement Age heatmap.

= 1.8.1 =

* Extend the MS Terms background through the save controls and footer.

= 1.8.0 =

* Manage shared roles and classifications through MS Terms.
* Import and export client role assignments as JSON.
* Remove the legacy access field from the editor.

= 1.7.0 =

* Saving a changed client role reprocesses affected entries in weekly batches with a progress dialog.

= 1.6.0 =

* Store report entries in an indexed database table and retain legacy JSON as a migration snapshot.
* Browse report entries by month in the account editor.

= 1.5.3 =

* Tidy People and Roles, replace Variations JSON with editable rows, and remove the standalone notes box.

= 1.5.2 =

* Edit people and roles with a repeater and role picklists.
* Review newly discovered people before retrying an import.

= 1.5.1 =

* Display the prior month's summary when the current month has no notes.
* Save completed summaries for reuse and show the report's 12 months in the account editor.

= 1.5.0 =

* Upload raw Harvest CSV exports, retain dated notes and generate month-to-date summaries.
* Import only new entries from overlapping exports and preserve legacy reporting data.

= 1.4.16 =
* Remove independent GitHub update checks and delegate updates to AlphaSys Update Controller. Keep Beta readiness and existing feature settings, package identity and domain restrictions.

= 1.4.15 =
* Declare alphasys.com.au and its subdomains as the allowed catalogue domains in plugin headers. Controller 0.5.0 reads these release headers; localhost remains available for development.

= 1.4.14 =

* Restored the Increase Pace, Stay the Course and Decrease Pace heatmap as Pace Guidance.
* Changed Month Actuals from customer counts to portfolio dollar totals for Month -3, Month -2 and Month -1.
* Sized both three-column heatmaps to exactly three columns of the twelve-column agreement-age table.

= 1.4.13 =

* Titled the twelve-column portfolio heatmap MS Agreement Age.
* Replaced the pace distribution with a Month Actuals freshness heatmap for Month -3, Month -2 and Month -1.
* Counted customer cards by their latest reported calendar month in the new Month Actuals table.

= 1.4.12 =

* Explicitly selected rAIven's verified qwen3.8-flash-next-nvfp4 model for native AI requests.
* Avoided automatic selection of the advertised gpt-4 model, which has no active rAIven endpoint.
* Added the ASMS_RAIVEN_MODEL constant as an optional account-specific model override.

= 1.4.11 =

* Stopped forwarding stale legacy model settings such as gpt-4 to rAIven.
* Delegated model discovery and selection entirely to the native rAIven provider.

= 1.4.10 =

* Removed the legacy rAIven credential and model-discovery pre-check that could disagree with WordPress Connectors.
* Delegated rAIven authentication and availability to its registered native WordPress AI provider.
* Supported automatic rAIven model selection when no model is saved, while retaining OpenAI fallback for failed requests.

= 1.4.9 =

* Added a Last AI API Used panel at the bottom of each MS Account edit screen.
* Recorded the successful provider, model, operation, routing result and completion time.
* Identified when OpenAI completed a request as the fallback after rAIven failed.

= 1.4.8 =

* Preferred a configured rAIven Connector and its selected model for AI classifications and summaries.
* Retried through the native OpenAI connector when rAIven is unavailable, unconfigured, fails, or returns invalid structured output.
* Added provider-aware JSON enforcement and validation for rAIven classification responses.

= 1.4.7 =

* Removed the full-card divider beneath account mini charts.
* Reduced excess chart padding and tightened the related-user footer.
* Preserved automatic footer growth for cards with multiple related users.

= 1.4.6 =

* Rebuilt card mini charts as baseline-aligned inline SVGs for reliable rendering across themes.
* Increased the mini-chart height to approximately one and a half metric rows.
* Replaced boxed month cells with subtle gridlines and twelve understated baseline markers.
* Inset chart guide lines to the same gutters as the metric table.

= 1.4.5 =

* Added a compact twelve-month Plan vs Actual chart above the related-user footer on every account card.
* Kept all twelve month positions visible, including empty and future months.
* Removed the redundant Months Delivered row from account cards while retaining it on individual account reports.

= 1.4.4 =

* Removed the minimum height from account-card title bars.
* Truncated long account titles to a single-line ellipsis.
* Re-centred the edit control within the compact title bar.
* Placed related-user content directly below the metrics in a consistent, subtle footer.

= 1.4.3 =

* Added consistent white gutters around detail-report tables.
* Kept each section title inside the same panel as its table.
* Kept Plan vs Actual and its aligned chart inside one continuous panel.
* Kept the account edit control anchored to the top-right of its title bar.

= 1.4.2 =

* Prevented theme heading margins from creating space above home-page card title bars.
* Kept the edit control aligned inside the flush navy title bar.

= 1.4.1 =

* Removed the unwanted space above account-card title bars.
* Added conditional guidance styling and stronger Pace Guidance contrast.
* Visually connected Plan vs Actual with its chart while preserving 12-month alignment.
* Placed report section headings inside their white panel surfaces.
* Restored a polished green heatmap palette and applied the intended cool page background.

= 1.4.0 =

* Introduced a cohesive premium visual system for account cards and detail reports.
* Preserved account access, report-month grouping, calculations, and 12-month table/chart alignment.
* Refined typography, title bars, panels, guidance states, user lists, heatmaps, and chart colours.

= 1.3.9 =

* Required WordPress 7.0 and used its native AI Client exclusively.
* Removed the direct OpenAI API-key fallback and its configuration helper.

= 1.3.8 =

* Used the WordPress 7 AI Client and configured Settings > Connectors provider for classification and summaries.
* Retained the direct OpenAI API key path as a fallback for older WordPress installations.

= 1.3.7 =

* Fixed AI category classification by using strict structured output and robust response extraction.
* Reclassified previously saved rows with blank categories when an account is saved.
* Displayed classification failures in the account editor instead of silently saving blank categories.

= 1.3.6 =

* Adopted the latest shortcode and CSS presentation changes.
* Added an AlphaSys-only edit icon to account cards that opens the WordPress editor in a new tab.

= 1.3.5 =

* Simplified the portfolio card to four financial totals.
* Added AlphaSys-only customer-count heatmaps for months delivered and pace guidance.
* Moved Portfolio Totals into a report-style section heading.

= 1.3.4 =

* Adopted the latest account-card display changes.
* Added an AlphaSys-only portfolio totals card with financial, delivery-month, and guidance aggregates.

= 1.3.3 =

* Limited account cards to three per row and matched all card heights within each month group.

= 1.3.2 =

* Ensured account-card styles load when the shortcode is rendered by a page builder or template.

= 1.3.1 =

* Replaced the related-account list with monthly grouped pace cards.
* Added external related users to each account card.

= 1.3.0 =

* Fixed the plugin metadata header.
* Removed the embedded API key and added external configuration.
* Added native updates from public GitHub releases.
* Hardened capability, input, redirect, and output handling.
* Added standards-compliant release files and packaging.

= 1.2.0 =

* Added related-user account relationships, account listing, and report access controls.

= 1.1.0 =

* Added AI summaries and pace guidance.

= 1.0.0 =

* Published the first stable release.

== Managed updates ==

Install or activate AlphaSys Update Controller using the plugin row action. Update discovery is manual or scheduled by the controller; ordinary page rendering never checks GitHub. Feature operation does not require the controller. This release remains Beta. Earlier standalone updater instructions are superseded. Explicit controller installation downloads the official GitHub release; no feature settings or site inventory are sent. GitHub receives normal request metadata.

Service terms: https://docs.github.com/en/site-policy/github-terms/github-terms-of-service
Privacy: https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement
