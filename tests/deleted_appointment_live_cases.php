<?php

// Developer helpers are never public HTTP endpoints.
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

/**
 * Follow one shared appointment through a DAV detach and a native deletion.
 * @param DoliDB $db Native database
 * @param User $organizer Native organizer
 * @param User $invitee Native attendee removing their assignment
 * @param array $context Private integration context
 * @param int $projectId Native project
 * @param int $contactId Native contact
 * @param array $events Fixture cleanup registry
 * @return void
 */
function invitationLiveDeletionAudit($db, $organizer, $invitee, array $context, int $projectId, int $contactId, array &$events): void
{
	$fixture = invitationLiveCreate($db, $organizer, $invitee, $context, $projectId, $contactId, $events);
	$id = $fixture['id'];
	$audit = MAIN_DB_PREFIX.'cdav_delete_audit';
	$from = ' FROM '.$audit.' WHERE action_id = '.$id.' AND entity = '.((int) $context['entity']);
	$count = 'SELECT COUNT(*) AS nb'.$from;
	$headers = array('User-Agent: DAVx5/4.5.22');
	$delete = static function (array $headers) use ($context, $fixture) {
		return liveHttp($context['base_url'], $context['limited_login'], $context['limited_password'], 'DELETE', $fixture['invitee_path'], null, $headers);
	};
	liveHttpStatus($delete(array_merge($headers, array('If-Match: "stale"'))), array(412), 'Stale attendee deletion');
	liveAssert((int) liveRow($db, $count)->nb === 0, 'A refused DELETE left a committed deletion record');
	liveHttpStatus($delete($headers), array(200, 204), 'Audited attendee detachment');
	$row = liveRow($db, 'SELECT *'.$from);
	liveAssert((int) liveRow($db, $count)->nb === 1 && $row !== null && $row->outcome === 'detach' && $row->reason === 'shared_detach'
		&& $row->source === 'caldav' && (int) $row->calendar_id === (int) $invitee->id && (int) $row->actor_id === (int) $invitee->id
		&& $row->http_method === 'DELETE' && $row->client_agent === 'DAVx5/4.5.22' && basename($row->entrypoint) === 'server.php',
		'Committed detachment must identify the single affected calendar, client and authenticated account');
	liveAssert(liveRow($db, 'SELECT rowid FROM '.MAIN_DB_PREFIX.'cdav_deleted_appointment WHERE fk_actioncomm = '.$id) === null,
		'Detaching an attendee left a recoverable copy of a meeting that still exists');

	$event = new ActionComm($db);
	liveAssert($event->fetch($id) > 0 && $db->begin(), 'Unable to open the native deletion rollback fixture');
	try {
		liveAssert($event->delete($organizer) > 0, 'Unable to run native deletion inside an outer transaction');
		liveAssert((int) liveRow($db, $count." AND outcome = 'delete'")->nb === 1, 'Native deletion was not journaled within its own transaction');
	} finally {
		$db->rollback();
	}
	liveAssert($event->fetch($id) > 0 && (int) liveRow($db, $count)->nb === 1, 'Native deletion and its audit row did not roll back together');
	liveAssert($event->delete($organizer) > 0, 'Unable to retry the native deletion after rollback');
	$row = liveRow($db, 'SELECT *'.$from." AND outcome = 'delete'");
	liveAssert((int) liveRow($db, $count)->nb === 2 && $row !== null && $row->source === 'cli' && $row->reason === 'native_delete'
		&& (int) $row->actor_id === (int) $organizer->id, 'A committed native retry must leave one deletion attributed to its native actor');

	liveAssert((bool) $db->query('UPDATE '.$audit." SET datec = CASE WHEN outcome = 'delete' THEN DATE_SUB(NOW(), INTERVAL 8 DAY)"
		.' ELSE DATE_SUB(NOW(), INTERVAL 6 DAY) END WHERE action_id = '.$id), 'Unable to age the two deletion audit fixture rows');
	liveAssert((new \Dolibarr\CDav\DeletionAudit($db))->purgeExpired() === 0, 'Unable to run the seven-day deletion audit cleanup');
	liveAssert((int) liveRow($db, $count)->nb === 1 && liveRow($db, 'SELECT outcome'.$from)->outcome === 'detach',
		'The seven-day retention must reclaim the eight-day record and preserve the six-day record');
	liveOk('Deletion audit identifies DAV detachments and native deletions, follows outer rollbacks, and expires seven-day history');
}

