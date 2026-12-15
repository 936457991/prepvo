(() => {
	const form = document.getElementById('csvoprep-import');
	const status = document.getElementById('csvoprep-status');
	const results = document.getElementById('csvoprep-results');
	const drop = form.querySelector('.csvoprep-drop');
	const input = form.elements.workbook;
	const button = form.querySelector('[type="submit"]');

	function select(files) {
		results.replaceChildren();
		if (files.length !== 1 || !/\.xlsx$/i.test(files[0].name)) {
			input.value = '';
			status.textContent = '请选择一个 .xlsx 翻译工作簿。';
			return;
		}
		if (files !== input.files) input.files = files;
		status.textContent = '已选择 ' + input.files[0].name + '。点击「校验并导入译文」开始处理。';
	}

	input.addEventListener('change', () => select(input.files));
	drop.addEventListener('dragover', event => {
		event.preventDefault();
		event.dataTransfer.dropEffect = input.disabled ? 'none' : 'copy';
		drop.classList.toggle('is-dragging', !input.disabled);
	});
	drop.addEventListener('dragleave', event => {
		if (!drop.contains(event.relatedTarget)) drop.classList.remove('is-dragging');
	});
	drop.addEventListener('drop', event => {
		event.preventDefault();
		drop.classList.remove('is-dragging');
		if (!input.disabled) select(event.dataTransfer.files);
	});

	async function request(data) {
		const response = await fetch(window.ajaxurl, { method: 'POST', body: data });
		if (!response.ok) throw new Error('请求失败，请刷新页面并重试。');
		const json = await response.json();
		if (!json.success) throw new Error(json.data || '无法读取服务器响应。');
		return json.data;
	}

	form.addEventListener('submit', async event => {
		event.preventDefault();
		if (button.disabled) return;
		const upload = new FormData(form);
		button.disabled = true;
		input.disabled = true;
		results.replaceChildren();
		status.textContent = '正在读取工作簿…';
		try {
			upload.set('action', 'csvoprep_translate_read');
			const articles = await request(upload);
			let completed = 0;
			for (const article of articles) {
				status.textContent = `正在处理 ${completed + 1} / ${articles.length} 篇，请保持页面打开。`;
				const data = new FormData();
				data.set('action', 'csvoprep_translate_article');
				data.set('security', upload.get('security'));
				data.set('article', JSON.stringify(article));
				const item = document.createElement('li');
				try {
					item.textContent = '#' + article.id + '　' + (await request(data)).join('　');
				} catch (error) {
					item.textContent = '#' + article.id + '　' + error.message;
				}
				results.append(item);
				completed++;
			}
			status.textContent = `已处理 ${completed} 篇，请查看下方的导入结果。`;
			input.value = '';
		} catch (error) {
			status.textContent = error.message;
		} finally {
			input.disabled = false;
			button.disabled = false;
		}
	});
})();
