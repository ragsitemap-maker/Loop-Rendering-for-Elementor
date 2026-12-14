=== Loop Rendering for Elementor ===
Contributors: site-development-team
Tags: elementor, loop grid, loop carousel, rendering
Requires at least: 6.5
Requires PHP: 7.4
Stable tag: 1.5.10
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Shared Loop card framework preparation, identical rendering reuse and Carousel initial layout.

== Description ==

Loop Rendering for Elementor has two independent settings tabs under Tools > Loop Rendering. Their optional reuse and layout features are off by default, with empty Loop Item template lists. The read-admission correction below runs automatically on eligible frontend requests while the plugin is active.

= Preview and Loop pagination read admission =

On frontend GET/HEAD requests, including signed-in visitors, known ordinary documents avoid unnecessary Theme preview autosave reads. Loop Grid and Carousel pagination keep term/author objects separate from post IDs. Legitimate Theme previews, document mapping and unknown custom document behavior continue through the original native manager. Admin, WordPress AJAX endpoints, REST, cron and other methods retain native behavior. Frontend pagination fetched by JavaScript still follows its ordinary frontend request contract.

This correction is independent of template selections. It changes no Elementor or Pro files, adds no SQL cache or settings, and preserves native rendering and query restoration. Missing/incompatible APIs or third-party component/widget ownership retain native behavior. Deactivating the plugin restores the native entry points on the next request. It addresses these two read families, not every duplicate query or a guaranteed page-speed improvement.

Loop type adoption retains the existing native and third-party skins and control hooks without running type initialization again. Normal widget instances keep their native constructor. A type with additional instance state or an incompatible lifecycle stays native locally.

= Loop Grid Render Reuse =

Different articles or taxonomy terms with the same supported template share native framework preparation. Every article retains fresh elements and native content, ACF/link binding and dynamic CSS. Matching repeated article/template/language/context cards can reuse their completed fragment within one page request. Native queries, post/taxonomy skin controls and alternate-template iteration remain unchanged. Configured alternate templates, native entrance animations, ACF images and shortcode headings share only framework preparation; native content executes on every occurrence. Small Grids may show little or no improvement; total first-card/page rendering time is not guaranteed to improve.

Native built-in entrance animations, responsive animation names, duration and integer delays of 0 to 60000 ms share framework preparation only; original attributes, assets and animation initialization remain native for every card. Third-party animation names and unknown motion controls remain excluded. Inspected gradient/hover X translation controls retain native CSS. Native Spacer Wrapper Links, inspected static button/SVG HTML and nested Accordion templates share framework preparation only. Original HTML/Accordion widget objects and repeaters still render every time; supported surrounding containers and children share preparation. Nonempty HTML requires WordPress's HTML Tag Processor, explicit bounded tags/attributes and static --index inline style; scripts, forms, events, IDs, dynamic or unknown markup remain excluded. Accordion row controls/tags are bounded and inspected; this is not support for arbitrary interactive widgets or HTML.

Framework preparation retains every eligible native settings result until the current PHP request ends, without a fixed entry-count or aggregate-size ceiling. A single result above 4 MiB after serialization is not retained; exactly 4 MiB is allowed. Matching completed identities reuse without capacity eviction, including across template groups. Retained total bytes are diagnostic data, not an admission limit or PHP RAM limit. Both reuse caches end with the request; native content binding and rendering remain per occurrence.

= Loop Carousel Initial Display =

Sets initial geometry from Elementor responsive card count, gap, Offset Sides and Offset Width when actual sibling card roots are present. A single received root keeps native sizing. Elementor owns initialization, navigation, swiping, autoplay and accessibility. The layout stylesheet changes starting geometry. Supported Carousel cards can independently share framework preparation and reuse identical HTML; downloads, readiness and Swiper remain native. Grid and Carousel HTML identities stay separate. Atomic Carousel is a separate widget and is not supported by this feature.

