(() => {
	const limit = 12;
	const lang = document.documentElement.lang.toLowerCase();
	const labels = lang.startsWith('en')
		? { expand: n => `Show code (${n} lines)`, collapse: 'Collapse code' }
		: /^zh-(tw|hant)/.test(lang)
			? { expand: n => `展開程式碼（共 ${n} 行）`, collapse: '收合程式碼' }
			: { expand: n => `展开代码（共 ${n} 行）`, collapse: '收起代码' };

	document.querySelectorAll('.site-main .entry-content pre').forEach((pre, index) => {
		if (pre.closest('details') || pre.matches('.wp-block-verse, .wp-block-preformatted')) return;
		const lines = pre.textContent.trimEnd().split(/\r\n?|\n/).length;
		if (lines <= limit) return;

		const toggle = document.createElement('button');
		toggle.type = 'button';
		toggle.className = 'cs-code-toggle';
		pre.id ||= 'cs-post-code-' + index;
		toggle.setAttribute('aria-controls', pre.id);

		function setExpanded(expanded) {
			pre.classList.toggle('cs-code-folded', !expanded);
			toggle.setAttribute('aria-expanded', String(expanded));
			toggle.textContent = expanded ? labels.collapse : labels.expand(lines);
		}

		toggle.addEventListener('click', () => {
			const expanding = toggle.getAttribute('aria-expanded') === 'false';
			setExpanded(expanding);
			// Keep the preview in view when a tall block shrinks above the button.
			if (!expanding && pre.getBoundingClientRect().top < 0) {
				pre.scrollIntoView({ block: 'start' });
			}
		});
		pre.classList.add('cs-code');
		pre.after(toggle);
		setExpanded(false);
	});
})();