/**
 * Recover a physically deleted native meeting from the business archive.
 * @param DoliDB $db Test database
 * @param User $organizer Native meeting organizer and DAV actor
 * @param User $invitee Native attendee
 * @param User $admin Native administrator recovering the meeting
 * @param array $context Isolated DAV credentials and entity
 * @param int $projectId Linked project
 * @param int $contactId Linked contact
 * @param int $taskId Linked project task
 * @param array $events Native fixture cleanup registry
 * @return void
 */
function invitationLiveRestore($db, $organizer, $invitee, $admin, array $context, int $projectId, int $contactId, int $taskId, array &$events): void
{
	require_once dirname(__DIR__).'/class/CDavDeletedAppointment.php';
	$service = new \Dolibarr\CDav\DeletedAppointment($db);
	$fixture = invitationLiveCreate($db, $organizer, $invitee, $context, $projectId, $contactId, $events, $taskId);
	$id = $fixture['id'];
	$entity = (int) $context['entity'];
	$native = MAIN_DB_PREFIX.'actioncomm';
	$table = MAIN_DB_PREFIX.'cdav_deleted_appointment';
	$select = 'SELECT * FROM '.$table.' WHERE entity = '.$entity.' AND fk_actioncomm = '.$id;
	$expected = businessLiveEventState($db, $id);
	$resources = MAIN_DB_PREFIX.'actioncomm_resources';
	$assignmentId = (int) liveRow($db, 'SELECT rowid FROM '.$resources.' WHERE fk_actioncomm = '.$id.' ORDER BY rowid LIMIT 1')->rowid;
	$datesSql = 'SELECT datep, datep2, datec FROM '.$native.' WHERE id = '.$id;
	$dates = (array) liveRow($db, $datesSql);
	$metadata = MAIN_DB_PREFIX.'cdav_scheduling';
	$calendar = \Sabre\VObject\Reader::read(liveRow($db, 'SELECT calendardata FROM '.$metadata.' WHERE fk_actioncomm = '.$id)->calendardata);
	$fileBytes = 'Audit fixture';
	$calendar->VEVENT->add('ATTACH', $fileBytes, array('VALUE' => 'BINARY', 'ENCODING' => 'BASE64'));
	$ics = $calendar->serialize();
	liveAssert(str_contains($ics, base64_encode($fileBytes)) && (bool) $db->query('UPDATE '.$metadata." SET calendardata = '".$db->escape($ics)."' WHERE fk_actioncomm = ".$id),
		'Unable to seed an inline file in the historical scheduling metadata');
	$calendar->destroy();
	$http = static function ($method) use ($context, $fixture) {
		return liveHttp($context['base_url'], $context['login'], $context['password'], $method, $fixture['organizer_path']);
	};
	liveHttpStatus($http('DELETE'), array(200, 204), 'CalDAV organizer deletes native meeting before recovery');
	$row = liveRow($db, $select);
	liveAssert($row !== null && $row->restored_at === null && $row->reason === 'organizer_cancel' && (int) $row->fk_user_delete === (int) $organizer->id
		&& (int) $row->fk_calendar === (int) $organizer->id && $row->label === $expected['event']['label']
		&& abs($db->jdate($row->expires_at) - $db->jdate($row->date_deleted) - 30 * 86400) <= 3600,
		'The recoverable archive must identify the deleted organizer meeting and retain its original title');
	liveAssert((int) $row->managed_files_excluded === 1 && !str_contains($row->payload, base64_encode($fileBytes)), 'The recovery archive retained inline attachment bytes');
	$archiveId = (int) $row->rowid;
	$reject = static function (int $scope, $actor, string $message) use ($service, $archiveId) {
		try {
			$service->restore($scope, $archiveId, $actor);
		} catch (RuntimeException $error) {
			return;
		}
		throw new RuntimeException($message);
	};
	$reject($entity + 1, $admin, 'An archive was restored through a different entity');
	$reject($entity, $invitee, 'A non-administrator restored the archived meeting');
	liveAssert($db->begin(), 'Unable to open the restore conflict fixture transaction');
	try {
		liveAssert((bool) $db->query('INSERT INTO '.$native." (id, entity, ref, label) VALUES (".$id.', '.$entity.", 'conflict', 'Existing event')"), 'Unable to seed a conflicting native ID');
		$reject($entity, $admin, 'A colliding native appointment was overwritten');
		liveAssert(liveRow($db, 'SELECT label FROM '.$native.' WHERE id = '.$id)->label === 'Existing event' && liveRow($db, $select)->restored_at === null,
			'A restore conflict changed the other meeting or exhausted the archive');
		// A dependency collision occurs after the appointment itself has been inserted.
		liveAssert((bool) $db->query('DELETE FROM '.$native.' WHERE id = '.$id) && (bool) $db->query('INSERT INTO '.$native." (entity, ref, label) VALUES (".$entity.", 'another', 'Another event')"),
			'Unable to prepare a native assignment conflict');
		$otherId = (int) $db->last_insert_id($native);
		liveAssert((bool) $db->query('INSERT INTO '.$resources.' (rowid, fk_actioncomm, element_type, fk_element) VALUES ('
			.$assignmentId.', '.$otherId.", 'user', ".((int) $organizer->id).')'), 'Unable to occupy the archived assignment ID');
		$reject($entity, $admin, 'Restoration replaced another event assignment with its archived row');
		liveAssert(liveRow($db, $datesSql) === null && liveRow($db, $select)->restored_at === null
			&& (int) liveRow($db, 'SELECT fk_actioncomm FROM '.$resources.' WHERE rowid = '.$assignmentId)->fk_actioncomm === $otherId,
			'Failed restoration left a partial native meeting or rolled back its caller transaction');
	} finally {
		$db->rollback();
	}
	liveAssert($db->begin(), 'Unable to open the restore-expiry fixture transaction');
	try {
		liveAssert((bool) $db->query('UPDATE '.$table.' SET expires_at = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE rowid = '.$archiveId), 'Unable to expire the test archive');
		$reject($entity, $admin, 'An expired archive could be restored');
		liveAssert($service->purgeExpired() === 0 && liveRow($db, $select) === null, 'Expired archive contents survived their retention deadline');
	} finally {
		$db->rollback();
	}
	liveAssert((bool) $db->query('UPDATE '.$table.' SET date_deleted = DATE_SUB(NOW(), INTERVAL 8 DAY), expires_at = DATE_ADD(NOW(), INTERVAL 22 DAY) WHERE rowid = '.$archiveId)
		&& (bool) $db->query('UPDATE '.MAIN_DB_PREFIX.'cdav_delete_audit SET datec = DATE_SUB(NOW(), INTERVAL 8 DAY) WHERE action_id = '.$id)
		&& (new \Dolibarr\CDav\DeletionAudit($db))->purgeExpired() === 0 && $service->purgeExpired() === 0,
		'Unable to expire the technical deletion record separately from the business recovery archive');
	liveAssert(liveRow($db, 'SELECT rowid FROM '.MAIN_DB_PREFIX.'cdav_delete_audit WHERE action_id = '.$id) === null && liveRow($db, $select) !== null,
		'Removing a seven-day diagnostic record must preserve its recoverable meeting');

	liveAssert($db->begin(), 'Unable to open the restore rollback transaction');
	try {
		liveAssert($service->restore($entity, $archiveId, $admin) === $id, 'Restore did not return the native meeting ID');
	} finally {
		$db->rollback();
	}
	liveAssert(liveRow($db, $datesSql) === null && liveRow($db, $select)->restored_at === null, 'Rollback left a restored appointment or exhausted its archive');
	require_once __DIR__.'/deleted_appointment_form.php';
	restoreAppointmentViaForm($context, $entity, $archiveId, $id);
	liveAssert(businessLiveEventState($db, $id) === $expected && (array) liveRow($db, $datesSql) === $dates,
		'Recovery changed the original identity, dates, company, project, task, contacts, assigned users or RSVP values');
	liveHttpStatus($http('GET'), array(200), 'Restored organizer meeting at its original DAV URI');
	$restored = liveRow($db, $select);
	liveAssert($restored->restored_at !== null && (string) $restored->payload === '' && $restored->label === '' && $restored->datep === null && $restored->datep2 === null
		&& (bool) $db->query('UPDATE '.$native." SET label = 'Edited after recovery' WHERE id = ".$id),
		'Unable to verify the restored archive and prepare a subsequent native edit');
	liveAssert($service->restore($entity, $archiveId, $admin) === $id && liveRow($db, 'SELECT label FROM '.$native.' WHERE id = '.$id)->label === 'Edited after recovery',
		'A repeated restoration overwrote a native edit or allocated a second identity');
	liveOk('Deleted native meeting recovery preserves dates, links and users and handles authorization, expiry, conflicts, rollback and retries');
}