Both features use the available native Elementor APIs and the supported template/data contracts on logged-out public GET/HEAD requests. Dependency version labels, including mixed or unrecognised labels, do not disable a compatible API. Native method inheritance and call signatures are checked; one unavailable prepared element retains its native implementation without disabling other elements. Wrapper Link uses the native provider and validated link settings. ACF uses its field/source APIs and the existing field, callback and value contracts; Polylang and inactive Rodest settings have no version pin. Custom skins, editors, previews and unsupported data retain native rendering.

= Template detection =

Each feature tab has its own Detect suitable templates button. Detection reads published, unprotected Elementor documents up to 2 MiB each in batches of at most 10. Results show Loop Item IDs, titles and widget reference counts, with excluded counts and reasons in the checklist. Counts describe saved document definitions, including published templates that may not be assigned publicly; they are not rendered cards or page views. Shared embeds are not expanded.

The scan does not fetch pages, render cards or write settings. Check up to 50 suitable templates and press Save Changes to persist the list and selections together. Each tab saves independently. A complete scan preserves checked items, leaves new items unchecked and greys missing items until saving removes them. Partial, failed or stopped scans leave the editable list unchanged. Existing selected but unsuitable items can be retained or unchecked; unsuitable unselected items cannot be newly selected. You can stop after the current batch or rerun. Skipped documents and failures are marked incomplete. Template settings that match still undergo normal per-article/language/request checks during rendering. Unsupported dependencies do not produce suitable results. Native post-taxonomy Grids and configured alternate-template preparation are supported within the inspected card policy.

Saved source details identify each document/widget/main-or-alternate reference and the precise unsupported element/control/tag. Capability labels distinguish framework sharing, conditional identical-HTML reuse and layout-only support. Up to 100 source details per ID are retained with explicit truncation feedback; counts include every reference. Complete detections save their time and document/dependency fingerprint. Opening settings after changes shows an outdated-results prompt without background scanning or changing selections.

Each source has a Verify this ID button. One administrator-requested, signed, cookie-free same-site public request observes actual card rendering and reports framework and HTML hits separately. Public pages or one explicit category archive assignment are supported sources. Unassigned/complex shared documents, timeouts, native-only rendering and invalid/no trace are explained; HTTP200 alone is never success. Verification writes no settings and runs one item at a time.

== Installation ==

1. Install the loop-rendering-for-elementor folder and activate Loop Rendering for Elementor.
2. Open Tools > Loop Rendering.
3. Choose the Grid or Carousel settings tab. Detect templates, check up to 50 suitable IDs and enable the desired feature.
4. Save, clear page caches and verify public output while logged out in a private window. Check card content/links/layout, responsive Carousel starting counts, navigation and autoplay.

An unchecked feature or empty list retains normal rendering.

== Frequently Asked Questions ==

= Can Template Integrity remain active? =

Yes, update it to the version that removes its Loop modules. Both latest plugins can remain active. An older active Template Integrity that still owns either Loop module pauses this plugin before it loads modules or registers settings. Its administrator menu and Settings link show update/deactivation guidance with no save form.

= Are my existing Loop settings preserved? =

Yes. The existing tib_loop_card_reuse and tib_loop_carousel_initial_display options retain their enabled flags and template lists. There is no automatic migration, reset or deletion. Deactivation preserves settings.

= Does this plugin repair templates or multilingual relationships? =

No. Template protection, archive ACF correction and multilingual integrity/recovery remain owned by Template Integrity Bridge for Elementor.

== Changelog ==

= 1.5.10 =
* Keep taxonomy Loop wrapper classes and reuse context independent from unrelated posts with the same numeric ID.
* Use the actual Loop template identity for The Plus dynamic CSS resource scans and skip non-post archive lookups.
* Preserve native fallback behavior, peer hook order and the existing autosave, pagination and single widget initialization corrections.

= 1.5.9 =
* Fix repeated Loop Grid and Carousel control registration caused by initializing their widget types a second time.
* Retain native and third-party skin hooks, normal widget construction, and the existing preview/pagination read corrections.
* Keep stateful or incompatible widget types native without disabling other compatible types.

