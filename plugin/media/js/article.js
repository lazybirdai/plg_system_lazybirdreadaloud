/* The audio panel in the article form. */
( () => {
	const { url, id } = Joomla.getOptions( 'lazybird.article', {} );
	const t = ( key, ...values ) => {
		let text = Joomla.Text._( `PLG_SYSTEM_LAZYBIRDREADALOUD_${ key }` );
		values.forEach( ( value ) => { text = text.replace( '%s', value ); } );
		return text;
	};

	document.querySelectorAll( '[data-lb-audio]' ).forEach( ( root ) => {
		const find = ( name ) => root.querySelector( `[data-lb-${ name }]` );
		const status = find( 'status' );
		const player = find( 'player' );
		const make = find( 'make' );
		const remove = find( 'remove' );
		const note = find( 'note' );

		const call = async ( task, method = 'GET' ) => {
			const response = await fetch( `${ url }&task=${ task }&id=${ id }`, { method, headers: { 'X-CSRF-Token': Joomla.getOptions( 'csrf.token' ) } } );
			const answer = await response.json().catch( () => ( {} ) );
			if ( ! answer.success ) {
				throw new Error( answer.message || t( 'ERROR_SERVER' ) );
			}
			return answer.data[ 0 ];
		};

		const show = ( state ) => {
			const busy = state.status === 'queued' || state.status === 'generating';
			const message = { queued: t( 'WAITING' ), generating: t( 'MAKING' ), error: state.error }[ state.status ];
			status.textContent = message || ( state.url ? ( state.outdated ? t( 'OUTDATED' ) : t( 'READY', state.voice ) ) : t( 'NONE_YET' ) );
			status.classList.toggle( 'text-danger', state.status === 'error' );
			player.hidden = ! state.url;
			if ( state.url && player.getAttribute( 'src' ) !== state.url ) {
				player.src = state.url;
			}
			make.textContent = state.url ? t( 'MAKE_AGAIN' ) : t( 'MAKE' );
			make.disabled = busy || ! state.characters || ( !! state.url && ! state.outdated );
			make.hidden = !! state.url && ! state.outdated;
			remove.hidden = ! state.url || busy;
			note.textContent = make.hidden ? '' : t( 'CHARACTERS', state.characters.toLocaleString() );
			if ( busy ) {
				window.setTimeout( refresh, 4000 );
			}
		};
		const fail = ( error ) => {
			status.textContent = error.message;
			status.classList.add( 'text-danger' );
			make.disabled = false;
		};
		const refresh = () => call( 'status' ).then( show ).catch( fail );

		make.addEventListener( 'click', () => {
			make.disabled = true;
			status.classList.remove( 'text-danger' );
			status.textContent = t( 'MAKING' );
			call( 'generate', 'POST' ).then( show ).catch( fail );
		} );
		remove.addEventListener( 'click', () => {
			if ( window.confirm( t( 'REMOVE_CONFIRM' ) ) ) {
				player.pause();
				call( 'remove', 'POST' ).then( show ).catch( fail );
			}
		} );
		refresh();
	} );
} )();
