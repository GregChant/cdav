<?php

use Dolibarr\CDav\BookingAvailability;

/** Public appointment profiles and administrator-only team settings. */
define('CSRFCHECK_WITH_TOKEN', 1);

// Use the web path as well as the module path: custom modules may be symlinks.
$res = 0;
$bookingMainCandidates = array();
foreach (array('CONTEXT_DOCUMENT_ROOT', 'DOCUMENT_ROOT') as $bookingRootName) {
	if (!empty($_SERVER[$bookingRootName])) {
		$bookingMainCandidates[] = rtrim((string) $_SERVER[$bookingRootName], '/').'/main.inc.php';
	}
}
for ($bookingDepth = 2; $bookingDepth <= 5; $bookingDepth++) {
	if (!empty($_SERVER['SCRIPT_FILENAME'])) {
		$bookingMainCandidates[] = dirname((string) $_SERVER['SCRIPT_FILENAME'], $bookingDepth).'/main.inc.php';
	}
	$bookingMainCandidates[] = dirname(__DIR__, $bookingDepth - 1).'/main.inc.php';
}
foreach (array_unique($bookingMainCandidates) as $bookingMainPath) {
	if (!$res && is_file($bookingMainPath)) {
		$res = include $bookingMainPath;
	}
}
if (!$res) {
	http_response_code(500);
	exit('Unable to load Dolibarr');
}

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formprojet.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
require_once dirname(__DIR__).'/class/CDavBookingService.php';

$langs->loadLangs(array('admin', 'agenda', 'companies', 'projects', 'cdav@cdav'));
if (!isModEnabled('cdav') || !isModEnabled('agenda')) {
	http_response_code(403);
	accessforbidden();
}
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');

