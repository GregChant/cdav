<?php

// Developer helpers are never public HTTP endpoints.
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

/**
 * Complete a faster scan between the slower scan's native read and its journal lock.
 * @param DoliDB $db Isolated fixture database
 * @param User $actor Native appointment creator
 * @param User $owner Newly created fixture calendar owner
 * @param array $createdEvents Appointments to clean up
 * @return void
 */
function calendarJournalRaceLiveChecks($db, $actor, $owner, array &$createdEvents)
{
	global $conf;
	$calendarId = (int) $owner->id;
	$slow = new \Dolibarr\CDav\SyncStore($db, (int) $conf->entity);
	$fast = new \Dolibarr\CDav\SyncStore($db, (int) $conf->entity);
	$id = 0;
	$uri = '';
	$scans = 0;
	// This isolated calendar starts empty. Each scan projects the fixture's real native row.
	$read = static function () use ($db, &$id, &$uri) {
		$event = liveRow($db, 'SELECT id FROM '.MAIN_DB_PREFIX.'actioncomm WHERE id = '.$id);
		return $event ? array($uri => '"fixture-etag"') : array();
	};
	$baseline = $slow->calendarSnapshot($calendarId, $read);
	$snapshot = $slow->calendarSnapshot($calendarId, static function () use ($db, $actor, $calendarId, $fast, $read, &$createdEvents, &$id, &$uri, &$scans) {
		$inventory = $read();
		if (++$scans === 1) {
			$event = new ActionComm($db);
			$event->type_code = $event->code = 'AC_RDV';
			$event->label = 'Concurrent calendar enumeration fixture';
			$event->datep = strtotime('+1 day 09:00');
			$event->datef = $event->datep + 3600;
			$event->percentage = -1;
			$event->userownerid = $calendarId;
			$event->userassigned = array($calendarId => array('id' => $calendarId));
			$id = (int) $event->create($actor);
			liveAssert($id > 0, 'Unable to create the concurrent native appointment');
			$createdEvents[] = $id;
			$uri = $id.'-ev-'.getDolGlobalString('CDAV_URI_KEY');
			$fast->calendarSnapshot($calendarId, $read);
		}
		return $inventory;
	});
	$changes = $slow->getChanges('cal', $calendarId, $baseline['token'], null, $snapshot['objects'], $snapshot['token']);
	$journal = liveRow($db, 'SELECT GROUP_CONCAT(operation ORDER BY rowid) AS ops FROM '.MAIN_DB_PREFIX.'cdav_sync_change WHERE entity = '
		.((int) $conf->entity)." AND scope = 'cal' AND collection_id = ".$calendarId." AND uri = '".$db->escape($uri)."'");
	liveAssert($scans === 2 && isset($snapshot['objects'][$uri]) && $changes['added'] === array($uri) && !$changes['deleted']
		&& $journal->ops === 'A', 'An overlapping older inventory reported the new native appointment as deleted');
	$event = new ActionComm($db);
	liveAssert($event->fetch($id) > 0 && $event->delete($actor) > 0, 'Unable to remove the isolated appointment');
	$createdEvents = array_values(array_diff($createdEvents, array($id)));
	$fast->calendarSnapshot($calendarId, $read);
	liveOk('Concurrent calendar scans preserve the new native appointment, its single addition and the matching REPORT token');
}

/**
 * Alternate client languages without editing native data or growing the journal.
 * @param DoliDB $db Isolated native database
 * @param User $actor Fixture DAV user
 * @param string $baseUrl Local DAV endpoint
 * @param string $password Fixture password
 * @param string $prefix Unique native fixture prefix
 * @param array $created Fixture identifiers owned by the caller
 * @return void
 */
