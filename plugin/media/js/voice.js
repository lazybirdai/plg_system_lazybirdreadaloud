/* Find, hear and choose a voice. */
( () => {
	const { url } = Joomla.getOptions( 'lazybird.voice', {} );
	const t = ( key ) => Joomla.Text._( `PLG_SYSTEM_LAZYBIRDREADALOUD_${ key }` );
	const languages = new Intl.DisplayNames( [ document.documentElement.lang || 'en', 'en' ], { type: 'language' } );
	const language = ( code ) => {
		try {
			return code ? languages.of( code ) : '';
		} catch ( e ) {
			return code;
		}
	};
	const sample = new Audio();
	let playing = null;
	const stop = () => {
		sample.pause();
		if ( playing ) {
			playing.textContent = t( 'VOICE_SAMPLE' );
			playing = null;
		}
	};
	sample.addEventListener( 'ended', stop );
	sample.addEventListener( 'error', stop );

	document.querySelectorAll( '[data-lb-voice]' ).forEach( ( root ) => {
		const find = ( name ) => root.querySelector( `[data-lb-${ name }]` );
		const input = root.querySelector( 'input[type=hidden]' );
		const change = find( 'change' );
		const reset = find( 'reset' );
		const box = find( 'find' );
		const search = find( 'search' );
		const note = find( 'note' );
		const list = find( 'list' );
		let latest = 0;
		let timer;

		const toggle = ( open ) => {
			box.hidden = ! open;
			change.setAttribute( 'aria-expanded', String( open ) );
			stop();
		};
		const choose = ( id, name ) => {
			input.value = id ? `${ id }|${ name.replace( /["<>|]/g, '' ) }` : '';
			find( 'name' ).textContent = id ? name : root.dataset.site;
			if ( reset ) {
				reset.hidden = ! id;
			}
			toggle( false );
			change.focus();
		};
		const row = ( voice ) => {
			const item = document.createElement( 'li' );
			const pick = document.createElement( 'button' );
			const details = document.createElement( 'span' );
			pick.type = 'button';
			pick.className = 'lb-voice__pick';
			pick.textContent = voice.name;
			details.textContent = [ voice.mine && t( 'VOICE_YOURS' ), language( voice.language ), voice.description ].filter( Boolean ).join( ' · ' );
			pick.append( details );
			pick.addEventListener( 'click', () => choose( voice.id, voice.name ) );
			item.append( pick );
			if ( voice.sample ) {
				const hear = document.createElement( 'button' );
				hear.type = 'button';
				hear.className = 'btn btn-sm btn-outline-secondary';
				hear.textContent = t( 'VOICE_SAMPLE' );
				hear.addEventListener( 'click', () => {
					const again = playing === hear;
					stop();
					if ( ! again ) {
						playing = hear;
						hear.textContent = t( 'VOICE_STOP' );
						sample.src = voice.sample;
						sample.play().catch( stop );
					}
				} );
				hear.title = voice.name;
				item.append( hear );
			}
			return item;
		};
		const load = async () => {
			const mine = ++latest;
			note.textContent = t( 'VOICE_LOADING' );
			try {
				const response = await fetch( `${ url }&task=voices&q=${ encodeURIComponent( search.value.trim() ) }`, { headers: { 'X-CSRF-Token': Joomla.getOptions( 'csrf.token' ) } } );
				const answer = await response.json().catch( () => ( {} ) );
				if ( mine !== latest ) {
					return;
				}
				if ( ! answer.success ) {
					throw new Error( answer.message || t( 'ERROR_SERVER' ) );
				}
				const voices = answer.data[ 0 ];
				stop();
				list.replaceChildren( ...voices.map( row ) );
				note.textContent = voices.length ? '' : t( 'VOICE_NONE' );
			} catch ( error ) {
				if ( mine === latest ) {
					list.replaceChildren();
					note.textContent = error.message;
				}
			}
		};

		change.addEventListener( 'click', () => {
			toggle( box.hidden );
			if ( ! box.hidden ) {
				search.focus();
				load();
			}
		} );
		search.addEventListener( 'input', () => {
			window.clearTimeout( timer );
			timer = window.setTimeout( load, 300 );
		} );
		search.addEventListener( 'keydown', ( event ) => {
			if ( event.key === 'Enter' ) {
				event.preventDefault();
			} else if ( event.key === 'Escape' ) {
				toggle( false );
				change.focus();
			}
		} );
		if ( reset ) {
			reset.addEventListener( 'click', () => choose( '', '' ) );
		}
	} );
} )();
