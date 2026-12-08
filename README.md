# CDav module for Dolibarr

## What is it ?

This branch targets Dolibarr 23.0 and 24.0 and adds CardDAV / CalDAV and ICS synchronisation. It uses Dolibarr's bundled [Sabre/DAV](http://sabre.io/dav/) server library.

You can :

 * Read and edit calendars through CalDAV
 * Read and edit project tasks through CalDAV
 * Read and edit intervention cards through CalDAV
 * Read and edit address books through CardDAV
 * Read calendars through ICS Full version or only Free/Busy (hide details)
 * Let clients book available appointments through a public link backed by the native Dolibarr Agenda
 * Reuse Dolibarr's native DAV module for controlled WebDAV document access
 * Generate project tasks from documents like proposals and/or orders

Each user can access his/her contacts and thirdparties address books (public and own private contacts), his/her own calendar and other users calendars according to his/her rights.

DAV exports use the personal language selected under **User interface**, then
the language in the user record, then the instance default. Automatic or empty
values are skipped, with English as the final fallback. Client language headers
do not change resource ETags or create sync journal entries for unchanged
contacts, companies or appointments.

Dolibarr contact informations fill personnal informations in client software cards (including contact photo).

Society (thirdparty) informations (to which contact is attached) fill professional informations in client software cards.

Three adress books are proposed to sync : Contacts, Thirdparties and Members. If you want to modify a thirdparty infomation, do it in thirdparties address book.

It is possible to select which contacts to sync with CDAV_CONTACT_TAG configuration value in Home / Setup / Other setup. Enter a contact tag value and then only contacts with this tag will be synced (empty value for all).

Calendar records with "Status / Percentage" set to "Not applicable" are converted to events in CalDAV (VEVENT), others are converted to tasks (VTODO).

Recurring events are kept as one DAV resource. Their recurrence rules, exceptions,
invitations and alarms are preserved in the CDav metadata table while Dolibarr
continues to own the event's title, dates, notes, location and availability.

Version 4.0.2 normalizes rich-text descriptions with Dolibarr's native cleaner
before CalDAV/CardDAV export, produces RFC-compliant folded calendar/card data,
localizes contact civilities, repairs Full/Free-Busy ICS subscriptions, and uses
Dolibarr's native permission/loading/logging APIs to prevent PHP warning storms.

Version 4.0.3 completes the French interface, replaces invalid sentence-based
translation keys, and localizes CardDAV address-book names and private ICS
Free/Busy labels using the Dolibarr user's language.

Version 4.0.4 hardens two-way synchronization. CardDAV creations and updates use
Dolibarr's native Contact, ThirdParty and Member APIs, preserve external resource
names and UIDs, clear fields removed on a phone, and resolve company links from
the vCard organization. CalDAV writes use the native ActionComm, Project Task and
Intervention APIs; recurrence, invitations, attendance and alarms are retained.
Deleting a contact, third party or member from a DAV client only deactivates the
Dolibarr record. Definitive deletion remains possible exclusively in Dolibarr.

Version 4.0.5 hardens the DAV transport and protocol surface. Basic
authentication now requires HTTPS except for loopback integration tests,
request bodies have a configurable global size limit, decoded traversal paths
are rejected, sensitive responses are not cached, and the Sabre/DAV version is
not disclosed. Set `CDAV_ALLOW_INSECURE_HTTP` only for a deliberately isolated
test environment; it must remain disabled in production.

When TLS terminates on a reverse proxy, list that proxy's exact connection IP
in `CDAV_TRUSTED_PROXY_IPS`. Forwarded HTTPS headers from every other address
are ignored so a direct HTTP caller cannot enable Basic authentication merely
by spoofing `X-Forwarded-Proto`.

Version 4.0.6 integrates appointment attachments with Dolibarr's native
document model. Credential-free HTTPS `ATTACH` URIs are mirrored through the
native `Link` API and appear on the appointment Documents tab; native links and
securely served agenda files are exported back as `ATTACH`. Inline attachments
remain lossless CalDAV metadata but are not silently written to disk. The CDav
endpoint no longer publishes a raw filesystem tree: document WebDAV is
delegated to Dolibarr's native DAV module.

