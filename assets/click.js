/**
 * Connecsi creator-link click ID. Keeps the click ID from a Connecsi creator link (utm_source=connecsi, utm_content=cnx_...)
 * in a first-party cookie, ONLY once the shopper has accepted marketing cookies (WP Consent API). Without consent, or without
 * a consent plugin, it stores nothing. A later creator link replaces the earlier one (last click wins).
 */
( function () {
	var c = window.connecsiClick || {};
	var q = new URLSearchParams( window.location.search );
	var id = ( q.get( 'utm_content' ) || '' ).toLowerCase();
	if ( ! c.name || q.get( 'utm_source' ) !== 'connecsi' || ! /^cnx_[0-9a-f]{24}$/.test( id ) ) {
		return;
	}
	// Only an explicit "allow" from the store's banner counts (wp_has_consent alone also answers yes when no banner manages
	// consent, and in opt-out regions before the shopper chose).
	function consented() {
		return typeof window.wp_has_consent === 'function' && window.wp_has_consent( 'marketing' ) &&
			typeof window.consent_api_get_cookie === 'function' && !! window.consent_api &&
			window.consent_api_get_cookie( window.consent_api.cookie_prefix + '_marketing' ) === 'allow';
	}
	function keep() {
		document.cookie = c.name + '=' + id + '; Max-Age=' + ( c.days * 86400 ) + '; Path=/; SameSite=Lax' +
			( window.location.protocol === 'https:' ? '; Secure' : '' );
	}
	if ( consented() ) {
		keep();
		return;
	}
	// The shopper may accept on the banner while still on this page.
	document.addEventListener( 'wp_listen_for_consent_change', function ( e ) {
		if ( e && e.detail && e.detail.marketing === 'allow' ) {
			keep();
		}
	} );
} )();
