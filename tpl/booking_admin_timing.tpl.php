<?php

/** Appointment and break lengths, with an example independent of today's availability. */
if (!defined('DOL_DOCUMENT_ROOT')) exit;

$bookingAutomaticSpacing = !empty($bookingConfig['automatic_spacing']);
$bookingDuration = (string) ($bookingConfig['duration'] ?? '');
$bookingPause = (string) ($bookingConfig['buffer_after'] ?? '');
$bookingManualStep = (string) ($bookingConfig['step'] ?? '');
$bookingPreparation = (string) ($bookingConfig['buffer_before'] ?? '');
if ($bookingAutomaticSpacing) {
	// An automatic cycle can exceed the 240-minute limit for custom intervals.
	$cycle = (int) $bookingDuration + (int) $bookingPause;
	$bookingManualStep = $cycle >= 5 && $cycle <= 240 ? (string) $cycle : '30';
	$bookingPreparation = '0';
}
$bookingTimingExample = '';
if ($bookingAutomaticSpacing && ctype_digit($bookingDuration) && (int) $bookingDuration >= 5 && (int) $bookingDuration <= 480
	&& ctype_digit($bookingPause) && (int) $bookingPause <= 240) {
	$end = 9 * 60 + (int) $bookingDuration;
	$next = $end + (int) $bookingPause;
	$endTime = sprintf('%02d:%02d', intdiv($end, 60), $end % 60);
	$nextTime = sprintf('%02d:%02d', intdiv($next, 60), $next % 60);
	$bookingTimingExample = (int) $bookingPause === 0 ? $bookingText('CDavBookingExampleNoPause', $endTime)
		: $bookingText('CDavBookingExamplePause', $endTime, (int) $bookingPause, $nextTime);
} elseif (!$bookingAutomaticSpacing && ctype_digit($bookingManualStep) && (int) $bookingManualStep >= 5 && (int) $bookingManualStep <= 240) {
	$bookingTimingExample = $bookingText('CDavBookingExampleCustom', (int) $bookingManualStep);
}
foreach (array(
	'duration' => array('CDavBookingDuration', $bookingDuration, 5, 480, array(15, 30, 45, 60, 90, 120, 180, 240, 480)),
	'buffer_after' => array('CDavBookingPauseAfter', $bookingPause, 0, 240, array(0, 5, 10, 15, 30, 45, 60)),
) as $field => $spec) { ?>
<div class="booking-field">
	<label for="<?php echo $field ?>" id="<?php echo $field ?>-label"><?php echo $bookingText($spec[0]) ?></label>
	<div class="booking-input-unit">
		<select id="<?php echo $field ?>-preset" hidden aria-controls="<?php echo $field ?>-parts"
			data-custom="<?php echo $bookingText($field === 'duration' ? 'CDavBookingOtherDuration' : 'CDavBookingOtherPause') ?>"></select>
		<input type="number" required name="<?php echo $field ?>" id="<?php echo $field ?>" min="<?php echo $spec[2] ?>" max="<?php echo $spec[3] ?>"
			list="<?php echo $field ?>-options" value="<?php echo dol_escape_htmltag($spec[1]) ?>" aria-describedby="<?php echo $field ?>-unit">
		<span id="<?php echo $field ?>-unit"><?php echo $bookingText('CDavBookingMinutes') ?></span>
		<datalist id="<?php echo $field ?>-options">
		<?php foreach ($spec[4] as $minutes) {
			$label = $minutes === 0 ? $bookingText('CDavBookingNoPause') : $bookingText('CDavBookingMinutePreset', $minutes);
			if ($minutes >= 60) {
				$label = $minutes % 60 === 0 ? $bookingText('CDavBookingHourPreset', intdiv($minutes, 60))
					: $bookingText('CDavBookingHourMinutesPreset', intdiv($minutes, 60), $minutes % 60);
			}
			if ($field === 'duration' && $minutes === 240) $label = $bookingText('CDavBookingHalfDay');
			if ($field === 'duration' && $minutes === 480) $label = $bookingText('CDavBookingFullDay');
			?>
			<option value="<?php echo $minutes ?>" label="<?php echo $label ?>"><?php echo $label ?></option>
		<?php } ?>
		</datalist>
	</div>
	<div class="booking-input-unit booking-time-parts" id="<?php echo $field ?>-parts" hidden role="group" aria-labelledby="<?php echo $field ?>-label"
		data-range-error="<?php echo $bookingText($field === 'duration' ? 'CDavBookingDurationRangeError' : 'CDavBookingPauseRangeError') ?>">
		<label><input type="number" disabled min="0" max="<?php echo intdiv($spec[3], 60) ?>" id="<?php echo $field ?>-hours" inputmode="numeric">
			<?php echo $bookingText('CDavBookingHoursUnit') ?></label>
		<label><input type="number" disabled min="0" max="59" id="<?php echo $field ?>-minutes" inputmode="numeric">
			<?php echo $bookingText('CDavBookingMinutes') ?></label>
	</div>
</div>
<?php } ?>
<div class="booking-wide booking-timing-example" <?php echo $bookingTimingExample === '' ? 'hidden' : '' ?>>
	<span id="booking-timing-example" aria-live="polite" aria-atomic="true"
		data-pause="<?php echo $bookingText('CDavBookingExamplePause', '{end}', '{pause}', '{next}') ?>"
		data-no-pause="<?php echo $bookingText('CDavBookingExampleNoPause', '{end}') ?>"
		data-custom="<?php echo $bookingText('CDavBookingExampleCustom', '{step}') ?>"><?php echo $bookingTimingExample ?></span>
	<button type="button" id="booking-use-auto" class="button small" hidden><?php echo $bookingText('CDavBookingUseAutomaticSpacing') ?></button>
</div>
<details id="booking-spacing-options" class="booking-wide booking-disclosure" <?php echo !$bookingAutomaticSpacing && !empty($bookingSaveErrorKey) ? 'open' : '' ?>>
	<summary><?php echo $bookingText('CDavBookingCustomizeSpacing') ?></summary>
	<div class="booking-spacing-modes" role="radiogroup" aria-label="<?php echo $bookingText('CDavBookingSpacingMode') ?>">
		<label><input type="radio" name="automatic_spacing" id="booking-spacing-auto" value="1" <?php echo $bookingAutomaticSpacing ? 'checked' : '' ?>> <?php echo $bookingText('CDavBookingAutomaticSpacing') ?></label>
		<label><input type="radio" name="automatic_spacing" id="booking-spacing-custom" value="0" <?php echo !$bookingAutomaticSpacing ? 'checked' : '' ?>> <?php echo $bookingText('CDavBookingCustomSpacing') ?></label>
	</div>
	<div class="booking-fields booking-manual-fields">
		<?php foreach (array('step' => array('CDavBookingStep', $bookingManualStep), 'buffer_before' => array('CDavBookingBufferBefore', $bookingPreparation)) as $field => $spec) { ?>
		<div class="booking-field">
			<label for="<?php echo $field ?>"><?php echo $bookingText($spec[0]) ?></label>
			<div class="booking-input-unit">
				<input type="text" inputmode="numeric" name="<?php echo $field ?>" id="<?php echo $field ?>"
					value="<?php echo dol_escape_htmltag($spec[1]) ?>" aria-describedby="<?php echo $field ?>-unit">
				<span id="<?php echo $field ?>-unit"><?php echo $bookingText('CDavBookingMinutes') ?></span>
			</div>
		</div>
		<?php } ?>
	</div>
</details>