function calendarLanguageLiveChecks($db, $actor, $baseUrl, $password, $prefix, array &$created)
{
	global $conf;
	$entity = (int) $conf->entity;
	require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';
	$company = new Societe($db);
	$company->name = $prefix.' Language company';
	$company->client = 1;
	$companyId = (int) $company->create($actor);
	liveAssert($companyId > 0, 'Unable to create the language fixture company');
	$created['thirdparties'][] = $companyId;
	$contact = new Contact($db);
	$contact->lastname = $prefix.' Language contact';
	$contact->socid = $companyId;
	$contact->priv = 1;
	$contactId = (int) $contact->create($actor);
	liveAssert($contactId > 0, 'Unable to create the language fixture contact');
	$created['contacts'][] = $contactId;
	$event = new ActionComm($db);
	$event->type_code = $event->code = 'AC_RDV';
	$event->label = $prefix.' Language appointment';
	$event->datep = strtotime('+2 days 09:00 UTC');
	$event->datef = $event->datep + 1800;
	$event->percentage = -1;
	$event->userownerid = (int) $actor->id;
	$event->userassigned = array((int) $actor->id => array('id' => (int) $actor->id, 'transparency' => 1));
	$eventId = (int) $event->create($actor);
	liveAssert($eventId > 0, 'Unable to create the language fixture appointment');
	$created['events'][] = $eventId;
	$collections = array(
		array('card', (int) $actor->id, liveDavPath(array('addressbooks', $actor->login, 'default'), true), $contactId.'-ct-'),
		array('card', (int) $actor->id + 100000, liveDavPath(array('addressbooks', $actor->login, 'thirdparties'), true), $companyId.'-th-'),
		array('cal', (int) $actor->id, liveDavPath(array('calendars', $actor->login, $actor->id.'-cal-'.$actor->login), true), $eventId.'-ev-'),
	);
	$originalLanguage = $actor->lang;
	$originalPersonalLanguage = $actor->conf->MAIN_LANG_DEFAULT ?? '';
	$defaultSnapshot = liveSnapshotConstant($db, 'MAIN_LANG_DEFAULT', $entity);
	try {
		foreach (array(array('auto', '', 'fr-FR', 'fr_FR'), array('', '', 'fr-FR', 'fr_FR'), array('en_US', '', 'en-US', 'fr_FR'),
			array('de_DE', 'fr_CH', 'fr-CH', 'fr_FR'), array('', 'auto', 'en-US', 'auto'),
			array('', 'fr_CH', 'fr-CH', 'auto')) as list($preference, $personalLanguage, $expectedLanguage, $instanceLanguage)) {
			liveAssert(dolibarr_set_const($db, 'MAIN_LANG_DEFAULT', $instanceLanguage, 'chaine', 0, '', $entity) > 0,
				'Unable to configure the fixture default language');
			liveAssert((bool) $db->query('UPDATE '.MAIN_DB_PREFIX."user SET lang = '".$db->escape($preference)."' WHERE rowid = ".((int) $actor->id)),
				'Unable to configure the fixture DAV language');
			liveAssert(dol_set_user_param($db, $conf, $actor, array('MAIN_LANG_DEFAULT' => $personalLanguage), $entity) > 0,
				'Unable to configure the personal DAV language');
			$baseline = array();
			foreach (array('fr-FR,fr;q=0.9', 'en-US,en;q=0.9', '', 'fr-CH,fr;q=0.9') as $acceptLanguage) {
				foreach ($collections as list($scope, $collectionId, $path, $uriPrefix)) {
					$headers = array('Depth: 0', 'Content-Type: application/xml; charset=utf-8', 'Accept-Language: '.$acceptLanguage);
					$body = '<d:propfind xmlns:d="DAV:" xmlns:cs="http://calendarserver.org/ns/"><d:prop><d:sync-token/><cs:getctag/></d:prop></d:propfind>';
					$response = liveHttp($baseUrl, $actor->login, $password, 'PROPFIND', $path, $body, $headers);
					liveHttpStatus($response, array(207), 'DAV discovery with alternating client languages');
					$where = 'entity = '.$entity." AND scope = '".$scope."' AND collection_id = ".$collectionId;
					$state = liveRow($db, 'SELECT uri FROM '.MAIN_DB_PREFIX.'cdav_sync_state WHERE '.$where
						." AND uri LIKE '".$db->escape($uriPrefix)."%' LIMIT 1");
					liveAssert($state !== null, 'Language fixture was absent from '.$scope.':'.$collectionId);
					$get = liveHttp($baseUrl, $actor->login, $password, 'GET', $path.rawurlencode($state->uri), null, $headers);
					liveHttpStatus($get, array(200), 'DAV resource with alternating client languages');
					$snapshot = array('token' => liveSyncToken($response['body']), 'ctag' => liveCollectionTag($response['body']),
						'etag' => $get['headers']['etag'] ?? '', 'data' => $get['body'],
						'changes' => (int) liveRow($db, 'SELECT COUNT(*) AS nb FROM '.MAIN_DB_PREFIX.'cdav_sync_change WHERE '.$where)->nb);
					liveAssert($snapshot['token'] !== '' && $snapshot['ctag'] !== '' && $snapshot['etag'] === '"'.md5($snapshot['data']).'"',
						'Language fixture must advertise a token, CTag and canonical ETag');
					$key = $scope.':'.$collectionId;
					if (!isset($baseline[$key])) $baseline[$key] = $snapshot;
					liveAssert($snapshot === $baseline[$key], 'Client language changed '.$key.' data, ETag, token or journal without a native edit (preference='
						.var_export($preference, true).', Accept-Language='.$acceptLanguage
						.', journal='.$baseline[$key]['changes'].' -> '.$snapshot['changes'].')');
					if ($scope === 'card' && $collectionId === (int) $actor->id) {
						liveAssert(str_contains(liveUnfold($snapshot['data']), 'LANGUAGE='.$expectedLanguage),
							'DAV must honor the personal interface language, native user language or configured instance default');
					}
				}
			}
		}
		$contact->lastname .= ' edited';
		liveAssert($contact->update($contactId, $actor) > 0, 'Unable to edit the native language fixture contact');
		$changed = liveHttp($baseUrl, $actor->login, $password, 'PROPFIND', $collections[0][2], $body, $headers);
		liveHttpStatus($changed, array(207), 'DAV discovery after a real native edit');
		liveAssert(liveSyncToken($changed['body']) !== $baseline['card:'.$actor->id]['token'], 'A real native edit must still advance the sync token');
		liveOk('Automatic, empty and explicit DAV languages: calendar/contact/company bytes, ETags and tokens stay stable across clients without journal growth; real edits advance tokens');
	} finally {
		$db->query('UPDATE '.MAIN_DB_PREFIX."user SET lang = '".$db->escape($originalLanguage)."' WHERE rowid = ".((int) $actor->id));
		dol_set_user_param($db, $conf, $actor, array('MAIN_LANG_DEFAULT' => $originalPersonalLanguage), $entity);
		liveRestoreConstant($db, 'MAIN_LANG_DEFAULT', $entity, $defaultSnapshot);
	}
}