Version 5.0.0 completes the P1/P2 reliability work. It adds real RFC 6578
incremental sync tokens and tombstones, lossless vCard extensions and social
profiles, native-compatible recurrences and opt-in browser reminders. Optional
CalDAV delegation, local RFC 6638 inbox/outbox scheduling and RFC 8607 managed
attachments are backed by persistent stores and Dolibarr ACLs. Conflicting
UIDs and replayed PUTs are handled deterministically. Managed files use the
native Agenda document directory and upload security pipeline.

Version 5.0.1 prevents warning storms in Dolibarr 23's native agenda and
intervention iCalendar exports by supplying safe defaults for optional event
URLs and assigned users before the legacy xcal serializer runs.

Version 5.1.0 embeds native contact photos and falls back to the linked company's
logo when no usable personal photo exists. Image-only changes invalidate address
book change tags. Native Agenda documents have authenticated CalDAV download
URLs, and inline calendar attachments become real native Agenda files when
managed attachments are enabled. See the [French configuration guide](doc/disponibilites-documents-photos-fr.md)
for availability sharing, permissions and client limitations. Free/busy ICS
subscriptions retain timing and recurrence while removing participants,
attachments, alarms and private metadata.

Version 6.0.0 adds public appointment booking from **Agenda > Online
appointments**. An administrator configures a professional's working hours,
duration, buffers, notice and time zone, then generates a revocable public link.
Existing busy events, recurrences and exceptions are read directly from the
native Agenda. Confirmation checks availability again under the calendar-owner
lock, creates an `ActionComm` through the native API and deduplicates replayed
requests. Publication is disabled by default. See the
[French booking guide](doc/reservation-rdv-fr.md) for setup, operating limits and
the quality checks. Booking, native HTTP and browser tests passed with Dolibarr
23.0.4/24.0.0 and PHP 8.4/8.5 on MariaDB; see the
[validation report](doc/validation-reservation-rdv.md) for the exact matrix and
known core/vendor deprecations.

Version 6.1.0 adds monthly availability, booking up to six calendar months ahead,
and independent per-professional permissions for consecutive or split bookings.
Consecutive units become one native appointment; separate ranges and days become
multiple native appointments in one atomic booking. Existing profiles keep both
permissions disabled. The public page also reuses the native company logo and
the selected professional's name, photo and business contact details, respecting
native public-field visibility preferences. Reactivate CDav once after updating
to install the technical group-receipt mapping table; profiles and publication
keys are preserved.

Version 6.8.1 refreshes the booking form's validation script after an upgrade.
Managers can extend an existing six-month calendar to the team limit in
**Booking rules**. Customers can use the same public link for the new dates.

Version 6.8.0 lets administrators set the maximum advance booking period for
their entity from 1 to 24 calendar months. The default is 12 months. Each booking
calendar keeps its own window in days or months. Lowering the entity limit
restricts new reservations while preserving confirmed appointments and saved
calendar settings.

Version 6.7.0 lets customers book a whole working day in one reservation.
A calendar open from 09:00 to 12:00 and 13:00 to 17:00 creates two Agenda
appointments totalling seven hours and leaves lunch free. Calendar managers
can delete a booking calendar to retire its public link while keeping existing
appointments in Dolibarr. The module interface, public booking page and
confirmation emails are available in English, French, German and Italian.

Version 6.6.0 simplifies booking calendar setup. Choose the appointment length
and the break between appointments to calculate start times automatically.
The weekly overview groups days with the same hours, and hours can be copied
to other open days. Existing calendars keep their custom intervals until their
manager selects automatic spacing.

Version 6.5.9 packages the appointment recovery, calendar sync fixes and task
descriptions delivered in versions 6.5.6 through 6.5.8.

Version 6.5.8 labels CalDAV tasks as tasks in their descriptions and adds a
link to the original Dolibarr record. Existing tasks in the synchronization
window receive the new description on their next sync. Their notes, project,
linked project task, third party and contact still come from Dolibarr.

Version 6.5.7 returns HTTP 503 when a database error interrupts a calendar
lookup, so clients can retry reading the calendar or appointment. If another
sync request publishes a newer calendar inventory during a scan, CDav reads
the inventory again before reporting additions or removals. Internal administrators
can open the CalDAV appointment trash next to online booking in the Agenda and
Tools menus after reactivating CDav.

