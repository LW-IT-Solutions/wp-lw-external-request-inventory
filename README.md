# LW External Request Inventory

List the external hosts your WordPress site contacts, on the server and in visitors' browsers, and check each one against your privacy policy page.

- Server: every request through the WordPress HTTP API, with the plugin or theme that made it and the context (cron, admin, front end, AJAX, REST API, WP-CLI)
- Browser: scripts, stylesheets, fonts, images, media, iframes, embeds, form targets and preconnects in your public pages, loaded without cookies
- Browser, deferred: addresses that lazy loaders and consent tools keep in data attributes or text/plain scripts
- Privacy policy check by host, domain and well-known service name; hosts new since the previous scan are marked; hosts the policy covers in other words can be marked as reviewed
- Sortable and filterable list, stoppable scan with a time limit per page, help tab
- CSV export; stores host names only, no full URLs or visitor data; no external requests

Tools > External Requests. Requires WordPress 6.2 and PHP 7.4. Details in [readme.txt](readme.txt).

## License

GPL-2.0-or-later, see [LICENSE](LICENSE).