/**
 * Read a fictitious native calendar through real HTTP with the normal PHP limit.
 * All appointments are created and removed through the existing native fixtures.
 *
 * @param DoliDB $db Isolated native database
 * @param User $actor Isolated calendar owner
 * @param string $baseUrl Local DAV endpoint
 * @param string $login Fixture account
 * @param string $password Fixture password
 * @param string $calendarPath Calendar collection path
 * @param string $prefix Unique fixture prefix
 * @param array $createdEvents Native event identifiers owned by the caller
 * @return void
 */
function calendarReadLiveChecks($db, $actor, $baseUrl, $login, $password, $calendarPath, $prefix, array &$createdEvents)
{
	global $conf;
	$quantity = 200;
	$start = strtotime('+23 days 09:00 UTC');
	$ids = array();
	for ($index = 0; $index < $quantity; $index++) {
		$event = new ActionComm($db);
		$event->type_code = $event->code = 'AC_RDV';
		$event->label = $prefix.' Read fixture '.($index + 1);
		$event->note_private = '<p>Fictitious read fixture</p><p>Native notes remain authoritative.</p>';
		$event->datep = $start + $index * 60;
		$event->datef = $event->datep + 1800;
		$event->percentage = -1;
		$event->priority = 5;
		$event->transparency = 1;
		$event->userownerid = (int) $actor->id;
		$event->userassigned = array((int) $actor->id => array('id' => (int) $actor->id, 'transparency' => 1));
		$id = (int) $event->create($actor);
		liveAssert($id > 0, 'Unable to create an isolated native calendar read fixture');
		$createdEvents[] = $id;
		$ids[] = $id;
	}
	$body = '<?xml version="1.0"?><c:calendar-query xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">';
	$body .= '<d:prop><d:getetag/><c:calendar-data/></d:prop><c:filter><c:comp-filter name="VCALENDAR">';
	$body .= '<c:comp-filter name="VEVENT"><c:time-range start="'.gmdate('Ymd\THis\Z', $start).'" end="'
		.gmdate('Ymd\THis\Z', $start + $quantity * 60 + 1800).'"/></c:comp-filter></c:comp-filter></c:filter></c:calendar-query>';
	$before = microtime(true);
	$response = liveHttp($baseUrl, $login, $password, 'REPORT', $calendarPath, $body,
		array('Depth: 1', 'Content-Type: application/xml; charset=utf-8'));
	$elapsed = microtime(true) - $before;
	liveHttpStatus($response, array(207), 'Native calendar read fixture REPORT');
	$xml = new DOMDocument();
	liveAssert($xml->loadXML($response['body']), 'Native read fixture REPORT did not return valid XML');
	$xpath = new DOMXPath($xml);
	$xpath->registerNamespace('d', 'DAV:');
	$xpath->registerNamespace('c', 'urn:ietf:params:xml:ns:caldav');
	$expected = array_fill_keys($ids, true);
	$seen = array();
	$first = null;
	foreach ($xpath->query('/d:multistatus/d:response') as $item) {
		$data = $xpath->evaluate('string(d:propstat/d:prop/c:calendar-data)', $item);
		if ($data === '') continue;
		// XML parsers normalize line endings; restore iCalendar CRLF for byte checks.
		$data = str_replace("\n", "\r\n", str_replace(array("\r\n", "\r"), "\n", $data));
		$calendar = Sabre\VObject\Reader::read($data);
		try {
			if (!str_starts_with((string) $calendar->VEVENT->SUMMARY, $prefix.' Read fixture ')) continue;
			$uri = basename(rawurldecode($xpath->evaluate('string(d:href)', $item)));
			liveAssert((bool) preg_match('/^([1-9][0-9]*)-ev-/', $uri, $matches), 'Native read fixture lost its resource identity');
			$id = (int) $matches[1];
			liveAssert(isset($expected[$id]) && !isset($seen[$id]), 'Native read fixture was duplicated or read outside its scope');
			$seen[$id] = true;
			$etag = $xpath->evaluate('string(d:propstat/d:prop/d:getetag)', $item);
			liveAssert($etag === '"'.md5($data).'"', 'Read fixture REPORT ETag does not match its canonical bytes');
			if ($first === null) $first = array('uri' => $uri, 'body' => $data, 'etag' => $etag);
		} finally {
			$calendar->destroy();
		}
	}
	liveAssert(count($seen) === $quantity && $first !== null, 'Native calendar REPORT omitted read fixtures');
	$single = liveHttp($baseUrl, $login, $password, 'GET', $calendarPath.rawurlencode($first['uri']));
	liveHttpStatus($single, array(200), 'Read fixture fresh GET');
	liveAssert($single['body'] === $first['body'] && $single['headers']['etag'] === $first['etag'],
		'A separate GET changed the REPORT canonical representation or ETag');
	$state = liveRow($db, 'SELECT COUNT(*) AS nb FROM '.MAIN_DB_PREFIX.'actioncomm WHERE entity = '.((int) $conf->entity)
		.' AND id IN ('.implode(',', $ids).')');
	liveAssert($state !== null && (int) $state->nb === $quantity, 'Reading a calendar modified native appointments');
	$proof = getenv('CDAV_CALENDAR_READ_PROOF');
	if ($proof) {
		file_put_contents($proof, json_encode(array('result' => 'PASS', 'native_events' => $quantity,
			'report_events' => count($seen), 'report_seconds' => round($elapsed, 6),
			'canonical_report_get_parity' => true, 'read_only' => true), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n");
	}
	liveOk('Native calendar read fixture: 200 appointments, canonical REPORT/GET parity and no mutation');
}
