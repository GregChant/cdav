<?php

require_once DOL_DOCUMENT_ROOT.'/core/triggers/dolibarrtriggers.class.php';
require_once dirname(__DIR__, 2).'/class/CDavDeletionAudit.php';

/** Record native Agenda deletions before the business transaction commits. */
class InterfaceCDavDeletionAudit extends DolibarrTriggers
{
	/**
	 * @param DoliDB $db Native connection
	 */
	public function __construct(DoliDB $db)
	{
		parent::__construct($db);
		$this->family = 'agenda';
		$this->description = 'Record Agenda deletions for seven days';
		$this->version = self::VERSIONS['prod'];
	}

	/**
	 * @param string $action Trigger code
	 * @param CommonObject $object Native business object
	 * @param User $user Authenticated actor
	 * @param Translate $langs Native translations
	 * @param Conf $conf Native configuration
	 * @return int Positive for a recorded deletion, zero otherwise
	 */
	public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf)
	{
		if ($action !== 'ACTION_DELETE' || $object->table_element !== 'actioncomm' || !isModEnabled('cdav')) {
			return 0;
		}
		$context = $object->context['cdav_deletion_audit'] ?? array();
		$context['outcome'] = 'delete';
		return (int) (new \Dolibarr\CDav\DeletionAudit($this->db))->record($object, $user, $context);
	}
}