$form = new Form($db);
$bookingService = new \Dolibarr\CDav\BookingService($db, (int) $conf->entity);
$bookingIds = array('owner_id' => (int) $user->id, 'profile_id' => null);
foreach ($bookingIds as $bookingIdField => $bookingIdDefault) {
	if (!GETPOSTISSET($bookingIdField)) continue;
	$bookingRawId = GETPOST($bookingIdField, 'none');
	if (!is_string($bookingRawId) || !preg_match('/^(?:0|[1-9][0-9]{0,9})$/D', $bookingRawId)
		|| (int) $bookingRawId > 2147483647 || ($bookingIdField === 'owner_id' && $bookingRawId === '0')) {
		http_response_code(400);
		accessforbidden($langs->trans('CDavBookingInvalid'));
	}
	$bookingIds[$bookingIdField] = (int) $bookingRawId;
}
$bookingOwnerId = $bookingIds['owner_id'];
$bookingProfileId = $bookingIds['profile_id'];
$action = GETPOST('action', 'aZ09');
if (!\Dolibarr\CDav\BookingService::canManageProfiles($user, $bookingOwnerId) || ($action === 'save_global' && !$user->admin)) {
	http_response_code(403);
	accessforbidden();
}
if ($action === 'save_profile' && GETPOSTINT('refresh_projects') === 1) $action = 'refresh_profile';
$bookingGlobalEnabled = getDolGlobalInt('CDAV_BOOKING_ENABLED');
$bookingMaxMonths = $bookingService->maxHorizonMonths();
$bookingMaxDays = BookingAvailability::horizonMaxDays($bookingMaxMonths);
$bookingPostedConfig = null;
$bookingPostedMetadata = null;
$bookingPostedNotice = null;
$bookingSaveErrorKey = '';
$bookingConfirmDelete = GETPOSTINT('confirm_delete', 1) === 1 && $bookingProfileId > 0;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
	try {
		if ($action === 'save_global') {
			$bookingGlobalSettings = array('CDAV_BOOKING_ENABLED' => GETPOSTINT('CDAV_BOOKING_ENABLED') === 1 ? '1' : '0');
			// An activation form opened before the upgrade has no horizon setting.
			if (array_key_exists('CDAV_BOOKING_MAX_HORIZON_MONTHS', $_POST)) {
				$months = $_POST['CDAV_BOOKING_MAX_HORIZON_MONTHS'];
				if (!is_string($months) || !preg_match('/^[1-9][0-9]?$/D', $months) || (int) $months > BookingAvailability::MAX_HORIZON_MONTHS) {
					throw new \Dolibarr\CDav\BookingException('CDavBookingGlobalHorizonInvalid', 422);
				}
				$bookingGlobalSettings['CDAV_BOOKING_MAX_HORIZON_MONTHS'] = $months;
			}
			if (!$db->begin()) throw new RuntimeException('Unable to start booking settings transaction');
			try {
				foreach ($bookingGlobalSettings as $setting => $value) {
					if (dolibarr_set_const($db, $setting, $value, 'chaine', 0, '', $conf->entity) <= 0) {
						throw new RuntimeException('Unable to save booking settings');
					}
				}
				if (!$db->commit()) throw new RuntimeException('Unable to commit booking settings');
			} catch (Throwable $settingsError) {
				$db->rollback();
				// dolibarr_set_const updates the in-memory configuration before the outer commit.
				$conf->global->CDAV_BOOKING_ENABLED = $bookingGlobalEnabled;
				$conf->global->CDAV_BOOKING_MAX_HORIZON_MONTHS = $bookingMaxMonths;
				throw $settingsError;
			}
			setEventMessages($langs->trans('CDavBookingSaved'), null, 'mesgs');
		} elseif ($action === 'save_profile' || $action === 'refresh_profile') {
			$bookingPostedNotice = array('value' => GETPOST('notice', 'none'),
				'unit' => GETPOSTISSET('notice_unit') ? GETPOST('notice_unit', 'none') : 'minutes');
			$bookingPostedMetadata = array();
			$bookingPostedMetadata['clear_project_link'] = GETPOSTINT('clear_project_link') === 1;
			if (array_key_exists('profile_label', $_POST)) $bookingPostedMetadata['label'] = $_POST['profile_label'];
			foreach (array('thirdparty_id', 'project_id') as $bookingMetadataField) {
				if (!GETPOSTISSET($bookingMetadataField)) continue;
				$bookingRawLink = GETPOST($bookingMetadataField, 'none');
				// Native optional selectors use -1 or 0 for their empty choice.
				if ($bookingRawLink === '-1' || $bookingRawLink === '') $bookingRawLink = '0';
				if (!is_string($bookingRawLink) || !preg_match('/^(?:0|[1-9][0-9]{0,9})$/D', $bookingRawLink)
					|| (int) $bookingRawLink > 2147483647) throw new InvalidArgumentException('Invalid booking business link');
				$bookingPostedMetadata[$bookingMetadataField] = (int) $bookingRawLink;
			}
			$bookingPostedConfig = array('whole_day' => GETPOSTINT('whole_day') === 1, 'automatic_spacing' => GETPOSTINT('automatic_spacing') === 1,
				'timezone' => GETPOST('timezone', 'alphanohtml'),
				'horizon_unit' => GETPOSTISSET('horizon_unit') ? GETPOST('horizon_unit', 'aZ09') : 'days', 'weekly' => array());
			foreach (array('valid_from', 'valid_until') as $bookingValidityField) {
				if (array_key_exists($bookingValidityField, $_POST)) $bookingPostedConfig[$bookingValidityField] = $_POST[$bookingValidityField];
			}
			foreach (array('allow_contiguous', 'allow_split') as $bookingPermission) {
				$bookingPostedConfig[$bookingPermission] = GETPOSTINT($bookingPermission) === 1;
			}
			foreach (array('duration', 'step', 'buffer_before', 'buffer_after', 'horizon') as $bookingSetting) {
				$bookingValue = GETPOST($bookingSetting, 'alphanohtml');
				$bookingPostedConfig[$bookingSetting] = is_string($bookingValue) ? $bookingValue : '';
			}
			if ($bookingPostedConfig['whole_day']) {
				// The whole-day editor hides fixed-length settings. Keep them for a later switch back.
				$previousConfig = $bookingProfileId === 0 ? null : ($bookingService->profileForOwner($bookingOwnerId, $bookingProfileId)['config'] ?? null);
				$fixedConfig = $previousConfig ?? \Dolibarr\CDav\BookingAvailability::validateConfig(array('automatic_spacing' => true));
				foreach (array('automatic_spacing', 'duration', 'step', 'buffer_before', 'buffer_after', 'allow_contiguous', 'allow_split') as $field) {
					$bookingPostedConfig[$field] = $fixedConfig[$field] ?? false;
				}
			}
			// Forms from earlier versions expressed open days through non-empty hours.
			$openDays = null;
			if (isset($_POST['weekly_days_present'])) {
				$openDays = $_POST['open_days'] ?? array();
				if (!is_array($openDays) || count($openDays) > 7) throw new InvalidArgumentException('Invalid booking weekly hours');
				foreach ($openDays as $day) {
					if (!is_string($day) || !preg_match('/^[1-7]$/D', $day)) throw new InvalidArgumentException('Invalid booking weekly hours');
				}
			}
			for ($bookingDay = 1; $bookingDay <= 7; $bookingDay++) {
				$bookingPostedConfig['weekly'][$bookingDay] = array();
				if ($openDays !== null && !in_array((string) $bookingDay, $openDays, true)) continue;
				for ($bookingRange = 0; $bookingRange < 4; $bookingRange++) {
					$bookingStart = trim(GETPOST('weekly_'.$bookingDay.'_'.$bookingRange.'_start', 'alphanohtml'));
					$bookingEnd = trim(GETPOST('weekly_'.$bookingDay.'_'.$bookingRange.'_end', 'alphanohtml'));
					if ($bookingStart !== '' || $bookingEnd !== '') {
						$bookingPostedConfig['weekly'][$bookingDay][] = array($bookingStart, $bookingEnd === '00:00' ? '24:00' : $bookingEnd);
					}
				}
				if ($openDays !== null && !$bookingPostedConfig['weekly'][$bookingDay]) {
					$bookingPostedConfig['weekly'][$bookingDay][] = array('', '');
				}
			}
			try {
				$bookingPostedConfig['notice'] = \Dolibarr\CDav\BookingAvailability::noticeMinutes($bookingPostedNotice['value'], $bookingPostedNotice['unit']);
				if ($bookingPostedNotice['unit'] === 'days') $bookingPostedConfig['notice_unit'] = 'days';
			} catch (InvalidArgumentException $bookingNoticeException) {
				// Refreshing optional projects must accept an unfinished form.
				if ($action !== 'refresh_profile') throw $bookingNoticeException;
			}
			if ($action === 'save_profile') {
				$bookingSavedProfile = $bookingService->saveProfile($bookingOwnerId, $bookingPostedConfig,
					GETPOSTINT('profile_enabled') === 1, $bookingProfileId, $bookingPostedMetadata);
				$bookingProfileId = $bookingSavedProfile['id'];
				setEventMessages($langs->trans('CDavBookingSaved'), null, 'mesgs');
			}
		} elseif ($action === 'rotate_token') {
			$bookingService->rotateToken($bookingOwnerId, $bookingProfileId);
			setEventMessages($langs->trans('CDavBookingLinkCreated'), null, 'mesgs');
		} elseif ($action === 'reattach_token') {
			$bookingExistingLink = $_POST['existing_link'] ?? null;
			if (!is_string($bookingExistingLink) || strlen($bookingExistingLink) > 2048) {
				throw new \Dolibarr\CDav\BookingException('CDavBookingLinkMismatch', 422);
			}
			$bookingExistingLink = trim($bookingExistingLink);
			$bookingLinkParts = parse_url($bookingExistingLink);
			// Extract the key locally and render links from Dolibarr's configured URL.
			if (!filter_var($bookingExistingLink, FILTER_VALIDATE_URL)
				|| !in_array(strtolower($bookingLinkParts['scheme'] ?? ''), array('http', 'https'), true)
				|| isset($bookingLinkParts['user']) || isset($bookingLinkParts['pass']) || isset($bookingLinkParts['fragment'])
				|| !str_ends_with($bookingLinkParts['path'] ?? '', '/cdav/public/booking.php')
				|| preg_match_all('/(?:^|&)key=([^&]*)/', $bookingLinkParts['query'] ?? '', $bookingLinkMatches) !== 1) {
				throw new \Dolibarr\CDav\BookingException('CDavBookingLinkMismatch', 422);
			}
			$bookingService->reattachToken($bookingOwnerId, $bookingProfileId, $bookingLinkMatches[1][0]);
			setEventMessages($langs->trans('CDavBookingLinkAttached'), null, 'mesgs');
		} elseif ($action === 'disable_profile') {
			$bookingService->disableProfile($bookingOwnerId, $bookingProfileId);
			setEventMessages($langs->trans('CDavBookingRevoked'), null, 'mesgs');
		} elseif ($action === 'confirm_delete_profile') {
			if (GETPOST('confirm', 'alpha', 2) === 'yes') {
				$bookingService->deleteProfile($bookingOwnerId, (int) $bookingProfileId);
				$bookingProfileId = null;
				setEventMessages($langs->trans('CDavBookingDeleted'), null, 'mesgs');
			}
		} else {
			throw new InvalidArgumentException('Unsupported booking administration action');
		}
		// Reload the selected calendar without replaying a create or link replacement.
		if ($action !== 'refresh_profile') {
			$bookingQuery = http_build_query(array('owner_id' => $bookingOwnerId, 'profile_id' => $bookingProfileId));
			header('Location: '.dol_buildpath('/cdav/admin/booking.php', 1).'?'.$bookingQuery, true, 303);
			exit;
		}
	} catch (Throwable $bookingException) {
		dol_syslog('CDav booking administration: '.get_class($bookingException), LOG_ERR);
		$bookingSaveErrorKey = $bookingException instanceof \Dolibarr\CDav\BookingException
			&& in_array($bookingException->getMessage(), array('CDavBookingProjectNotOpen', 'CDavBookingProjectClearRequired',
				'CDavBookingLinkMismatch', 'CDavBookingLinkUnreadable', 'CDavBookingGlobalHorizonInvalid'), true)
			? $bookingException->getMessage() : 'CDavBookingSaveError';
		if ($action === 'save_profile' && $bookingException instanceof InvalidArgumentException) {
			$bookingFieldErrors = array(
				'Invalid booking horizon' => 'CDavBookingHorizonHelp',
				'Invalid booking horizon unit' => 'CDavBookingHorizonHelp',
				'Invalid booking step' => 'CDavBookingStepInvalid',
				'Invalid booking buffer_before' => 'CDavBookingBreakInvalid',
				'Invalid booking buffer_after' => 'CDavBookingBreakInvalid',
				'Invalid booking validity date' => 'CDavBookingDatesInvalid',
				'Reversed booking validity dates' => 'CDavBookingDatesInvalid',
				'Invalid booking local time' => 'CDavBookingHoursInvalid',
				'Invalid booking time range' => 'CDavBookingHoursInvalid',
				'Booking working hours overlap' => 'CDavBookingHoursOverlapError',
			);
			$bookingSaveErrorKey = $bookingFieldErrors[$bookingException->getMessage()] ?? $bookingSaveErrorKey;
			if ($bookingException === ($bookingNoticeException ?? null)) $bookingSaveErrorKey = 'CDavBookingNoticeHelp';
		}
		$bookingErrorArgs = array('CDavBookingHorizonHelp' => array($bookingMaxDays, $bookingMaxMonths),
			'CDavBookingGlobalHorizonInvalid' => array(BookingAvailability::MAX_HORIZON_MONTHS));
		setEventMessages($langs->trans($bookingSaveErrorKey, ...($bookingErrorArgs[$bookingSaveErrorKey] ?? array())), null, 'errors');
	}
}

