<?php

/** The same local day and actual booked periods appear before and after confirmation. */
if (!defined('DOL_DOCUMENT_ROOT')) exit;

$bookingDayDate = (new DateTimeImmutable('@'.$bookingDisplaySegments[0]['start']))->setTimezone($bookingTimezone);
// dol_print_date accepts the server or user zone. Format the booking zone's wall time using GMT.
$bookingDayLabel = dol_print_date($bookingDayDate->getTimestamp() + $bookingDayDate->getOffset(), 'daytext', 'gmt', $langs);
?>
<strong><time datetime="<?php print $bookingDayDate->format('Y-m-d'); ?>"><?php print dol_escape_htmltag($bookingDayLabel); ?></time></strong>
<ol class="whole-day-hours" id="<?php print $bookingWholeDayReceipt ? 'booking-confirmation-segments' : 'booking-day-segments'; ?>">
	<?php foreach ($bookingDisplaySegments as $index => $period) {
		$from = (new DateTimeImmutable('@'.$period['start']))->setTimezone($bookingTimezone);
		$until = (new DateTimeImmutable('@'.$period['end']))->setTimezone($bookingTimezone);
		$nextPeriod = $bookingDisplaySegments[$index + 1] ?? null;
		?>
	<li><time datetime="<?php print $from->format(DateTimeInterface::ATOM); ?>"><?php print $from->format('H:i'); ?></time> – <time datetime="<?php print $until->format(DateTimeInterface::ATOM); ?>"><?php print $until->format('H:i'); ?></time>
		<?php if ($nextPeriod && $nextPeriod['start'] > $period['end']) {
			$next = (new DateTimeImmutable('@'.$nextPeriod['start']))->setTimezone($bookingTimezone);
			?>
		<span class="muted"><?php print dol_escape_htmltag($langs->transnoentitiesnoconv('CDavBookingWholeDayBreak', $until->format('H:i'), $next->format('H:i'))); ?></span>
		<?php } ?>
	</li>
	<?php } ?>
</ol>
