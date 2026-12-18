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
		let response;
		try {
			response = await fetch(window.ajaxurl, { method: 'POST', body: data });
		} catch {
			throw new Error('连接中断，请检查网络和服务器状态。');
		}
		const json = await response.json().catch(() => null);
		if (!response.ok || !json?.success || !Array.isArray(json.data)) {
			// Never display an HTML error page or a login screen as an import result.
			const detail = typeof json?.data === 'string' ? json.data : '';
			const code = response.ok ? '' : `HTTP ${response.status}　`;
			if (detail) throw new Error(code + detail);
			if (response.status === 403 || response.redirected || json === -1) {
				throw new Error(code + '请重新登录或刷新后台页面后再试。');
			}
			if (response.status === 413) throw new Error(code + '工作簿超过服务器上传限制，请分批导入。');
			if (response.status >= 500) throw new Error(code + '服务器处理失败，请核对该时间的 PHP 错误日志。');
			throw new Error(code + '服务器未返回有效的导入结果。');
		}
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
		let writing = false;
		try {
			upload.set('action', 'csvoprep_translate_read');
			const articles = await request(upload);
			writing = true;
			let completed = 0;
			let failed = 0;
			for (const article of articles) {
				status.textContent = `正在写入 #${article.id}（${completed + 1} / ${articles.length}），请保持页面打开。`;
				const data = new FormData();
				data.set('action', 'csvoprep_translate_article');
				data.set('security', upload.get('security'));
				data.set('article', JSON.stringify(article));
				const item = document.createElement('li');
				try {
					item.textContent = '#' + article.id + '　' + (await request(data)).join('　');
				} catch (error) {
					failed++;
					item.textContent = '#' + article.id + '　写入请求失败：' + error.message;
				}
				results.append(item);
				completed++;
			}
			const summary = failed ? `其中 ${failed} 个写入请求失败。` : '';
			status.textContent = `已处理 ${completed} 篇。${summary}请查看下方各语言的导入结果。`;
			input.value = '';
		} catch (error) {
			status.textContent = (writing ? '导入中断，请核对下方结果。' : '读取工作簿失败，尚未写入文章。') + error.message;
		} finally {
			input.disabled = false;
			button.disabled = false;
		}
	});
})();
