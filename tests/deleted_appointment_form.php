<?php

if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

/**
 * Restore one archived meeting through the module setup link and real admin form.
 * @param array $context Authenticated integration account
 * @param int $entity Fixture entity
 * @param int $archiveId Archive row
 * @param int $id Original native appointment
 * @return void
 */
function restoreAppointmentViaForm(array $context, int $entity, int $archiveId, int $id): void
{
	$adminUrl = dirname($context['base_url']).'/admin/';
	list($handle, $setup) = appointmentLiveOpenForm($context, $adminUrl.'setup.php');
	try {
		liveAssert(str_contains($setup, 'deleted_appointments.php'), 'The archive is missing from module setup');
		curl_setopt($handle, CURLOPT_HTTPGET, true);
		foreach (array('agenda', 'tools') as $mainMenu) {
			$bookingUrl = $adminUrl.'booking.php?mainmenu='.$mainMenu.'&leftmenu=cdavbooking';
			curl_setopt($handle, CURLOPT_URL, $bookingUrl);
			$html = curl_exec($handle);
			$menu = new DOMDocument();
			liveAssert(is_string($html) && $menu->loadHTML($html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR), 'Unable to open online booking');
			$archiveLink = (new DOMXPath($menu))->evaluate('string(//a[contains(@href, "/cdav/admin/deleted_appointments.php") and contains(@href, "mainmenu='.$mainMenu.'")]/@href)');
			liveAssert($archiveLink !== '', 'The administrator cannot find the archive next to online booking in '.$mainMenu);
		}
		curl_setopt($handle, CURLOPT_URL, \Sabre\Uri\resolve($bookingUrl, $archiveLink));
		$page = curl_exec($handle);
		$dom = new DOMDocument();
		liveAssert(is_string($page) && $dom->loadHTML($page, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR), 'Unable to open the archive');
		$xpath = new DOMXPath($dom);
		$fields = $xpath->query('//form[input[@name="archive_id" and @value="'.$archiveId.'"]]/input[@name]');
		$post = array();
		foreach ($fields as $field) $post[$field->getAttribute('name')] = $field->getAttribute('value');
		liveAssert(!empty($post['token']) && (int) $post['entity'] === $entity && $post['action'] === 'restore', 'Archive confirmation form is missing');

		curl_setopt($handle, CURLOPT_FOLLOWLOCATION, false);
		curl_setopt($handle, CURLOPT_POST, true);
		curl_setopt($handle, CURLOPT_POSTFIELDS, http_build_query($post));
		curl_exec($handle);
		$target = parse_url(curl_getinfo($handle, CURLINFO_REDIRECT_URL));
		liveAssert((int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE) === 303
			&& ($target['path'] ?? '') === '/comm/action/card.php' && ($target['query'] ?? '') === 'id='.$id,
			'The restore confirmation did not redirect to the original Dolibarr appointment');
	} finally {
		curl_close($handle);
	}
}
