=== LW External Request Inventory ===
Contributors: lwitsolutions
Tags: privacy, gdpr, external requests, third party, http api
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.5.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

List the external hosts your site contacts, on the server and in visitors' browsers, and check each one against your privacy policy page.

== Description ==

A privacy policy should name the services a site uses. Over time, themes, plugins and embeds add hosts that nobody
wrote down: a font service, a map, a video, an update check, an API a plugin calls in the background.

LW External Request Inventory collects these hosts from two sides and puts them in one list under Tools > External
Requests:

* **Server:** every request that WordPress, a plugin or the theme makes through the WordPress HTTP API, with the plugin or theme that made it, how often, when last, and in which context (cron, admin, front end, AJAX, REST API, WP-CLI). Recording starts on activation, runs while the plugin is active and can be paused.
* **Browser:** scripts, stylesheets, fonts, images, audio and video, iframes, embeds, form targets and preconnect hints that point to other hosts in your public pages. The scan loads the home page, the privacy policy and the latest posts and pages, plus any further pages of the site you enter. Pages are loaded without cookies, the way a first-time visitor receives them before any consent. Stylesheets of your own site are read as well, so fonts imported from CSS are found. Addresses that lazy loaders or consent tools keep in data attributes until a script loads them are listed as "deferred".

Each host is checked against the published privacy policy page from Settings > Privacy: is the host, its domain or
the name of a well-known service (for example "Google Fonts" or "YouTube") mentioned? Hosts that are not named and
hosts that are new since the previous scan come first. If the policy covers a host in other words, the host can be
marked as reviewed. The list can be sorted, filtered and exported as CSV, for example for a record of processing
activities.

= Privacy =

The plugin stores host names, counts, dates, the names of the components that made server requests, the paths of the
scanned pages and the review marks. It does not store full URLs, query strings, request bodies or visitor data. To name the plugin or
theme behind a server request, the plugin reads the PHP call stack without arguments and keeps only the folder or file name of
the component. The browser scan runs in the administrator's browser, loads pages of this site, does not follow
redirects and does not request external files. The filter, search text and sort order of the list are kept in the session storage of the browser tab.
The plugin makes no external requests and sets no cookies.
Uninstalling removes all stored data, on multisite on every site.

= Limits =

* Resources that scripts add after the page has loaded are not visible to the scan. Hosts written in inline scripts are reported as "named in inline script"; addresses kept in data attributes or in scripts of type text/plain as "deferred".
* Requests that bypass the WordPress HTTP API (for example direct cURL calls) are not recorded.
* Pages and stylesheets that redirect are not followed. A page that redirects is listed as not loaded; enter its final address instead. A page that does not answer within 30 seconds is skipped.
* The privacy policy check is a text match and a prompt for review, not legal advice.
* Lists keep up to 300 hosts.

== Installation ==

1. Upload the lw-external-request-inventory folder to wp-content/plugins, or install the ZIP, and activate it.
2. Open Tools > External Requests as an administrator and click "Scan pages".
3. Server requests appear as WordPress, plugins and the theme make them. Come back after a day to see cron jobs and update checks.

The privacy policy check uses the published page selected under Settings > Privacy. Without such a page, the hosts are listed but not checked.

= How to use =

1. Go to Tools > External Requests. Server requests are recorded from activation; the card "Server requests" shows since when.
2. In the card "Browser scan", optionally enter further pages of this site in "Further pages of this site, one address per line", then click "Scan pages". A checklist shows each page as it is loaded.
3. Read the list "External hosts". In the column "Privacy policy", "not named" means the host, its domain and its service name do not appear in the privacy policy page; "new" marks hosts that appeared since the previous scan. "Filter hosts" and the buttons above the list (All, Not named, Reviewed, New, Browser, Server) narrow it down; the column headings sort it.
4. If the privacy policy covers a host in other words, click "Mark as reviewed" below its state. The host moves down the list and is left out of the copied text; "Undo review" removes the mark.
5. Click "Copy hosts not named as text" for a list to review, or "Export as CSV" for the hosts the list shows.
6. In the card "Server requests", "Pause recording" stops the server log and "Clear server log" starts a new one after a confirmation. The Help button at the top of the screen sums up these steps and the keyboard shortcuts.

== Frequently Asked Questions ==

= Does the scan slow down my site? =

The browser scan runs only when you click the button, in your browser. Server recording adds a host to a list in memory
and saves the list once at the end of a request that contacted an external host; requests without external calls are
not affected.

= Why is a host from my privacy policy shown as "not named"? =

The check looks for the host, its domain and known service names as whole words. If your policy names a service
differently, the host is shown as not named. Treat it as a prompt to review.

= What should I do with a host that is not named? =

Check whether the service is still needed. If it is, describe it in the privacy policy; if not, remove the plugin,
theme feature or embed that loads it. The plugin does not give legal advice.

= Why does a host appear that is not on my pages? =

