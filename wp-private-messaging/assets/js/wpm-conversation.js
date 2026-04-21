/**
 * wpm-conversation.js — Conversation thread polling and message sending.
 *
 * Polls GET /conversations/{id}/messages every wpmData.pollInterval ms,
 * appends new messages to the thread, and handles the compose form with
 * optimistic UI (instant append + rollback on failure).
 *
 * Depends on: wpm-api.js (window.WpmApi)
 *
 * @since 0.1.0
 */

/* global WpmApi, wpmData */
'use strict';

( function () {
	var thread = document.getElementById( 'wpm-thread' );
	if ( ! thread ) {
		return; // Not on the conversation view.
	}

	var conversationId = parseInt( wpmData.conversationId, 10 );
	var currentUserId  = parseInt( wpmData.currentUserId, 10 );

	// Seed the cursor from the last server-rendered message.
	var lastSeenId = parseInt( thread.dataset.lastMessageId || '0', 10 );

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
			var result = await WpmApi.get(
				'conversations/' + conversationId +
				'/messages?after_id=' + lastSeenId +
				'&per_page=50'
			);

			if ( result.data && result.data.length > 0 ) {
				result.data.forEach( appendMessage );
				lastSeenId = result.pagination.next_cursor;
				markRead();
			}

			backoffMs = BASE_DELAY;
		} catch ( e ) {
			backoffMs = Math.min( backoffMs * 2, MAX_DELAY );
		}

		if ( ! document.hidden ) {
			schedulePoll( backoffMs );
		}
	}

	// -------------------------------------------------------------------------
	// Message rendering
	// -------------------------------------------------------------------------

	/**
	 * Formats a UTC MySQL datetime string for display in the user's locale.
	 *
	 * @param {string} utcString  e.g. "2026-04-22 14:30:00"
	 * @returns {string}          Localised time string.
	 */
	function formatTime( utcString ) {
		if ( ! utcString ) {
			return '';
		}
		// MySQL DATETIME has no T or Z; add them so Date parses as UTC.
		var d = new Date( utcString.replace( ' ', 'T' ) + 'Z' );
		return d.toLocaleTimeString( [], { hour: '2-digit', minute: '2-digit' } );
	}

	/**
	 * Creates and appends a message bubble to the thread.
	 * Uses DOM construction throughout — no innerHTML with message content.
	 *
	 * @param {{id, sender_id, content, is_mine, created_at}} msg Message object.
	 */
	function appendMessage( msg ) {
		// Remove the "no messages" placeholder if present.
		var empty = thread.querySelector( '.wpm-empty--thread' );
		if ( empty ) {
			empty.remove();
		}

		var isMine = msg.is_mine || parseInt( msg.sender_id, 10 ) === currentUserId;

		var el = document.createElement( 'div' );
		el.className    = 'wpm-message ' + ( isMine ? 'wpm-message--mine' : 'wpm-message--theirs' );
		el.dataset.messageId = String( msg.id );

		var content = document.createElement( 'p' );
		content.className   = 'wpm-message__content';
		content.textContent = msg.content; // textContent — never innerHTML.

		var time = document.createElement( 'time' );
		time.className        = 'wpm-message__time';
		time.dateTime         = String( msg.created_at );
		time.textContent      = formatTime( String( msg.created_at ) );

		el.appendChild( content );
		el.appendChild( time );
		thread.appendChild( el );

		// Scroll to the new message.
		thread.scrollTop = thread.scrollHeight;
	}

	// -------------------------------------------------------------------------
	// Mark read
	// -------------------------------------------------------------------------

	function markRead() {
		WpmApi.post( 'conversations/' + conversationId + '/messages/read', {} )
			.catch( function () {} ); // Best-effort; ignore failures.
	}

	// -------------------------------------------------------------------------
	// Compose form
	// -------------------------------------------------------------------------

	var form     = document.getElementById( 'wpm-compose-form' );
	var textarea = form && form.querySelector( 'textarea' );
	var sendBtn  = form && form.querySelector( 'button[type="submit"]' );

	if ( form && textarea && sendBtn ) {
		// Allow Ctrl/Cmd+Enter to submit as well as the button.
		textarea.addEventListener( 'keydown', function ( e ) {
			if ( ( e.ctrlKey || e.metaKey ) && e.key === 'Enter' ) {
				e.preventDefault();
				form.dispatchEvent( new Event( 'submit', { cancelable: true } ) );
			}
		} );

		form.addEventListener( 'submit', async function ( e ) {
			e.preventDefault();

			var content = textarea.value.trim();
			if ( ! content ) {
				return;
			}

			// Disable form during the request.
			sendBtn.disabled  = true;
			textarea.disabled = true;

			// Optimistic append — show the message immediately.
			var tempId  = 'temp-' + Date.now();
			var tempMsg = {
				id:         tempId,
				sender_id:  currentUserId,
				content:    content,
				is_mine:    true,
				created_at: new Date().toISOString().replace( 'T', ' ' ).replace( 'Z', '' ),
			};
			appendMessage( tempMsg );
			textarea.value = '';

			try {
				var saved = await WpmApi.post(
					'conversations/' + conversationId + '/messages',
					{ content: content }
				);

				// Remove the optimistic bubble and replace with the real one
				// (which has the correct server-side ID for the cursor).
				var tempEl = thread.querySelector( '[data-message-id="' + tempId + '"]' );
				if ( tempEl ) {
					tempEl.remove();
				}
				appendMessage( saved );
				lastSeenId = saved.id; // Advance cursor so poll won't duplicate it.

			} catch ( err ) {
				// Rollback — remove the optimistic bubble.
				var failedEl = thread.querySelector( '[data-message-id="' + tempId + '"]' );
				if ( failedEl ) {
					failedEl.remove();
				}

				// Restore the typed content so the user doesn't lose it.
				textarea.value = content;

				// Show an inline error.
				showError( ( err.data && err.data.message ) || 'Could not send message. Please try again.' );
			} finally {
				sendBtn.disabled  = false;
				textarea.disabled = false;
				textarea.focus();
			}
		} );
	}

	/**
	 * Displays a dismissing error message above the compose form.
	 *
	 * @param {string} message Error text.
	 */
	function showError( message ) {
		var existing = form.querySelector( '.wpm-error' );
		if ( existing ) {
			existing.remove();
		}

		var errEl = document.createElement( 'p' );
		errEl.className   = 'wpm-error';
		errEl.textContent = message; // textContent — safe.

		form.prepend( errEl );
		setTimeout( function () {
			if ( errEl.parentNode ) {
				errEl.remove();
			}
		}, 5000 );
	}

	// -------------------------------------------------------------------------
	// Visibility API — pause/resume polling and mark-read
	// -------------------------------------------------------------------------

	document.addEventListener( 'visibilitychange', function () {
		if ( document.hidden ) {
			clearTimeout( pollTimer );
		} else {
			backoffMs = BASE_DELAY;
			markRead();
			poll();
		}
	} );

	// -------------------------------------------------------------------------
	// Boot
	// -------------------------------------------------------------------------

	// Scroll to the bottom of the server-rendered thread on load.
	thread.scrollTop = thread.scrollHeight;

	// Initial mark-read + start polling.
	markRead();
	poll();
} )();