= 1.5.8 =
* Skip unnecessary autosave reads for native ordinary documents on frontend GET/HEAD requests; preserve native Theme preview, custom document resolution and query state.
* Keep Loop Grid and Carousel pagination from treating taxonomy/author IDs as post IDs, while preserving native page and empty-context behavior.
* Preserve Carousel initial layout with the owned pagination adapter. No Elementor/Pro file edits, SQL cache, new options or update patches.

= 1.5.7 =
* Replace exact Elementor/Pro, The Plus, ACF, Polylang and Rodest Core version gates with native API and data contracts. Compatible updates no longer require a new version entry.
* Check each prepared element independently before declaring its subclass; preserve unrelated preparation when one native API is unavailable.
* Retain native content, queries, assets, settings and request-local cache behavior.

= 1.5.6 =
* Support the inspected The Plus (Free) 6.6.0 Wrapper Link and ACF 6.8.12 within the existing supported card and field contracts; retain 6.5.3 and 6.8.10 support.
* Preserve native link handling, dynamic values, callback/source checks, request-local cache limits and existing settings.

= 1.5.5 =
* Admit the inspected Elementor Core 4.4.2 / Pro 4.4.2 pair for existing native Loop rendering, template detection and Carousel initial layout.
* Retain exact pair checks, native signatures, request boundaries, cache behavior and existing settings. Unknown and mixed pairs remain native.

= 1.5.4 =
* Remove the aggregate preparation byte limit, capacity eviction and scope-protection bookkeeping. Keep every eligible completed preparation identity until request completion.
* Retain the independent 4 MiB single-result admission limit, native content/animation/query behavior and existing settings. Identical-HTML memo limits are unchanged.

= 1.5.3 =
* Raise the request-local preparation serialized total to 8 MiB, independently retaining the 4 MiB single-result admission limit and no fixed entry-count ceiling.
* Keep an admitted subset stable when a main/alternate group exceeds total capacity. Reclaim inactive preparation for later groups; refused results never partially evict useful entries. Native rendering, animation, queries and saved settings remain unchanged.

= 1.5.2 =
* Remove the fixed 64-entry ceiling from native framework preparation so repeated working sets fitting the request-local payload budget can remain reusable.
* Retain the 4 MiB serialized preparation payload limit, byte-pressure replacement, fresh native elements and existing admission. Serialized payload accounting is not a PHP RAM ceiling; working sets exceeding the byte budget may still require native preparation.

= 1.5.1 =
* Replace least-recently-used native framework preparation when its request-local cache is full, so earlier templates do not permanently exclude later repeated cards.
* Retain the 64-entry/4 MiB limits, fresh native elements, per-card animation and framework-only HTML behavior. Unretainable results do not evict useful preparation.

= 1.5.0 =
* Share native entrance-animation framework preparation while every animated card renders natively; never reuse its completed HTML.
* Admit native built-in animation names, responsive names, normal/slow/fast duration and integer delays from 0 to 60000 ms. Unknown animation integrations remain native.
* Read published Elementor documents up to 2 MiB during detection and source validation; retain all other scan and incomplete-result safeguards.

= 1.4.0 =
* Admit inspected hover gradient/translation controls without changing native CSS or saved values.
* Support inspected native Spacer Wrapper Links, static button/SVG HTML and nested Accordion templates through framework-only sharing; native content, repeater children and interactions still execute every time.
* Report precise Wrapper Link and nested repeater exclusions. Unknown widgets, active HTML and uninspected controls remain native.

