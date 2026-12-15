jQuery(function () {
	const list = document.getElementById('the-list');
	if (!list) return;

	const groups = new Map();
	const selector = '.csvoprep-translations';
	for (const table of list.querySelectorAll(selector)) {
		const parent = table.closest('tr');
		const group = table.closest('.csvoprep-page-translations') || table;
		groups.set(parent.id, group);
		parent.querySelector(':scope > .column-title > .row-actions')?.after(group);
		// Direct table rows are valid DOM. Core inserts the bulk editor into every
		// tbody below .widefat, so keep the outer list as its only destination.
		table.tBodies[0].replaceWith(...table.rows);
		const languages = JSON.parse(table.dataset.languages);
		function labelRow(row) {
			const language = languages[row.id?.replace(/^post-/, '')];
			const title = row.querySelector?.('.column-title > strong');
			if (!language || !title || title.querySelector('.language')) return;
			const label = document.createElement('span');
			label.className = 'language';
			label.textContent = language;
			title.prepend(label);
		}
		for (const row of table.rows) labelRow(row);
		new MutationObserver(function (changes) {
			for (const change of changes) {
				for (const row of change.addedNodes) labelRow(row);
			}
		}).observe(table, {childList: true});
	}

	// WordPress replaces a whole row after Quick Edit. Restore its child table.
	new MutationObserver(function (changes) {
		for (const change of changes) {
			for (const row of change.addedNodes) {
				const group = groups.get(row.id);
				if (group && !row.contains(group)) {
					const cell = row.querySelector(':scope > .column-title');
					(cell?.querySelector(':scope > .row-actions') || cell?.querySelector('strong'))?.after(group);
				}
			}
		}
	}).observe(list, {childList: true});

	const outer = list.closest('table');
	outer.addEventListener('click', function (event) {
		const box = event.target;
		if (!box.matches('input[type="checkbox"]')) return;
		const headers = outer.querySelectorAll(':scope > thead .check-column input, :scope > tfoot .check-column input');
		if ([...headers].includes(box)) {
			// Core toggles only the check columns directly beneath the outer list.
			for (const field of list.querySelectorAll(selector + ' .check-column input[name="post[]"]:enabled')) {
				field.checked = event.shiftKey || jQuery(box).data('wp-toggle') ? !field.checked : box.checked;
				// Keep every page selected by a bulk action visible.
				if (field.checked) field.closest('.csvoprep-page-translations')?.setAttribute('open', '');
			}
		} else if (box.closest(selector) && box.name === 'post[]') {
			const allChecked = !list.querySelector('.check-column input[name="post[]"]:enabled:not(:checked)');
			for (const header of headers) header.checked = allChecked;
		}
	});
});
