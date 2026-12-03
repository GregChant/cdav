<?php

namespace Dolibarr\CDav;

require_once __DIR__.'/CDavDeletionAudit.php';

/** Thirty-day, entity-scoped recovery for native appointments deleted through CalDAV. */
class DeletedAppointment
{
	// Dependency order for restoring explicit original primary keys.
	private const ROWS = array(
		'actioncomm' => 'id',
		'actioncomm_extrafields' => 'fk_object',
		'actioncomm_resources' => 'fk_actioncomm',
		'categorie_actioncomm' => 'fk_actioncomm',
		'actioncomm_reminder' => 'fk_actioncomm',
		'links' => 'objectid',
		'actioncomm_cdav' => 'fk_object',
		'cdav_recurrence' => 'fk_actioncomm',
		'cdav_scheduling' => 'fk_actioncomm',
		'cdav_reminder' => 'fk_actioncomm',
		'cdav_attachment' => 'fk_actioncomm',
	);
	private const TABLE = 'cdav_deleted_appointment';

	private $db;
	public $entity;
	public $error = '';

	/**
	 * Work on the same native database connection as the Agenda transaction.
	 * @param \DoliDB $db Native database
	 */
	public function __construct($db)
	{
		global $conf;
		$this->db = $db;
		$this->entity = (int) ($conf->entity ?? 0);
	}

	/**
	 * Capture before removing any dependencies, inside the caller's deletion transaction.
	 * @param \ActionComm $event Locked appointment
	 * @param \User $actor Authenticated account
	 * @param array $context Calendar ID and deletion reason
	 * @return int Newly created archive ID
	 */
	public function capture($event, $actor, array $context = array()): int
	{
		$id = (int) $event->id;
		$entity = (int) $event->entity;
		if ($id <= 0 || $entity <= 0 || empty($this->db->transaction_opened)) {
			throw new \RuntimeException('A locked native appointment and deletion transaction are required.');
		}
		$available = $this->availableTables();
		if (!isset($available[self::TABLE])) {
			throw new \RuntimeException('Reactivate the CDav module to install the appointment recycle bin before deleting this appointment.');
		}
		$rows = array();
		foreach (self::ROWS as $table => $foreignKey) {
			if (!isset($available[$table]) && (str_starts_with($table, 'cdav_') || $table === 'actioncomm_cdav')) {
				$rows[$table] = array();
				continue;
			}
			$where = $foreignKey.' = '.$id;
			if ($table === 'actioncomm') $where .= ' AND entity = '.$entity;
			if ($table === 'links') $where .= " AND objecttype = 'action' AND entity = ".((int) $this->entity);
			$rows[$table] = $this->rows('SELECT * FROM '.MAIN_DB_PREFIX.$table.' WHERE '.$where.' FOR UPDATE');
		}
		if (count($rows['actioncomm']) !== 1) throw new \RuntimeException('Unable to capture the native appointment.');
		$native = $rows['actioncomm'][0];
		$this->encodeSpatialExtras($rows['actioncomm_extrafields']);
		$managed = isset($available['cdav_managed_attachment'])
			? $this->rows('SELECT managed_id FROM '.MAIN_DB_PREFIX.'cdav_managed_attachment WHERE fk_actioncomm = '.$id.' FOR UPDATE') : array();
		$excluded = array_fill_keys(array_column($managed, 'managed_id'), true);
		foreach ($rows['cdav_scheduling'] as &$metadata) {
			$metadata['calendardata'] = $this->withoutFileContents($metadata['calendardata'], $excluded);
		}
		unset($metadata);
		// Public booking receipts survive deletion with their foreign key set to NULL.
		$receipts = isset($available['cdav_booking_request'])
			? $this->rows('SELECT request_hash FROM '.MAIN_DB_PREFIX.'cdav_booking_request WHERE fk_actioncomm = '.$id.' FOR UPDATE') : array();
		$segments = isset($available['cdav_booking_request_event'])
			? $this->rows('SELECT request_hash, segment_no FROM '.MAIN_DB_PREFIX.'cdav_booking_request_event WHERE fk_actioncomm = '.$id.' FOR UPDATE') : array();
		$now = dol_now();
		$archiveId = $this->insertRow(self::TABLE, array(
			'entity' => $entity, 'fk_actioncomm' => $id, 'fk_user_delete' => (int) $actor->id,
			'fk_calendar' => !empty($context['calendar_id']) ? (int) $context['calendar_id'] : null,
			'reason' => in_array($context['reason'] ?? '', array('last_assignment', 'organizer_cancel', 'series_cleanup'), true)
				? $context['reason'] : 'native_delete',
			'http_method' => DeletionAudit::requestMethod(), 'client_agent' => DeletionAudit::clientProduct(),
			'date_deleted' => $this->db->idate($now), 'expires_at' => $this->db->idate($now + 30 * 86400),
			'label' => $native['label'], 'datep' => $native['datep'], 'datep2' => $native['datep2'],
			'managed_files_excluded' => count($excluded),
			'payload' => json_encode(array('version' => 1, 'rows' => $rows, 'receipts' => $receipts, 'segments' => $segments), JSON_THROW_ON_ERROR),
		));
		$this->purgeEntity($entity);
		return $archiveId;
	}