= 1.3.0 =
* Support native post-taxonomy Grid reuse and independently selected alternate-template framework preparation while preserving native queries and positions.
* Share the existing preparation/result owner with native post Carousels; keep Grid/Carousel HTML and observation identities separate.
* Add inspected image/icon, archive/post tags and scalar ACF field support; keep ACF image and shortcode-heading content framework-only.
* Save bounded source details and scan timestamps/fingerprints; show precise reasons, capability modes and stale detection feedback.
* Add nonce-protected single-ID verification with short-lived signed frontend observations, derived public sources and distinct framework/HTML counts.
* Preserve existing tab/check/save/remove semantics, inactive repeater HTML reuse, request-local budgets and exact dependency pair guards.

= 1.2.1 =
* Support the inspected Elementor 4.3.5 / Pro 4.3.2 pair for Grid rendering and Carousel initial display, alongside 4.3.4 / 4.3.1.
* Keep internal REST dispatches on native rendering and asset handling, matching Core 4.3.5's CSS suppression boundary.
* Keep native queries, CSS security handling, template restrictions and saved choices unchanged.

= 1.2.0 =
* Separate Grid and Carousel into independent settings tabs.
* Treat cleared Elementor data as zero references so empty metadata does not prevent complete detection.
* Save detected checklists and selections together; retain checks on rescan and remove missing grey items on save.
* Keep editable settings intact after partial scans, invalid submissions or outdated forms.

= 1.1.0 =
* Add separate, administrator-only Grid and Carousel template detection buttons with bounded read-only scans, titles, reference counts and exclusion reasons.
* Share existing configuration admission with detection without expanding rendering support or changing selected IDs.

= 1.0.3 =
* Move Loop Rendering from Settings to Tools and update the plugin Settings link. Existing settings and rendering are unchanged.

= 1.0.2 =
* Move Loop Rendering under Settings and update the plugin Settings link. Existing settings and rendering are unchanged.

= 1.0.1 =
* Skip settings registration during AJAX requests to avoid unnecessary gettext collection by translation plugins. Normal settings saves and Loop rendering are unchanged.

= 1.0.0 =
* Extract Loop Grid Render Reuse and Loop Carousel Initial Display from Template Integrity 1.16.6 into an independent plugin.
* Retain option keys, settings, native rendering admission and local Carousel CSS.
* Add a standalone menu and prevent duplicate execution with an older active Template Integrity in either load order.

== Upgrade Notice ==

= 1.5.5 =
Supports the inspected Core 4.4.2 / Pro 4.4.2 pair. Rerun each detector and save to refresh suitability after changing dependencies; existing switches and selections are preserved.

= 1.5.1 =
Framework preparation retains the same bounded request-local cache and now replaces cold entries when full. Existing selections and native rendering remain unchanged.

= 1.5.0 =
Rerun detection to include valid documents up to 2 MiB and native entrance-animation templates in framework-only mode. Existing switches and choices are preserved; new templates remain unchecked.

= 1.4.0 =
Source-only expansion of inspected template profiles. Static HTML, native nested Accordion and Spacer Wrapper Link profiles share framework preparation while keeping native rendering on every occurrence.

= 1.3.0 =
Rerun each detector and inspect capability/source details before saving. Existing switches and selections are preserved. New candidates are unchecked. Framework-only support does not cache dynamic card HTML.

= 1.2.1 =
Supports the inspected Elementor 4.3.5 / Pro 4.3.2 pair. Rerun each detector and save to refresh suitability; existing choices are preserved.

= 1.2.0 =
Detect and select templates in separate tabs, then save. Missing items become grey and disappear after saving; incomplete scans preserve your editable list.

= 1.1.0 =
Detect template references independently in each settings section. Detection is read-only and does not render site pages or change selected IDs.

= 1.0.3 =
Find the plugin under Tools > Loop Rendering. Existing configuration and the AJAX translation fix are preserved.

= 1.0.2 =
Find the plugin under Settings > Loop Rendering. Existing configuration and the AJAX translation fix are preserved.

= 1.0.1 =
Avoid unnecessary translation of administrator settings labels during AJAX requests. Existing settings are preserved.

= 1.0.0 =
Update Template Integrity to the version without Loop modules before handing Loop Rendering to this plugin. Existing Loop settings are retained.
