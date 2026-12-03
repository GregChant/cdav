<?php

/** Weekly hours editor for the booking profile form. */
if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
// Usually two periods suffice. Keep every period on profiles with longer schedules
// and allow their hours to be copied to any of the other days.
$bookingRangeLimit = 2;
foreach ($bookingConfig['weekly'] as $bookingDayRanges) {
	$bookingRangeLimit = max($bookingRangeLimit, count($bookingDayRanges));
}
?>
<section class="booking-card booking-hours" id="booking-hours" aria-labelledby="booking-hours-title"
	data-order-error="<?php echo $bookingText('CDavBookingHoursOrderError') ?>"
	data-overlap-error="<?php echo $bookingText('CDavBookingHoursOverlapError') ?>">
	<input type="hidden" name="weekly_days_present" value="1">
	<h2 id="booking-hours-title"><?php echo $bookingText('CDavBookingWeekly') ?></h2>
	<dl id="booking-hours-summary" hidden data-incomplete="<?php echo $bookingText('CDavBookingHoursIncomplete') ?>"></dl>
	<details id="booking-hours-editor" open>
		<summary><?php echo $bookingText('CDavBookingHoursEdit') ?></summary>
		<p class="booking-hours-intro" hidden data-hours-help><?php echo $bookingText('CDavBookingHoursHelp') ?></p>
		<noscript><p><?php echo $bookingText('CDavBookingWeeklyHelp') ?></p></noscript>
		<div class="booking-hours-week">
		<?php foreach ($bookingDays as $bookingDay => $bookingDayKey) {
			$bookingDayName = $langs->transnoentitiesnoconv($bookingDayKey);
			$bookingDayRanges = $bookingConfig['weekly'][$bookingDay] ?? array();
			?>
			<div class="booking-hours-day" data-day="<?php echo $bookingDay ?>" data-periods="<?php echo count($bookingDayRanges) ?>">
				<label class="booking-hours-label" for="booking-day-<?php echo $bookingDay ?>">
					<input type="checkbox" name="open_days[]" id="booking-day-<?php echo $bookingDay ?>" value="<?php echo $bookingDay ?>" <?php echo $bookingDayRanges ? 'checked' : '' ?>
						aria-label="<?php echo $bookingText('CDavBookingHoursDayOpen', $bookingDayName) ?>">
					<?php echo dol_escape_htmltag($bookingDayName) ?>
				</label>
				<div class="booking-hours-periods">
					<span class="booking-hours-closed" hidden><?php echo $bookingText('CDavBookingHoursClosed') ?></span>
					<?php for ($bookingRange = 0; $bookingRange < $bookingRangeLimit; $bookingRange++) {
						$bookingTimeId = 'weekly_'.$bookingDay.'_'.$bookingRange;
						$bookingDefaultPeriod = !$bookingDayRanges && $bookingRange === 0 ? array('09:00', '17:00') : array('', '');
						$bookingStartTime = $bookingDayRanges[$bookingRange][0] ?? $bookingDefaultPeriod[0];
						$bookingEndTime = $bookingDayRanges[$bookingRange][1] ?? $bookingDefaultPeriod[1];
						?>
						<div class="booking-hours-range">
							<input type="time" step="60" name="<?php echo $bookingTimeId ?>_start" id="<?php echo $bookingTimeId ?>_start"
								aria-label="<?php echo $bookingText('CDavBookingHoursStart', $bookingDayName, $bookingRange + 1) ?>"
								value="<?php echo dol_escape_htmltag($bookingStartTime) ?>">
							<span aria-hidden="true">–</span>
							<input type="time" step="60" name="<?php echo $bookingTimeId ?>_end" id="<?php echo $bookingTimeId ?>_end"
								aria-label="<?php echo $bookingText('CDavBookingHoursEnd', $bookingDayName, $bookingRange + 1) ?>"
								value="<?php echo dol_escape_htmltag($bookingEndTime === '24:00' ? '00:00' : $bookingEndTime) ?>">
							<button class="booking-hours-remove" type="button" id="booking-remove-<?php echo $bookingDay ?>-<?php echo $bookingRange ?>" hidden
								aria-label="<?php echo $bookingText('CDavBookingHoursRemove', $bookingDayName, $bookingRange + 1) ?>"
								title="<?php echo $bookingText('CDavBookingHoursRemove', $bookingDayName, $bookingRange + 1) ?>">&times;</button>
						</div>
					<?php } ?>
					<button class="booking-hours-add" type="button" id="booking-add-range-<?php echo $bookingDay ?>" hidden
						aria-label="<?php echo $bookingText('CDavBookingHoursAddDay', $bookingDayName) ?>"><?php echo $bookingText('CDavBookingHoursAdd') ?></button>
				</div>
			</div>
		<?php } ?>
		</div>
		<details id="booking-copy-hours" hidden>
			<summary><?php echo $bookingText('CDavBookingHoursCopy') ?></summary>
			<div class="booking-hours-copy-controls">
				<label for="booking-copy-day"><?php echo $bookingText('CDavBookingHoursCopyFrom') ?></label>
				<select id="booking-copy-day">
				<?php foreach ($bookingDays as $bookingDay => $bookingDayKey) { ?>
					<option value="<?php echo $bookingDay ?>"><?php echo $bookingText($bookingDayKey) ?></option>
				<?php } ?>
				</select>
				<button type="button" class="button small" id="booking-apply-hours"><?php echo $bookingText('CDavBookingHoursApply') ?></button>
			</div>
			<span role="status" id="booking-hours-copy-status" data-copied="<?php echo $bookingText('CDavBookingHoursCopied') ?>"></span>
		</details>
	</details>
	<p id="booking-hours-feedback" role="status" data-too-short="<?php echo $bookingText('CDavBookingWeeklyTooShort', '{duration}') ?>"
		data-minutes="<?php echo $bookingText('CDavBookingMinutePreset', '{m}') ?>" data-hours="<?php echo $bookingText('CDavBookingHourPreset', '{h}') ?>"
		data-hours-minutes="<?php echo $bookingText('CDavBookingHourMinutesPreset', '{h}', '{m}') ?>"
		data-closed="<?php echo $bookingText('CDavBookingHoursWeekClosed') ?>"><?php echo dol_escape_htmltag($bookingHoursFeedback ?? '') ?></p>
</section>
