=== CircleOne PTV-palvelut ===
Contributors: teemujonkkari
Tags: ptv, palvelutietovaranto, suomi.fi, blocks
Requires at least: 7.2
Tested up to: 7.2
Requires PHP: 8.4
Stable tag: 0.5.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Tuo Suomi.fi-palvelutietovarannon (PTV) palvelut sivustolle ja näyttää palvelun tiedot lohkona asiointikanavineen.

== Changelog ==

= 0.5.1 =
* An update is offered with a "circleone-signed:" address that only this plugin's own signature check can download. If the plugin is not loaded when the update is installed (deactivated, not network active on a site of a network, wp --skip-plugins), the update fails instead of being installed unchecked.

= 0.5.0 =
* Updates are installed only when their zip carries the maintainer's signature for that release, checked over the downloaded file before WordPress installs it. A release without a signature is not offered, and the zip of an older release attached to a newer one is refused.

= 0.4.2 =
* WordPress's Updates page and the "View details" window now show which WordPress and PHP the plugin requires and which WordPress it is tested with.

= 0.4.1 =
* The channel card button keeps a gap between its text and an icon a theme adds inside it. In 0.4.0 they touched. The gap is 0.25em and a theme can set it with --ptv-button-gap.

= 0.4.0 =
* The sync fetches the code lists (languages, municipalities, regions, wellbeing services counties, postal codes). A full run refreshes them and an incremental run fetches the ones that are missing, so "wp ptv codes" is no longer needed after installing. A full run makes about 60 more requests.
* A code without a name is never shown to the reader: the language or area is left out, and so is a row with no names left. The settings page and "wp ptv status" tell whether the code lists are loaded and when.
* Finnish landline and mobile numbers are shown in groups: in national form on Finnish and Swedish pages ("02 83 281") and in international form elsewhere ("+358 2 83 281"). Other numbers are shown as before. The call charge is written out in Finnish and Swedish.
* A theme can style the block with 45 --ptv-* custom properties set on any ancestor of the block, for example body. README lists them. Without them the block looks as it did in 0.3.0.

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
