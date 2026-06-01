document.addEventListener('DOMContentLoaded', function () {
	document.documentElement.classList.add('kbs-has-js');

	const copyButton = document.querySelector('[data-kbs-copy]');
	const status = document.querySelector('.kbs-inline-status');
	const noticesRoot = document.querySelector('[data-kbs-notices]');
	const drawers = Array.from(document.querySelectorAll('[data-kbs-drawer]'));
	const deleteModal = document.querySelector('[data-kbs-delete-modal]');

	function setBodyPanelState() {
		const isOpen = drawers.some(function (drawer) {
			return drawer.classList.contains('is-open');
		});
		const hasModalOpen = deleteModal && deleteModal.classList.contains('is-open');

		document.body.classList.toggle('kbs-panel-open', Boolean(isOpen || hasModalOpen));
	}

	function appendNotice(message, type) {
		if (!noticesRoot || !message) {
			return;
		}

		const notice = document.createElement('div');
		notice.className = 'kbs-notice ' + ('error' === type ? 'is-error' : 'is-success');
		notice.innerHTML =
			'<span></span>' +
			'<button type="button" class="kbs-notice-dismiss" data-kbs-dismiss-notice><span class="screen-reader-text">Dismiss notice</span><span aria-hidden="true">&times;</span></button>';
		notice.querySelector('span').textContent = message;
		noticesRoot.appendChild(notice);
	}

	function parseRecord(drawer) {
		try {
			return JSON.parse(drawer.getAttribute('data-kbs-default-record') || '{}');
		} catch (error) {
			return {};
		}
	}

	function updateHistory(url) {
		if (window.history && window.history.replaceState && url) {
			window.history.replaceState({}, '', url);
		}
	}

	function getField(form, fieldName) {
		return form.querySelector('[name="' + fieldName + '"]');
	}

	function setFieldValue(field, value) {
		if (!field) {
			return;
		}

		const normalizedValue = null === value || typeof value === 'undefined' ? '' : String(value);

		if ('checkbox' === field.type) {
			field.checked = '1' === normalizedValue || 'true' === normalizedValue;
			return;
		}

		field.value = normalizedValue;
	}

	function syncFormWithRecord(drawer, payload) {
		const form = drawer.querySelector('[data-kbs-record-form]');
		const title = drawer.querySelector('[data-kbs-panel-title]');
		const submitButton = form ? form.querySelector('[type="submit"]') : null;
		const defaults = parseRecord(drawer);
		const record = Object.assign({}, defaults, payload.record || {});

		if (!form) {
			return;
		}

		form.querySelectorAll('[data-kbs-field]').forEach(function (field) {
			setFieldValue(field, record[field.name]);
		});

		const recordField = form.querySelector('[data-kbs-record-id]');
		if (recordField) {
			recordField.value = record.id ? String(record.id) : '';
		}

		if (title) {
			title.textContent = payload.title || '';
		}

		if (submitButton) {
			const submitLabel = payload.submit_label || submitButton.getAttribute('data-kbs-submit-label') || submitButton.value || submitButton.textContent || '';
			const submitText = submitButton.querySelector('.kbs-button-text');

			if (submitText) {
				submitText.textContent = submitLabel;
			} else if ('INPUT' === submitButton.tagName) {
				submitButton.value = submitLabel;
			} else {
				submitButton.textContent = submitLabel;
			}

			submitButton.setAttribute('data-kbs-submit-label', submitLabel);
			delete submitButton.dataset.kbsOriginalText;
		}
	}

	function openDrawer(drawer, url) {
		drawers.forEach(function (panel) {
			panel.classList.remove('is-open');
			panel.hidden = true;
		});
		drawer.hidden = false;
		drawer.classList.add('is-open');
		setBodyPanelState();
		updateHistory(url);
	}

	function closeDrawer(drawer, url) {
		drawer.classList.remove('is-open');
		drawer.hidden = true;
		setBodyPanelState();
		updateHistory(url);
	}

	function setLoadingState(drawer, isLoading) {
		drawer.classList.toggle('is-loading', isLoading);
	}

	function setActionLoading(button, isLoading) {
		if (!button) {
			return;
		}

		const textNode = button.querySelector('.kbs-button-text');
		const loadingText = button.getAttribute('data-kbs-loading-text') || 'Working...';

		if (isLoading) {
			if (!button.dataset.kbsOriginalText) {
				button.dataset.kbsOriginalText = textNode ? textNode.textContent : (button.value || button.textContent || '');
			}

			if (textNode) {
				textNode.textContent = loadingText;
			} else if ('INPUT' === button.tagName) {
				button.value = loadingText;
			} else {
				button.textContent = loadingText;
			}

			button.classList.add('kbs-is-loading');
			button.setAttribute('aria-busy', 'true');
			if ('disabled' in button) {
				button.disabled = true;
			}
			return;
		}

		const originalText = button.dataset.kbsOriginalText;
		if (originalText) {
			if (textNode) {
				textNode.textContent = originalText;
			} else if ('INPUT' === button.tagName) {
				button.value = originalText;
			} else {
				button.textContent = originalText;
			}
		}

		button.classList.remove('kbs-is-loading');
		button.removeAttribute('aria-busy');
		if ('disabled' in button) {
			button.disabled = false;
		}
	}

	function fetchRecord(module, recordId) {
		const url = new URL(kbsAdmin.ajaxUrl);
		url.searchParams.set('action', 'kbs_get_admin_record');
		url.searchParams.set('nonce', kbsAdmin.recordNonce);
		url.searchParams.set('module', module);
		if (recordId) {
			url.searchParams.set('record_id', recordId);
		}

		return fetch(url.toString(), { credentials: 'same-origin' })
			.then(function (response) {
				return response.json();
			})
			.then(function (payload) {
				if (!payload || !payload.success) {
					throw new Error(payload && payload.data && payload.data.message ? payload.data.message : kbsAdmin.loadError);
				}

				return payload.data;
			});
	}

	function handleOpenPanel(event) {
		const trigger = event.currentTarget;
		event.preventDefault();
		const module = trigger.getAttribute('data-kbs-module');
		const mode = trigger.getAttribute('data-kbs-mode') || 'add';
		const recordId = trigger.getAttribute('data-kbs-record-id') || '';
		const drawer = document.querySelector('[data-kbs-drawer][data-kbs-module="' + module + '"]');

		if (!drawer) {
			return;
		}


		setActionLoading(trigger, true);
		setLoadingState(drawer, true);

		if ("add" === mode) {
			const defaults = parseRecord(drawer);

			syncFormWithRecord(drawer, {
				record: defaults,
				title: drawer.getAttribute("data-kbs-add-title"),
				submit_label: drawer.getAttribute("data-kbs-add-submit"),
			});

			const recordField = drawer.querySelector("[data-kbs-record-id]");
			if (recordField) {
				recordField.value = "";
			}

			setTimeout(function () {
				setLoadingState(drawer, false);
				setActionLoading(trigger, false);
				openDrawer(
					drawer,
					trigger.getAttribute("data-kbs-url") || window.location.href,
				);
			}, 180);
			return;
		}
		fetchRecord(module, recordId)
			.then(function (payload) {
				if ('edit' === mode) {
					payload.title = payload.title || drawer.getAttribute('data-kbs-edit-title');
					payload.submit_label = payload.submit_label || drawer.getAttribute('data-kbs-edit-submit') || 'Update Record';
				}

				syncFormWithRecord(drawer, payload);
				openDrawer(
					drawer,
					trigger.getAttribute("data-kbs-url") || window.location.href,
				);
			})
			.catch(function (error) {
				appendNotice(error.message || kbsAdmin.loadError, 'error');
			})
			.finally(function () {
				setLoadingState(drawer, false);
				setActionLoading(trigger, false);
			});
	}

	function bindFormSubmits() {
		document.querySelectorAll('[data-kbs-record-form]').forEach(function (form) {
			form.addEventListener('submit', function () {
				const submitButton = form.querySelector('[data-kbs-form-submit]') || form.querySelector('[type="submit"]');
				setActionLoading(submitButton, true);
				form.querySelectorAll('button, a.button, input[type="submit"]').forEach(function (control) {
					if (control !== submitButton) {
						control.classList.add('is-disabled');
						control.setAttribute('aria-disabled', 'true');
					}
				});
			});
		});
	}

	function bindPanels() {
		document.querySelectorAll('[data-kbs-open-panel]').forEach(function (trigger) {
			trigger.addEventListener('click', handleOpenPanel);
		});

		document.querySelectorAll('[data-kbs-close-panel]').forEach(function (trigger) {
			trigger.addEventListener('click', function (event) {
				const drawer = trigger.closest('[data-kbs-drawer]');
				if (!drawer) {
					return;
				}

				event.preventDefault();
				closeDrawer(drawer, trigger.href);
			});
		});
	}

	function bindFilters() {
		document.querySelectorAll('[data-kbs-table-tools]').forEach(function (toolbar) {
			const card = toolbar.closest('.kbs-card');
			const searchInput = toolbar.querySelector('[data-kbs-search-input]');
			const statusFilter = toolbar.querySelector('[data-kbs-status-filter]');
			const rows = card ? Array.from(card.querySelectorAll('[data-kbs-row]')) : [];
			const noResults = card ? card.querySelector('[data-kbs-no-results]') : null;

			if (!card || !rows.length) {
				return;
			}

			function applyFilters() {
				const searchTerm = searchInput ? searchInput.value.trim().toLowerCase() : '';
				const statusTerm = statusFilter ? statusFilter.value : 'all';
				let visibleCount = 0;

				rows.forEach(function (row) {
					const matchesSearch = !searchTerm || (row.getAttribute('data-kbs-search') || '').indexOf(searchTerm) !== -1;
					const matchesStatus = 'all' === statusTerm || (row.getAttribute('data-kbs-status') || '') === statusTerm;
					const isVisible = matchesSearch && matchesStatus;

					row.hidden = !isVisible;
					if (isVisible) {
						visibleCount += 1;
					}
				});

				if (noResults) {
					noResults.hidden = visibleCount > 0;
					noResults.classList.toggle('is-hidden', visibleCount > 0);
				}
			}

			if (searchInput) {
				searchInput.addEventListener('input', applyFilters);
			}
			if (statusFilter) {
				statusFilter.addEventListener('change', applyFilters);
			}

			applyFilters();
		});
	}

	function bindDeleteModal() {
		if (!deleteModal) {
			return;
		}

		const confirmLink = deleteModal.querySelector('[data-kbs-delete-confirm]');
		const message = deleteModal.querySelector('[data-kbs-delete-message]');

		function closeDeleteModal() {
			deleteModal.classList.remove('is-open');
			deleteModal.hidden = true;
			setBodyPanelState();
		}

		document.querySelectorAll('[data-kbs-confirm-delete]').forEach(function (trigger) {
			trigger.addEventListener('click', function (event) {
				event.preventDefault();
				const label = trigger.getAttribute('data-kbs-record-label');

				if (confirmLink) {
					confirmLink.href = trigger.href;
				}
				if (message) {
					message.textContent = label
						? kbsAdmin.deleteBody + ' ' + label
						: kbsAdmin.deleteBody;
				}

				deleteModal.hidden = false;
				deleteModal.classList.add('is-open');
				setBodyPanelState();
			});
		});

		if (confirmLink) {
			confirmLink.addEventListener('click', function () {
				setActionLoading(confirmLink, true);
				deleteModal.querySelectorAll('[data-kbs-close-delete]').forEach(function (button) {
					button.classList.add('is-disabled');
					button.setAttribute('aria-disabled', 'true');
				});
			});
		}

		deleteModal.querySelectorAll('[data-kbs-close-delete]').forEach(function (trigger) {
			trigger.addEventListener('click', function () {
				closeDeleteModal();
			});
		});
	}

	function bindNoticeDismiss() {
		document.addEventListener('click', function (event) {
			const trigger = event.target.closest('[data-kbs-dismiss-notice]');
			if (!trigger) {
				return;
			}

			const notice = trigger.closest('.kbs-notice');
			if (notice) {
				notice.remove();
			}
		});
	}

	if (copyButton && status) {
		copyButton.addEventListener('click', async function () {
			const value = copyButton.getAttribute('data-kbs-copy') || '';

			try {
				if (navigator.clipboard && value) {
					await navigator.clipboard.writeText(value);
					status.textContent = kbsAdmin.copied;
					return;
				}
			} catch (error) {
				// Fall through to the manual hint below.
			}

			status.textContent = kbsAdmin.failed;
		});
	}

	document.addEventListener('keydown', function (event) {
		if ('Escape' !== event.key) {
			return;
		}

		drawers.forEach(function (drawer) {
			if (drawer.classList.contains('is-open')) {
				const closeLink = drawer.querySelector('[data-kbs-close-panel]');
				closeDrawer(drawer, closeLink ? closeLink.href : window.location.href);
			}
		});

		if (deleteModal && deleteModal.classList.contains('is-open')) {
			deleteModal.classList.remove('is-open');
			deleteModal.hidden = true;
			setBodyPanelState();
		}
	});

	bindPanels();
	bindFormSubmits();
	bindFilters();
	bindDeleteModal();
	bindNoticeDismiss();
	setBodyPanelState();
});

