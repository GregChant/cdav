<?php

/** Management and editing of the selected collaborator's booking calendars. */
if (!defined('DOL_DOCUMENT_ROOT')) exit;

$bookingFormats = array(0 => $langs->transnoentitiesnoconv('CDavBookingFixedLength'), 1 => $langs->transnoentitiesnoconv('CDavBookingWholeDayFormat'));
$bookingOwnerUrl = dol_escape_htmltag($bookingPage).'?owner_id='.(int) $bookingOwnerId;
?>
<div class="booking-admin">
<div class="booking-layout">
	<aside class="booking-sidebar booking-card">
		<h2 id="booking-calendars-title"><?php echo $bookingText('CDavBookingCalendars') ?></h2>
		<?php if ($user->admin) { ?>
		<form class="booking-owner" method="get" action="<?php echo dol_escape_htmltag($bookingPage) ?>">
			<label for="owner_id"><?php echo $bookingText('CDavBookingProfessional') ?></label>
			<div class="booking-actions">
				<?php echo $form->select_dolusers($bookingOwnerId, 'owner_id', 0, null, 0, '', '', (string) $conf->entity,
					0, 0, '(u.statut:=:1) AND (u.fk_soc:is:NULL)') ?>
				<button type="submit" class="button"><?php echo $bookingText('CDavBookingShowCalendars') ?></button>
			</div>
		</form>
		<?php } ?>
		<nav id="booking-calendars" aria-labelledby="booking-calendars-title">
			<ul>
				<?php foreach ($bookingProfiles as $item) { ?>
				<li><a href="<?php echo $bookingOwnerUrl ?>&amp;profile_id=<?php echo (int) $item['id'] ?>" data-profile-id="<?php echo (int) $item['id'] ?>"
					<?php echo $bookingProfileId === $item['id'] ? 'aria-current="page"' : '' ?>><?php echo dol_escape_htmltag($item['label'] ?: $langs->transnoentitiesnoconv('CDavBookingDefaultProfile')) ?></a></li>
				<?php } ?>
			</ul>
			<a class="booking-new" href="<?php echo $bookingOwnerUrl ?>&amp;profile_id=0" data-profile-id="0" <?php echo $bookingProfileId === 0 ? 'aria-current="page"' : '' ?>>
				<span aria-hidden="true">+</span> <?php echo $bookingText('CDavBookingNewProfile') ?>
			</a>
		</nav>
		<?php if ($user->admin) { ?>
		<details id="booking-global" class="booking-disclosure" <?php echo $action === 'save_global' && $bookingSaveErrorKey !== '' ? 'open' : '' ?>>
			<summary id="booking-global-control"><?php echo $bookingText('CDavBookingGlobalSetting') ?>
				<small><?php echo $bookingText($bookingGlobalEnabled ? 'CDavBookingGlobalOn' : 'CDavBookingGlobalOff') ?></small>
			</summary>
			<form method="post" action="<?php echo dol_escape_htmltag($bookingPage) ?>">
				<input type="hidden" name="token" value="<?php echo dol_escape_htmltag(newToken()) ?>">
				<input type="hidden" name="action" value="save_global">
				<input type="hidden" name="owner_id" value="<?php echo (int) $bookingOwnerId ?>">
				<input type="hidden" name="profile_id" value="<?php echo (int) $bookingProfileId ?>">
				<div class="booking-fields">
					<div class="booking-field">
						<label for="CDAV_BOOKING_ENABLED"><?php echo $bookingText('CDavBookingGlobalEnabled') ?></label>
						<?php echo $form->selectyesno('CDAV_BOOKING_ENABLED', $bookingGlobalEnabled, 1) ?>
					</div>
					<div class="booking-field">
						<label for="CDAV_BOOKING_MAX_HORIZON_MONTHS"><?php echo $bookingText('CDavBookingGlobalHorizon') ?></label>
						<input type="number" required id="CDAV_BOOKING_MAX_HORIZON_MONTHS" name="CDAV_BOOKING_MAX_HORIZON_MONTHS" min="1"
							max="<?php echo \Dolibarr\CDav\BookingAvailability::MAX_HORIZON_MONTHS ?>" value="<?php echo $bookingMaxMonths ?>"
							aria-describedby="booking-global-horizon-help">
						<small id="booking-global-horizon-help"><?php echo $bookingText('CDavBookingGlobalHorizonHelp', \Dolibarr\CDav\BookingAvailability::MAX_HORIZON_MONTHS) ?></small>
					</div>
				</div>
				<div class="booking-actions">
					<button class="button" type="submit"><?php echo $bookingText('Save') ?></button>
				</div>
			</form>
		</details>
		<?php } ?>
	</aside>
	<?php if (!$bookingProfileLoadFailed && $bookingConfirmDelete && $bookingProfile) { ?>
	<div class="booking-editor">
		<?php echo $form->formconfirm($bookingOwnerUrl.'&amp;profile_id='.(int) $bookingProfileId,
			$bookingText('CDavBookingDeleteProfile'), $bookingText('CDavBookingDeleteConfirm',
				$bookingProfile['label'] ?: $langs->transnoentitiesnoconv('CDavBookingDefaultProfile')), 'confirm_delete_profile', '', 'no', 0); ?>
	</div>
	<?php } elseif (!$bookingProfileLoadFailed) { ?>
	<div class="booking-editor">
		<?php if ($bookingProfile) require __DIR__.'/booking_admin_share.tpl.php'; ?>
		<form method="post" id="booking-profile" action="<?php echo dol_escape_htmltag($bookingPage) ?>">
			<input type="hidden" name="token" value="<?php echo dol_escape_htmltag(newToken()) ?>">
			<input type="hidden" name="action" value="save_profile">
			<input type="hidden" name="owner_id" value="<?php echo (int) $bookingOwnerId ?>">
			<input type="hidden" name="profile_id" value="<?php echo (int) $bookingProfileId ?>">
			<!-- Enter in a text field saves the calendar, including when the optional project picker is present. -->
			<button type="submit" hidden><?php echo $bookingText('CDavBookingSaveProfile') ?></button>
			<section class="booking-card" aria-labelledby="booking-profile-title">
				<h2 id="booking-profile-title"><?php echo $bookingText($bookingProfile ? 'CDavBookingEditCalendar' : 'CDavBookingCreateCalendar') ?></h2>
				<div class="booking-fields booking-basics">
					<div class="booking-field booking-name">
						<label for="profile_label"><?php echo $bookingText('CDavBookingProfileName') ?></label>
						<input type="text" required maxlength="120" name="profile_label" id="profile_label"
							value="<?php echo dol_escape_htmltag($bookingMetadata['label']) ?>" placeholder="<?php echo $bookingText('CDavBookingNameExample') ?>" aria-describedby="booking-name-help">
						<small class="booking-hint" id="booking-name-help"><?php echo $bookingText('CDavBookingNameHelp') ?></small>
					</div>
					<div class="booking-field">
						<label for="timezone"><?php echo $bookingText('CDavBookingTimezone') ?></label>
						<?php echo Form::selectarray('timezone', $bookingTimezoneOptions, $bookingConfig['timezone'], 0, 0, 0, 'required', 0, 0, 0, '', 'booking-timezone', 0) ?>
					</div>
					<div class="booking-field booking-wide">
						<label for="whole_day"><?php echo $bookingText('CDavBookingFormat') ?></label>
						<?php echo Form::selectarray('whole_day', $bookingFormats, (int) !empty($bookingConfig['whole_day']), 0, 0, 0, '', 0, 0, 0, '', '', 0); ?>
						<small class="booking-hint booking-day-help"><?php echo $bookingText('CDavBookingWholeDayHelp') ?></small>
					</div>
					<fieldset class="booking-fields booking-wide booking-fixed-only" id="booking-fixed-settings" aria-label="<?php echo $bookingText('CDavBookingFixedLength') ?>">
						<?php require __DIR__.'/booking_admin_timing.tpl.php'; ?>
					</fieldset>
				</div>
			</section>
			<?php require __DIR__.'/booking_admin_hours.tpl.php'; ?>
			<?php require __DIR__.'/booking_admin_options.tpl.php'; ?>
			<div class="booking-save">
				<div class="booking-input-unit">
					<label for="profile_enabled"><?php echo $bookingText('CDavBookingProfileEnabled') ?></label>
					<?php echo $form->selectyesno('profile_enabled', $bookingProfileEnabled, 1) ?>
				</div>
				<button class="button button-save" type="submit"><?php echo $bookingText($bookingProfile ? 'CDavBookingSaveProfile' : 'CDavBookingCreateCalendar') ?></button>
			</div>
		</form>
		<?php if ($bookingProfile) { ?>
		<div class="tabsAction"><a id="booking-delete-profile" class="butActionDelete" href="<?php echo $bookingOwnerUrl ?>&amp;profile_id=<?php echo (int) $bookingProfileId ?>&amp;confirm_delete=1"><?php echo $bookingText('CDavBookingDeleteProfile') ?></a></div>
		<?php } ?>
	</div>
	<?php } ?>
</div>
</div>