	/**
	 * List only restorable metadata for the currently selected entity.
	 * @param int $entity Selected entity
	 * @param \User $actor Authenticated administrator
	 * @param int $limit Maximum rows
	 * @param int $offset Rows to skip
	 * @return object[] Available archive entries
	 */
	public function listAvailable(int $entity, $actor, int $limit = 51, int $offset = 0): array
	{
		$this->requireAdmin($entity, $actor);
		$sql = 'SELECT b.rowid, b.entity, b.fk_actioncomm, b.fk_calendar, b.fk_user_delete, b.reason, b.http_method, b.client_agent,
				b.date_deleted, b.expires_at, b.label, b.datep, b.datep2, b.managed_files_excluded, actor.login AS actor_login, owner.login AS calendar_login
			FROM '.MAIN_DB_PREFIX.self::TABLE.' b
			LEFT JOIN '.MAIN_DB_PREFIX.'user actor ON actor.rowid = b.fk_user_delete
			LEFT JOIN '.MAIN_DB_PREFIX.'user owner ON owner.rowid = b.fk_calendar
			WHERE b.entity = '.$entity.' AND b.restored_at IS NULL AND b.expires_at > '.$this->nowSql()
			.' ORDER BY b.rowid DESC'.$this->db->plimit(max(1, min(501, $limit)), max(0, $offset));
		return array_map(static function ($row) {
			return (object) $row;
		}, $this->rows($sql));
	}