// KBS private booking link and gap-request workflow actions.
document.addEventListener('DOMContentLoaded', function () {
	function kbsAppendNotice(message, type) {
		const noticesRoot = document.querySelector('[data-kbs-notices]');
		if (!noticesRoot || !message) {
			return;
		}

		const notice = document.createElement('div');
		notice.className = 'kbs-notice ' + ('error' === type ? 'is-error' : 'is-success');
		notice.innerHTML = '<span></span><button type="button" class="kbs-notice-dismiss" data-kbs-dismiss-notice><span class="screen-reader-text">Dismiss notice</span><span aria-hidden="true">&times;</span></button>';
		notice.querySelector('span').textContent = message;
		noticesRoot.appendChild(notice);
		notice.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
	}

	function kbsSetButtonLoading(button, isLoading) {
		if (!button) {
			return;
		}

		const text = button.querySelector('.kbs-button-text') || button;

		if (isLoading) {
			if (!button.dataset.originalText) {
				button.dataset.originalText = text.textContent;
			}
			text.textContent = button.getAttribute('data-kbs-loading-text') || 'Working...';
			button.disabled = true;
			button.classList.add('kbs-is-loading');
			button.setAttribute('aria-busy', 'true');
		} else {
			text.textContent = button.dataset.originalText || text.textContent;
			button.disabled = false;
			button.classList.remove('kbs-is-loading');
			button.removeAttribute('aria-busy');
		}
	}

	function kbsSetWorkflowButtonsLoading(activeButton, isLoading) {
		const reviewModal = document.querySelector('[data-kbs-review-modal]');
		if (!reviewModal) {
			return;
		}

		reviewModal.querySelectorAll('[data-kbs-workflow-decision]').forEach(function (button) {
			if (button === activeButton) {
				kbsSetButtonLoading(button, isLoading);
			} else {
				button.disabled = isLoading;
				button.classList.toggle('is-disabled', isLoading);
			}
		});
	}

	const reviewModal = document.querySelector('[data-kbs-review-modal]');
	let activeReviewRequestId = '';
	let workflowIsProcessing = false;

	function kbsSetWorkflowMessage(message, type) {
		if (!reviewModal) {
			return;
		}
		const box = reviewModal.querySelector('[data-kbs-review-message]');
		if (!box) {
			return;
		}
		box.className = 'kbs-workflow-message ' + (type ? 'is-' + type : '');
		box.textContent = message || '';
		box.hidden = !message;
	}

	function kbsOpenReviewModal(trigger) {
		if (!reviewModal) {
			return;
		}

		activeReviewRequestId = trigger.getAttribute('data-kbs-request-id') || '';
		const summary = reviewModal.querySelector('[data-kbs-review-summary]');
		const details = reviewModal.querySelector('[data-kbs-review-details]');
		const price = reviewModal.querySelector('[data-kbs-review-final-price]');
		const note = reviewModal.querySelector('[data-kbs-review-admin-note]');
		const estimate = trigger.getAttribute('data-kbs-estimate') || '0.00';

		if (summary) {
			summary.textContent = 'Review request #' + activeReviewRequestId + ', set final demo price, then approve or reject.';
		}
		if (details) {
			details.innerHTML = '' +
				'<div><span>Customer</span><strong>' + (trigger.getAttribute('data-kbs-customer') || 'Guest') + '</strong></div>' +
				'<div><span>Type</span><strong>' + (trigger.getAttribute('data-kbs-type') || 'Request') + '</strong></div>' +
				'<div><span>Dates</span><strong>' + (trigger.getAttribute('data-kbs-dates') || '—') + '</strong></div>' +
				'<div><span>Route</span><strong>' + (trigger.getAttribute('data-kbs-route') || '—') + '</strong></div>';
		}
		if (price) {
			price.value = estimate;
		}
		if (note) {
			note.value = '';
		}

		workflowIsProcessing = false;
		kbsSetWorkflowMessage('', '');
		reviewModal.hidden = false;
		reviewModal.classList.add('is-open');
		document.body.classList.add('kbs-panel-open');
	}

	function kbsCloseReviewModal(event) {
		if (event) {
			event.preventDefault();
		}
		if (!reviewModal || workflowIsProcessing) {
			return;
		}
		reviewModal.classList.remove('is-open');
		reviewModal.hidden = true;
		document.body.classList.remove('kbs-panel-open');
		activeReviewRequestId = '';
	}

	function kbsSubmitWorkflow(button, decision) {
		if (workflowIsProcessing) {
			return;
		}

		if (!activeReviewRequestId) {
			kbsSetWorkflowMessage('Please select a request first.', 'error');
			return;
		}

		const price = reviewModal.querySelector('[data-kbs-review-final-price]');
		const note = reviewModal.querySelector('[data-kbs-review-admin-note]');
		const formData = new FormData();
		formData.append('action', 'kbs_process_gap_request');
		formData.append('nonce', kbsAdmin.workflowNonce || '');
		formData.append('request_id', activeReviewRequestId);
		formData.append('decision', decision);
		formData.append('final_price', price ? price.value : '0');
		formData.append('admin_note', note ? note.value : '');

		workflowIsProcessing = true;
		kbsSetWorkflowMessage('Processing request. Please wait...', 'info');
		kbsSetWorkflowButtonsLoading(button, true);

		fetch(kbsAdmin.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: formData
		})
			.then(function (response) { return response.json(); })
			.then(function (payload) {
				if (!payload || !payload.success) {
					throw new Error(payload && payload.data && payload.data.message ? payload.data.message : 'Workflow action failed.');
				}

				const message = payload.data.message || 'Request processed successfully.';
				kbsSetWorkflowMessage(message + ' Refreshing list...', 'success');
				kbsAppendNotice(message, 'success');

				setTimeout(function () {
					window.location.reload();
				}, 1400);
			})
			.catch(function (error) {
				workflowIsProcessing = false;
				kbsSetWorkflowButtonsLoading(button, false);
				kbsSetWorkflowMessage(error.message || 'Workflow action failed.', 'error');
				kbsAppendNotice(error.message || 'Workflow action failed.', 'error');
			});
	}

	document.querySelectorAll('[data-kbs-review-request]').forEach(function (button) {
		button.addEventListener('click', function (event) {
			event.preventDefault();
			kbsSetButtonLoading(button, true);
			setTimeout(function () {
				kbsSetButtonLoading(button, false);
				kbsOpenReviewModal(button);
			}, 180);
		});
	});

	if (reviewModal) {
		reviewModal.querySelectorAll('[data-kbs-close-review]').forEach(function (button) {
			button.addEventListener('click', kbsCloseReviewModal);
		});
		reviewModal.querySelectorAll('[data-kbs-workflow-decision]').forEach(function (button) {
			button.addEventListener('click', function (event) {
				event.preventDefault();
				kbsSubmitWorkflow(button, button.getAttribute('data-kbs-workflow-decision') || 'approve');
			});
		});
	}

	document.querySelectorAll('[data-kbs-generate-booking-link]').forEach(function (button) {
		button.addEventListener('click', function (event) {
			event.preventDefault();

			const requestId = button.getAttribute('data-kbs-request-id') || '';
			const formData = new FormData();
			formData.append('action', 'kbs_generate_booking_link');
			formData.append('nonce', kbsAdmin.bookingNonce || '');
			formData.append('request_id', requestId);

			kbsAppendNotice('Generating private booking link...', 'success');
			kbsSetButtonLoading(button, true);

			fetch(kbsAdmin.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: formData
			})
				.then(function (response) { return response.json(); })
				.then(function (payload) {
					if (!payload || !payload.success) {
						throw new Error(payload && payload.data && payload.data.message ? payload.data.message : 'Could not generate booking link.');
					}

					kbsAppendNotice((payload.data.message || 'Private booking link generated.') + ' Refreshing list...', 'success');
					setTimeout(function () {
						window.location.reload();
					}, 1200);
				})
				.catch(function (error) {
					kbsAppendNotice(error.message || 'Could not generate booking link.', 'error');
					kbsSetButtonLoading(button, false);
				});
		});
	});


	document.querySelectorAll('[data-kbs-delete-gap-request]').forEach(function (button) {
		button.addEventListener('click', function (event) {
			event.preventDefault();

			if (!window.confirm((kbsAdmin && kbsAdmin.deleteGapConfirm) || 'Delete this gap request? This action cannot be undone.')) {
				return;
			}

			const requestId = button.getAttribute('data-kbs-request-id') || '';
			const formData = new FormData();
			formData.append('action', 'kbs_delete_gap_request');
			formData.append('nonce', kbsAdmin.deleteGapNonce || '');
			formData.append('request_id', requestId);

			kbsAppendNotice('Deleting gap request...', 'success');
			kbsSetButtonLoading(button, true);

			fetch(kbsAdmin.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: formData
			})
				.then(function (response) { return response.json(); })
				.then(function (payload) {
					if (!payload || !payload.success) {
						throw new Error(payload && payload.data && payload.data.message ? payload.data.message : 'Could not delete this request.');
					}

					kbsAppendNotice((payload.data.message || 'Gap request deleted.') + ' Refreshing list...', 'success');
					setTimeout(function () {
						window.location.reload();
					}, 1000);
				})
				.catch(function (error) {
					kbsAppendNotice(error.message || 'Could not delete this request.', 'error');
					kbsSetButtonLoading(button, false);
				});
		});
	});

	document.querySelectorAll('[data-kbs-copy-booking-link]').forEach(function (button) {
		button.addEventListener('click', async function (event) {
			event.preventDefault();
			const url = button.getAttribute('data-kbs-copy-booking-link') || '';
			try {
				if (navigator.clipboard && url) {
					await navigator.clipboard.writeText(url);
					kbsAppendNotice('Private booking link copied.', 'success');
					return;
				}
			} catch (error) {}
			kbsAppendNotice('Copy manually: ' + url, 'success');
		});
	});
});
