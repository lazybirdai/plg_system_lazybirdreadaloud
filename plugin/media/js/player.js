( function () {
	'use strict';

	var SPEEDS = [ 1, 1.25, 1.5, 2, 0.75 ];
	var STORAGE_KEY = 'lbra-speed';
	var players = [];

	function fmt( seconds ) {
		seconds = Math.max( 0, Math.floor( seconds || 0 ) );
		var m = Math.floor( seconds / 60 );
		var s = seconds % 60;
		return m + ':' + ( s < 10 ? '0' : '' ) + s;
	}

	function init( root ) {
		var audio = root.querySelector( '.lbra__audio' );
		var play = root.querySelector( '[data-lbra-play]' );
		var seek = root.querySelector( '[data-lbra-seek]' );
		var time = root.querySelector( '[data-lbra-time]' );
		var total = root.querySelector( '[data-lbra-total]' );
		var speedBtn = root.querySelector( '[data-lbra-speed]' );
		if ( ! audio || ! play || ! seek ) {
			return;
		}
		var knownDuration = parseFloat( root.getAttribute( 'data-duration' ) ) || 0;
		var speedIndex = 0;
		try {
			var saved = parseFloat( window.localStorage.getItem( STORAGE_KEY ) );
			if ( SPEEDS.indexOf( saved ) > -1 ) {
				speedIndex = SPEEDS.indexOf( saved );
			}
		} catch ( e ) {}

		audio.controls = false;
		audio.removeAttribute( 'controls' );
		root.classList.add( 'is-enhanced' );
		seek.disabled = false;

		function duration() {
			return isFinite( audio.duration ) && audio.duration > 0 ? audio.duration : knownDuration;
		}
		function setProgress() {
			var d = duration();
			var ratio = d > 0 ? Math.min( 1, audio.currentTime / d ) : 0;
			seek.value = String( Math.round( ratio * 1000 ) );
			seek.style.setProperty( '--lbra-progress', ratio * 100 + '%' );
			seek.setAttribute( 'aria-valuetext', fmt( audio.currentTime ) + ' / ' + fmt( d ) );
			time.textContent = fmt( audio.currentTime );
			if ( total && d > 0 ) {
				total.textContent = fmt( d );
			}
		}
		function applySpeed() {
			audio.playbackRate = SPEEDS[ speedIndex ];
			speedBtn.textContent = SPEEDS[ speedIndex ] + '×';
		}
		function setPlaying( on ) {
			root.classList.toggle( 'is-playing', on );
			root.classList.remove( 'is-loading' );
			play.setAttribute( 'aria-label', root.getAttribute( on ? 'data-pause' : 'data-play' ) );
		}

		play.addEventListener( 'click', function () {
			if ( audio.paused ) {
				players.forEach( function ( other ) {
					if ( other !== audio ) {
						other.pause();
					}
				} );
				root.classList.add( 'is-loading' );
				audio.preload = 'auto';
				var started = audio.play();
				if ( started && started.catch ) {
					started.catch( function () {
						setPlaying( false );
					} );
				}
			} else {
				audio.pause();
			}
		} );
		audio.addEventListener( 'playing', function () {
			setPlaying( true );
		} );
		audio.addEventListener( 'pause', function () {
			setPlaying( false );
		} );
		audio.addEventListener( 'waiting', function () {
			root.classList.add( 'is-loading' );
		} );
		audio.addEventListener( 'canplay', function () {
			root.classList.remove( 'is-loading' );
		} );
		audio.addEventListener( 'ended', function () {
			audio.currentTime = 0;
			setPlaying( false );
			setProgress();
		} );
		audio.addEventListener( 'error', function () {
			setPlaying( false );
		} );
		audio.addEventListener( 'timeupdate', setProgress );
		audio.addEventListener( 'loadedmetadata', setProgress );
		audio.addEventListener( 'durationchange', setProgress );

		seek.addEventListener( 'input', function () {
			var d = duration();
			if ( d > 0 ) {
				audio.currentTime = ( seek.value / 1000 ) * d;
				setProgress();
			}
		} );
		root.querySelectorAll( '[data-lbra-skip]' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				var d = duration();
				var next = audio.currentTime + parseFloat( button.getAttribute( 'data-lbra-skip' ) );
				audio.currentTime = Math.max( 0, d > 0 ? Math.min( d, next ) : next );
				setProgress();
			} );
		} );
		speedBtn.addEventListener( 'click', function () {
			speedIndex = ( speedIndex + 1 ) % SPEEDS.length;
			applySpeed();
			try {
				window.localStorage.setItem( STORAGE_KEY, String( SPEEDS[ speedIndex ] ) );
			} catch ( e ) {}
		} );

		players.push( audio );
		applySpeed();
		setProgress();

		if ( 'mediaSession' in navigator && 'MediaMetadata' in window ) {
			audio.addEventListener( 'play', function () {
				navigator.mediaSession.metadata = new window.MediaMetadata( {
					title: root.getAttribute( 'data-title' ) || document.title,
					artist: root.getAttribute( 'data-site' ) || ''
				} );
			} );
		}
	}

	document.querySelectorAll( '[data-lbra]' ).forEach( init );
}() );
