<?php

/** Restore a deleted CalDAV appointment in the current Dolibarr entity. */
define('CSRFCHECK_WITH_TOKEN', 1);
$cdavBootstrapFile = __FILE__;
require dirname(__DIR__).'/lib/cdav_bootstrap.inc.php';
require_once dirname(__DIR__).'/class/CDavDeletedAppointment.php';

$langs->loadLangs(array('admin', 'agenda', 'cdav@cdav'));
$entity = (int) $conf->entity;
if (empty($user->admin) || !empty($user->socid) || !empty($user->design) || $entity < 1
	|| !isModEnabled('cdav') || !isModEnabled('agenda')) {
	accessforbidden();
}
header('Cache-Control: private, no-store');
$archive = new \Dolibarr\CDav\DeletedAppointment($db);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
	$archiveId = GETPOSTINT('archive_id', 2);
	if (GETPOST('action', 'aZ09', 2) !== 'restore' || GETPOSTINT('entity', 2) !== $entity || $archiveId < 1) {
		accessforbidden();
	}
	try {
		$eventId = $archive->restore($entity, $archiveId, $user);
		setEventMessages($langs->trans('CDavAppointmentRestored', $eventId), null, 'mesgs');
		header('Location: '.DOL_URL_ROOT.'/comm/action/card.php?id='.(int) $eventId, true, 303);
		exit;
	} catch (Throwable $error) {
		dol_syslog(__FILE__.' restore failed, archive '.(int) $archiveId.', entity '.$entity.' ('.get_class($error).')', LOG_ERR);
		setEventMessages($langs->trans('CDavAppointmentRestoreFailed'), null, 'errors');
	}
}

$pageSize = 50;
$page = max(0, min(GETPOSTINT('page', 1), intdiv(PHP_INT_MAX, $pageSize)));
$rows = array();
$readFailed = false;
try {
	$rows = $archive->listAvailable($entity, $user, $pageSize + 1, $page * $pageSize);
} catch (Throwable $error) {
	dol_syslog(__FILE__.' archive read failed, entity '.$entity.' ('.get_class($error).')', LOG_ERR);
	$readFailed = true;
	setEventMessages($langs->trans('CDavArchiveReadFailed'), null, 'errors');
}

$title = $langs->trans('CDavDeletedAppointments');
llxHeader('', $title);
$back = '<a href="setup.php">'.$langs->trans('CDavSetup').'</a>';
print load_fiche_titre($title, $back, 'title_setup');
print '<div class="div-table-responsive"><table class="liste centpercent">';
print '<tr class="liste_titre">';
foreach (array('CDavAppointment', 'DateStart', 'CDavDeletedAt', 'CDavDeletedBy', 'Calendar', 'CDavDeletionClient', 'Reason', 'CDavArchiveExpires', 'Action') as $column) {
	print '<th scope="col">'.$langs->trans($column).'</th>';
}
print '</tr>';
$reasons = array(
	'last_assignment' => 'CDavRemovedLastAssignment',
	'organizer_cancel' => 'CDavOrganizerCancelled',
	'series_cleanup' => 'CDavSeriesCleanup',
);
foreach (array_slice($rows, 0, $pageSize) as $row) {
	print '<tr class="oddeven"><td>#'.(int) $row->fk_actioncomm.' '.dol_escape_htmltag((string) $row->label).'</td>';
	print '<td class="nowrap">'.($row->datep ? dol_print_date($db->jdate($row->datep), 'dayhour') : '').'</td>';
	print '<td class="nowrap">'.dol_print_date($db->jdate($row->date_deleted), 'dayhour').'</td>';
	print '<td>'.dol_escape_htmltag((string) $row->actor_login).' #'.(int) $row->fk_user_delete.'</td>';
	print '<td>'.dol_escape_htmltag((string) $row->calendar_login).' #'.(int) $row->fk_calendar.'</td>';
	print '<td>'.dol_escape_htmltag(trim($row->http_method.' '.$row->client_agent)).'</td>';
	print '<td>'.(isset($reasons[$row->reason]) ? $langs->trans($reasons[$row->reason]) : dol_escape_htmltag((string) $row->reason)).'</td>';
	print '<td class="nowrap">'.dol_print_date($db->jdate($row->expires_at), 'dayhour').'</td>';
	print '<td><details><summary>'.$langs->trans('CDavRestoreAppointment').'</summary>';
	print '<form method="post" action="deleted_appointments.php"><input type="hidden" name="token" value="'.dol_escape_htmltag(newToken()).'">';
	print '<input type="hidden" name="action" value="restore"><input type="hidden" name="entity" value="'.$entity.'">';
	print '<input type="hidden" name="archive_id" value="'.(int) $row->rowid.'">';
	print '<p>'.$langs->trans('CDavConfirmAppointmentRestore', (int) $row->fk_actioncomm).'</p>';
	if ($row->managed_files_excluded) {
		print '<p>'.$langs->trans('CDavRestoreExcludedFiles', (int) $row->managed_files_excluded).'</p>';
	}
	print '<button type="submit" class="button">'.$langs->trans('CDavConfirmRestore').'</button></form></details></td></tr>';
}
if (!$rows && !$readFailed) {
	print '<tr><td colspan="9" class="opacitymedium">'.$langs->trans('NoRecordFound').'</td></tr>';
}
print '</table></div>';
if ($page > 0 || count($rows) > $pageSize) {
	print '<div class="tabsAction">';
	if ($page > 0) print '<a class="butAction" href="?page='.($page - 1).'">'.$langs->trans('Previous').'</a>';
	if (count($rows) > $pageSize) print '<a class="butAction" href="?page='.($page + 1).'">'.$langs->trans('Next').'</a>';
	print '</div>';
}
llxFooter();
$db->close();
