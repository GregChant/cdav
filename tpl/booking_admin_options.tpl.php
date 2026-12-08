<?php

/** Optional settings in the calendar form. Collapsed controls still submit their values. */
if (!defined('DOL_DOCUMENT_ROOT')) exit;

$bookingNoticeUnit = ($bookingPostedNotice['unit'] ?? $bookingConfig['notice_unit'] ?? 'minutes') === 'days' ? 'days' : 'minutes';
$bookingNoticeValue = $bookingPostedNotice['value'] ?? ($bookingConfig['notice'] ?? '');
if ($bookingPostedNotice === null && $bookingNoticeUnit === 'days') {
	$bookingNoticeValue = rtrim(rtrim(number_format($bookingConfig['notice'] / 1440, 10, '.', ''), '0'), '.');
}
$bookingRuleError = in_array($bookingSaveErrorKey, array('CDavBookingHorizonHelp', 'CDavBookingDatesInvalid', 'CDavBookingNoticeHelp'), true);
$savedHorizon = $bookingProfile['config']['horizon'] ?? 0;
$savedHorizonUnit = $bookingProfile['config']['horizon_unit'] ?? 'days';
$savedHorizonOverLimit = $savedHorizon > ($savedHorizonUnit === 'months' ? $bookingMaxMonths : $bookingMaxDays);
$bookingBusinessOpen = $action === 'refresh_profile' || $bookingCurrentProjectUnavailable
	|| in_array($bookingSaveErrorKey, array('CDavBookingProjectNotOpen', 'CDavBookingProjectClearRequired'), true);
