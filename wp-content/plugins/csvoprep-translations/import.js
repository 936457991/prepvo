(() => {
	const form = document.getElementById('csvoprep-import');
	const status = document.getElementById('csvoprep-status');
	const results = document.getElementById('csvoprep-results');

	async function request(data) {
		const response = await fetch(window.ajaxurl, { method: 'POST', body: data });
		if (!response.ok) throw new Error('请求失败，请刷新页面并重试。');
		const json = await response.json();
		if (!json.success) throw new Error(json.data || '无法读取服务器响应。');
		return json.data;
	}

	form.addEventListener('submit', async event => {
		event.preventDefault();
		const button = form.querySelector('[type="submit"]');
		button.disabled = true;
		results.replaceChildren();
		status.textContent = '正在读取工作簿…';
		try {
			const upload = new FormData(form);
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
			status.textContent = `已检查 ${completed} 篇。草稿可在「文章」中预览，修正后可再次导入。`;
		} catch (error) {
			status.textContent = error.message;
		} finally {
			button.disabled = false;
		}
	});
})();
