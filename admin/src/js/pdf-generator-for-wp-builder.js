(function ($) {
	'use strict';

	if (typeof pgfw_pdf_builder_param === 'undefined') {
		return;
	}

	var param = pgfw_pdf_builder_param;
	var data = param.data || { post_types: {}, layouts: {}, meta_fields: {}, templates: [], page_size: { width: 794, height: 1123 } };
	var pageSize = data.page_size || { width: 794, height: 1123 };
	var templates = data.templates || [];

	// Working copy of every post type's pages/blocks/background/watermark, keyed
	// by post type. Starts from whatever was saved, and edits only persist when
	// "Save Layout" is clicked.
	var layoutsByType = {};
	Object.keys(data.post_types || {}).concat(Object.keys(data.form_documents || {})).forEach(function (postType) {
		var saved = (data.layouts && data.layouts[postType]) || {};
		var savedPages = saved.pages;
		layoutsByType[postType] = {
			pages: (Array.isArray(savedPages) && savedPages.length ? savedPages : [{ blocks: [] }]).map(function (page) {
				return { blocks: Array.isArray(page.blocks) ? page.blocks.slice() : [] };
			}),
			background_color: saved.background_color || '',
			watermark: $.extend({ enable: false, text: '', color: '#999999', opacity: 0.2, font_size: 60 }, saved.watermark || {})
		};
	});

	var currentPostType = Object.keys(data.post_types || {})[0] || '';
	var currentPageIndex = 0;
	var selectedBlockId = null;
	var blockCounter = 0;
	var SNAP = 10;

	function currentLayout() {
		if (!layoutsByType[currentPostType]) {
			layoutsByType[currentPostType] = { pages: [{ blocks: [] }], background_color: '', watermark: { enable: false, text: '', color: '#999999', opacity: 0.2, font_size: 60 } };
		}
		return layoutsByType[currentPostType];
	}

	function currentPages() {
		var layout = currentLayout();
		if (!layout.pages.length) {
			layout.pages = [{ blocks: [] }];
		}
		return layout.pages;
	}

	function currentBlocks() {
		var pages = currentPages();
		if (currentPageIndex >= pages.length) {
			currentPageIndex = pages.length - 1;
		}
		return pages[currentPageIndex].blocks;
	}

	function findBlock(id) {
		var blocks = currentBlocks();
		for (var i = 0; i < blocks.length; i++) {
			if (blocks[i].id === id) {
				return blocks[i];
			}
		}
		return null;
	}

	function snapVal(v) {
		if (!$('#pgfw-pdf-builder-snap').is(':checked')) {
			return v;
		}
		return Math.round(v / SNAP) * SNAP;
	}

	function newBlockDefaults(type) {
		blockCounter++;
		return {
			id: 'pgfw_block_' + Date.now() + '_' + blockCounter,
			type: type,
			x: 40,
			y: 40,
			width: type === 'image' ? 150 : (type === 'rectangle' ? 200 : 220),
			height: type === 'image' ? 150 : (type === 'rectangle' ? 4 : (type === 'signature' ? 80 : (type === 'field' ? 40 : 30))),
			font_size: 14,
			color: '#000000',
			align: 'left',
			bold: false,
			italic: false,
			background_color: type === 'rectangle' ? '#dddddd' : '',
			border_width: 0,
			border_color: '#000000',
			source: type === 'image' ? 'featured_image' : (type === 'text' ? 'static' : (type === 'signature' ? 'drawn' : '')),
			content: type === 'text' ? 'Text' : '',
			meta_key: '',
			label: type === 'signature' ? 'Signature' : '',
			field_type: type === 'field' ? 'text' : '',
			field_name: type === 'field' ? 'field_' + blockCounter : '',
			options: ''
		};
	}

	function escapeHtml(str) {
		return $('<div>').text(str == null ? '' : str).html();
	}

	// A block's *actual* text color often only makes sense against the
	// background it was designed for (e.g. white text meant to sit on a
	// colored header rectangle). Once a block is moved, resized, or simply
	// happens to land over a different part of the canvas while editing, that
	// same color can become invisible (white-on-white) - the block's binding
	// is still correct, it just can't be *seen* in the editor. This badge is
	// always rendered with its own fixed, high-contrast style (independent of
	// the block's color/background) so every block's binding stays visibly
	// identifiable no matter where it sits or what colors it uses. It has no
	// effect on the actual generated PDF - that still uses the block's real
	// styling, exactly as configured.
	function blockBadgeHtml(block) {
		var label = '';
		if ('text' === block.type) {
			var sourceLabels = {
				static: 'Static Text',
				post_title: 'Post Title',
				post_date: 'Post Date',
				post_author: 'Post Author',
				post_excerpt: 'Post Excerpt',
				post_content: 'Post Content'
			};
			label = sourceLabels[block.source] || 'Text';
		} else if ('meta' === block.type) {
			label = 'Meta: ' + (block.meta_key || '(none selected)');
		} else if ('image' === block.type) {
			label = 'featured_image' === block.source ? 'Featured Image' : 'Image';
		} else if ('signature' === block.type) {
			label = 'field' === block.source ? 'Signature: ' + (block.meta_key || '(no field)') : 'Signature';
		} else if ('field' === block.type) {
			label = ((data.field_types || {})[block.field_type] || 'Field') + ': ' + (block.field_name || '');
		} else {
			label = '';
		}
		var cond = hasConditions(block) ? '<span class="pgfw-pdf-block__badge pgfw-pdf-block__badge--cond" title="Conditional">' + ('hide' === block.conditions.action ? 'Hide if' : 'Show if') + '</span>' : '';
		return (label ? '<span class="pgfw-pdf-block__badge">' + escapeHtml(label) + '</span>' : '') + cond;
	}

	function blockPreviewHtml(block) {
		var badge = blockBadgeHtml(block);

		if (block.type === 'rectangle') {
			return badge;
		}
		if (block.type === 'signature') {
			var sig = ('field' !== block.source && /^data:image\//.test(block.content || '')) ? '<img src="' + escapeHtml(block.content) + '" alt="" style="max-width:100%;max-height:100%;" />' : '<span class="pgfw-pdf-block__placeholder">&#9998; ' + escapeHtml(block.label || 'Signature') + '</span>';
			return badge + '<div class="pgfw-pdf-block__signature">' + sig + '</div>';
		}
		if (block.type === 'field') {
			var mark = 'checkbox' === block.field_type ? '&#9744; ' + escapeHtml(block.label || '') : escapeHtml(block.content || block.label || '');
			return badge + '<div class="pgfw-pdf-block__field pgfw-pdf-block__field--' + escapeHtml(block.field_type || 'text') + '">' + mark + '</div>';
		}
		if (block.type === 'image') {
			if (block.source === 'featured_image') {
				return badge + '<div class="pgfw-pdf-block__placeholder">Featured Image</div>';
			}
			if (block.content) {
				return badge + '<img src="' + block.content + '" alt="" style="width:100%;height:100%;object-fit:cover;" />';
			}
			return badge + '<div class="pgfw-pdf-block__placeholder">' + (param.i18n.upload_image || 'Choose Image') + '</div>';
		}
		if (block.type === 'meta') {
			var label = block.label ? block.label : '';
			var key = block.meta_key ? block.meta_key : '(select a meta key)';
			return badge + '<div>' + escapeHtml(label) + '<em>{' + escapeHtml(key) + '}</em></div>';
		}
		var sourceLabels = {
			static: block.content || 'Text',
			post_title: '{Post Title}',
			post_date: '{Post Date}',
			post_author: '{Post Author}',
			post_excerpt: '{Post Excerpt}',
			post_content: '{Post Content}'
		};
		return badge + '<div>' + escapeHtml(sourceLabels[block.source] || block.content || 'Text') + '</div>';
	}

	function blockCssVars(block) {
		var css = {
			left: block.x + 'px',
			top: block.y + 'px',
			width: block.width + 'px',
			height: block.height + 'px'
		};
		if (block.type !== 'rectangle' && block.type !== 'image') {
			css.fontSize = block.font_size + 'px';
			css.color = block.color;
			css.textAlign = block.align;
			css.fontWeight = block.bold ? 'bold' : 'normal';
			css.fontStyle = block.italic ? 'italic' : 'normal';
		}
		css.backgroundColor = block.background_color || '';
		css.border = block.border_width ? (block.border_width + 'px solid ' + (block.border_color || '#000')) : '';
		return css;
	}

	function renderPageTabs() {
		var $tabs = $('#pgfw-pdf-builder-page-tabs');
		$tabs.empty();
		currentPages().forEach(function (page, idx) {
			var $tab = $('<button type="button" class="pgfw-pdf-builder-page-tab' + (idx === currentPageIndex ? ' is-active' : '') + '">' + (idx + 1) + '</button>');
			$tab.on('click', function () {
				currentPageIndex = idx;
				selectedBlockId = null;
				renderPageTabs();
				renderCanvas();
				renderProperties();
			});
			$tabs.append($tab);
		});
	}

	function renderCanvas() {
		var $canvas = $('#pgfw-pdf-builder-canvas');
		var layout = currentLayout();
		$canvas.css({
			width: pageSize.width + 'px',
			height: pageSize.height + 'px',
			backgroundColor: layout.background_color || '#ffffff'
		});
		$canvas.empty();

		if (layout.watermark && layout.watermark.enable && layout.watermark.text) {
			$canvas.append(
				$('<div class="pgfw-pdf-builder-watermark"></div>')
					.text(layout.watermark.text)
					.css({
						color: layout.watermark.color || '#999999',
						opacity: layout.watermark.opacity != null ? layout.watermark.opacity : 0.2,
						fontSize: (layout.watermark.font_size || 60) + 'px'
					})
			);
		}

		currentBlocks().forEach(function (block) {
			var $el = $('<div class="pgfw-pdf-block pgfw-pdf-block--' + block.type + '" data-id="' + block.id + '"></div>')
				.css(blockCssVars(block))
				.append($('<div class="pgfw-pdf-block__inner"></div>').html(blockPreviewHtml(block)));

			var $remove = $('<span class="pgfw-pdf-block__remove" title="Remove">&times;</span>');
			$remove.on('click', function (e) {
				e.stopPropagation();
				removeBlock(block.id);
			});
			$el.append($remove);

			if (block.id === selectedBlockId) {
				$el.addClass('is-selected');
			}

			// Only toggle the selection classes here - a full renderCanvas()
			// on mousedown would destroy this element before jQuery UI can
			// start dragging or resizing it.
			$el.on('mousedown', function (e) {
				if ($(e.target).closest('.pgfw-pdf-block__remove').length) {
					return;
				}
				markSelected(block.id);
			});

			// Attach before initialising jQuery UI: on a detached element the
			// stylesheet's position:absolute isn't applied yet, so draggable
			// would force an inline position:relative and blocks would stack
			// in normal flow (new blocks end up pushed off the page).
			$canvas.append($el);

			$el.draggable({
				containment: 'parent',
				stop: function (event, ui) {
					block.x = snapVal(ui.position.left);
					block.y = snapVal(ui.position.top);
					renderCanvas();
				}
			});
			$el.resizable({
				containment: 'parent',
				minWidth: 4,
				minHeight: 4,
				stop: function (event, ui) {
					block.width = snapVal(ui.size.width);
					block.height = snapVal(ui.size.height);
					renderCanvas();
				}
			});
		});
	}

	function removeBlock(id) {
		if (!window.confirm(param.i18n.confirm_delete || 'Remove this block?')) {
			return;
		}
		var blocks = currentBlocks();
		var idx = -1;
		for (var i = 0; i < blocks.length; i++) {
			if (blocks[i].id === id) {
				idx = i;
				break;
			}
		}
		if (idx > -1) {
			blocks.splice(idx, 1);
		}
		if (selectedBlockId === id) {
			selectedBlockId = null;
			$('#pgfw-pdf-builder-block-actions').hide();
		}
		renderCanvas();
		renderProperties();
	}

	function selectBlock(id) {
		selectedBlockId = id;
		renderCanvas();
		renderProperties();
		$('#pgfw-pdf-builder-block-actions').toggle(!!id);
	}

	// Select a block without rebuilding the canvas, so an in-progress
	// drag/resize on that block is not interrupted.
	function markSelected(id) {
		if (selectedBlockId === id) {
			return;
		}
		selectedBlockId = id;
		$('#pgfw-pdf-builder-canvas .pgfw-pdf-block').each(function () {
			$(this).toggleClass('is-selected', $(this).data('id') === id);
		});
		renderProperties();
		$('#pgfw-pdf-builder-block-actions').toggle(!!id);
	}

	function addBlock(type, x, y) {
		var block = newBlockDefaults(type);
		if (typeof x === 'number' && typeof y === 'number') {
			block.x = Math.max(0, Math.min(snapVal(x), pageSize.width - block.width));
			block.y = Math.max(0, Math.min(snapVal(y), pageSize.height - block.height));
		}
		currentBlocks().push(block);
		selectBlock(block.id);
	}

	function bindSignaturePad($panel, block) {
		var canvas = $panel.find('.pgfw-signature-pad').get(0);
		if (!canvas) {
			return;
		}
		var ctx = canvas.getContext('2d');
		var drawing = false;
		var dirty = false;
		ctx.lineWidth = 2;
		ctx.lineCap = 'round';
		ctx.lineJoin = 'round';
		ctx.strokeStyle = '#111111';
		if (/^data:image\//.test(block.content || '')) {
			var img = new Image();
			img.onload = function () {
				var scale = Math.min(canvas.width / img.width, canvas.height / img.height, 1);
				ctx.drawImage(img, (canvas.width - img.width * scale) / 2, (canvas.height - img.height * scale) / 2, img.width * scale, img.height * scale);
			};
			img.src = block.content;
		}
		var point = function (e) {
			var r = canvas.getBoundingClientRect();
			return { x: (e.clientX - r.left) * (canvas.width / r.width), y: (e.clientY - r.top) * (canvas.height / r.height) };
		};
		var save = function () {
			if (!dirty) {
				return;
			}
			dirty = false;
			block.content = trimmedPng(canvas);
			renderCanvas();
		};
		canvas.addEventListener('pointerdown', function (e) {
			e.preventDefault();
			drawing = true;
			canvas.setPointerCapture(e.pointerId);
			var p = point(e);
			ctx.beginPath();
			ctx.moveTo(p.x, p.y);
			ctx.lineTo(p.x + 0.1, p.y + 0.1);
			ctx.stroke();
			dirty = true;
		});
		canvas.addEventListener('pointermove', function (e) {
			if (!drawing) {
				return;
			}
			var p = point(e);
			ctx.lineTo(p.x, p.y);
			ctx.stroke();
		});
		['pointerup', 'pointercancel', 'pointerleave'].forEach(function (ev) {
			canvas.addEventListener(ev, function () {
				if (drawing) {
					drawing = false;
					save();
				}
			});
		});
		$panel.find('.pgfw-signature-clear').on('click', function (e) {
			e.preventDefault();
			ctx.clearRect(0, 0, canvas.width, canvas.height);
			block.content = '';
			renderCanvas();
		});
	}

	// Crop the drawing to its ink so it scales nicely into the block.
	function trimmedPng(canvas) {
		var ctx = canvas.getContext('2d');
		var px = ctx.getImageData(0, 0, canvas.width, canvas.height).data;
		var minX = canvas.width, minY = canvas.height, maxX = -1, maxY = -1;
		for (var y = 0; y < canvas.height; y++) {
			for (var x = 0; x < canvas.width; x++) {
				if (px[(y * canvas.width + x) * 4 + 3] > 0) {
					if (x < minX) { minX = x; }
					if (x > maxX) { maxX = x; }
					if (y < minY) { minY = y; }
					if (y > maxY) { maxY = y; }
				}
			}
		}
		if (maxX < 0) {
			return '';
		}
		var pad = 4;
		minX = Math.max(0, minX - pad);
		minY = Math.max(0, minY - pad);
		maxX = Math.min(canvas.width - 1, maxX + pad);
		maxY = Math.min(canvas.height - 1, maxY + pad);
		var out = document.createElement('canvas');
		out.width = maxX - minX + 1;
		out.height = maxY - minY + 1;
		out.getContext('2d').drawImage(canvas, minX, minY, out.width, out.height, 0, 0, out.width, out.height);
		return out.toDataURL('image/png');
	}

	function hasConditions(block) {
		return !!(block.conditions && Array.isArray(block.conditions.rules) && block.conditions.rules.length);
	}

	function conditionFieldSuggestions(postType) {
		var list = ['post.title', 'post.excerpt', 'post.status', 'post.author', 'post.categories', 'post.tags', 'post.type'];
		metaFieldOptions(postType).forEach(function (key) {
			list.push('meta:' + key);
		});
		return list;
	}

	function conditionsHtml(block) {
		var c = block.conditions || {};
		var rules = Array.isArray(c.rules) ? c.rules : [];
		var ops = data.operators || {};
		var html = '<div class="pgfw-pdf-builder-field pgfw-pdf-builder-conditions"><label>Visibility</label>';
		html += '<datalist id="pgfw-cond-fields">' + conditionFieldSuggestions(currentPostType).map(function (f) {
			return '<option value="' + escapeHtml(f) + '"></option>';
		}).join('') + '</datalist>';
		if (rules.length) {
			html += '<div class="pgfw-pdf-builder-field--row">'
				+ '<select data-cond="action"><option value="show"' + ('hide' !== c.action ? ' selected' : '') + '>Show if</option><option value="hide"' + ('hide' === c.action ? ' selected' : '') + '>Hide if</option></select>'
				+ '<select data-cond="match"><option value="all"' + ('any' !== c.match ? ' selected' : '') + '>all match</option><option value="any"' + ('any' === c.match ? ' selected' : '') + '>any matches</option></select>'
				+ '</div>';
		} else {
			html += '<p class="description">Always shown.</p>';
		}
		rules.forEach(function (rule, i) {
			var opHtml = Object.keys(ops).map(function (k) {
				return '<option value="' + escapeHtml(k) + '"' + (k === rule.operator ? ' selected' : '') + '>' + escapeHtml(ops[k]) + '</option>';
			}).join('');
			var noValue = 'empty' === rule.operator || 'not_empty' === rule.operator;
			html += '<div class="pgfw-pdf-builder-cond-rule" data-rule="' + i + '">'
				+ '<input type="text" list="pgfw-cond-fields" data-rule-field="field" placeholder="meta:key or post.title" value="' + escapeHtml(rule.field || '') + '" />'
				+ '<select data-rule-field="operator">' + opHtml + '</select>'
				+ (noValue ? '<span></span>' : '<input type="text" data-rule-field="value" placeholder="Value" value="' + escapeHtml(rule.value || '') + '" />')
				+ '<button type="button" class="pgfw-btn pgfw-btn--ghost pgfw-cond-remove" aria-label="Remove rule">&times;</button>'
				+ '</div>';
		});
		html += '<button type="button" class="pgfw-btn pgfw-btn--ghost pgfw-cond-add">+ Add condition</button></div>';
		return html;
	}

	function bindConditions($panel, block) {
		var ensure = function () {
			if (!block.conditions || !Array.isArray(block.conditions.rules)) {
				block.conditions = { action: 'show', match: 'all', rules: [] };
			}
			return block.conditions;
		};
		$panel.find('.pgfw-cond-add').on('click', function (e) {
			e.preventDefault();
			ensure().rules.push({ field: '', operator: 'is', value: '' });
			renderProperties();
			renderCanvas();
		});
		$panel.find('.pgfw-cond-remove').on('click', function (e) {
			e.preventDefault();
			ensure().rules.splice(parseInt($(this).closest('[data-rule]').data('rule'), 10), 1);
			if (!block.conditions.rules.length) {
				block.conditions = {};
			}
			renderProperties();
			renderCanvas();
		});
		$panel.find('[data-cond]').on('change', function () {
			ensure()[$(this).data('cond')] = $(this).val();
			renderCanvas();
		});
		$panel.find('[data-rule-field]').on('change input', function (e) {
			var $f = $(this);
			var rule = ensure().rules[parseInt($f.closest('[data-rule]').data('rule'), 10)];
			if (!rule) {
				return;
			}
			rule[$f.data('rule-field')] = $f.val();
			if ('operator' === $f.data('rule-field') && 'change' === e.type) {
				renderProperties();
			}
		});
	}

	function metaFieldOptions(postType) {
		return (data.meta_fields && data.meta_fields[postType]) || [];
	}

	function field(type, name, label, value, options) {
		var out = '<div class="pgfw-pdf-builder-field"><label>' + escapeHtml(label) + '</label><select data-field="' + name + '">';
		options.forEach(function (opt) {
			out += '<option value="' + escapeHtml(opt[0]) + '"' + (opt[0] === value ? ' selected' : '') + '>' + escapeHtml(opt[1]) + '</option>';
		});
		out += '</select></div>';
		return out;
	}

	function checkboxRow(name, label, value) {
		return '<div class="pgfw-pdf-builder-field"><label><input type="checkbox" data-field="' + name + '"' + (value ? ' checked' : '') + ' /> ' + escapeHtml(label) + '</label></div>';
	}

	function renderProperties() {
		var $panel = $('#pgfw-pdf-builder-properties');
		var block = selectedBlockId ? findBlock(selectedBlockId) : null;

		if (!block) {
			$panel.html('<p class="description">Select a block on the canvas to edit its properties.</p>');
			return;
		}

		var html = '';

		if (block.type === 'text') {
			html += field('select', 'source', 'Source', block.source, [
				['static', 'Static Text'],
				['post_title', 'Post Title'],
				['post_date', 'Post Date'],
				['post_author', 'Post Author'],
				['post_excerpt', 'Post Excerpt'],
				['post_content', 'Post Content']
			]);
			if (block.source === 'static') {
				html += '<div class="pgfw-pdf-builder-field">'
					+ '<label>Text</label>'
					+ '<div class="pgfw-pdf-builder-format-row">'
					+ '<button type="button" class="pgfw-btn pgfw-btn--ghost pgfw-btn--sm" id="pgfw-format-bold"><b>B</b></button>'
					+ '<button type="button" class="pgfw-btn pgfw-btn--ghost pgfw-btn--sm" id="pgfw-format-italic"><i>I</i></button>'
					+ '</div>'
					+ '<textarea data-field="content" rows="3">' + escapeHtml(block.content) + '</textarea>'
					+ '</div>';
			}
			html += '<div class="pgfw-pdf-builder-field pgfw-pdf-builder-field--row">'
				+ '<div><label>Font size</label><input type="number" min="1" data-field="font_size" value="' + block.font_size + '" /></div>'
				+ '<div><label>Color</label><input type="text" class="pgfw-color-field" data-field="color" value="' + escapeHtml(block.color) + '" /></div>'
				+ '</div>';
			html += field('select', 'align', 'Align', block.align, [['left', 'Left'], ['center', 'Center'], ['right', 'Right']]);
			html += checkboxRow('bold', 'Bold', block.bold) + checkboxRow('italic', 'Italic', block.italic);
		} else if (block.type === 'meta') {
			var options = metaFieldOptions(currentPostType).filter(function (key) {
				return key !== '' && key != null;
			}).map(function (key) {
				return [key, key];
			});
			html += field('select', 'meta_key', 'Meta Field', block.meta_key, options.length ? [['', 'Select a meta field']].concat(options) : [['', 'No meta fields found for this post type']]);
			html += '<div class="pgfw-pdf-builder-field"><label>Label (optional prefix)</label><input type="text" data-field="label" value="' + escapeHtml(block.label) + '" /></div>';
			html += '<div class="pgfw-pdf-builder-field pgfw-pdf-builder-field--row">'
				+ '<div><label>Font size</label><input type="number" min="1" data-field="font_size" value="' + block.font_size + '" /></div>'
				+ '<div><label>Color</label><input type="text" class="pgfw-color-field" data-field="color" value="' + escapeHtml(block.color) + '" /></div>'
				+ '</div>';
		} else if (block.type === 'signature') {
			html += field('select', 'source', 'Signature', block.source, [
				['drawn', 'Draw a signature'],
				['field', 'From a field (form, meta, smart tag)']
			]);
			if ('field' === block.source) {
				html += '<div class="pgfw-pdf-builder-field"><label>Field</label><input type="text" list="pgfw-cond-fields" data-field="meta_key" placeholder="meta:signature or form.field.signature" value="' + escapeHtml(block.meta_key) + '" />'
					+ '<p class="description">Holds an image URL, data URL or attachment ID.</p></div>';
			} else {
				html += '<div class="pgfw-pdf-builder-field"><label>Draw below</label><canvas class="pgfw-signature-pad" width="300" height="110"></canvas>'
					+ '<button type="button" class="pgfw-btn pgfw-btn--ghost pgfw-btn--sm pgfw-signature-clear">Clear</button></div>';
			}
			html += '<div class="pgfw-pdf-builder-field"><label>Caption under the line</label><input type="text" data-field="label" value="' + escapeHtml(block.label) + '" /></div>';
			html += '<div class="pgfw-pdf-builder-field"><label>Line color</label><input type="text" class="pgfw-color-field" data-field="color" value="' + escapeHtml(block.color) + '" /></div>';
		} else if (block.type === 'field') {
			var ft = data.field_types || { text: 'Text', textarea: 'Multi-line text', checkbox: 'Checkbox', select: 'Dropdown' };
			html += field('select', 'field_type', 'Field type', block.field_type, Object.keys(ft).map(function (k) { return [k, ft[k]]; }));
			html += '<div class="pgfw-pdf-builder-field"><label>Field name</label><input type="text" data-field="field_name" value="' + escapeHtml(block.field_name) + '" /></div>';
			html += '<div class="pgfw-pdf-builder-field"><label>' + ('checkbox' === block.field_type ? 'Checkbox text' : 'Label (optional)') + '</label><input type="text" data-field="label" value="' + escapeHtml(block.label) + '" /></div>';
			if ('select' === block.field_type) {
				html += '<div class="pgfw-pdf-builder-field"><label>Options (comma separated)</label><input type="text" data-field="options" value="' + escapeHtml(block.options) + '" /></div>';
			}
			html += '<div class="pgfw-pdf-builder-field"><label>' + ('checkbox' === block.field_type ? 'Checked by default (yes / no or smart tag)' : 'Default value (smart tags allowed)') + '</label><input type="text" data-field="content" value="' + escapeHtml(block.content) + '" /></div>';
			html += '<div class="pgfw-pdf-builder-field pgfw-pdf-builder-field--row">'
				+ '<div><label>Font size</label><input type="number" min="1" data-field="font_size" value="' + block.font_size + '" /></div>'
				+ '<div><label>Color</label><input type="text" class="pgfw-color-field" data-field="color" value="' + escapeHtml(block.color) + '" /></div>'
				+ '</div>';
			html += '<p class="description">' + (data.acroform ? 'Fillable in the PDF (current engine supports form fields).' : 'Shown as a static box. Switch the render engine to mPDF (Pro) for fillable PDF fields.') + '</p>';
		} else if (block.type === 'image') {
			html += field('select', 'source', 'Source', block.source, [
				['featured_image', 'Featured Image'],
				['static', 'Choose Image']
			]);
			if (block.source === 'static') {
				html += '<div class="pgfw-pdf-builder-field"><button type="button" class="pgfw-btn pgfw-btn--ghost" id="pgfw-pdf-builder-choose-image">' + (param.i18n.upload_image || 'Choose Image') + '</button></div>';
			}
		}

		html += '<div class="pgfw-pdf-builder-field pgfw-pdf-builder-field--row">'
			+ '<div><label>' + (block.type === 'rectangle' ? 'Fill color' : 'Background') + '</label><input type="text" class="pgfw-color-field" data-field="background_color" value="' + escapeHtml(block.background_color) + '" /></div>'
			+ '<div><label>Border width</label><input type="number" min="0" data-field="border_width" value="' + block.border_width + '" /></div>'
			+ '</div>';
		html += '<div class="pgfw-pdf-builder-field pgfw-pdf-builder-field--row">'
			+ '<div><label>Border color</label><input type="text" class="pgfw-color-field" data-field="border_color" value="' + escapeHtml(block.border_color) + '" /></div>'
			+ '</div>';

		html += '<div class="pgfw-pdf-builder-field pgfw-pdf-builder-field--row">'
			+ '<div><label>X</label><input type="number" data-field="x" value="' + block.x + '" /></div>'
			+ '<div><label>Y</label><input type="number" data-field="y" value="' + block.y + '" /></div>'
			+ '</div>'
			+ '<div class="pgfw-pdf-builder-field pgfw-pdf-builder-field--row">'
			+ '<div><label>Width</label><input type="number" min="1" data-field="width" value="' + block.width + '" /></div>'
			+ '<div><label>Height</label><input type="number" min="1" data-field="height" value="' + block.height + '" /></div>'
			+ '</div>';

		html += conditionsHtml(block);

		$panel.html(html);
		bindConditions($panel, block);
		if (block.type === 'signature') {
			bindSignaturePad($panel, block);
		}

		$panel.find('.pgfw-color-field').wpColorPicker({
			change: function () {
				setTimeout(function () {
					$panel.find('.pgfw-color-field').each(function () {
						var $f = $(this);
						block[$f.data('field')] = $f.wpColorPicker('color');
					});
					renderCanvas();
				}, 10);
			}
		});

		$panel.find('[data-field]').on('change input', function () {
			var $f = $(this);
			var name = $f.data('field');
			var val = $f.is(':checkbox') ? $f.is(':checked') : $f.val();
			if (['x', 'y', 'width', 'height', 'font_size', 'border_width'].indexOf(name) !== -1) {
				val = parseInt(val, 10) || 0;
			}
			block[name] = val;
			if (name === 'source' || name === 'field_type') {
				renderProperties();
			}
			renderCanvas();
		});

		$panel.find('#pgfw-pdf-builder-choose-image').on('click', function (e) {
			e.preventDefault();
			var frame = wp.media({
				title: param.i18n.upload_image || 'Choose Image',
				library: { type: 'image' },
				multiple: false,
				button: { text: param.i18n.use_image || 'Use Image' }
			});
			frame.on('select', function () {
				var attachment = frame.state().get('selection').first().toJSON();
				block.content = attachment.url;
				renderCanvas();
			});
			frame.open();
		});

		$panel.find('#pgfw-format-bold').on('click', function (e) {
			e.preventDefault();
			wrapSelection($panel.find('[data-field="content"]')[0], '<strong>', '</strong>', block);
		});
		$panel.find('#pgfw-format-italic').on('click', function (e) {
			e.preventDefault();
			wrapSelection($panel.find('[data-field="content"]')[0], '<em>', '</em>', block);
		});
	}

	function wrapSelection(textarea, open, close, block) {
		if (!textarea) {
			return;
		}
		var start = textarea.selectionStart;
		var end = textarea.selectionEnd;
		var val = textarea.value;
		var wrapped = val.slice(0, start) + open + val.slice(start, end) + close + val.slice(end);
		textarea.value = wrapped;
		block.content = wrapped;
		renderCanvas();
	}

	function reorderSelected(toFront) {
		if (!selectedBlockId) {
			return;
		}
		var blocks = currentBlocks();
		var idx = -1;
		for (var i = 0; i < blocks.length; i++) {
			if (blocks[i].id === selectedBlockId) {
				idx = i;
				break;
			}
		}
		if (idx === -1) {
			return;
		}
		var block = blocks.splice(idx, 1)[0];
		if (toFront) {
			blocks.push(block);
		} else {
			blocks.unshift(block);
		}
		renderCanvas();
	}

	function duplicateSelected() {
		var block = selectedBlockId ? findBlock(selectedBlockId) : null;
		if (!block) {
			return;
		}
		blockCounter++;
		var copy = $.extend({}, block, {
			id: 'pgfw_block_' + Date.now() + '_' + blockCounter,
			x: block.x + SNAP,
			y: block.y + SNAP
		});
		currentBlocks().push(copy);
		selectedBlockId = copy.id;
		renderCanvas();
		renderProperties();
	}

	function refreshPageMetaControls() {
		var layout = currentLayout();
		$('#pgfw-pdf-builder-bg-color').val(layout.background_color || '').trigger('change');
		$('#pgfw-pdf-builder-watermark-enable').prop('checked', !!layout.watermark.enable);
		$('#pgfw-pdf-builder-watermark-text').val(layout.watermark.text || '');
		$('#pgfw-pdf-builder-watermark-color').val(layout.watermark.color || '#999999').trigger('change');
		$('#pgfw-pdf-builder-watermark-size').val(layout.watermark.font_size || 60);
		$('#pgfw-pdf-builder-watermark-opacity').val(layout.watermark.opacity != null ? layout.watermark.opacity : 0.2);
		$('#pgfw-pdf-builder-watermark-fields').toggle(!!layout.watermark.enable);
	}

	var TPL_REF_WIDTH = 794;
	var TPL_REF_HEIGHT = 1123;
	var TPL_THUMB_WIDTH = 168;

	function renderTemplateGrid() {
		var $grid = $('#pgfw-pdf-builder-template-grid');
		$grid.empty();

		var scale = TPL_THUMB_WIDTH / TPL_REF_WIDTH;
		var thumbHeight = Math.round(TPL_REF_HEIGHT * scale);

		templates.forEach(function (tpl) {
			var $card = $('<div class="pgfw-template-card"></div>');
			var $thumb = $('<div class="pgfw-template-card__thumb"></div>').css({
				width: TPL_THUMB_WIDTH + 'px',
				height: thumbHeight + 'px'
			});

			(tpl.blocks || []).forEach(function (block) {
				var $mini = $('<div class="pgfw-template-card__block pgfw-template-card__block--' + block.type + '"></div>').css({
					left: Math.round((block.x || 0) * scale) + 'px',
					top: Math.round((block.y || 0) * scale) + 'px',
					width: Math.max(2, Math.round((block.width || 0) * scale)) + 'px',
					height: Math.max(2, Math.round((block.height || 0) * scale)) + 'px'
				});

				if (block.type === 'rectangle' || block.type === 'image') {
					$mini.css('background-color', block.background_color || (block.type === 'image' ? '#cbd5e1' : '#e5e7eb'));
					if (block.border_width) {
						$mini.css('border', '1px solid ' + (block.border_color || '#000'));
					}
				} else {
					// Text / meta blocks: too small to render legible text at
					// this scale, so show a colored bar (using the block's own
					// background, or its text color at reduced opacity) that
					// still communicates where content sits and roughly how
					// prominent/colorful it is.
					$mini.css('background-color', block.background_color || block.color || '#333333');
					if (!block.background_color) {
						$mini.css('opacity', 0.55);
					}
				}

				$thumb.append($mini);
			});

			var $name = $('<div class="pgfw-template-card__name"></div>').text(tpl.name);
			$card.append($thumb).append($name);
			$card.on('click', function () {
				applyTemplate(tpl);
			});
			$grid.append($card);
		});
	}

	function applyTemplate(tpl) {
		blockCounter++;
		var blocks = (tpl.blocks || []).map(function (b) {
			return $.extend({}, b, { id: 'pgfw_block_' + Date.now() + '_' + (blockCounter++) });
		});
		currentPages()[currentPageIndex].blocks = blocks;
		currentLayout().background_color = '';
		selectedBlockId = null;
		$('#pgfw-pdf-builder-template-modal').hide();
		renderCanvas();
		renderProperties();
		refreshPageMetaControls();
	}

	function saveLayout() {
		var $status = $('#pgfw-pdf-builder-status');
		var savedType = currentPostType;
		var title = '';
		if (savedType === 'form_new') {
			title = window.prompt(param.i18n.form_name || 'Name of the form document:', '');
			if (title === null) {
				return;
			}
		}
		$status.text('...');

		var layout = currentLayout();

		$.post(param.ajaxurl, {
			action: 'pgfw_save_pdf_builder_layout',
			nonce: param.nonce,
			post_type: savedType,
			title: title,
			enable: $('#pgfw-pdf-builder-enable').is(':checked') ? 'yes' : 'no',
			pages: JSON.stringify(currentPages()),
			background_color: layout.background_color || '',
			watermark: JSON.stringify(layout.watermark)
		}).done(function (response) {
			if (response && response.success) {
				$status.text((response.data && response.data.message) || param.i18n.saved || 'Layout saved.');
				if (savedType === 'form_new' && response.data && response.data.document_id) {
					// Go on editing the saved document; "New form document" starts empty again.
					var key = 'form_' + response.data.document_id;
					layoutsByType[key] = layoutsByType.form_new;
					delete layoutsByType.form_new;
					$('#pgfw-pdf-builder-post-type option[value="form_new"]').after($('<option>').val(key).text(response.data.title));
					if (currentPostType === 'form_new') {
						currentPostType = key;
						$('#pgfw-pdf-builder-post-type').val(key);
					}
				}
			} else {
				$status.text(param.i18n.save_error || 'Could not save the layout. Please try again.');
			}
		}).fail(function () {
			$status.text(param.i18n.save_error || 'Could not save the layout. Please try again.');
		}).always(function () {
			setTimeout(function () {
				$status.text('');
			}, 3000);
		});
	}

	$(function () {
		if (!$('#pgfw-pdf-builder-app').length) {
			return;
		}

		renderPageTabs();
		renderCanvas();
		renderProperties();
		renderTemplateGrid();
		refreshPageMetaControls();

		$('.pgfw-color-field').wpColorPicker();

		$('#pgfw-pdf-builder-post-type').on('change', function () {
			currentPostType = $(this).val();
			currentPageIndex = 0;
			selectedBlockId = null;
			renderPageTabs();
			renderCanvas();
			renderProperties();
			refreshPageMetaControls();
		});

		// Palette blocks: click to add at the default spot, or drag onto the canvas.
		$('.pgfw-pdf-builder-add').on('click', function () {
			addBlock($(this).data('type'));
		}).draggable({
			cancel: false, // Palette items are <button>s, which jQuery UI skips by default.
			helper: 'clone',
			appendTo: 'body',
			zIndex: 100000,
			revert: 'invalid',
			revertDuration: 150,
			cursor: 'move',
			cursorAt: { left: 10, top: 10 }
		});

		$('#pgfw-pdf-builder-canvas').droppable({
			accept: '.pgfw-pdf-builder-add',
			tolerance: 'pointer',
			drop: function (event, ui) {
				var offset = $(this).offset();
				addBlock(ui.draggable.data('type'), ui.offset.left - offset.left, ui.offset.top - offset.top);
			}
		});

		$('#pgfw-pdf-builder-add-page').on('click', function () {
			currentPages().push({ blocks: [] });
			currentPageIndex = currentPages().length - 1;
			selectedBlockId = null;
			renderPageTabs();
			renderCanvas();
			renderProperties();
		});

		$('#pgfw-pdf-builder-delete-page').on('click', function () {
			var pages = currentPages();
			if (pages.length <= 1) {
				window.alert('A layout needs at least one page.');
				return;
			}
			if (!window.confirm('Delete this page and everything on it?')) {
				return;
			}
			pages.splice(currentPageIndex, 1);
			currentPageIndex = Math.max(0, currentPageIndex - 1);
			selectedBlockId = null;
			renderPageTabs();
			renderCanvas();
			renderProperties();
		});

		$('#pgfw-pdf-builder-clear').on('click', function () {
			if (!window.confirm('Remove every block on this page?')) {
				return;
			}
			currentPages()[currentPageIndex].blocks = [];
			selectedBlockId = null;
			renderCanvas();
			renderProperties();
		});

		$('#pgfw-pdf-builder-duplicate').on('click', duplicateSelected);
		$('#pgfw-pdf-builder-front').on('click', function () { reorderSelected(true); });
		$('#pgfw-pdf-builder-back').on('click', function () { reorderSelected(false); });
		$('#pgfw-pdf-builder-delete').on('click', function () {
			if (selectedBlockId) {
				removeBlock(selectedBlockId);
			}
		});

		// Delete / Backspace removes the selected block, unless the admin is
		// typing in a field (properties panel, color pickers, etc.).
		$(document).on('keydown', function (e) {
			if (!selectedBlockId || (e.key !== 'Delete' && e.key !== 'Backspace')) {
				return;
			}
			if ($(e.target).is('input, textarea, select, [contenteditable]') || $('#pgfw-pdf-builder-template-modal').is(':visible')) {
				return;
			}
			e.preventDefault();
			removeBlock(selectedBlockId);
		});

		$('#pgfw-pdf-builder-save').on('click', saveLayout);

		$('#pgfw-pdf-builder-canvas').on('click', function (e) {
			if (e.target === this) {
				selectBlock(null);
			}
		});

		// Page background color.
		$('#pgfw-pdf-builder-bg-color').wpColorPicker({
			change: function () {
				setTimeout(function () {
					currentLayout().background_color = $('#pgfw-pdf-builder-bg-color').wpColorPicker('color') || '';
					renderCanvas();
				}, 10);
			},
			clear: function () {
				currentLayout().background_color = '';
				renderCanvas();
			}
		});

		// Watermark controls.
		$('#pgfw-pdf-builder-watermark-enable').on('change', function () {
			currentLayout().watermark.enable = $(this).is(':checked');
			$('#pgfw-pdf-builder-watermark-fields').toggle(currentLayout().watermark.enable);
			renderCanvas();
		});
		$('#pgfw-pdf-builder-watermark-text').on('input', function () {
			currentLayout().watermark.text = $(this).val();
			renderCanvas();
		});
		$('#pgfw-pdf-builder-watermark-color').wpColorPicker({
			change: function () {
				setTimeout(function () {
					currentLayout().watermark.color = $('#pgfw-pdf-builder-watermark-color').wpColorPicker('color') || '#999999';
					renderCanvas();
				}, 10);
			}
		});
		$('#pgfw-pdf-builder-watermark-size').on('input', function () {
			currentLayout().watermark.font_size = parseInt($(this).val(), 10) || 60;
			renderCanvas();
		});
		$('#pgfw-pdf-builder-watermark-opacity').on('input', function () {
			currentLayout().watermark.opacity = parseFloat($(this).val());
			renderCanvas();
		});

		// Template gallery modal.
		$('#pgfw-pdf-builder-open-templates').on('click', function () {
			$('#pgfw-pdf-builder-template-modal').show();
		});
		$('#pgfw-pdf-builder-close-templates, .pgfw-pdf-builder-modal__backdrop').on('click', function () {
			$('#pgfw-pdf-builder-template-modal').hide();
		});

		// Small API for add-ons (e.g. AI layout generation): read the context, replace the current post type's layout.
		window.pgfwBuilder = {
			postType: function () {
				return currentPostType;
			},
			pageSize: function () {
				return pageSize;
			},
			metaFields: function () {
				return (data.meta_fields && data.meta_fields[currentPostType]) || [];
			},
			applyLayout: function (layout) {
				layout = layout || {};
				var pages = (Array.isArray(layout.pages) && layout.pages.length ? layout.pages : [{ blocks: [] }]).map(function (page) {
					return {
						blocks: (Array.isArray(page.blocks) ? page.blocks : []).map(function (b) {
							return $.extend({}, b, { id: 'pgfw_block_' + Date.now() + '_' + (blockCounter++) });
						})
					};
				});
				layoutsByType[currentPostType] = {
					pages: pages,
					background_color: layout.background_color || '',
					watermark: $.extend({ enable: false, text: '', color: '#999999', opacity: 0.2, font_size: 60 }, layout.watermark || {})
				};
				currentPageIndex = 0;
				selectedBlockId = null;
				renderPageTabs();
				renderCanvas();
				renderProperties();
				refreshPageMetaControls();
			}
		};
		$(document).trigger('pgfw-builder-ready');
	});
})(jQuery);
