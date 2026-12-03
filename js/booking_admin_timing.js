(function () {
	'use strict';

	function enhanceBookingTiming() {
		const example = document.getElementById('booking-timing-example');
		if (!example) return;
		const duration = document.getElementById('duration');
		const pause = document.getElementById('buffer_after');
		const automatic = document.getElementById('booking-spacing-auto');
		const modes = document.querySelector('#booking-spacing-options .booking-spacing-modes');
		const customFields = document.querySelector('#booking-spacing-options .booking-manual-fields');
		const useAuto = document.getElementById('booking-use-auto');
		const step = document.getElementById('step');
		const preparation = document.getElementById('buffer_before');

		function timeLabel(minutes) {
			return String(Math.floor(minutes / 60)).padStart(2, '0') + ':' + String(minutes % 60).padStart(2, '0');
		}

		function updateExample() {
			let message = '';
			if (automatic.checked && duration.value !== '' && pause.value !== '') {
				const end = 9 * 60 + Number(duration.value);
				const next = end + Number(pause.value);
				const template = Number(pause.value) === 0 ? example.dataset.noPause : example.dataset.pause;
				message = template.replace('{end}', timeLabel(end)).replace('{pause}', pause.value).replace('{next}', timeLabel(next));
			} else if (!automatic.checked && step.validity.valid) {
				message = example.dataset.custom.replace('{step}', String(step.valueAsNumber));
			}
			example.textContent = message;
			example.parentElement.hidden = !message && automatic.checked;
		}

		function updateMode() {
			customFields.hidden = automatic.checked;
			step.disabled = preparation.disabled = automatic.checked;
			useAuto.hidden = automatic.checked;
			updateExample();
		}

		function enhancePresets(input) {
			const picker = document.getElementById(input.id + '-preset');
			const label = document.getElementById(input.id + '-label');
			const unit = document.getElementById(input.id + '-unit');
			const parts = document.getElementById(input.id + '-parts');
			const hours = document.getElementById(input.id + '-hours');
			const minutes = document.getElementById(input.id + '-minutes');
			const minTotal = Number(input.dataset.min);
			const maxTotal = Number(input.dataset.max);

			function writeMinutes(value) {
				input.value = value;
				input.dispatchEvent(new Event('input', {bubbles: true}));
			}

			function updateCustomTime() {
				minutes.setCustomValidity('');
				const total = Number(hours.value) * 60 + Number(minutes.value);
				// A single filled part is enough (3 hours, or 15 minutes). An empty pair is unfinished.
				if ((!hours.value && !minutes.value) || total < minTotal || total > maxTotal) {
					minutes.setCustomValidity(parts.dataset.rangeError);
				}
				writeMinutes(hours.validity.valid && minutes.validity.valid ? String(total) : '');
			}

			function applyChoice() {
				const custom = picker.value === 'custom';
				parts.hidden = hours.disabled = minutes.disabled = !custom;
				if (custom) {
					hours.value = input.value === '' ? '' : String(Math.floor(Number(input.value) / 60));
					minutes.value = input.value === '' ? '' : String(Number(input.value) % 60);
					updateCustomTime();
				} else {
					writeMinutes(picker.value);
				}
			}

			for (const suggestion of input.list.options) {
				picker.add(new Option(suggestion.label, suggestion.value));
			}
			picker.value = input.value;
			const custom = picker.value === '';
			picker.add(new Option(picker.dataset.custom, 'custom'));
			if (custom) picker.value = 'custom';
			label.htmlFor = picker.id;
			input.removeAttribute('aria-describedby');
			input.removeAttribute('list');
			input.type = 'hidden';
			unit.hidden = true;
			picker.hidden = false;
			applyChoice();
			hours.addEventListener('input', updateCustomTime);
			minutes.addEventListener('input', updateCustomTime);
			picker.addEventListener('change', function () {
				applyChoice();
				if (picker.value === 'custom') {
					hours.focus();
					hours.select();
				}
			});
		}

		// Without JavaScript, the server validates these fields only in custom mode.
		for (const input of [step, preparation]) {
			input.type = 'number';
			input.required = true;
			input.min = input === step ? '5' : '0';
			input.max = '240';
		}
		enhancePresets(duration);
		enhancePresets(pause);
		for (const input of [duration, pause, step]) input.addEventListener('input', updateExample);
		modes.addEventListener('change', updateMode);
		useAuto.addEventListener('click', function () {
			automatic.checked = true;
			automatic.dispatchEvent(new Event('change', {bubbles: true}));
			document.getElementById('buffer_after-preset').focus();
		});
		const format = document.getElementById('whole_day');
		const fixedSettings = document.getElementById('booking-fixed-settings');
		function updateFormat() {
			fixedSettings.disabled = format.value === '1';
		}
		format.addEventListener('change', updateFormat);
		updateFormat();
		updateMode();
	}

	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', enhanceBookingTiming, {once: true});
	else enhanceBookingTiming();
}());
