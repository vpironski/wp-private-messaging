/**
 * wpm-api.js — REST API fetch wrapper.
 *
 * Exposes window.WpmApi with get() and post() methods. Automatically injects
 * the X-WP-Nonce header required by the WordPress REST API for authenticated
 * requests.
 *
 * Depends on: wpmData (injected via wp_localize_script)
 *   wpmData.restUrl       — base URL, e.g. https://example.com/wp-json/wp-private-messaging/v1/
 *   wpmData.nonce         — WordPress REST nonce (wp_create_nonce('wp_rest'))
 *   wpmData.currentUserId — logged-in user ID (integer)
 *   wpmData.pollInterval  — polling interval in ms (default 3000)
 *   wpmData.conversationId — 0 for inbox view, conversation ID for thread view
 *
 * @since 0.1.0
 */

/* global wpmData */
'use strict';

window.WpmApi = ( function () {
	var base  = wpmData.restUrl;
	var nonce = wpmData.nonce;

	/**
	 * Sends a fetch request to the plugin's REST API.
	 *
	 * @param {string}      method HTTP method.
	 * @param {string}      path   Path relative to the REST base URL.
	 * @param {Object|null} body   Request body for POST/PUT/PATCH.
	 * @returns {Promise<any>} Parsed JSON response.
	 * @throws {Error} On non-2xx responses; error.data contains the parsed body.
	 */
	async function request( method, path, body ) {
		var opts = {
			method:  method,
			headers: {
				'X-WP-Nonce':   nonce,
				'Content-Type': 'application/json',
			},
			credentials: 'same-origin',
		};

		if ( body !== null && body !== undefined ) {
			opts.body = JSON.stringify( body );
		}

		var res = await fetch( base + path, opts );

		var json = await res.json().catch( function () { return {}; } );

		if ( ! res.ok ) {
			var err = new Error( ( json && json.message ) || 'Request failed' );
			err.status = res.status;
			err.data   = json;
			throw err;
		}

		return json;
	}

	return {
		/**
		 * Sends a GET request.
		 *
		 * @param {string} path Path relative to REST base URL.
		 * @returns {Promise<any>}
		 */
		get: function ( path ) {
			return request( 'GET', path, null );
		},

		/**
		 * Sends a POST request.
		 *
		 * @param {string} path Path relative to REST base URL.
		 * @param {Object} body Request body.
		 * @returns {Promise<any>}
		 */
		post: function ( path, body ) {
			return request( 'POST', path, body );
		},
	};
} )();
