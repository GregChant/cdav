<?php

namespace Dolibarr\CDav;

/** Short-lived evidence for native appointment deletions and CalDAV removals. */
class DeletionAudit
{
	private $db;

	/** The Dolibarr cron runner sets the job's entity and reads errors on failure. */
	public $entity;
	public $error = '';
	public $errors = array();

	/**
	 * Use the same connection as the appointment change.
	 *
	 * @param \DoliDB $db Native database connection
	 */
	public function __construct($db)
	{
		global $conf;
		$this->db = $db;
		$this->entity = max(1, (int) ($conf->entity ?? 1));
	}

	/**
	 * Use the caller's business transaction, so a rollback also discards the evidence.
	 * When an upgrade is pending, keep a diagnostic in syslog without rejecting the edit.
	 *
	 * @param \ActionComm $event Appointment affected
	 * @param \User $actor Authenticated account
	 * @param array $context CalDAV removal reason, outcome and calendar
	 * @return bool Whether the audit insert succeeded
	 */
	public function record($event, $actor, array $context = array()): bool
	{
		$method = (string) ($_SERVER['REQUEST_METHOD'] ?? '');
		$source = ($context['source'] ?? '') === 'caldav' ? 'caldav' : 'dolibarr';
		if ($source === 'dolibarr' && $method === '' && PHP_SAPI === 'cli') $source = 'cli';
		$reasons = array('last_assignment', 'organizer_cancel', 'series_cleanup', 'native_delete', 'shared_detach');
		$reason = in_array($context['reason'] ?? '', $reasons, true) ? $context['reason'] : 'native_delete';
		$entity = (int) ($event->entity ?? 0);
		if ($entity < 1) $entity = $this->entity;
		$calendarId = (int) ($context['calendar_id'] ?? 0);
		$fields = array(
			'entity' => $entity,
			'action_id' => (int) $event->id,
			'actor_id' => (int) ($actor->id ?? 0),
			'calendar_id' => $calendarId > 0 ? $calendarId : null,
			'source' => $source,
			'reason' => $reason,
			'outcome' => ($context['outcome'] ?? 'delete') === 'detach' ? 'detach' : 'delete',
			'http_method' => self::requestMethod(),
			'client_agent' => self::clientProduct(),
			'entrypoint' => $this->entrypoint(),
		);
		try {
			$values = array("'".$this->db->idate(dol_now())."'");
			foreach ($fields as $value) {
				$values[] = $value === null ? 'NULL' : "'".$this->db->escape((string) $value)."'";
			}
			$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'cdav_delete_audit (datec, '.implode(', ', array_keys($fields))
				.') VALUES ('.implode(', ', $values).')';
			if (!$this->db->query($sql)) throw new \RuntimeException('Audit insert failed');
		} catch (\Throwable $error) {
			dol_syslog('[CDav] Deletion audit unavailable; transaction outcome unconfirmed '.json_encode($fields), LOG_ERR);
			return false;
		}
		$this->purgeEntity($entity);
		return true;
	}

	/**
	 * Read the client software and version, excluding free-form device details.
	 *
	 * @return string Declared client product
	 */
	public static function clientProduct(): string
	{
		$agent = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
		return preg_match('~^([a-z][a-z0-9_.+-]{0,63}(?:/[0-9][a-z0-9_.+-]{0,47})?)(?=[\s(]|$)~i', $agent, $match)
			? $match[1] : '';
	}

	/**
	 * @return string HTTP method supplied by the web server, or empty for CLI
	 */
	public static function requestMethod(): string
	{
		$method = (string) ($_SERVER['REQUEST_METHOD'] ?? '');
		return preg_match('/^[A-Z]{1,16}$/D', $method) ? $method : '';
	}

	/**
	 * Identify the executing script without retaining the URL, query or DAV object URI.
	 *
	 * @return string Short PHP script path
	 */
	private function entrypoint(): string
	{
		$script = explode('?', (string) ($_SERVER['SCRIPT_NAME'] ?? ''), 2)[0];
		if (preg_match('~(?:^|/)((?:(?:cdav|comm/action|public/cron|scripts/cron|cron|api)/)?[a-z0-9_-]{1,96}\.php)(?=/|$)~i', $script, $match)) {
			return $match[1];
		}
		return '';
	}

	/**
	 * Purge the scheduled job's entity.
	 *
	 * @return int Zero on success, negative on error
	 */
	public function purgeExpired(): int
	{
		require_once __DIR__.'/CDavDeletedAppointment.php';
		$archive = new DeletedAppointment($this->db);
		$archive->entity = $this->entity;
		$logResult = $this->purgeEntity((int) $this->entity);
		$archiveResult = $archive->purgeExpired();
		if ($archiveResult < 0) $this->error = $archive->error;
		return min($logResult, $archiveResult);
	}

	/**
	 * Remove expired evidence in primary-key order without locking fresh audit entries.
	 *
	 * @param int $entity Appointment or job entity
	 * @return int Zero on success, negative on error
	 */
	private function purgeEntity(int $entity): int
	{
		try {
			$table = MAIN_DB_PREFIX.'cdav_delete_audit';
			$cutoff = $this->db->idate(dol_now() - 7 * 86400);
			$lastId = 0;
			do {
				// Select expired keys first. A range DELETE on an empty range could
				// take gap locks that block another appointment deletion's INSERT.
				$rows = $this->db->query('SELECT rowid FROM '.$table.' WHERE entity = '.$entity
					." AND datec < '".$cutoff."' AND rowid > ".$lastId.' ORDER BY rowid LIMIT 500');
				if (!$rows) throw new \RuntimeException('Audit retention lookup failed');
				$ids = array();
				while ($row = $this->db->fetch_object($rows)) $ids[] = (int) $row->rowid;
				if (!$ids) break;
				$lastId = end($ids);
				if (!$this->db->query('DELETE FROM '.$table.' WHERE rowid IN ('.implode(',', $ids).')')) {
					throw new \RuntimeException('Audit retention delete failed');
				}
			} while (count($ids) === 500);
		} catch (\Throwable $error) {
			$this->error = 'Unable to purge the expired CDav deletion audit for entity '.$entity;
			dol_syslog($this->error, LOG_ERR);
			return -1;
		}
		return 0;
	}
}