Version 6.5.6 records Agenda deletions and CalDAV assignment removals for seven
days, including the account, client, affected calendar and reason. When CalDAV
deletes a Dolibarr-created appointment, an internal administrator has 30 days to
restore its native ID, project, task, contacts and assignments from CDav setup.
Reactivate CDav after upgrading to install the tables and their daily cleanup job.
See the [deletion audit query](doc/protection-metier-dav-fr.md#journal-des-suppressions).

Version 6.5.5 loads the DAV account's personal interface language and uses a
stable language for calendar and address-book exports. Automatic or empty
preferences fall back to explicit account/instance settings, then English,
instead of the requesting client's language. Alternating client languages no
longer changes unchanged resource bytes, ETags, collection tags or sync tokens.
This update does not purge existing journal history or change its retention.

Version 6.5.4 handles Outlook invitations that repeat the organizer as both a
required attendee and chair, including previously imported copies and repeated
updates. Existing organizer roles and attendee responses are preserved. DAV sync
journal cleanup removes expired entries in small batches by primary key to
avoid locking recent entries during concurrent calendar and contact syncs.
Incremental sync tokens continue to track the retained history boundary.

Version 6.5.3 preserves an appointment’s location, notes and priority when a
calendar client omits those fields during a rename. Partial updates to native
project tasks also preserve progress, priority and deadlines, including tasks
with no deadline. A participant who accepted an external invitation can mark
their own time free or busy without changing anyone’s response. CI exercises
these client updates over HTTP against a disposable Dolibarr and MariaDB installation.

Version 6.5.2 preserves the exact task times and priorities sent by other
CalDAV clients when they share a calendar with Outlook. Reopening a task in
Dolibarr clears the completion date from its previous cycle. A client that
omits the appointment state can edit a provisional appointment while keeping
it provisional. Invitations accept equivalent attendee addresses and default
parameters across successive syncs, including an unchanged recurring series.

Version 6.5.1 accepts Outlook sync updates for completed Agenda tasks and
preserves their native hours and project-task links. The owner or an authorized
delegate can update the task's progress or reopen it. Invitations with equivalent
entries for the same attendee now synchronize once per address. For conflicting
entries, the DAV error identifies whether they came from the stored invitation
or the client. [Invitation guide (French)](doc/invitations-outlook-davx5-fr.md).

Version 6.5.0 shows the linked project task on the Dolibarr appointment form
and includes its reference, name and direct link in the calendar description
for users who can read the task. The owner or an authorized delegate can edit
the appointment title, location, free-text notes, priority and times from CalDAV.
Dolibarr keeps the project, task and customer associations. Attendees can manage
their availability and personal reminders. [Calendar editing guide (French)](doc/protection-metier-dav-fr.md).

Online booking profiles are available under **Agenda → Online appointments**
and **Tools → Online appointments**. After installing 6.5.0, reactivate CDav
and grant the individual booking management permission to users who should
manage their own profiles, hours and public links. [Booking guide (French)](doc/reservation-rdv-fr.md).

Version 6.4.4 accepts CalDAV UIDs up to 1,024 bytes, including long Outlook
GlobalAppointmentIDs. Disable and re-enable CDav after upgrading to widen the
UID column. The migration preserves existing UIDs and resource URLs.

Version 6.4.3 adds a link to the native Documents tab in the CalDAV description
of appointments with documents. Dolibarr applies its regular login and Agenda
permissions. CDav preserves attachments omitted by Outlook CalDav Synchronizer
during updates and exports working file URLs when installed under `custom`.
See the [French appointment documents guide](doc/disponibilites-documents-photos-fr.md).

Version 6.4.2 lets administrators retrieve and copy the current public booking
link for each profile. Renewing and revoking a link remain separate actions.
Existing links continue to work, and an administrator who has the original URL
can attach it to its profile without changing it. Reactivate CDav once after
updating to install the encrypted key column. Back up the private instance key
alongside the database. See the [French booking guide](doc/reservation-rdv-fr.md).

Version 6.4.1 restores CardDAV member title updates with Dolibarr 24.0.4 and
uses the corrected native Agenda form from 24.0.2 onward. Address books detect
card changes within the same second. CalDAV preserves bracketed titles and
exports each native recurring occurrence on its stored dates, so public booking
frees the original slot of a moved occurrence. The release also fixes task
generation for free-text service lines, reports duration field installation
errors and closes ICS feeds when CDav or Agenda is disabled. The regression
matrix includes the pre-release Dolibarr 24.0.4 branch revision `f747b0d6`.

Version 6.4.0 adds a native Agenda extra field for tentative, confirmed and
cancelled appointments, synchronized with standard CalDAV event states and
Outlook CalDav Synchronizer's availability hints. Global state changes require
native owner or all-agenda permissions; attendee replies remain personal.
Cancellation retains business links, frees assigned calendars and removes only
pending reminders. Reactivate CDav after updating to install the native field
and trigger. See the [appointment state guide](doc/etats-rendez-vous-fr.md) and
the [native qualification report](doc/validation-etats-rendez-vous.md).

Version 6.3.3 reduces repeated calendar serialization during CalDAV discovery,
filtering and REPORT responses. A bounded read cache lives only for the current
HTTP request and is disabled before native writes. UID, ETag and permission
checks remain intact; temporary Sabre objects are explicitly released. See the
[calendar performance qualification](doc/validation-performances-calendrier.md)
for operation budgets, native HTTP checks and deployment limits.

Version 6.3.2 factors the 25 measured production clone pairs into shared native
mappings, bootstrap and DAV response helpers. A pinned duplication check now
rejects production clones in CI at the unchanged 10-line/100-token threshold.
Four additional regression suites preserve the CardDAV dialects, calendar/task
semantics, native bootstrap scope and multiget responses. See the
[refactoring qualification](doc/validation-factorisation-cdav.md) and
[reproducible duplication audit](doc/audit-duplication-code.md).

Version 6.3.1 adds personal invitation responses for Outlook CalDav Synchronizer
and DAVx⁵ calendars, organizer updates and cancellations, and guarded imports of
external invitations into a personal calendar. Replies preserve the native
appointment identity and business links. Local scheduling runs after commit and
does not create a second appointment; see the
[French Outlook and DAVx⁵ guide](doc/invitations-outlook-davx5-fr.md) for setup,
external-email boundaries and device validation.
The [invitation qualification report](doc/validation-invitations-dav.md) records
the four native combinations, concurrency checks and remaining client limits.

Version 6.3.0 protects appointments created in Dolibarr or by public booking:
CalDAV can move them while preserving duration, or delete them according to
native permissions. Other appointment information remains managed in Dolibarr.
Protection is enabled by default; newly created CalDAV appointments retain normal
editing. CardDAV preserves existing third-party links, categories, status and
privacy, and protects contacts linked to a user account. Reactivate CDav once
after updating to install immutable creation provenance; older ambiguous events
remain protected. See the [French business protection guide](doc/protection-metier-dav-fr.md).
Calendar descriptions also group appointment notes, client/contact details and
project information into readable plain-text sections, with a verified booking
reference in the footer. Native notes remain authoritative on a round trip.
Booking profiles offer only open projects from the chosen third party. Native
status checks also protect saves and public reservations; removing an older
closed-project link requires explicit confirmation.
The [6.3 qualification report](doc/validation-protection-metier-dav.md) records
the native HTTP, browser, migration and code-quality checks on all four
Dolibarr 23/24 and PHP 8.4/8.5 combinations.

Version 6.2.1 lets administrators enter minimum notice in minutes or days, with
automatic conversion when switching units. One day is 24 hours; the booking
engine retains whole minutes and existing profile settings remain unchanged.
No additional schema migration is needed from 6.2.0.

Version 6.2.0 adds multiple named booking profiles per collaborator, optional
native third-party/project links, automatic checkbox selection with a manual
fallback, and separate native confirmation emails to the visitor and collaborator.
Optional inclusive start/end dates can limit a profile to a day, a week or any
date range; empty bounds keep its validity unlimited, alongside the rolling horizon.
The confirmation also offers a fresh appointment in the same profile. Reactivate
CDav after updating to apply the idempotent migration; existing profiles and links
are preserved. All profiles for one collaborator share the same native agenda.
Emails use Dolibarr's configured sender and SMTP transport after the booking
commits; a mail failure leaves the appointment intact and shows a generic warning.

Version 6.1.3 explains rejected slot combinations next to the selection and
distinguishes continuous bookings from appointments separated by a break.
Invalid selections no longer display a misleading zero duration. The browser
tab uses the native square company logo when configured, keeping the normal
company logo for the page header.

Version 6.1.2 uses the native company logo as the booking page's browser tab icon.

Version 6.1.1 adds the visitor's required appointment subject and intervention
address. These are stored in native Agenda title/location fields for every
booked segment, included in replay checks and shown in the visitor's confirmation.
Existing 6.1 receipts remain replayable. No schema change is required from 6.1.

Dolibarr remains the business source of truth. Contact, third-party, member,
agenda, project-task and intervention writes use native business classes. A
CardDAV DELETE only deactivates a contact, third party or member; permanent
deletion is available only from Dolibarr.

Automatic tasks generation in projects with services from linked Propositions and/or Orders 
Module setup offer you to :

 * generate tasks from linked docuement(s) OR not
 * synchronize project tasks as calendar events AND/OR todo tasks 
 * set up 3 initial tasks that will appear before services coming from document(s)
 * set up 3 final tasks that will appear after services coming from document(s)
 * define user role in project to select user to attribute on generated tasks from document(s)
 * define user role on new project task creation
 * define start and end time of a working day
 * restrict services to be converted as task by specifying a tag
 * force generation of tasks for each service lines from attached documents with cdav duration if tag is missing

Durations are retrieved from service's card if defined (minutes, hours, days or weeks only), otherwise from extrafield filled in documents
All tasks are begining at the starting date of the project, at the begining of the working day
Multi-day durations tasks are maintained as a single task, eg from 31/07/2018 at 8am to 02/08/2018 at 7pm
 
Usage :

 * Manually create a project, link it to a third party, and set up the date ; leave it in draft status
 * Attach document(s) : proposals or orders including at least 1 concerned service.
 * Affect contact(s) with correct role
 * Validate project : all tasks are created ; use your ics client software to retrieve and drag-drop events if necessary
 
Notes :

 * Description of services are useful to create subtasks if '- ' are detected at the begining of a line ; then, with DAVx⁵ (CalDAV/CardDAV Synchronization and Client) and Tasks (Keep track of your list of goals) you will be able to use checkboxes for these tasks
 * If you chose to synchronize project tasks as calendar events AND todo tasks, modifying a task will autoamticaly modify the corresponding event and reciprocally.
 * Tasks can be modified from client application but not cancelled : Dolibarr keep trace of last affectation
 * After generating tasks, you can modify/complete each of them or create more tasks manually (here too you can fill description zone with '- ' at the begining of lines to create subtasks)


## Help improvements

If you find the module is useful and want to finance improvements, consider to pay it on [Dolistore](https://www.dolistore.com/fr/modules/526-Synchronisation-CardDAV---CalDAV---ICS.html)

## How to install

The module declares PHP 8.0+ and Dolibarr 23.0+; the selected Dolibarr core's own
requirements also apply. Public booking targets Dolibarr 23 and 24 with PHP 8.4
and 8.5. The validation matrix and evidence are tracked in the
[booking roadmap](doc/feuille-de-route-reservation-rdv.md).

Dolibarr native calendar module must be activated *before* installing CDav module.

* Clone repository _git clone https://github.com/Befox/cdav.git_ and install cdav directory in dolibarr/htdocs/
* Or unzip [last release](https://github.com/Befox/cdav/archive/master.zip), rename _cdav-master_ to _cdav_ and copy it into dolibarr/htdocs/

Enable CDav module in Interfaces Modules list.

It would add a link in Agenda left menu and in Contacts left menu to access DAV / ICS URLs.

Use these URLs in your CardDAV or CalDAV client software.

## How to upgrade

* Disable CDav module in Interfaces Modules list.
* Unzip last version or _git pull_ in dolibarr/htdocs/cdav
* Enable CDav module in Modules list.

After updating an existing installation, disable and enable the module once so
Dolibarr's module loader applies the idempotent schemas and migrations. The
`llx_cdav_*` tables contain only protocol state that has no native equivalent:
stable resource mappings, lossless vCard/iCalendar data, native-link/reminder
provenance, RFC 6578 journals, scheduling queues and managed-attachment
metadata. Foreign keys bind event/user metadata to the native lifecycle.
Version 6.0.0 also installs the public-booking profiles, idempotency receipts and
bounded request counters. Booking remains disabled until an administrator
enables it and publishes a professional's profile.

## Security-sensitive options

RFC 6578 sync is always available and retains 180 days of journal history by
default. The following features remain disabled after installation or upgrade
and must be enabled deliberately in the module setup page:

* `CDAV_NATIVE_REMINDERS`: projects only compatible relative `DISPLAY` alarms
  to Dolibarr browser reminders; email and SMS are never generated by DAV.
* `CDAV_DELEGATION`: exposes proxy principals derived from native Agenda
  all-actions rights. DAV clients cannot change those memberships.
* `CDAV_SCHEDULING`: enables persistent local iTIP inbox/outbox handling. No
  iMIP email transport is installed.
* `CDAV_MANAGED_ATTACHMENTS`: enables protected RFC 8607 uploads with native
  Dolibarr filename/antivirus checks, size/count/user quotas and active-content
  rejection.
* `CDAV_BOOKING_ENABLED`: enables public booking only for explicitly published,
  enabled profiles. Configure these in **Agenda > Online appointments**.
* `CDAV_BOOKING_ALLOW_LOCAL_HTTP`: permits loopback HTTP only for isolated
  booking tests. Its default is `0`; production booking requires HTTPS.

Keep `CDAV_ALLOW_INSECURE_HTTP` disabled outside an isolated test system. Set
`CDAV_TRUSTED_PROXY_IPS` only to exact reverse-proxy connection addresses. See
[`doc/well-known-webserver.md`](doc/well-known-webserver.md) for HTTPS proxy and
RFC 6764 discovery configuration.

The lightweight regression suite can be run without a Dolibarr database:

    DOLIBARR_ROOT=/path/to/dolibarr/htdocs php tests/run.php

The common QA entry point also checks PHP syntax, calendar availability,
recurrences, booking form rendering and the existing photos/documents/Free-Busy
regressions:

    DOLIBARR_ROOT=/path/to/dolibarr/htdocs \
    CDAV_PHP_BIN=php8.4 \
    CDAV_PHPCS_STANDARD=/path/to/dolibarr/dev/setup/codesniffer/ruleset.xml \
    bash tests/qa.sh

Repeat with the other target core and `CDAV_PHP_BIN=php8.5`. The optional
`CDAV_PHPCS_STANDARD` uses Dolibarr's native code-style rules when PHP_CodeSniffer
is installed.

GitHub Actions runs the database-free PHP suites, JavaScript selection tests,
PHP lint and Dolibarr coding-standard checks on pull requests and pushes to
`23.0` and `master`. Six jobs cover PHP 8.4 and 8.5 with Dolibarr 23.0.4,
24.0.0 and a pinned 24.0.4 revision. The calendar tests replay successive
iCalendar writes from different clients and check native dates, progress,
participant responses and revisions. The tests use the Sabre libraries shipped
with each Dolibarr version. [CI workflow](.github/workflows/qa.yml) · [Test guide](tests/README.md).

The opt-in live suite exercises Basic authentication and real HTTP
CardDAV/CalDAV requests against an explicitly named test database. It creates
an isolated Dolibarr user and uniquely prefixed records, verifies native
Contact, Societe and ActionComm data, then removes the test data and restores
the previous CDav constants:

    CDAV_LIVE_TEST=1 \
    DOLIBARR_ROOT=/path/to/test-dolibarr/htdocs \
    CDAV_LIVE_URL=http://127.0.0.1/custom/cdav/server.php/ \
    php tests/live_integration.php

The live suite refuses to run unless the configured database name contains
`test`. It covers native contact/company/event round trips, soft deletion,
vCard/iCalendar losslessness, recurrence/reminders, links and managed files,
scheduling/delegation, RFC 6578 initial/delta/deletion sync, UID conflicts,
conditional requests, locks, collection mutation attempts, multi-user ACLs,
malformed/hostile XML, traversal attempts and request/attachment limits.

Public booking has its own opt-in HTTP/native-database suite, including real
multi-worker races, stale availability, idempotency, rollback and public access
controls. `CDAV_BOOKING_TEST_FIXTURES=1` explicitly identifies a disposable test
tree; the suite temporarily installs a native fault-injection trigger there and
removes it during cleanup:

    CDAV_LIVE_TEST=1 \
    CDAV_BOOKING_TEST_FIXTURES=1 \
    DOLIBARR_ROOT=/path/to/isolated-test/htdocs \
    CDAV_BOOKING_LIVE_URL=http://127.0.0.1:9124/custom/cdav/public/booking.php \
    php8.4 tests/booking_live.php

The [booking guide](doc/reservation-rdv-fr.md#contrôles-de-qualité) also documents
the optional Playwright/axe browser runner. It verifies French/English, keyboard
booking, mobile layout, accessible errors and the native administration page,
using temporary native fixtures and restoring the test configuration afterward.


## DAV URLs

### Thunderbird

[Thunderbird](https://www.thunderbird.net) (with [Lightning](https://addons.mozilla.org/thunderbird/addon/lightning/), [TBSync](https://addons.thunderbird.net/thunderbird/addon/tbsync/) and its [Provider for CalDAV/CardDAV](https://addons.thunderbird.net/thunderbird/addon/dav-4-tbsync/) addons) needs a precise URL for each address book and calendar :

    https://server.example.com/dolibarr/htdocs/cdav/server.php/calendars/<connected-user-login>/<calendar-user-id>-cal-<calendar-user-login>

    https://server.example.com/dolibarr/htdocs/cdav/server.php/addressbooks/<connected-user-login>/default/

### DAVx⁵

[DAVx⁵](https://www.davx5.com/) can detect automatically address book and all existing calendars (if an event exists) with generic DAV URL :

    https://server.example.com/dolibarr/htdocs/cdav/server.php

You can use a tasks application to manage Dolibarr tasks (VTODO) on Android. DAVx⁵ is compatible with [OpenTasks](https://github.com/dmfs/opentasks).

In CDav configuration, you can activate a QRCode display to autoconfigure DAVx⁵.

Be carefull, if you use https, DAVx⁵ needs a valid SSL certificate, excluding auto-signed certificates.

DAVx⁵ is also available on [F-Droid](https://f-droid.org/packages/at.bitfire.davdroid/).

### iOS

iOS uses _principals_ url to grab list of CalDAV or CardDAV resources :

    https://server.example.com/dolibarr/htdocs/cdav/server.php/principals/<connected-user-login>

### WebDAV

Document WebDAV is intentionally handled by Dolibarr's native DAV module and
its public/private/ECM settings. CDav no longer exposes the complete Dolibarr
data directory through the calendar/contact endpoint, even to administrators,
because that would bypass document-level scoping and could expose unrelated
backups or temporary files.

    https://server.example.com/dolibarr/htdocs/dav/fileserver.php/

## Troubleshooting

To test cdav module, you can use DAVx⁵ url https://server.example.com/dolibarr/htdocs/cdav/ in a web browser. Error messages are clearer.

### Apache web server

Apache *rewrite* module is necessary if you use fcgi or php-fpm mode. In this case, .htacess file in cdav module has to be read by Apache or reported in your Apache configuration.

    SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1

or

    <IfModule mod_fastcgi.c>
    	<IfModule mod_rewrite.c>
    		RewriteEngine on
    		RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
    	</IfModule>
    </IfModule>

or (this is usefull on Plesk when nginx is proxying Apache)

    FcgidPassHeader AUTHORIZATION

It is recommanded to *disable* these Apache modules : *dav* / *dav_fs* / *dav_lock*

### nginx web server

To solve authentication loop, add these directives to your nginx "location" rubrique : 

    fastcgi_param PHP_AUTH_USER $remote_user;
    fastcgi_param PHP_AUTH_PW $http_authorization;

or

    fastcgi_pass_header Authorization;

### nginx reverse proxy

To solve authentication loop, add this directive to your nginx "location" rubrique :

    proxy_pass_header Authorization;
