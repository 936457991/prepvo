(() => {
	const reset = new WeakMap();
	// Only emit anonymous action labels to an existing, consent-managed data layer.
	document.addEventListener('click', async event => {
		const element = event.target.closest('a,button[data-copy]');
		if (!element) return;
		const value = element.dataset.copy;
		let action = element.dataset.contact;
		if (value) {
			const status = element.closest('.cs-contact')?.querySelector('[role=status]');
			if (!status) return;
			const label = element.dataset.label ||= element.textContent;
			const restore = () => {
				element.textContent = label;
				element.classList.remove('is-copied');
			};
			clearTimeout(reset.get(element));
			status.textContent = '';
			try {
				await navigator.clipboard.writeText(value);
				status.classList.add('screen-reader-text');
				const channel = element.closest('.cs-channel')?.querySelector('strong')?.textContent;
				status.textContent = channel ? channel + ' · ' + status.dataset.success : status.dataset.success;
				element.textContent = status.dataset.success;
				element.classList.add('is-copied');
				reset.set(element, setTimeout(restore, 2000));
				action = value.includes('@') ? 'copy-email' : 'copy-wechat';
			} catch {
				restore();
				status.classList.remove('screen-reader-text');
				status.textContent = value;
				const range = document.createRange();
				range.selectNodeContents(status);
				const selection = window.getSelection();
				selection.removeAllRanges();
				selection.addRange(range);
			}
		} else if (element.hostname === 'wa.me') action = 'whatsapp';
		else if (element.hasAttribute('download')) action = 'save-qr';
		else if (element.protocol === 'mailto:') action = 'email';
		else if (!action && /\/contact_us\/$/.test(element.pathname)) action = 'contact';
		else if (/\/price\/$/.test(element.pathname)) action = 'pricing';
		if (action && Array.isArray(window.dataLayer)) {
			window.dataLayer.push({ event: 'csvoprep_contact', action, locale: document.documentElement.lang });
		}
	});
})();
