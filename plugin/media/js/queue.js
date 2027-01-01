/* Makes the audio that is waiting, one article at a time. */
( async () => {
	const { url, queue } = Joomla.getOptions( 'lazybird.queue', {} );
	for ( const id of queue || [] ) {
		try {
			await fetch( `${ url }&task=generate&id=${ id }`, {
				method: 'POST',
				headers: { 'X-CSRF-Token': Joomla.getOptions( 'csrf.token' ) },
				keepalive: true,
			} );
		} catch ( e ) {
			// The editor left the page. The server carries on with this article; the next page takes the rest.
			return;
		}
	}
} )();