$bookingProfile = null;
$bookingProfiles = array();
$bookingProfileLoadFailed = false;
try {
	$bookingProfiles = $bookingService->profilesForOwner($bookingOwnerId);
	if ($bookingProfileId !== 0) $bookingProfile = $bookingService->profileForOwner($bookingOwnerId, $bookingProfileId);
	if ($bookingProfileId !== null && $bookingProfileId > 0 && !$bookingProfile) {
		throw new \Dolibarr\CDav\BookingException('CDavBookingNotFound', 404);
	}
	$bookingProfileId = (int) ($bookingProfile['id'] ?? 0);
} catch (Throwable $bookingException) {
	$bookingProfileLoadFailed = true;
	http_response_code($bookingException instanceof \Dolibarr\CDav\BookingException ? $bookingException->getCode() : 503);
	dol_syslog('CDav booking configuration read: '.get_class($bookingException), LOG_ERR);
	setEventMessages($langs->trans('CDavBookingUnavailable'), null, 'errors');
}
$bookingHasPublication = !empty($bookingProfile['token_hash']);
$bookingPublicationKey = null;
$bookingLinkUnreadable = false;
if ($bookingHasPublication) {
	try {
		$bookingPublicationKey = $bookingService->publicationKeyForOwner($bookingOwnerId, $bookingProfileId);
	} catch (Throwable $bookingException) {
		$bookingLinkUnreadable = true;
		dol_syslog('CDav booking publication read: '.get_class($bookingException), LOG_ERR);
	}
}
$bookingConfig = $bookingPostedConfig ?? ($bookingProfile['config'] ?? null);
$bookingTimezoneNames = DateTimeZone::listIdentifiers();
$bookingTimezoneOptions = array_combine($bookingTimezoneNames, $bookingTimezoneNames);
if ($bookingConfig === null) {
	$bookingTimezone = $_SESSION['dol_tz_string'] ?? '';
	if (!isset($bookingTimezoneOptions[$bookingTimezone])) $bookingTimezone = getDolGlobalString('MAIN_DOLIBARR_USER_TIMEZONE');
	if (!isset($bookingTimezoneOptions[$bookingTimezone])) $bookingTimezone = date_default_timezone_get();
	$bookingConfig = BookingAvailability::validateConfig(array('timezone' => $bookingTimezone, 'notice_unit' => 'days', 'automatic_spacing' => true), $bookingMaxMonths);
}
// A previously saved time zone can be a valid IANA alias outside the standard list.
if (!empty($bookingConfig['timezone']) && in_array($bookingConfig['timezone'], DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
	$bookingTimezoneOptions[$bookingConfig['timezone']] = $bookingConfig['timezone'];
}
$bookingDays = array(1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday');
$bookingMetadata = array_replace(array('label' => $bookingProfile['label'] ?? '',
	'thirdparty_id' => $bookingProfile['thirdparty_id'] ?? 0, 'project_id' => $bookingProfile['project_id'] ?? 0), $bookingPostedMetadata ?? array());
if (!is_string($bookingMetadata['label'])) $bookingMetadata['label'] = '';
if ($bookingMetadata['label'] === '' && $bookingProfile && $bookingPostedMetadata === null) $bookingMetadata['label'] = $langs->transnoentitiesnoconv('CDavBookingDefaultProfile');
$bookingProfileEnabled = $bookingPostedConfig !== null ? GETPOSTINT('profile_enabled') : (int) ($bookingProfile['enabled'] ?? true);
$bookingThirdparty = new Societe($db);
$bookingCanReadCompanies = isModEnabled('societe') && ($user->admin || $user->hasRight('societe', 'lire'));
$bookingCanReadProjects = isModEnabled('project') && ($user->admin || $user->hasRight('projet', 'lire') || $user->hasRight('projet', 'all', 'lire'));
$bookingThirdpartyId = (int) $bookingMetadata['thirdparty_id'];
if ($bookingThirdpartyId > 0 && (!$bookingCanReadCompanies || $bookingThirdparty->fetch($bookingThirdpartyId) <= 0
	|| (int) $bookingThirdparty->entity !== (int) $conf->entity
	|| (!$user->admin && !checkUserAccessToObject($user, array('societe'), $bookingThirdparty, 'societe')))) {
	$bookingThirdpartyId = 0;
}
$bookingProjectId = $bookingThirdpartyId > 0 ? (int) $bookingMetadata['project_id'] : 0;
if ($action === 'refresh_profile') $bookingProjectId = 0;
$bookingCurrentProjectUnavailable = false;
if (!empty($bookingProfile['project_id']) && $bookingCanReadProjects) {
	$bookingCurrentProject = new Project($db);
	if ($bookingCurrentProject->fetch((int) $bookingProfile['project_id']) > 0 && (int) $bookingCurrentProject->entity === (int) $conf->entity) {
		$bookingCurrentProjectUnavailable = (int) $bookingCurrentProject->status !== Project::STATUS_VALIDATED
			&& ($user->admin || $bookingCurrentProject->restrictedProjectArea($user, 'read') > 0);
	} else {
		$bookingCurrentProjectUnavailable = (bool) $user->admin;
	}
	if ($bookingCurrentProjectUnavailable && $bookingProjectId === (int) $bookingProfile['project_id']) $bookingProjectId = 0;
}

$bookingLengthLabel = static function (int $minutes) use ($langs): string {
	if ($minutes < 60) return $langs->transnoentitiesnoconv('CDavBookingMinutePreset', $minutes);
	$hours = intdiv($minutes, 60);
	return $minutes % 60 ? $langs->transnoentitiesnoconv('CDavBookingHourMinutesPreset', $hours, $minutes % 60)
		: $langs->transnoentitiesnoconv('CDavBookingHourPreset', $hours);
};
$bookingHoursFeedback = '';
try {
	if ($bookingSaveErrorKey === '' && !\Dolibarr\CDav\BookingAvailability::hasWeeklySlot($bookingConfig)) {
		$bookingHoursFeedback = array_filter($bookingConfig['weekly'])
			? $langs->transnoentitiesnoconv('CDavBookingWeeklyTooShort', $bookingLengthLabel(\Dolibarr\CDav\BookingAvailability::minimumWeeklyRangeMinutes($bookingConfig)))
			: $langs->transnoentitiesnoconv('CDavBookingHoursWeekClosed');
	}
} catch (InvalidArgumentException $bookingException) {
	// Project refreshes allow a partially completed profile.
}

$bookingText = static function (string $key, ...$args) use ($langs): string {
	return dol_escape_htmltag($langs->transnoentitiesnoconv($key, ...$args));
};
$bookingPage = dol_buildpath('/cdav/admin/booking.php', 1);
// Browsers may still have the old script that enforced a fixed six-month limit.
$bookingAdminScript = '/cdav/js/booking_admin.js?v='.substr(hash_file('sha256', dirname(__DIR__).'/js/booking_admin.js'), 0, 16);
llxHeader('', $langs->trans('CDavBooking'), '', '', 0, 0,
	array($bookingAdminScript, '/cdav/js/booking_admin_hours.js', '/cdav/js/booking_admin_timing.js'),
	array('/cdav/css/booking_admin.css', '/cdav/css/booking_admin_hours.css'));
print load_fiche_titre($langs->trans('CDavBooking'), '', 'calendar');
require dirname(__DIR__).'/tpl/booking_admin.tpl.php';
llxFooter();
$db->close();
