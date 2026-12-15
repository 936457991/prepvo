(() => {
	// Only emit anonymous action labels to an existing, consent-managed data layer.
	document.addEventListener('click', async event => {
		const element = event.target.closest('a,button[data-copy]');
		if (!element) return;
		const value = element.dataset.copy;
		let action = element.dataset.contact;
		if (value) {
			const status = element.closest('.cs-contact').querySelector('[role=status]');
			try {
				await navigator.clipboard.writeText(value);
				status.textContent = status.dataset.success + ' · ' + value;
				action = value.includes('@') ? 'copy-email' : 'copy-wechat';
			} catch {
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