	/**
	 * Restore original IDs without re-running creation triggers, recurrence expansion or invitation delivery.
	 * @param int $entity Selected entity
	 * @param int $archiveId Archive ID
	 * @param \User $actor Authenticated administrator
	 * @return int Original appointment ID
	 */
	public function restore(int $entity, int $archiveId, $actor): int
	{
		$this->requireAdmin($entity, $actor);
		// DoliDB's nested rollback only decrements its counter. Preserve outer edits when a child insert fails.
		$savepoint = !empty($this->db->transaction_opened) ? 'cdav_restore_'.bin2hex(random_bytes(8)) : '';
		if ($savepoint !== '') {
			$this->query('SAVEPOINT '.$savepoint);
		} elseif (!$this->db->begin()) {
			throw new \RuntimeException('Unable to begin appointment recovery.');
		}
		try {
			$archive = $this->rows('SELECT * FROM '.MAIN_DB_PREFIX.self::TABLE.' WHERE entity = '.$entity.' AND rowid = '.$archiveId
				.' AND expires_at > '.$this->nowSql().' FOR UPDATE');
			if (!$archive) throw new \RuntimeException('This appointment archive is unavailable or expired.');
			$archive = $archive[0];
			$id = (int) $archive['fk_actioncomm'];
			if ($archive['restored_at'] === null) {
				$payload = json_decode($archive['payload'], true, 512, JSON_THROW_ON_ERROR);
				$native = $payload['rows']['actioncomm'][0] ?? array();
				if (($payload['version'] ?? null) !== 1 || (int) ($native['id'] ?? 0) !== $id || (int) ($native['entity'] ?? 0) !== $entity) {
					throw new \RuntimeException('Invalid appointment archive identity.');
				}
				if ($this->rows('SELECT id FROM '.MAIN_DB_PREFIX.'actioncomm WHERE id = '.$id.' FOR UPDATE')) {
					throw new \RuntimeException('An appointment already occupies the archived ID.');
				}
				$this->checkReferences($payload['rows']);
				$this->checkCalendarIdentity($payload['rows'], $id, $entity);
				foreach (self::ROWS as $table => $foreignKey) {
					foreach ($payload['rows'][$table] as $row) {
						if ((int) $row[$foreignKey] !== $id) throw new \RuntimeException('Invalid appointment archive relation.');
						$this->insertRow($table, $row);
					}
				}
				$this->restoreReceipts('cdav_booking_request', $payload['receipts'], $id);
				$this->restoreReceipts('cdav_booking_request_event', $payload['segments'], $id);
				$this->query('UPDATE '.MAIN_DB_PREFIX.self::TABLE.' SET restored_at = '.$this->nowSql().', restored_by = '.((int) $actor->id)
					.", payload = NULL, label = '', datep = NULL, datep2 = NULL WHERE rowid = ".$archiveId.' AND entity = '.$entity);
			} elseif (!$this->rows('SELECT id FROM '.MAIN_DB_PREFIX.'actioncomm WHERE id = '.$id.' AND entity = '.$entity)) {
				throw new \RuntimeException('This archive was already restored and its appointment is no longer present.');
			}
			if ($savepoint !== '') {
				$this->query('RELEASE SAVEPOINT '.$savepoint);
			} elseif (!$this->db->commit()) {
				throw new \RuntimeException('Unable to commit appointment recovery.');
			}
			return $id;
		} catch (\Throwable $error) {
			if ($savepoint !== '') {
				$this->query('ROLLBACK TO SAVEPOINT '.$savepoint);
				$this->query('RELEASE SAVEPOINT '.$savepoint);
			} else {
				$this->db->rollback();
			}
			throw $error;
		}
	}

	/**
	 * Check permission independently of the admin page.
	 * @param int $entity Selected entity
	 * @param \User $actor Authenticated account
	 * @return void
	 */
	private function requireAdmin(int $entity, $actor): void
	{
		global $conf;
		if ($entity < 1 || $entity !== (int) ($conf->entity ?? 0) || empty($actor->id) || empty($actor->admin)
			|| !empty($actor->socid) || !empty($actor->design)) {
			throw new \RuntimeException('Internal administrator access to this entity is required.');
		}
		if (isset($actor->entity) && !in_array((int) $actor->entity, array_map('intval', explode(',', getEntity('user'))), true)) {
			throw new \RuntimeException('The administrator does not belong to this entity.');
		}
	}

	/**
	 * Keep protocol state while removing attachment bytes and links to deleted managed files.
	 * @param string $data Stored iCalendar metadata
	 * @param array $excluded Omitted file identities
	 * @return string Metadata safe to restore
	 */
	private function withoutFileContents(string $data, array &$excluded): string
	{
		$calendar = null;
		try {
			$calendar = \Sabre\VObject\Reader::read($data);
			return $this->stripFiles($calendar, $excluded) ? $calendar->serialize() : $data;
		} catch (\Throwable $error) {
			throw new \RuntimeException('Unable to archive the appointment scheduling metadata.');
		} finally {
			if ($calendar !== null) $calendar->destroy();
		}
	}

