(() => {
	'use strict';

	const article = document.querySelector('.single-post .inside-article > .entry-content');
	if (!article) return;
	const tools = article.querySelector(':scope > .cs-article-tools');
	const toc = tools?.querySelector('details.cs-toc');
	const end = article.querySelector(':scope > .cs-reading, :scope > .cs-invite');
	const progress = document.createElement('div');
	progress.className = 'cs-read-progress';
	progress.setAttribute('aria-hidden', 'true');
	document.body.append(progress);

	// Keep one set of anchors and the native disclosure as the no-script fallback.
	const sidebar = document.querySelector('#right-sidebar .inside-right-sidebar');
	const dock = document.querySelector('.cs-dock');
	const wide = window.matchMedia('(min-width: 1025px)');
	const mobile = window.matchMedia('(max-width: 768px)');
	const links = Array.from(toc?.querySelectorAll('nav a') || []);
	const sections = links.map(a => document.getElementById(decodeURIComponent(a.hash.slice(1))));
	const nav = toc?.querySelector('nav');
	let active = -1;
	let pending = false;
	let shortcut, dialog;

	function update() {
		pending = false;
		// Fill only across the article text. Sidebar height, related reading and
		// the footer should not change how much remains to be read.
		const bounds = article.getBoundingClientRect();
		const bottom = end ? end.getBoundingClientRect().top : bounds.bottom;
		const visible = window.innerHeight - (dock?.offsetHeight || 0);
		const distance = bottom - bounds.top - visible;
		const fraction = distance > visible / 2 ? Math.min(1, Math.max(0, -bounds.top / distance)) : 0;
		progress.style.transform = 'scaleX(' + fraction + ')';
		if (!toc) return;
		const top = 110 + (document.getElementById('wpadminbar')?.offsetHeight || 0);
		if (shortcut) shortcut.hidden = !mobile.matches || tools.getBoundingClientRect().bottom >= top;
		let next = -1;
		for (let i = 0; i < sections.length; i++) {
			if (sections[i] && sections[i].getBoundingClientRect().top <= top) next = i;
		}
		if (next === active) return;
		links[active]?.removeAttribute('aria-current');
		active = next;
		const link = links[active];
		if (!link) return;
		link.setAttribute('aria-current', 'location');
		if (wide.matches && toc.open && nav.scrollHeight > nav.clientHeight && !toc.matches(':focus-within,:hover')) {
			const offset = link.getBoundingClientRect().top - nav.getBoundingClientRect().top;
			if (offset < 0 || offset + link.offsetHeight > nav.clientHeight) nav.scrollTop += offset - 12;
		}
	}
	function schedule() {
		if (pending) return;
		pending = true;
		requestAnimationFrame(update);
	}
	window.addEventListener('resize', schedule);
	window.addEventListener('scroll', schedule, { passive: true });
	window.addEventListener('load', schedule);
	if (window.ResizeObserver) new ResizeObserver(schedule).observe(article);
	schedule();
	if (!toc) return;

	function position() {
		dialog?.close();
		if (wide.matches && sidebar) {
			sidebar.prepend(toc);
			toc.open = true;
		} else {
			tools.append(toc);
			toc.open = false;
		}
		schedule();
	}

	// After the inline contents scroll out of view, offer a chapter picker
	// from the existing mobile contact bar. Preserve native fragment navigation.
	if (dock && window.HTMLDialogElement?.prototype.showModal) {
		const lang = document.documentElement.lang.toLowerCase();
		const english = lang.startsWith('en');
		const traditional = /^zh-(tw|hant)/.test(lang);
		shortcut = document.createElement('button');
		shortcut.type = 'button';
		shortcut.hidden = true;
		shortcut.className = 'cs-chapters';
		shortcut.textContent = english ? 'Contents' : traditional ? '目錄' : '目录';
		shortcut.setAttribute('aria-haspopup', 'dialog');
		dock.prepend(shortcut);
		dialog = document.createElement('dialog');
		dialog.className = 'cs-chapter-sheet';
		const title = nav.getAttribute('aria-label');
		dialog.setAttribute('aria-label', title);
		const head = document.createElement('div');
		head.textContent = title;
		const close = document.createElement('button');
		close.type = 'button';
		close.textContent = '×';
		close.setAttribute('aria-label', english ? 'Close' : traditional ? '關閉' : '关闭');
		head.append(close);
		dialog.append(head);
		document.body.append(dialog);
		shortcut.addEventListener('click', () => {
			dialog.querySelector('nav')?.remove();
			dialog.append(nav.cloneNode(true));
			dialog.showModal();
			dialog.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest' });
		});
		dialog.addEventListener('click', event => {
			if (event.target === dialog || event.target.closest('button, a')) dialog.close();
		});
	}
	toc.addEventListener('click', event => {
		if (!wide.matches && event.target.closest('a') && !event.ctrlKey && !event.metaKey && !event.shiftKey) toc.open = false;
	});
	wide.addEventListener('change', position);
	mobile.addEventListener('change', () => dialog?.close());
	position();
})();
