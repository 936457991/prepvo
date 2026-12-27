(() => {
	'use strict';

	const normalize = text => text.normalize('NFKC').toLowerCase().replace(/[\s._-]+/gu, '');
	document.querySelectorAll('.cs-browser').forEach(browser => {
		const input = browser.querySelector('input');
		const letters = browser.querySelectorAll('[data-letter]');
		const list = browser.querySelector('.cs-browser-list');
		const hint = list.querySelector('.cs-letter-hint');
		const counter = list.querySelector('.cs-match-count');
		let hoverTimer;
		const groups = Array.from(list.querySelectorAll('[data-initial]'), group => ({
			group,
			items: Array.from(group.querySelectorAll('a'), link => ({
				link,
				names: normalize(link.firstElementChild.textContent + '|' + link.dataset.aliases)
			}))
		}));

		function filter(letter) {
			clearTimeout(hoverTimer);
			hoverTimer = null;
			const query = normalize(input.value);
			const idle = hint && !letter && !query;
			let matches = 0;
			letters.forEach(button => button.setAttribute('aria-pressed', String(!query && button.dataset.letter === letter)));
			if (hint) hint.hidden = !idle;
			groups.forEach(({ group, items }) => {
				if (idle || (letter && group.dataset.initial !== letter)) {
					group.hidden = true;
					return;
				}
				const before = matches;
				items.forEach(({ link, names }) => {
					link.hidden = !names.includes(query);
					if (!link.hidden) matches++;
				});
				group.hidden = matches === before;
			});
			list.querySelector('.cs-no-results').hidden = idle || matches > 0;
			if (counter) counter.textContent = query && matches ? counter.dataset.template.replace('%d', matches) : '';
			list.scrollTop = 0;
		}

		input.addEventListener('input', () => filter(''));
		input.addEventListener('keydown', event => {
			if (event.isComposing || event.keyCode === 229 || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
			if (!['ArrowDown', 'Enter'].includes(event.key) || !normalize(input.value)) return;
			const results = list.querySelectorAll('[data-initial]:not([hidden]) a:not([hidden])');
			if (!results.length) return;
			event.preventDefault();
			if (event.key === 'Enter' && results.length === 1) results[0].click();
			else results[0].focus();
		});
		letters.forEach(button => {
			const letter = button.dataset.letter;
			button.addEventListener('click', () => {
				input.value = '';
				filter(letter);
			});
			if (!hint) return;
			// Wait for deliberate mouse movement. Opening the dialog under a
			// stationary pointer or crossing the letters after a search must not select one.
			button.addEventListener('pointermove', event => {
				if (event.pointerType !== 'mouse' || input.value || button.getAttribute('aria-pressed') === 'true') return;
				if (hoverTimer) return;
				hoverTimer = setTimeout(() => filter(letter), 90);
			});
			button.addEventListener('pointerleave', () => {
				clearTimeout(hoverTimer);
				hoverTimer = null;
			});
		});
		browser.querySelector('.cs-browser-tools').hidden = false;
		if (input.value) filter('');
	});

	const dialog = document.querySelector('.cs-company-dialog');
	if (!dialog || !dialog.showModal) return;
	const close = dialog.querySelector('.cs-browser-head button');
	const search = dialog.querySelector('input');
	let opener;
	document.querySelectorAll('.cs-company-more').forEach(link => {
		link.setAttribute('aria-haspopup', 'dialog');
		link.addEventListener('click', event => {
			if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) return;
			event.preventDefault();
			opener = link;
			search.value = '';
			search.dispatchEvent(new Event('input'));
			dialog.showModal();
			dialog.querySelector('.cs-letters').scrollLeft = 0;
			dialog.querySelector('.cs-browser-list').scrollTop = 0;
			document.documentElement.classList.add('cs-dialog-open');
			if (window.matchMedia('(min-width: 661px)').matches) search.focus();
		});
	});
	close.addEventListener('click', () => dialog.close());
	dialog.addEventListener('click', event => {
		if (event.target !== dialog) return;
		const box = dialog.getBoundingClientRect();
		if (event.clientX < box.left || event.clientX > box.right ||
			event.clientY < box.top || event.clientY > box.bottom) dialog.close();
	});
	dialog.addEventListener('close', () => {
		document.documentElement.classList.remove('cs-dialog-open');
		opener?.focus({ preventScroll: true });
	});
})();