	/**
	 * Inspect nested calendar components, including alarms with attachments.
	 * @param \Sabre\VObject\Component $component Calendar or child component
	 * @param array $excluded Omitted file identities
	 * @return bool Whether any archived file property was removed
	 */
	private function stripFiles($component, array &$excluded): bool
	{
		$changed = false;
		foreach ($component->children() as $child) {
			if ($child instanceof \Sabre\VObject\Component) {
				if ($this->stripFiles($child, $excluded)) $changed = true;
				continue;
			}
			$managed = isset($child['MANAGED-ID']) ? (string) $child['MANAGED-ID'] : '';
			if ($managed === '' && $child->name === 'ATTACH' && preg_match('~/attachments/([a-f0-9]{64})(?:[?#].*)?$~iD', (string) $child, $match)) {
				$managed = $match[1];
			}
			if ($managed !== '' || strtoupper((string) ($child['VALUE'] ?? '')) === 'BINARY'
				|| strtoupper((string) ($child['ENCODING'] ?? '')) === 'BASE64'
			) {
				$excluded[$managed !== '' ? $managed : hash('sha256', (string) $child)] = true;
				$component->remove($child);
				$changed = true;
			}
		}
		return $changed;
	}

	/**
	 * Verify linked business objects and assigned people still belong to accessible entities.
	 * @param array $rows Archived native rows grouped by table
	 * @return void
	 */
	private function checkReferences(array $rows): void
	{
		$native = $rows['actioncomm'][0];
		$references = array(
			'societe' => array($native['fk_soc']), 'socpeople' => array($native['fk_contact']),
			'projet' => array($native['fk_project']), 'projet_task' => array($native['fk_task']),
			'user' => array($native['fk_user_action'], $native['fk_user_author'], $native['fk_user_mod']),
			'categorie' => array_column($rows['categorie_actioncomm'], 'fk_categorie'), 'resource' => array(),
		);
		if (in_array($native['elementtype'], array('task', 'project_task'), true)) $references['projet_task'][] = $native['fk_element'];
		if ($native['elementtype'] === 'project') $references['projet'][] = $native['fk_element'];
		foreach ($rows['actioncomm_resources'] as $resource) {
			if (isset($references[$resource['element_type']])) {
				$references[$resource['element_type']][] = $resource['fk_element'];
			}
		}
		$shares = array('societe' => 'societe', 'socpeople' => 'contact', 'projet' => 'project', 'projet_task' => 'project',
			'user' => 'user', 'categorie' => 'category', 'resource' => 'resource');
		foreach ($references as $table => $ids) {
			$ids = array_unique(array_filter(array_map('intval', $ids), static function ($id) {
				return $id > 0;
			}));
			if (!$ids) continue;
			$found = $this->rows('SELECT rowid FROM '.MAIN_DB_PREFIX.$table.' WHERE rowid IN ('.implode(',', $ids).') AND entity IN ('.getEntity($shares[$table]).') FOR UPDATE');
			if (count($found) !== count($ids)) throw new \RuntimeException('An archived appointment relation is unavailable: '.$table.'.');
		}
	}

	/**
	 * A client may have recreated the item using the same iCalendar UID while the original was missing.
	 * @param array $rows Archived native rows grouped by table
	 * @param int $id Original ID
	 * @param int $entity Appointment entity
	 * @return void
	 */
	private function checkCalendarIdentity(array $rows, int $id, int $entity): void
	{
		$names = array();
		$key = getDolGlobalString('CDAV_URI_KEY');
		if ($key !== '') {
			$names[] = $id.'-ev-'.$key;
			$names[] = $id.'-ev-'.$key.'.ics';
		}
		foreach ($rows['actioncomm_cdav'] as $mapping) {
			$names[] = $mapping['sourceuid'];
			$names[] = $mapping['uuidext'];
		}
		$names = array_values(array_unique(array_filter(array_map('strval', $names), 'strlen')));
		if (!$names || !isset($this->availableTables()['actioncomm_cdav'])) return;
		$users = array();
		foreach ($rows['actioncomm_resources'] as $resource) {
			if ($resource['element_type'] === 'user') $users[] = (int) $resource['fk_element'];
		}
		if (!$users) return;
		$placeholders = implode(',', array_fill(0, count($names), '?'));
		$sql = 'SELECT a.id FROM '.MAIN_DB_PREFIX.'actioncomm_cdav m INNER JOIN '.MAIN_DB_PREFIX.'actioncomm a ON a.id = m.fk_object
			INNER JOIN '.MAIN_DB_PREFIX.'actioncomm_resources r ON r.fk_actioncomm = a.id AND r.element_type = \'user\' AND r.fk_element IN ('.implode(',', $users).')
			WHERE a.entity = ? AND (m.sourceuid IN ('.$placeholders.') OR m.uuidext IN ('.$placeholders.')) LIMIT 1 FOR UPDATE';
		$stmt = $this->boundStatement($sql, array_merge(array($entity), $names, $names));
		try {
			if (!$stmt->store_result() || $stmt->num_rows > 0) throw new \RuntimeException('An appointment already uses the archived calendar identity.');
		} finally {
			$stmt->close();
		}
	}