Server requests are made by WordPress and plugins, for example update checks or API calls. They do not reach visitors'
browsers, but they can still transfer data such as the site address.

= Which pages does the scan load? =

The home page, the published privacy policy page, the five latest posts and the three latest pages, plus up to 20
further addresses of this site that you enter. They are loaded one after the other in your browser; "Stop scan" ends
the scan without saving.

= What does "deferred" mean? =

The address is in the page, but not in a place the browser loads right away: in a data attribute such as data-src,
which lazy loaders and consent tools use, or in a script of type text/plain. A script loads it later, often only after
consent. The privacy policy should name such hosts as well.

= What does uninstalling remove? =

All three options the plugin uses (server log, last scan, settings with the reviewed hosts), on multisite on every
site. Nothing else is stored in the database.

== Screenshots ==

1. The host list, sortable by column: hosts that are new since the previous scan (one of them deferred until consent), a plugin's API, core update checks, a host marked as reviewed, and scripts, fonts and embeds from the public pages, each checked against the privacy policy.
2. Tools > External Requests: the overview with the coverage of the privacy policy, the new hosts, the browser scan, the server-side request log and the data flow.

== Changelog ==

= 0.5.0 =
* Hosts that the privacy policy covers in other words can be marked as reviewed. They move down the list, get their own filter and are left out of the copied text.
* The list can be sorted by host, first seen and privacy policy state. Filter, search and sort order stay while the browser tab is open.
* The scan can be stopped, waits at most 30 seconds per page and warns before the page is left during a scan.
* Addresses in data attributes (lazy loaders, consent tools) and scripts of type text/plain are listed as "deferred". Stylesheets of this site that are imported by other stylesheets are read as well.
* Requests that another filter has already answered without contacting the host are no longer counted.
* The privacy policy check also reads synced patterns and shortcodes of the policy page and treats non-breaking spaces as spaces.
* New: "Scan pages" at the top of the screen, a Help tab, a link from the plugin list, tiles that open the matching filter, an edit link and the date of the last change of the privacy policy, a note when the last scan is older than 30 days, and a counter for further pages.
* CSV: the file name contains the site and the date, the export follows the current filter and adds the columns reviewed, first_seen_utc and server_last_utc.
* Accessibility: the focus starts on "Cancel" in the confirmation dialog, scrollable areas can be reached with the keyboard, status messages for the server log and the review marks are announced, and the screen supports high contrast mode, right-to-left languages and printing.
* Suggested text for the privacy policy guide under Settings > Privacy.

= 0.4.0 =
* Renamed to LW External Request Inventory; the slug, text domain and screen address are now lw-external-request-inventory.
* Uninstalling on multisite removes the options of every site.
* Removed an unused internal function.
* Readme: new "How to use" section and more precise wording.

= 0.3.1 =
* Host names break after a dot on narrow screens, never in the middle of a word.
* The time in "First seen" stays on one line instead of breaking before "pm".
* The host boxes of "Where data flows" line up; hosts not named in the privacy policy no longer sit 2 px further right.

= 0.3.0 =
* New diagram "Where data flows": the visitors' browsers and the server on one side, the external hosts on the other, with red lines for hosts the privacy policy does not name. Selecting a host shows its row in the list.
* Hosts that appeared since the previous scan are listed above the report, each leading to its row.
* The scan shows a live checklist of its pages with the number of external hosts each page loads.
* The host filter marks its hits and can be reached with the "/" key; Escape clears it.
* "Copy hosts not named as text" copies the hosts the privacy policy does not name, with service, resource types, pages and components.
* The numbers of the overview count up and the lines of the diagram are drawn once; with reduced motion they appear at once.
* No change to what is scanned, stored or sent.

= 0.2.0 =
* Overview above the list: tiles for hosts, hosts not named in the privacy policy, new hosts and server requests, a ring for the share the privacy policy names, and a bar that shows where the hosts were found.
* The host list can be filtered by text and by state (not named, new, browser, server), with counts on each filter.
* Resource types and request contexts appear as labels, the privacy policy check as a colored badge with an icon, and each server host shows a bar for its number of requests.
* The scan shows a progress bar and a spinner; pages that could not be scanned are listed in a warning box.
* Browser scan and server log are side by side as cards; the recording state is shown as a badge.
* An empty list explains what to do next and offers the scan; on small screens each table cell carries its column name.
* No change to what is scanned, stored or sent.

= 0.1.1 =
* The browser scan no longer follows redirects, so it never requests another host. Scan data from the browser is sanitized field by field after decoding.
* The server log starts on activation. Clearing the server log asks for confirmation in a dialog of the page instead of a browser prompt.
* Plugin description and screen texts state exactly what is stored and when recording runs.

= 0.1.0 =
* First version: server-side request log, browser scan of public pages, privacy policy check, CSV export.

== Upgrade Notice ==

= 0.5.0 =
Mark hosts as reviewed, sort the list, stop a running scan and find addresses that lazy loaders and consent tools defer. No change to what leaves the site: the plugin still makes no external requests.
