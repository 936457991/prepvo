(() => {
	'use strict';

	const lang = document.documentElement.lang.toLowerCase();
	const labels = lang.startsWith('en')
		? { code: 'Code', lines: n => n + ' lines', wrap: 'Wrap', copy: 'Copy', copied: 'Copied', selected: 'Selected', expand: 'Show full code', collapse: 'Collapse code' }
		: /^zh-(tw|hant)/.test(lang)
			? { code: '程式碼', lines: n => n + ' 行', wrap: '換行', copy: '複製', copied: '已複製', selected: '已全選', expand: '展開完整程式碼', collapse: '收合程式碼' }
			: { code: '代码', lines: n => n + ' 行', wrap: '换行', copy: '复制', copied: '已复制', selected: '已全选', expand: '展开完整代码', collapse: '收起代码' };
	const narrow = window.matchMedia('(max-width: 768px)');

	document.querySelectorAll('.site-main .entry-content pre').forEach((pre, index) => {
		if (pre.closest('details') || pre.matches('.wp-block-verse, .wp-block-preformatted, .cs-code')) return;
		const code = pre.querySelector(':scope > code');
		if (!code && !pre.matches('.wp-block-code')) return;
		const lines = pre.textContent.trimEnd().split(/\r\n?|\n/).length;
		// Keep single-line sample inputs and outputs compact.
		if (lines < 2) return;

		const match = (pre.className + ' ' + (code?.className || '')).match(/(?:^|\s)(?:language|lang)-([\w+#.-]+)/i);
		const label = code?.dataset.language || pre.dataset.language || match?.[1] || labels.code;
		const bar = document.createElement('div');
		bar.className = 'cs-code-bar';
		const caption = document.createElement('span');
		caption.textContent = label + ' · ' + labels.lines(lines);
		bar.append(caption);

		pre.id ||= 'cs-post-code-' + index;
		pre.classList.add('cs-code');
		pre.before(bar);
		function button(name, text) {
			const control = document.createElement('button');
			control.type = 'button';
			control.className = 'cs-code-' + name;
			control.textContent = text;
			control.setAttribute('aria-controls', pre.id);
			return control;
		}

		const wrap = button('wrap', labels.wrap);
		const copy = button('copy', labels.copy);
		copy.setAttribute('aria-live', 'polite');
		bar.append(wrap, copy);

		function setWrap(enabled) {
			pre.classList.toggle('cs-wrapped', enabled);
			wrap.setAttribute('aria-pressed', String(enabled));
		}
		setWrap(narrow.matches);
		const onResize = event => setWrap(event.matches);
		narrow.addEventListener('change', onResize);
		wrap.addEventListener('click', () => {
			// Once the reader chooses a mode, keep it across orientation changes.
			narrow.removeEventListener('change', onResize);
			setWrap(!pre.classList.contains('cs-wrapped'));
		});

		const toggle = button('toggle', labels.expand);
		function setExpanded(expanded) {
			pre.classList.toggle('cs-code-folded', !expanded);
			toggle.setAttribute('aria-expanded', String(expanded));
			toggle.textContent = expanded ? labels.collapse : labels.expand;
		}
		if (lines > 12) {
			pre.classList.add('cs-foldable');
			pre.after(toggle);
			setExpanded(false);
			toggle.addEventListener('click', () => {
				const expanding = toggle.getAttribute('aria-expanded') === 'false';
				setExpanded(expanding);
				if (!expanding && bar.getBoundingClientRect().top < 0) {
					bar.scrollIntoView({ block: 'start' });
				}
			});
		}

		let timer;
		copy.addEventListener('click', async () => {
			try {
				// Copy source text, including lines beyond the collapsed preview.
				await navigator.clipboard.writeText(pre.textContent);
				copy.textContent = labels.copied;
			} catch {
				// When clipboard access is blocked, leave all lines selected for manual copying.
				if (pre.classList.contains('cs-code-folded')) setExpanded(true);
				window.getSelection().selectAllChildren(pre);
				copy.textContent = labels.selected;
			}
			clearTimeout(timer);
			timer = setTimeout(() => { copy.textContent = labels.copy; }, 2400);
		});
	});
})();
