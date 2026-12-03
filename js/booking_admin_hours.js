(function () {
	'use strict';

	function enhanceHours() {
		const editor = document.getElementById('booking-hours');
		if (!editor) return;
		const copyPanel = editor.querySelector('#booking-copy-hours');
		const sourceDay = editor.querySelector('#booking-copy-day');
		const status = editor.querySelector('#booking-hours-copy-status');
		const feedback = editor.querySelector('#booking-hours-feedback');
		const disclosure = editor.querySelector('#booking-hours-editor');
		const overview = editor.querySelector('#booking-hours-summary');
		const form = editor.closest('form');
		const format = form.elements.whole_day;
		const days = Array.from(editor.querySelectorAll('.booking-hours-day'), row => ({
			id: row.dataset.day,
			label: row.querySelector('.booking-hours-label').textContent.trim(),
			toggle: row.querySelector('input[type=checkbox]'),
			closed: row.querySelector('.booking-hours-closed'),
			add: row.querySelector('.booking-hours-add'),
			count: Number(row.dataset.periods),
			ranges: Array.from(row.querySelectorAll('.booking-hours-range'), group => ({
				group,
				start: group.querySelector('input[name$="_start"]'),
				end: group.querySelector('input[name$="_end"]'),
				remove: group.querySelector('button')
			}))
		}));

		function periodsValid(day) {
			return day.ranges.slice(0, day.count).every(({start, end}) => start.validity.valid && end.validity.valid);
		}

		function showOverview() {
			overview.hidden = disclosure.open;
			if (disclosure.open) return;
			const groups = document.createDocumentFragment();
			let previous;
			for (const day of days) {
				let hours = day.closed.textContent;
				if (day.toggle.checked) {
					hours = periodsValid(day) ? day.ranges.slice(0, day.count).map(({start, end}) =>
						start.value + '–' + end.value).join(' / ') : overview.dataset.incomplete;
				}
				if (previous && previous.hours === hours) {
					previous.term.textContent = previous.label + ' – ' + day.label;
				} else {
					const term = document.createElement('dt');
					const description = document.createElement('dd');
					term.textContent = day.label;
					description.textContent = hours;
					groups.append(term, description);
					previous = {label: day.label, hours, term};
				}
			}
			overview.replaceChildren(groups);
		}

		function longestOpening(day) {
			const active = day.ranges.slice(0, day.count);
			// While a period is incomplete, let its own validation guide the user.
			if (!periodsValid(day)) return NaN;
			const periods = active.map(({start, end}) => [
				start.valueAsNumber / 60000,
				end.value === '00:00' ? 1440 : end.valueAsNumber / 60000
			]).sort((a, b) => a[0] - b[0]);
			let opening = 0;
			let previousEnd = -1;
			let longest = 0;
			for (const [from, until] of periods) {
				// Adjacent periods form one uninterrupted opening in the booking engine.
				if (from !== previousEnd) opening = from;
				longest = Math.max(longest, until - opening);
				previousEnd = until;
			}
			return longest;
		}

		function updateFeedback() {
			const openDays = days.filter(day => day.toggle.checked);
			let message = '';
			if (!openDays.length) {
				message = feedback.dataset.closed;
			} else if (format.value !== '1') {
				const {duration, buffer_after: pause, step, buffer_before: preparation, automatic_spacing: mode} = form.elements;
				const automatic = mode.value === '1';
				const settings = automatic ? [duration, pause] : [duration, pause, step, preparation];
				if (settings.every(input => /^\d+$/.test(input.value) && input.validity.valid)) {
					const required = automatic ? Number(duration.value) : Math.ceil(Number(preparation.value) / Number(step.value))
						* Number(step.value) + Number(duration.value) + Number(pause.value);
					if (Math.max(...openDays.map(longestOpening)) < required) {
						const minutes = required % 60;
						const template = required < 60 ? feedback.dataset.minutes : (minutes ? feedback.dataset.hoursMinutes : feedback.dataset.hours);
						const length = template.replace('{h}', String(Math.floor(required / 60))).replace('{m}', String(minutes));
						message = feedback.dataset.tooShort.replace('{duration}', length);
					}
				}
			}
			if (feedback.textContent !== message) feedback.textContent = message;
			if (message) disclosure.open = true;
		}

		function validate(day) {
			const previous = [];
			for (const {start, end} of day.ranges) {
				end.setCustomValidity('');
				if (start.disabled || !start.value || !end.value) continue;
				// The booking engine accepts midnight as the end of a working day.
				const until = end.value === '00:00' ? '24:00' : end.value;
				if (start.value >= until) end.setCustomValidity(editor.dataset.orderError);
				else if (previous.some(([from, to]) => from < until && start.value < to)) {
					end.setCustomValidity(editor.dataset.overlapError);
				}
				previous.push([start.value, until]);
			}
			updateFeedback();
		}

		function updateDay(day) {
			const open = day.toggle.checked;
			day.closed.hidden = open;
			day.add.hidden = !open || day.count >= day.ranges.length;
			day.ranges.forEach(({group, start, end, remove}, index) => {
				const active = open && index < day.count;
				group.hidden = !active;
				start.disabled = end.disabled = !active;
				start.required = end.required = active;
				remove.hidden = day.count < 2;
			});
			validate(day);
		}

		function updateSources() {
			const active = days.filter(day => day.toggle.checked);
			for (const option of sourceDay.options) option.disabled = !active.some(day => day.id === option.value);
			if (active.length && !active.some(day => day.id === sourceDay.value)) sourceDay.value = active[0].id;
			copyPanel.hidden = active.length < 2;
		}

		for (const day of days) {
			day.toggle.addEventListener('change', () => {
				if (day.toggle.checked && !day.count) {
					day.count = 1;
				}
				updateDay(day);
				updateSources();
				status.textContent = '';
			});
			day.add.addEventListener('click', () => {
				day.count++;
				updateDay(day);
				day.ranges[day.count - 1].start.focus();
				status.textContent = '';
			});
			day.ranges.forEach(({start, end, remove}, index) => {
				const onInput = () => { validate(day); status.textContent = ''; };
				start.addEventListener('input', onInput);
				end.addEventListener('input', onInput);
				remove.addEventListener('click', () => {
					// Shift later periods up, so their order and field names stay stable.
					for (let i = index; i < day.count; i++) {
						const next = i + 1 < day.count ? day.ranges[i + 1] : null;
						day.ranges[i].start.value = next ? next.start.value : '';
						day.ranges[i].end.value = next ? next.end.value : '';
					}
					day.count--;
					updateDay(day);
					day.add.focus();
					status.textContent = '';
				});
			});
			updateDay(day);
		}

		editor.querySelector('#booking-apply-hours').addEventListener('click', () => {
			const source = days.find(day => day.id === sourceDay.value);
			if (!source || !source.toggle.checked) return;
			for (const {start, end} of source.ranges.slice(0, source.count)) {
				if (!start.reportValidity() || !end.reportValidity()) return;
			}
			for (const day of days) {
				if (source === day || !day.toggle.checked) continue;
				day.count = source.count;
				day.ranges.forEach(({start, end}, index) => {
					start.value = source.ranges[index].start.value;
					end.value = source.ranges[index].end.value;
				});
				updateDay(day);
			}
			status.textContent = status.dataset.copied;
		});
		sourceDay.addEventListener('change', () => { status.textContent = ''; });
		for (const control of form.querySelectorAll('#duration, #buffer_after, #step, #buffer_before, [name=automatic_spacing]')) {
			control.addEventListener('input', updateFeedback);
			control.addEventListener('change', updateFeedback);
		}
		updateSources();
		editor.querySelector('[data-hours-help]').hidden = false;
		disclosure.addEventListener('toggle', showOverview);
		format.addEventListener('change', () => {
			if (format.value === '1') disclosure.open = true;
			updateFeedback();
		});
		disclosure.open = format.value === '1' || Boolean(feedback.textContent) || days.some(day => day.toggle.checked && !periodsValid(day));
		showOverview();
	}

	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', enhanceHours, {once: true});
	else enhanceHours();
}());
