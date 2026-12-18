=== CircleOne PTV-palvelut ===
Contributors: teemujonkkari
Tags: ptv, palvelutietovaranto, suomi.fi, blocks
Requires at least: 7.2
Tested up to: 7.2
Requires PHP: 8.4
Stable tag: 0.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Syncs Suomi.fi Palvelutietovaranto (PTV v12) services to WordPress and provides a block for showing a service with its channels.

== Changelog ==

= 0.3.0 =
* Every search of a sync run reads PTV as it was at one moment (snapshotAtTimestamp), so content published or archived during the run cannot duplicate or drop items between pages.
* Incremental sync merges connections: archived ones are removed and those published since the last run are added, instead of fetching every connection again. A run that looks back more than a day still fetches them by service.
* An API validation error now shows its reasons in the log.

= 0.2.0 =
* Renamed to CircleOne PTV-palvelut. The plugin folder and main file are now circleone-ptv, so a site that has 0.1.0 installs this version as a new plugin and activates it again. Blocks, settings and synced content stay as they are.
* License changed to GPL-2.0-or-later.
* Updates from GitHub releases.
* Requires WordPress 7.2.

= 0.1.0 =
* Initial pilot release for PTV API v12.
