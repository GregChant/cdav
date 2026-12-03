<?php

/** Management and editing of the selected collaborator's booking calendars. */
if (!defined('DOL_DOCUMENT_ROOT')) exit;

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
		<details id="booking-global" class="booking-disclosure">
			<summary id="booking-global-control"><?php echo $bookingText('CDavBookingGlobalSetting') ?>
				<small><?php echo $bookingText($bookingGlobalEnabled ? 'CDavBookingGlobalOn' : 'CDavBookingGlobalOff') ?></small>
			</summary>
			<form method="post" action="<?php echo dol_escape_htmltag($bookingPage) ?>">
				<input type="hidden" name="token" value="<?php echo dol_escape_htmltag(newToken()) ?>">
				<input type="hidden" name="action" value="save_global">
				<input type="hidden" name="owner_id" value="<?php echo (int) $bookingOwnerId ?>">
				<input type="hidden" name="profile_id" value="<?php echo (int) $bookingProfileId ?>">
				<label for="CDAV_BOOKING_ENABLED"><?php echo $bookingText('CDavBookingGlobalEnabled') ?></label>
				<div class="booking-actions">
					<?php echo $form->selectyesno('CDAV_BOOKING_ENABLED', $bookingGlobalEnabled, 1) ?>
					<button class="button" type="submit"><?php echo $bookingText('Save') ?></button>
				</div>
			</form>
		</details>
		<?php } ?>
	</aside>
	<?php if (!$bookingProfileLoadFailed) { ?>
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
					<?php require __DIR__.'/booking_admin_timing.tpl.php'; ?>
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
	</div>
	<?php } ?>
</div>
</div>
