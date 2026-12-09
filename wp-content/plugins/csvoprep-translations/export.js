(() => {
	const form = document.getElementById('csvoprep-custom-export');
	const articles = Array.from(form.querySelectorAll('input[type="checkbox"]'));
	const download = form.querySelector('[type="submit"]');
	const status = form.querySelector('[role="status"]');
	const limit = Number(form.dataset.limit);

	function updateSelection() {
		const selected = articles.filter(article => article.checked).length;
		status.textContent = `已选 ${selected} / ${limit} 篇`;
		download.disabled = selected === 0 || selected > limit;
		for (const article of articles) {
			article.disabled = selected >= limit && !article.checked;
		}
	}

	form.addEventListener('change', updateSelection);
	form.addEventListener('reset', () => requestAnimationFrame(updateSelection));
	window.addEventListener('pageshow', updateSelection);
	updateSelection();
})();
