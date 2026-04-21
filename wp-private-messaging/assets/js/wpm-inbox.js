/**
 * wpm-inbox.js — Inbox polling and new-message flow.
 *
 * Polls GET /conversations every wpmData.pollInterval ms, updates unread
 * badges and last-message previews without a full page reload. Also handles
 * the "New Message" panel with user search autocomplete.
 *
 * Depends on: wpm-api.js (window.WpmApi)
 *
 * @since 0.1.0
 */

/* global WpmApi, wpmData */
'use strict';

( function () {
	var inbox = document.getElementById( 'wpm-inbox' );
	if ( ! inbox ) {
		return; // Not on the inbox view.
	}

	// -------------------------------------------------------------------------
	// Polling
	// -------------------------------------------------------------------------

	var pollTimer  = null;
	var backoffMs  = parseInt( wpmData.pollInterval, 10 ) || 3000;
	var BASE_DELAY = backoffMs;
	var MAX_DELAY  = 60000;

	function schedulePoll( delay ) {
		clearTimeout( pollTimer );
		pollTimer = setTimeout( poll, delay );
	}

	async function poll() {
		try {
			var result = await WpmApi.get( 'conversations?per_page=20' );
			updateInbox( result.data );
			backoffMs = BASE_DELAY; // Reset on success.
		} catch ( e ) {
			// Exponential backoff on failure.
			backoffMs = Math.min( backoffMs * 2, MAX_DELAY );
		}

		if ( ! document.hidden ) {
			schedulePoll( backoffMs );
		}
	}

	/**
	 * Updates unread badges and last-message previews from fresh API data.
	 * Does not re-render the full list — only patches existing items.
	 *
	 * @param {Array} conversations Fresh conversation array from the API.
	 */
	function updateInbox( conversations ) {
		conversations.forEach( function ( convo ) {
			var item = inbox.querySelector( '[data-convo-id="' + convo.id + '"]' );
			if ( ! item ) {
				return; // New conversation not yet in DOM — a full reload would show it.
			}

			// Update preview text.
			var preview = item.querySelector( '.wpm-convo-preview' );
			if ( preview ) {
				preview.textContent = convo.last_message_preview;
			}

			// Update unread badge.
			var badge = item.querySelector( '.wpm-badge' );
			if ( convo.unread_count > 0 ) {
				if ( ! badge ) {
					badge = document.createElement( 'span' );
					badge.className = 'wpm-badge';
					item.querySelector( '.wpm-convo-link' ).appendChild( badge );
				}
				badge.textContent = convo.unread_count;
				item.classList.add( 'wpm-convo-item--unread' );
			} else {
				if ( badge ) {
					badge.remove();
				}
				item.classList.remove( 'wpm-convo-item--unread' );
			}
		} );
	}

	// Pause polling when the tab is hidden; resume when it becomes visible.
	document.addEventListener( 'visibilitychange', function () {
		if ( document.hidden ) {
			clearTimeout( pollTimer );
		} else {
			backoffMs = BASE_DELAY;
			poll();
		}
	} );

	// Start polling.
	poll();

	// -------------------------------------------------------------------------
	// New message panel — user search autocomplete
	// -------------------------------------------------------------------------

	var newMsgBtn   = document.getElementById( 'wpm-new-msg-btn' );
	var panel       = document.getElementById( 'wpm-new-msg-panel' );
	var searchInput = document.getElementById( 'wpm-user-search' );
	var resultsList = document.getElementById( 'wpm-user-results' );

	if ( newMsgBtn && panel ) {
		newMsgBtn.addEventListener( 'click', function () {
			var isOpen = ! panel.hidden;
			panel.hidden = isOpen;
			newMsgBtn.setAttribute( 'aria-expanded', String( ! isOpen ) );
			if ( ! isOpen && searchInput ) {
				searchInput.focus();
			}
		} );
	}

	if ( searchInput && resultsList ) {
		var searchTimer = null;

		searchInput.addEventListener( 'input', function () {
			clearTimeout( searchTimer );
			var q = searchInput.value.trim();

			if ( q.length < 2 ) {
				resultsList.innerHTML = '';
				return;
			}

			searchTimer = setTimeout( function () {
				searchUsers( q );
			}, 300 );
		} );
	}

	async function searchUsers( q ) {
		try {
			var result = await WpmApi.get( 'users/search?q=' + encodeURIComponent( q ) );
			renderUserResults( result.data );
		} catch ( e ) {
			resultsList.innerHTML = '';
		}
	}

	/**
	 * Renders user search results as clickable list items.
	 * Uses DOM construction — no innerHTML with user-supplied data.
	 *
	 * @param {Array} users Array of {id, display_name, avatar_url} objects.
	 */
	function renderUserResults( users ) {
		resultsList.innerHTML = '';

		if ( ! users || users.length === 0 ) {
			var empty = document.createElement( 'li' );
			empty.className = 'wpm-user-result wpm-user-result--empty';
			empty.textContent = 'No users found.';
			resultsList.appendChild( empty );
			return;
		}

		users.forEach( function ( user ) {
			var li  = document.createElement( 'li' );
			li.className = 'wpm-user-result';
			li.setAttribute( 'role', 'option' );

			var img = document.createElement( 'img' );
			img.src    = user.avatar_url;
			img.alt    = '';
			img.width  = 32;
			img.height = 32;
			img.className = 'wpm-avatar wpm-avatar--sm';

			var name = document.createElement( 'span' );
			name.textContent = user.display_name; // textContent — XSS-safe.

			li.appendChild( img );
			li.appendChild( name );

			// Clicking a user opens a new conversation with them.
			li.addEventListener( 'click', function () {
				startConversation( user );
			} );

			resultsList.appendChild( li );
		} );
	}

	/**
	 * Starts a conversation by sending a placeholder — or navigates to the
	 * compose view. Currently navigates to a compose URL; adjust if needed.
	 *
	 * @param {{id: number, display_name: string}} user Selected user.
	 */
	async function startConversation( user ) {
		var content = window.prompt(
			'Start a conversation with ' + user.display_name + ':\n\nType your first message:'
		);

		if ( ! content || ! content.trim() ) {
			return;
		}

		try {
			var result = await WpmApi.post( 'conversations', {
				receiver_id: user.id,
				content:     content.trim(),
			} );

			// Navigate to the new conversation thread.
			window.location.href = window.location.pathname +
				'?wpm_conversation=' + result.conversation.id;
		} catch ( e ) {
			alert( ( e.data && e.data.message ) || 'Could not start conversation.' );
		}
	}
} )();
