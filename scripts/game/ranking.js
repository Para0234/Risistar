$(function () {
	const tip = document.getElementById('stats-change');
	if (!tip) return;
	document.body.appendChild(tip);
	let active = null;

	function close() {
		if (!active) return;
		active.setAttribute('aria-expanded', 'false');
		active.removeAttribute('aria-describedby');
		active = null;
		tip.hidden = true;
	}

	function open(button) {
		if (active === button) return;
		close();
		active = button;
		tip.dataset.direction = button.dataset.direction;
		tip.querySelector('strong').textContent = button.dataset.points;
		tip.querySelector('small').textContent = button.dataset.detail;
		tip.hidden = false;
		button.setAttribute('aria-expanded', 'true');
		button.setAttribute('aria-describedby', tip.id);

		const row = button.closest('tr').getBoundingClientRect();
		const score = button.getBoundingClientRect();
		const width = tip.offsetWidth;
		const height = tip.offsetHeight;
		const above = row.top - height - 5;
		const beside = getComputedStyle(button.closest('tr')).display === 'table-row' && score.left > width + 18;
		const y = beside ? score.top + (score.height - height) / 2 : (above >= 6 ? above : row.bottom + 5);
		const x = beside ? score.left - width - 12 : score.right - width;
		tip.style.top = Math.max(6, Math.min(y, window.innerHeight - height - 6)) + 'px';
		tip.style.left = Math.max(6, Math.min(x, document.documentElement.clientWidth - width - 6)) + 'px';
	}

	document.querySelectorAll('.stats-score').forEach(button => {
		button.addEventListener('pointerenter', event => {
			if (event.pointerType === 'mouse') open(button);
		});
		button.addEventListener('pointerleave', event => {
			if (event.pointerType === 'mouse' && active === button) close();
		});
		button.addEventListener('focus', () => {
			if (button.matches(':focus-visible')) open(button);
		});
		button.addEventListener('blur', () => {
			if (active === button) close();
		});
		button.addEventListener('click', event => {
			if (active === button && event.pointerType !== 'mouse') close();
			else open(button);
		});
	});
	document.addEventListener('click', event => {
		if (event.target !== active) close();
	});
	document.addEventListener('keydown', event => {
		if (event.key === 'Escape') close();
	});
	window.addEventListener('resize', close);
	window.addEventListener('scroll', close, true);
});
