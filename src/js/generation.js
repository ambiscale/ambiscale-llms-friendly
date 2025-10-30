/**
 * LLMS Friendly File Generation functionality
 * Handles the file generation process with progress tracking
 */

document.addEventListener('DOMContentLoaded', function() {
	// Track state
	let isProcessing = false;
	
	// DOM elements
	const generationProgressNotice = document.getElementById('generation-progress-notice');
	const generateButton = document.getElementById('generate-files-btn');

	// Exit if no generation elements are present
	if (!generationProgressNotice && !generateButton) {
		return;
	}

	// Get localized strings from wp_localize_script
	const strings = window.ambiscaleLlmsFriendlyGeneration || {};
	
	function updateProgress(response) {
		const progressText = document.getElementById('generation-progress-text');
		const progressFill = document.querySelector('.llms-progress-fill');
		
		if (response.files_done !== undefined && response.files_total !== undefined) {
			const percentage = response.files_total > 0 ? Math.round((response.files_done / response.files_total) * 100 * 10) / 10 : 0;
			
			if (progressText) {
				if (response.message) {
					progressText.textContent = response.message;
				} else {
					progressText.textContent = strings.generationInProgress + 
						response.files_done + strings.of + 
						response.files_total + strings.filesProcessed + 
						percentage + '%)';
				}
			}
			
			if (progressFill) {
				progressFill.style.width = percentage + '%';
			}
		} else if (response.message && progressText) {
			progressText.textContent = response.message;
		}
	}
	
	function continueGenerationProcess() {
		if (isProcessing) return;
		
		isProcessing = true;
		const button = document.getElementById('generate-files-btn');
		if (button) {
			button.disabled = true;
			button.textContent = strings.processing;
		}
		
		makeAjaxRequest(window.ajaxurl, {
			action: 'ambiscale_llms_friendly_continue_generation',
			_wpnonce: strings.continueNonce
		}).then(function(response) {
			isProcessing = false;
			
			if (response.success) {
				updateProgress(response);
				
				if (response.completed) {
					if (button) {
						button.textContent = strings.generationCompleted;
					}
					setTimeout(function() {
						location.reload();
					}, 1500);
				} else {
					// Continue generation with adaptive delay based on processing time
					const delay = response.long_running ? 2000 : 200; // Longer delay for long-running processes
					setTimeout(function() {
						continueGenerationProcess();
					}, delay);
				}
			} else {
				hideProgressNotice();
				if (button) {
					button.disabled = false;
					button.textContent = strings.generateFiles;
				}
				alert(response.message || strings.generationFailed);
			}
		}).catch(function(error) {
			hideProgressNotice();
			isProcessing = false;
			if (button) {
				button.disabled = false;
				button.textContent = strings.generateFiles;
			}
			alert(strings.requestFailed);
		});
	}
	
	function makeAjaxRequest(url, data) {
		return new Promise((resolve, reject) => {
			const xhr = new XMLHttpRequest();
			xhr.open('POST', url);
			xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
			
			// Conservative timeout for bulletproof reliability (30 seconds per chunk)
			xhr.timeout = 30000;
			
			xhr.onload = function() {
				if (xhr.status === 200) {
					try {
						const response = JSON.parse(xhr.responseText);
						resolve(response);
					} catch (e) {
						reject(new Error(strings.invalidJsonPrefix + ' ' + xhr.responseText.substring(0, 100)));
					}
				} else {
					reject(new Error(strings.httpErrorPrefix + ' ' + xhr.status));
				}
			};

			xhr.onerror = function() {
				reject(new Error(strings.networkError));
			};

			xhr.ontimeout = function() {
				reject(new Error(strings.requestTimedOut));
			};

			// Prepare form data
			const params = new URLSearchParams();
			for (const key in data) {
				params.append(key, data[key]);
			}

			xhr.send(params.toString());
		});
	}

	function showProgressNotice() {
		// Hide the Ready status message
		hideReadyStatusMessage();
		
		let notice = document.getElementById('generation-progress-notice');
		
		if (!notice) {
			// Create progress notice if it doesn't exist
			notice = document.createElement('div');
			notice.id = 'generation-progress-notice';
			notice.className = 'notice notice-info inline';
			notice.innerHTML = `
				<p id="generation-progress-text">${strings.generationStarting}</p>
				<div class="llms-progress-bar">
					<div class="llms-progress-fill" style="width: 0%"></div>
				</div>
			`;
			
			// Insert after the regeneration controls heading
			const heading = document.querySelector('h4');
			if (heading && heading.nextSibling) {
				heading.parentNode.insertBefore(notice, heading.nextSibling);
			} else {
				// Fallback: insert before the regeneration button
				const button = document.getElementById('generate-files-btn');
				if (button && button.parentNode) {
					button.parentNode.insertBefore(notice, button);
				}
			}
		}
		
		notice.style.display = 'block';
	}

	function hideProgressNotice() {
		const notice = document.getElementById('generation-progress-notice');
		if (notice) {
			notice.style.display = 'none';
		}
		// Show the Ready status message again
		showReadyStatusMessage();
	}

	function hideReadyStatusMessage() {
		// Find and replace the Ready status message with processing info
		const notices = document.querySelectorAll('.notice.notice-success.inline');
		notices.forEach(notice => {
			const text = notice.textContent || notice.innerText;
			if (text.includes('Ready:') || text.includes('Database sync is complete')) {
				// Store original content for restoration
				if (!notice.dataset.originalContent) {
					notice.dataset.originalContent = notice.innerHTML;
					notice.dataset.originalClass = notice.className;
				}
				
				// Change to warning notice and show processing message
				notice.className = 'notice notice-warning inline';
				notice.innerHTML = '<p><strong>' + strings.processing + '</strong> ' + strings.processingWarning + '</p>';
			}
		});
	}

	function showReadyStatusMessage() {
		// Restore the original Ready status message
		const notices = document.querySelectorAll('.notice.notice-info.inline');
		notices.forEach(notice => {
			if (notice.dataset.originalContent && notice.dataset.originalClass) {
				notice.innerHTML = notice.dataset.originalContent;
				notice.className = notice.dataset.originalClass;
				// Clean up stored data
				delete notice.dataset.originalContent;
				delete notice.dataset.originalClass;
			}
		});
	}

	function startGeneration() {
		if (isProcessing) return;
		
		isProcessing = true;
		const button = document.getElementById('generate-files-btn');
		if (button) {
			button.disabled = true;
			button.textContent = strings.processing;
		}
		
		showProgressNotice();
		
		const progressText = document.getElementById('generation-progress-text');
		if (progressText) {
			progressText.textContent = strings.generationStarting;
		}
		
		makeAjaxRequest(window.ajaxurl, {
			action: 'ambiscale_llms_friendly_generate_files',
			_wpnonce: strings.generateNonce
		}).then(function(response) {
			isProcessing = false;
			
			if (response.success) {
				updateProgress(response);
				
				if (response.completed) {
					if (button) {
						button.textContent = strings.generationCompleted;
					}
					setTimeout(function() {
						location.reload();
					}, 1500);
				} else {
					// Continue with incremental generation
					const delay = response.long_running ? 2000 : 200; // Longer delay for long-running processes
					setTimeout(function() {
						continueGenerationProcess();
					}, delay);
				}
			} else {
				hideProgressNotice();
				if (button) {
					button.disabled = false;
					button.textContent = strings.generateFiles;
				}
				alert(response.message || strings.generationFailed);
			}
		}).catch(function(error) {
			hideProgressNotice();
			isProcessing = false;
			if (button) {
				button.disabled = false;
				button.textContent = strings.generateFiles;
			}
			
			// Show more specific error message
			let errorMessage = strings.requestFailed;
			if (error.message.includes('timed out')) {
				errorMessage = error.message + '\n\n' + strings.timeoutHelpText;
			} else if (error.message.includes('Invalid JSON')) {
				errorMessage = strings.invalidResponseError;
			}
			alert(errorMessage);
		});
	}

	// Set up event listeners
	if (generateButton) {
		generateButton.addEventListener('click', function(e) {
			e.preventDefault();
			startGeneration();
		});
	}


	
	// Auto-continue generation if one is legitimately in progress
	// Only continue if the progress notice exists AND generation is actually running
	if (generationProgressNotice && generationProgressNotice.style.display !== 'none') {
		// Check if there's actually a running generation by making a quick continue request
		// If generation isn't really running, this will fail gracefully
		setTimeout(function() {
			continueGenerationProcess();
		}, 200);
	}
}); 