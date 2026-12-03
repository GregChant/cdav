<?php

/** Sharing controls for the currently selected, saved calendar. */
if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}

$bookingShareEnabled = $bookingGlobalEnabled && !empty($bookingProfile['enabled']) && !$bookingCurrentProjectUnavailable;
$bookingShareState = 'CDavBookingShareUnpublished';
if ($bookingHasPublication) {
	$bookingShareState = $bookingShareEnabled ? 'CDavBookingSharePublished' : 'CDavBookingSharePaused';
}
?>
<section class="booking-card" aria-labelledby="booking-share-title">
	<div class="booking-section-head">
		<h2 id="booking-share-title"><?php echo $bookingText('CDavBookingPublicLink') ?></h2>
		<span class="booking-share-state<?php echo $bookingHasPublication && $bookingShareEnabled ? ' is-active' : '' ?>"><?php echo $bookingText($bookingShareState) ?></span>
	</div>
	<?php if (!$bookingGlobalEnabled) { ?>
	<p class="booking-hint">
		<?php echo $bookingText('CDavBookingShareGlobalPaused') ?>
		<?php if ($user->admin) { ?>
		<a href="#booking-global-control"><?php echo $bookingText('CDavBookingShareGlobalSettings') ?></a>
		<?php } else { ?>
			<?php echo $bookingText('CDavBookingShareContactAdmin') ?>
		<?php } ?>
	</p>
	<?php } ?>
	<?php if (empty($bookingProfile['enabled'])) { ?>
	<p class="booking-hint"><a href="#profile_enabled"><?php echo $bookingText('CDavBookingShareEnableProfile') ?></a></p>
	<?php } ?>
	<?php if ($bookingCurrentProjectUnavailable) { ?>
	<p class="booking-hint"><a href="#booking-project-unavailable"><?php echo $bookingText('CDavBookingShareCheckProject') ?></a></p>
	<?php } ?>
	<?php if ($bookingPublicationKey !== null) {
		$bookingLink = dol_buildpath('/cdav/public/booking.php', 2).'?key='.rawurlencode($bookingPublicationKey);
		?>
	<div class="booking-actions">
		<input class="booking-share-link" type="url" readonly id="booking_public_link" value="<?php echo dol_escape_htmltag($bookingLink) ?>" aria-label="<?php echo $bookingText('CDavBookingLinkUrl') ?>">
		<button class="button" type="button" id="booking_copy_link" disabled
			data-copied="<?php echo $bookingText('CDavBookingLinkCopied') ?>" data-manual-copy="<?php echo $bookingText('CDavBookingLinkManualCopy') ?>"><?php echo $bookingText('CDavBookingCopyLink') ?></button>
		<?php if ($bookingShareEnabled) { ?>
		<a href="<?php echo dol_escape_htmltag($bookingLink) ?>" target="_blank" rel="noopener noreferrer"><?php echo $bookingText('CDavBookingShareView') ?></a>
		<?php } ?>
	</div>
	<span id="booking_copy_status" role="status"></span>
	<?php } ?>
	<form method="post" action="<?php echo dol_escape_htmltag($bookingPage) ?>">
		<input type="hidden" name="token" value="<?php echo dol_escape_htmltag(newToken()) ?>">
		<input type="hidden" name="owner_id" value="<?php echo (int) $bookingOwnerId ?>">
		<input type="hidden" name="profile_id" value="<?php echo (int) $bookingProfileId ?>">
		<?php if (!$bookingHasPublication) { ?>
		<button class="button" type="submit" name="action" value="rotate_token"><?php echo $bookingText('CDavBookingLinkCreate') ?></button>
		<?php } else { ?>
			<?php if ($bookingPublicationKey === null) { ?>
			<details class="booking-disclosure" open>
				<summary><?php echo $bookingText('CDavBookingReattach') ?></summary>
				<p class="booking-hint"><?php echo $bookingText($bookingLinkUnreadable ? 'CDavBookingLinkUnreadable' : 'CDavBookingLinkLegacy') ?></p>
				<label for="booking_existing_link"><?php echo $bookingText('CDavBookingExistingLink') ?></label>
				<div class="booking-actions">
					<input class="booking-share-link" type="url" name="existing_link" id="booking_existing_link" required maxlength="2048" autocomplete="off">
					<button class="button" type="submit" name="action" value="reattach_token"><?php echo $bookingText('CDavBookingReattach') ?></button>
				</div>
			</details>
			<?php } ?>
			<details class="booking-disclosure" id="booking-link-options">
				<summary><?php echo $bookingText('CDavBookingShareOptions') ?></summary>
				<p class="booking-hint"><?php echo $bookingText('CDavBookingRotateHelp') ?></p>
				<div class="booking-actions">
					<button class="button" type="submit" name="action" value="rotate_token" formnovalidate><?php echo $bookingText('CDavBookingRotate') ?></button>
					<button class="button" type="submit" name="action" value="disable_profile" formnovalidate><?php echo $bookingText('CDavBookingRevoke') ?></button>
				</div>
			</details>
		<?php } ?>
	</form>
</section>
