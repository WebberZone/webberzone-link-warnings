/**
 * Redirect page functionality for External Link Accessibility plugin.
 *
 * @package WebberZone\Link_Warnings
 * @since 1.0.0
 */

(function () {
	'use strict';

	let countdown = 5;
	let countdownElement = null;
	let countdownInterval = null;

	/**
	 * Initialize redirect functionality.
	 */
	function init() {
		// Check if we have redirect data.
		if (typeof wzlwRedirect === 'undefined' || !wzlwRedirect.destination) {
			return;
		}

		// Get countdown element.
		countdownElement = document.querySelector('.wzlw-countdown-number');
		if (!countdownElement) {
			return;
		}

		// Start countdown. Zero or anything that is not a number means no automatic redirect.
		countdown = parseInt(wzlwRedirect.countdown, 10);
		if (!(countdown > 0)) {
			return;
		}
		startCountdown();
	}

	/**
	 * Start countdown timer.
	 */
	function startCountdown() {
		// Update initial countdown display.
		updateCountdownDisplay();
		// Set interval for countdown.
		countdownInterval = setInterval(function () {
			countdown--;
			if (countdown <= 0) {
				// Stop countdown and redirect.
				clearInterval(countdownInterval);
				redirect();
			} else {
				// Update display.
				updateCountdownDisplay();
			}
		}, 1000);
	}

	/**
	 * Update countdown display.
	 */
	function updateCountdownDisplay() {
		if (countdownElement) {
			countdownElement.textContent = countdown;
		}
	}

	/**
	 * Redirect to destination.
	 */
	function redirect() {
		if (wzlwRedirect.destination) {
			window.location.href = wzlwRedirect.destination;
		}
	}

	/**
	 * Cancel automatic redirect.
	 */
	function cancelRedirect() {
		if (!countdownInterval) {
			return;
		}
		clearInterval(countdownInterval);
		countdownInterval = null;

		// Custom templates may not have these elements.
		const text = document.querySelector('.wzlw-redirect-countdown');
		const button = document.querySelector('.wzlw-redirect-stop');
		const status = document.querySelector('.wzlw-redirect-status');
		if (status) {
			status.textContent = status.getAttribute('data-stopped');
			if (text) {
				text.hidden = true;
			}
		}
		if (button && button !== document.activeElement) {
			button.hidden = true;
		}
	}

	// Cancel redirect if user interacts with page.
	document.addEventListener('click', function (e) {
		// Don't cancel if clicking the continue button.
		if (e.target.closest('.wzlw-redirect-continue')) {
			return;
		}
		cancelRedirect();

		// A hidden button cannot keep focus, so move to the next action.
		const button = e.target.closest('.wzlw-redirect-stop');
		const next = document.querySelector('.wzlw-redirect-continue');
		if (button && next) {
			next.focus();
			button.hidden = true;
		}
	});

	document.addEventListener('keydown', function (e) {
		cancelRedirect();
	});

	// Initialize when DOM is ready.
	if ('loading' === document.readyState) {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
