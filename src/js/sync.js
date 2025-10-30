/**
 * LLMS Friendly Sync functionality
 * Handles the database sync process with progress tracking
 */

document.addEventListener('DOMContentLoaded', function() {
	// Only run on sync-related pages
	const syncProgressNotice = document.getElementById('sync-progress-notice');
	const continueButton = document.getElementById('continue-sync-btn');
	const stopButton = document.getElementById('stop-sync-btn');
	
	// Exit if no sync elements are present
	if (!syncProgressNotice && !continueButton && !stopButton) {
		return;
	}

	let isProcessing = false;
	let syncStopped = false;
	
	// Get localized strings from wp_localize_script
	const strings = window.ambiscaleLlmsFriendlySync || {};
	
	function updateProgress(response) {
		if (response.processed !== undefined && response.total !== undefined) {
			const percentage = response.total > 0 ? Math.round((response.processed / response.total) * 100 * 10) / 10 : 0;
			
			// Update progress text in the specific element
			const progressText = document.getElementById('sync-progress-text');
			if (progressText) {
				progressText.textContent = strings.syncInProgress + 
					response.processed + strings.of + 
					response.total + strings.postsProcessed + 
					percentage + '%)';
			}
			
			// Update progress bar
			const progressFill = document.querySelector('.llms-progress-fill');
			if (progressFill) {
				progressFill.style.width = percentage + '%';
			}
		}
	}
	
	function makeAjaxRequest(url, data) {
		return new Promise((resolve, reject) => {
			const xhr = new XMLHttpRequest();
			xhr.open('POST', url);
			xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
			
			xhr.onload = function() {
				if (xhr.status === 200) {
					try {
						const response = JSON.parse(xhr.responseText);
						resolve(response);
					} catch (e) {
						reject(new Error(strings.invalidJsonError));
					}
				} else {
					reject(new Error(strings.requestFailedStatus + ' ' + xhr.status));
				}
			};
			
			xhr.onerror = function() {
				reject(new Error(strings.networkError));
			};
			
			// Convert data object to URL-encoded string
			const formData = new URLSearchParams(data).toString();
			xhr.send(formData);
		});
	}
	
	function continueSyncProcess() {
		if (isProcessing || syncStopped) return;
		
		isProcessing = true;
		const button = document.getElementById('continue-sync-btn');
		if (button) {
			button.disabled = true;
			button.textContent = strings.processing;
		}
		
		makeAjaxRequest(window.ajaxurl, {
			action: 'ambiscale_llms_friendly_continue_sync',
			_wpnonce: strings.continueNonce
		}).then(function(response) {
			isProcessing = false;
			
			if (response.success) {
				updateProgress(response);
				
				if (response.completed) {
					if (button) {
						button.textContent = strings.syncCompleted;
					}
					setTimeout(function() {
						location.reload();
					}, 1500);
				} else {
					// Continue sync automatically after short delay if not stopped
					if (!syncStopped) {
						setTimeout(function() {
							continueSyncProcess();
						}, 2000);
					}
				}
			} else {
				if (button) {
					button.disabled = false;
					button.textContent = strings.continueSync;
				}
				alert(response.message || strings.syncFailed);
			}
		}).catch(function() {
			isProcessing = false;
			if (button) {
				button.disabled = false;
				button.textContent = strings.continueSync;
			}
			alert(strings.requestFailed);
		});
	}
	
	// Stop sync button click
	if (stopButton) {
		stopButton.addEventListener('click', function() {
			syncStopped = true;
			isProcessing = false;
			
			stopButton.disabled = true;
			stopButton.textContent = strings.stopping;
			
			makeAjaxRequest(window.ajaxurl, {
				action: 'ambiscale_llms_friendly_stop_sync',
				_wpnonce: strings.stopNonce
			}).then(function(response) {
				if (response.success) {
					// Reload page to show normal view
					location.reload();
				} else {
					stopButton.disabled = false;
					stopButton.textContent = strings.stopSync;
					alert(response.message || strings.failedToStop);
				}
			}).catch(function() {
				stopButton.disabled = false;
				stopButton.textContent = strings.stopSync;
				alert(strings.requestFailed);
			});
		});
	}
	
	// Manual continue button click
	if (continueButton) {
		continueButton.addEventListener('click', function() {
			continueSyncProcess();
		});
	}
	
	// Auto-start sync if one is in progress
	if (syncProgressNotice) {
		setTimeout(function() {
			continueSyncProcess();
		}, 1000);
	}
}); 