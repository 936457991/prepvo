(() => {
	'use strict';

	// Keep editor-provided links and native WordPress lightboxes in control.
	if (!window.HTMLDialogElement?.prototype.showModal) return;
	const galleries = document.querySelectorAll('.home .gb-tabs-513a33df .wp-block-gallery');
	if (!galleries.length) return;
	const lang = document.documentElement.lang.toLowerCase();
	const labels = lang.startsWith('en')
		? ['View image', 'Previous image', 'Next image', 'Close']
		: /^zh-(tw|hant)/.test(lang)
			? ['檢視大圖', '上一張', '下一張', '關閉']
			: ['查看大图', '上一张', '下一张', '关闭'];

	function control(label, symbol = '') {
		const button = document.createElement('button');
		button.type = 'button';
		button.setAttribute('aria-label', label);
		button.textContent = symbol;
		return button;
	}

	const dialog = document.createElement('dialog');
	dialog.className = 'cs-viewer';
	dialog.setAttribute('aria-label', labels[0]);
	const bar = document.createElement('div');
	const previous = control(labels[1], '←');
	const next = control(labels[2], '→');
	const close = control(labels[3], '×');
	close.autofocus = true;
	const position = document.createElement('span');
	position.setAttribute('role', 'status');
	bar.append(previous, position, next, close);
	const viewport = document.createElement('div');
	viewport.tabIndex = 0;
	const image = document.createElement('img');
	viewport.append(image);
	dialog.append(bar, viewport);
	const triggers = new WeakMap();
	let images, current;

	function show(index) {
		current = (index + images.length) % images.length;
		const source = images[current];
		image.alt = source.alt;
		image.src = source.dataset.fullUrl || source.dataset.largeFile || source.dataset.src || source.src || source.currentSrc;
		position.textContent = (current + 1) + ' / ' + images.length;
		previous.hidden = next.hidden = images.length === 1;
		viewport.scrollTop = 0;
	}

	for (const gallery of galleries) {
		const items = Array.from(gallery.querySelectorAll('figure.wp-block-image > img'))
			.filter(item => !item.closest('a,button,.wp-lightbox-container') && !item.parentElement.querySelector('a,button'));
		items.forEach((item, index) => {
			const trigger = control(labels[0] + ' · ' + (item.alt || index + 1));
			trigger.className = 'cs-enlarge';
			trigger.setAttribute('aria-haspopup', 'dialog');
			item.after(trigger);
			triggers.set(trigger, { items, index });
		});
	}
	// The site's single-image viewer captures all clicks inside a figure at
	// document level. Only handle our own gallery buttons ahead of that handler.
	window.addEventListener('click', event => {
		const entry = triggers.get(event.target);
		if (!entry) return;
		event.stopPropagation();
		if (!dialog.isConnected) document.body.append(dialog);
		images = entry.items;
		show(entry.index);
		dialog.showModal();
	}, true);
	previous.addEventListener('click', () => show(current - 1));
	next.addEventListener('click', () => show(current + 1));
	dialog.addEventListener('keydown', event => {
		if (event.metaKey || event.ctrlKey || event.altKey) return;
		if (event.key === 'ArrowLeft') show(current - 1);
		if (event.key === 'ArrowRight') show(current + 1);
		if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') event.preventDefault();
	});
	dialog.addEventListener('click', event => {
		if (event.target === dialog || event.target === close) dialog.close();
	});
})();