?>
<div class="booking-card booking-options">
	<details class="booking-disclosure" id="booking-rules" <?php echo $bookingRuleError && !$bookingBusinessOpen ? 'open' : '' ?>>
		<summary><?php echo $bookingText('CDavBookingRules') ?><small><?php echo $bookingText('CDavBookingRulesHint') ?></small></summary>
		<div class="booking-fields">
			<div class="booking-field">
				<label for="notice"><?php echo $bookingText('CDavBookingNotice') ?></label>
				<div class="booking-input-unit">
					<input type="number" required name="notice" id="notice" min="0" max="43200" step="any"
						value="<?php echo dol_escape_htmltag(is_scalar($bookingNoticeValue) ? (string) $bookingNoticeValue : '') ?>">
					<select name="notice_unit" id="notice_unit" aria-label="<?php echo $bookingText('CDavBookingNoticeUnit') ?>">
						<option value="minutes" <?php echo $bookingNoticeUnit === 'minutes' ? 'selected' : '' ?>><?php echo $bookingText('CDavBookingMinutes') ?></option>
						<option value="days" <?php echo $bookingNoticeUnit === 'days' ? 'selected' : '' ?>><?php echo $bookingText('CDavBookingDays') ?></option>
					</select>
				</div>
			</div>
			<div class="booking-field">
				<label for="horizon"><?php echo $bookingText('CDavBookingHorizon') ?></label>
				<div class="booking-input-unit">
					<input type="number" required name="horizon" id="horizon" min="1" max="<?php echo max($bookingMaxDays, $savedHorizon) ?>"
						data-max-days="<?php echo $bookingMaxDays ?>" data-max-months="<?php echo $bookingMaxMonths ?>"
						<?php if ($savedHorizonOverLimit) { ?>data-saved-value="<?php echo $savedHorizon ?>" data-saved-unit="<?php echo $savedHorizonUnit ?>"<?php } ?>
						value="<?php echo dol_escape_htmltag((string) $bookingConfig['horizon']) ?>" aria-describedby="booking-horizon-help">
					<select name="horizon_unit" id="horizon_unit" aria-label="<?php echo $bookingText('CDavBookingHorizonUnit') ?>">
						<option value="days" <?php echo $bookingConfig['horizon_unit'] === 'days' ? 'selected' : '' ?>><?php echo $bookingText('CDavBookingDays') ?></option>
						<option value="months" <?php echo $bookingConfig['horizon_unit'] === 'months' ? 'selected' : '' ?>><?php echo $bookingText('CDavBookingMonths') ?></option>
					</select>
				</div>
				<small id="booking-horizon-help"><?php echo $bookingText('CDavBookingHorizonHelp', $bookingMaxDays, $bookingMaxMonths) ?>
					<?php if ($savedHorizonOverLimit) echo $bookingText('CDavBookingHorizonAboveLimit') ?></small>
			</div>
			<?php foreach (array('valid_from' => 'CDavBookingValidFrom', 'valid_until' => 'CDavBookingValidUntil') as $field => $label) { ?>
			<div class="booking-field">
				<label for="<?php echo $field ?>"><?php echo $bookingText($label) ?></label>
				<input type="date" name="<?php echo $field ?>" id="<?php echo $field ?>" value="<?php echo dol_escape_htmltag(is_string($bookingConfig[$field] ?? null) ? $bookingConfig[$field] : '') ?>">
			</div>
			<?php } ?>
		</div>
		<div class="booking-fields booking-subgroup booking-fixed-only">
			<?php foreach (array('allow_contiguous' => 'CDavBookingAllowContiguous', 'allow_split' => 'CDavBookingAllowSplit') as $field => $label) { ?>
			<div class="booking-field">
				<label for="<?php echo $field ?>"><?php echo $bookingText($label) ?></label>
				<?php echo $form->selectyesno($field, !empty($bookingConfig[$field]) ? 1 : 0, 1) ?>
			</div>
			<?php } ?>
		</div>
	</details>
	<?php if ($bookingCanReadCompanies || $bookingCurrentProjectUnavailable) { ?>
	<details class="booking-disclosure" id="booking-business" <?php echo $bookingBusinessOpen ? 'open' : '' ?>>
		<summary><?php echo $bookingText('CDavBookingBusiness') ?><small><?php echo $bookingText('CDavBookingLinksPrivate') ?></small></summary>
		<?php if ($bookingCanReadCompanies) { ?>
		<div class="booking-field">
			<label for="<?php echo !empty($conf->use_javascript_ajax) && getDolGlobalString('COMPANY_USE_SEARCH_TO_SELECT') ? 'search_thirdparty_id' : 'thirdparty_id' ?>"><?php echo $bookingText('CDavBookingThirdparty') ?></label>
			<div class="booking-actions">
				<?php echo $form->select_company($bookingThirdpartyId, 'thirdparty_id', '', '1', 0, 0, array(), 0, 'booking-company') ?>
				<?php if ($bookingCanReadProjects) { ?>
				<button class="button" type="submit" name="refresh_projects" value="1" formaction="<?php echo dol_escape_htmltag($bookingPage) ?>#booking-business" formnovalidate><?php echo $bookingText('CDavBookingLoadProjects') ?></button>
				<?php } ?>
			</div>
		</div>
		<?php } ?>
		<?php if ($bookingCanReadProjects && $bookingThirdpartyId > 0) {
			$bookingFormProject = new FormProjets($db);
			// Use exact company filtering and omit the native disabled (draft) projects.
			$bookingProjectList = $bookingFormProject->select_projects_list($bookingThirdpartyId, 0, 'project_id', 0, 0, 1, 1, 0, 0, 1, '', 1, 0,
				'project_id', 'booking-project', 'p.fk_soc='.$bookingThirdpartyId);
			$bookingProjectOptions = array();
			foreach (is_array($bookingProjectList) ? $bookingProjectList : array() as $option) {
				if (empty($option['disabled'])) $bookingProjectOptions[$option['key']] = $option['labelx'];
			}
			?>
		<div class="booking-field">
			<label for="project_id"><?php echo $bookingText('CDavBookingProject') ?></label>
			<?php echo Form::selectarray('project_id', $bookingProjectOptions, $bookingProjectId, 1, 0, 0, '', 0, 0, 0, '', 'booking-project') ?>
			<small class="booking-hint"><?php echo $bookingText('CDavBookingProjectOpenOnly') ?></small>
		</div>
		<?php } elseif ($bookingCanReadProjects && $bookingCanReadCompanies) { ?>
		<input type="hidden" name="project_id" value="0">
		<?php } ?>
		<?php if ($bookingCurrentProjectUnavailable) { ?>
		<p id="booking-project-unavailable" class="warning" role="status"><?php echo $bookingText('CDavBookingProjectUnavailable') ?></p>
		<label><input type="checkbox" id="clear_project_link" name="clear_project_link" value="1" <?php echo !empty($bookingPostedMetadata['clear_project_link']) ? 'checked' : '' ?>>
			<?php echo $bookingText('CDavBookingClearProjectLink') ?></label>
		<?php } ?>
	</details>
	<?php } ?>
</div>