	/**
	 * Relink retained receipts. Expired receipts stay absent and newer allocations take precedence.
	 * @param string $table Booking receipt or segment table
	 * @param array $receipts Archived receipt keys
	 * @param int $id Original appointment ID
	 * @return void
	 */
	private function restoreReceipts(string $table, array $receipts, int $id): void
	{
		foreach ($receipts as $receipt) {
			$sql = 'UPDATE '.MAIN_DB_PREFIX.$table.' SET fk_actioncomm = ? WHERE request_hash = ? AND fk_actioncomm IS NULL';
			$values = array($id, $receipt['request_hash']);
			if ($table === 'cdav_booking_request_event') {
				$sql .= ' AND segment_no = ?';
				$values[] = $receipt['segment_no'];
			}
			$stmt = $this->boundStatement($sql, $values);
			$stmt->close();
		}
	}

	/**
	 * Preserve binary geometries in a JSON snapshot using their database WKB and original SRID.
	 * @param array $extras Native extrafield rows under the appointment lock
	 * @return void
	 */
	private function encodeSpatialExtras(array &$extras): void
	{
		if (!$extras) return;
		$table = MAIN_DB_PREFIX.'actioncomm_extrafields';
		$geometry = $this->rows("SELECT COLUMN_NAME AS name FROM information_schema.columns
			WHERE table_schema = DATABASE() AND table_name = '".$this->db->escape($table)."'
			AND data_type IN ('geometry', 'point', 'linestring', 'polygon', 'multipoint', 'multilinestring', 'multipolygon', 'geometrycollection')");
		if (!$geometry) return;
		$fields = array();
		foreach ($geometry as $field) {
			$column = '`'.str_replace('`', '``', $field['name']).'`';
			$fields[] = 'CONCAT(ST_SRID('.$column."), ':', HEX(ST_AsBinary(".$column.'))) AS '.$column;
		}
		foreach ($extras as &$row) {
			$spatial = $this->rows('SELECT '.implode(', ', $fields).' FROM '.$table.' WHERE rowid = '.((int) $row['rowid']).' FOR UPDATE');
			if (count($spatial) !== 1) throw new \RuntimeException('Unable to archive appointment spatial extrafields.');
			foreach ($spatial[0] as $name => $value) {
				if ($value !== null) {
					list($srid, $wkb) = explode(':', $value, 2);
					$row[$name] = array('wkb' => $wkb, 'srid' => (int) $srid);
				}
			}
		}
		unset($row);
	}

	/**
	 * Insert an archive or original database row with bound parameters.
	 * @param string $table Destination table
	 * @param array $row Native field values
	 * @return int Generated ID, where applicable
	 */
	private function insertRow(string $table, array $row): int
	{
		$columns = array_map(static function ($name) {
			return '`'.str_replace('`', '``', $name).'`';
		}, array_keys($row));
		$parameters = array();
		$values = array();
		foreach ($row as $value) {
			if ($table === 'actioncomm_extrafields' && is_array($value) && isset($value['wkb'], $value['srid'])) {
				$parameters[] = 'ST_GeomFromWKB(UNHEX(?), ?)';
				$values[] = $value['wkb'];
				$values[] = $value['srid'];
			} else {
				$parameters[] = '?';
				$values[] = $value;
			}
		}
		$sql = 'INSERT INTO '.MAIN_DB_PREFIX.$table.' ('.implode(',', $columns).') VALUES ('.implode(',', $parameters).')';
		$stmt = $this->boundStatement($sql, $values);
		try {
			return (int) $stmt->insert_id;
		} finally {
			$stmt->close();
		}
	}

	/**
	 * Bind values so appointment contents do not appear in SQL debug logs or exceptions.
	 * @param string $sql Statement using positional placeholders
	 * @param array $values Values to bind
	 * @return \mysqli_stmt Executed statement, owned by caller
	 */
	private function boundStatement(string $sql, array $values)
	{
		global $dolibarr_main_db_readonly;
		if (!empty($dolibarr_main_db_readonly)) throw new \RuntimeException('The database is read-only.');
		$stmt = null;
		try {
			$stmt = $this->db->prepare($sql);
			if (!$stmt || !$stmt->bind_param(str_repeat('s', count($values)), ...$values) || !$stmt->execute()) {
				throw new \RuntimeException();
			}
			return $stmt;
		} catch (\Throwable $error) {
			if ($stmt) $stmt->close();
			throw new \RuntimeException('Unable to store or verify the appointment archive. Check schema, dependencies and conflicting IDs.');
		}
	}

	/**
	 * Read rows through the native database adapter.
	 * @param string $sql Read query
	 * @return array[] Database rows
	 */
	private function rows(string $sql): array
	{
		$result = $this->query($sql);
		$rows = array();
		while ($row = $this->db->fetch_object($result)) $rows[] = (array) $row;
		$this->db->free($result);
		return $rows;
	}

	/**
	 * Check optional CDav tables without silently overlooking a failed read.
	 * @return array<string,bool> Installed tables used for capture
	 */
	private function availableTables(): array
	{
		$tables = array_merge(array_keys(self::ROWS), array(self::TABLE, 'cdav_managed_attachment', 'cdav_booking_request', 'cdav_booking_request_event'));
		$names = array_map(function ($table) {
			return "'".$this->db->escape(MAIN_DB_PREFIX.$table)."'";
		}, $tables);
		$found = $this->rows('SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('.implode(',', $names).')');
		$available = array();
		foreach ($found as $row) $available[substr($row['name'], strlen(MAIN_DB_PREFIX))] = true;
		return $available;
	}

	/**
	 * Run a value-free or numeric-ID query through Dolibarr.
	 * @param string $sql Native query
	 * @return mixed Database result
	 */
	private function query(string $sql)
	{
		$result = $this->db->query($sql);
		if (!$result) throw new \RuntimeException('Unable to access appointment recovery data.');
		return $result;
	}

	/**
	 * Use the same server time conversion for storage and retention comparisons.
	 * @return string Quoted current SQL datetime
	 */
	private function nowSql(): string
	{
		return "'".$this->db->idate(dol_now())."'";
	}

	/**
	 * Scheduled purge for the job's entity, including receipts for restored items.
	 * @return int Zero on success, negative on failure
	 */
	public function purgeExpired(): int
	{
		try {
			$this->purgeEntity((int) $this->entity);
			return 0;
		} catch (\Throwable $error) {
			$this->error = 'Unable to purge the appointment recycle bin.';
			return -1;
		}
	}

	/**
	 * Purge by key to avoid locking an empty date range during concurrent deletions.
	 * @param int $entity Appointment or scheduled job entity
	 * @return void
	 */
	private function purgeEntity(int $entity): void
	{
		$lastId = 0;
		do {
			$ids = array_column($this->rows('SELECT rowid FROM '.MAIN_DB_PREFIX.self::TABLE.' WHERE entity = '.$entity
				.' AND expires_at <= '.$this->nowSql().' AND rowid > '.$lastId.' ORDER BY rowid LIMIT 500'), 'rowid');
			if ($ids) {
				$lastId = (int) end($ids);
				$this->query('DELETE FROM '.MAIN_DB_PREFIX.self::TABLE.' WHERE entity = '.$entity
					.' AND rowid IN ('.implode(',', array_map('intval', $ids)).') AND expires_at <= '.$this->nowSql());
			}
		} while (count($ids) === 500);
	}
}
