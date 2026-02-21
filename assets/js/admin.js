/**
 * Admin JavaScript for Duplicate Job Prevention plugin
 * Lightweight, vanilla JS with jQuery fallback for WordPress compatibility
 *
 * @package DuplicateJobPrevention
 * @version 8.0.0
 */

(function($) {
	'use strict';

	const localizedData = window.djpAdminData || {};
	const i18n = {
		confirmClearLog: localizedData.confirmClearLog || 'Are you sure you want to clear the activity log? This action cannot be undone.',
		confirmResetFlags: localizedData.confirmResetFlags || 'Are you sure you want to reset all scan flags? This will cause all published jobs to be re-scanned on the next periodic scan.',
		processingText: localizedData.processingText || 'Processing...'
	};

	/**
	 * Initialize plugin admin functionality
	 */
	const DJPAdmin = {
		
		/**
		 * Initialize all components
		 */
		init: function() {
			this.handleLogAutoRefresh();
			this.handleFormConfirmations();
			this.handleButtonStates();
		},

		/**
		 * Auto-refresh activity log on log page
		 * Only refreshes if user hasn't interacted with textarea
		 */
		handleLogAutoRefresh: function() {
			const $logTextarea = $('textarea[readonly]');
			const isLogPage = window.location.href.indexOf('adp-log-page') !== -1;
			
			if (!$logTextarea.length || !isLogPage) {
				return;
			}

			let userInteracted = false;
			
			// Track user interaction
			$logTextarea.on('scroll focus', function() {
				userInteracted = true;
			});

			// Auto-refresh every 30 seconds if no interaction
			setInterval(function() {
				if (!userInteracted) {
					location.reload();
				}
			}, 30000);
		},

		/**
		 * Handle form submission confirmations
		 */
		handleFormConfirmations: function() {
			$('form').on('submit', function(e) {
				const $form = $(this);
				const action = $form.find('input[name="adp_action"]').val();
				
				// Define confirmations for dangerous actions
				const confirmations = {
					'clear_log': i18n.confirmClearLog,
					'reset_scan_flags': i18n.confirmResetFlags
				};

				// Check if action needs confirmation
				if (confirmations[action]) {
					if (!confirm(confirmations[action])) {
						e.preventDefault();
						return false;
					}
				}
			});
		},

		/**
		 * Handle button states and visual feedback
		 */
		handleButtonStates: function() {
			// Disable submit button after form submission to prevent double-clicks
			$('form').on('submit', function() {
				const $submitBtn = $(this).find('input[type="submit"], button[type="submit"]');
				
				// Only disable if not already disabled
				if (!$submitBtn.prop('disabled')) {
					$submitBtn.prop('disabled', true);
					
					// Change button text to indicate processing
					const originalText = $submitBtn.val() || $submitBtn.text();
					$submitBtn.val(i18n.processingText).text(i18n.processingText);
					
					// Re-enable after 3 seconds as a safety measure
					setTimeout(function() {
						$submitBtn.prop('disabled', false).val(originalText).text(originalText);
					}, 3000);
				}
			});

			// Add visual feedback for disabled buttons
			$('.button:disabled, .button[disabled]').css('cursor', 'not-allowed');
		}
	};

	/**
	 * Initialize when DOM is ready
	 */
	$(document).ready(function() {
		DJPAdmin.init();
	});

})(jQuery);
