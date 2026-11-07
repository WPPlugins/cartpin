/**
 * CartPin — settings screen: tabs, rows that depend on other choices, unsaved-changes hint,
 * color picker and the live preview.
 *
 * Add-ons can change the preview: listen for "satcbar:preview" on document. detail: { doc, bar, value }.
 */
( function ( $ ) {
	'use strict';

	var form = document.querySelector( '[data-satcbar-settings]' );
	if ( ! form ) {
		return;
	}
	document.documentElement.classList.add( 'satcbar-js' );
	var data = window.satcbarAdmin || {};

	var tabs = Array.prototype.slice.call( document.querySelectorAll( '[data-satcbar-tab]' ) );
	var panels = Array.prototype.slice.call( document.querySelectorAll( '[data-satcbar-panel]' ) );
	var current = form.querySelector( '[data-satcbar-current-tab]' );
	var savebar = form.querySelector( '[data-satcbar-savebar]' );
	var dirty = false;

	// Tabs.

	function activate( id, focus ) {
		if ( ! tabs.some( function ( tab ) {
			return tab.getAttribute( 'data-satcbar-tab' ) === id;
		} ) ) {
			id = tabs.length ? tabs[ 0 ].getAttribute( 'data-satcbar-tab' ) : '';
		}
		tabs.forEach( function ( tab ) {
			var on = tab.getAttribute( 'data-satcbar-tab' ) === id;
			tab.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			tab.tabIndex = on ? 0 : -1;
			if ( on && focus ) {
				tab.focus();
			}
		} );
		panels.forEach( function ( panel ) {
			panel.hidden = panel.getAttribute( 'data-satcbar-panel' ) !== id;
		} );
		if ( current ) {
			current.value = id;
		}
		// Tabs that only show information (like Pro) do not need a save button.
		var panel = document.querySelector( '[data-satcbar-panel="' + id + '"]' );
		if ( savebar ) {
			savebar.hidden = !! ( panel && ! panel.querySelector( 'input:not([type=hidden]), select, textarea' ) );
		}
		// The preview only sits next to tabs that change the bar's look.
		var aside = document.querySelector( '[data-satcbar-preview]' );
		if ( aside ) {
			aside.hidden = ( data.previewTabs || [ 'bar', 'style' ] ).indexOf( id ) === -1;
		}
	}

	tabs.forEach( function ( tab, index ) {
		tab.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			var id = tab.getAttribute( 'data-satcbar-tab' );
			activate( id );
			if ( window.history.replaceState ) {
				window.history.replaceState( null, '', '#' + id );
			}
		} );
		tab.addEventListener( 'keydown', function ( event ) {
			var next = null;
			if ( event.key === 'ArrowRight' ) {
				next = tabs[ ( index + 1 ) % tabs.length ];
			} else if ( event.key === 'ArrowLeft' ) {
				next = tabs[ ( index - 1 + tabs.length ) % tabs.length ];
			}
			if ( next ) {
				event.preventDefault();
				next.click();
				next.focus();
			}
		} );
	} );

	activate( window.location.hash.replace( '#', '' ) );
	window.addEventListener( 'hashchange', function () {
		activate( window.location.hash.replace( '#', '' ) );
	} );

	// Reading values. Keys are setting names; add-on fields use "group:key" (e.g. "satcbar_pro:buy_now").

	function field( key ) {
		var group = 'satcbar';
		var parts = key.split( ':' );
		if ( parts.length === 2 ) {
			group = parts[ 0 ];
			key = parts[ 1 ];
		}
		return form.querySelectorAll( '[name="' + group + '[' + key + ']"]' );
	}

	function value( key ) {
		var els = field( key );
		var result = '';
		Array.prototype.forEach.call( els, function ( el ) {
			if ( el.type === 'checkbox' ) {
				result = el.checked;
			} else if ( el.type === 'radio' ) {
				if ( el.checked ) {
					result = el.value;
				}
			} else if ( el.type !== 'hidden' || els.length === 1 ) {
				result = el.value;
			}
		} );
		return result;
	}

	// Rows shown only for a given choice: data-satcbar-show-when="key=value" (value "1" for switches that are on).
	function applyConditions() {
		form.querySelectorAll( '[data-satcbar-show-when]' ).forEach( function ( row ) {
			var rule = row.getAttribute( 'data-satcbar-show-when' ).split( '=' );
			var v = value( rule[ 0 ] );
			row.hidden = ( v === true ? '1' : ( v === false ? '0' : String( v ) ) ) !== rule[ 1 ];
		} );
	}

	// Unsaved changes.

	var hint = document.createElement( 'span' );
	hint.className = 'satcbar-savebar__dirty';
	hint.hidden = true;
	hint.textContent = data.unsaved || 'You have unsaved changes.';
	if ( savebar ) {
		savebar.appendChild( hint );
	}

	function changed() {
		dirty = true;
		hint.hidden = false;
		applyConditions();
		preview();
	}
	form.addEventListener( 'input', changed );
	form.addEventListener( 'change', changed );
	form.addEventListener( 'submit', function () {
		dirty = false;
	} );
	window.addEventListener( 'beforeunload', function ( event ) {
		if ( dirty ) {
			event.preventDefault();
			event.returnValue = '';
		}
	} );

	if ( $ && $.fn.wpColorPicker ) {
		$( '[data-satcbar-color]' ).wpColorPicker( {
			change: function () {
				window.setTimeout( changed, 0 );
			},
			clear: function () {
				window.setTimeout( changed, 0 );
			}
		} );
	}

	// Live preview.

	var frame = document.querySelector( '[data-satcbar-preview-frame]' );
	var iframe = document.querySelector( '[data-satcbar-preview-iframe]' );
	var doc = null;
	var p = data.preview || {};

	function esc( text ) {
		var div = document.createElement( 'div' );
		div.textContent = text == null ? '' : String( text );
		return div.innerHTML;
	}

	function textColor( hex ) {
		hex = String( hex || '' ).replace( '#', '' );
		if ( hex.length === 3 ) {
			hex = hex.replace( /(.)/g, '$1$1' );
		}
		if ( hex.length !== 6 ) {
			return '#ffffff';
		}
		var lum = [ 0, 2, 4 ].map( function ( i ) {
			var c = parseInt( hex.substr( i, 2 ), 16 ) / 255;
			return c <= 0.03928 ? c / 12.92 : Math.pow( ( c + 0.055 ) / 1.055, 2.4 );
		} );
		var l = 0.2126 * lum[ 0 ] + 0.7152 * lum[ 1 ] + 0.0722 * lum[ 2 ];
		return ( 1.05 / ( l + 0.05 ) ) >= ( ( l + 0.05 ) / 0.05 ) ? '#ffffff' : '#111111';
	}

	function page() {
		var lines = '';
		for ( var i = 0; i < 9; i++ ) {
			lines += '<div class="pv-line" style="width:' + ( 60 + ( ( i * 37 ) % 40 ) ) + '%"></div>';
		}
		return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' +
			'<link rel="stylesheet" href="' + esc( p.css ) + '">' +
			'<style>' +
			'html,body{margin:0}body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#1d2327;background:#fff}' +
			'.pv-head{display:flex;align-items:center;height:56px;padding:0 20px;border-bottom:1px solid #eceef1;font-weight:700}' +
			'.pv-main{display:grid;gap:18px;padding:18px}' +
			'@media(min-width:768px){.pv-main{grid-template-columns:1fr 1fr;gap:36px;max-width:920px;margin:0 auto;padding:36px 20px}}' +
			'.pv-img{aspect-ratio:1/1;border-radius:14px;background:#f1f2f4 center/cover no-repeat}' +
			'.pv-name{margin:0 0 6px;font-size:24px;font-weight:600}.pv-price{margin:0 0 18px;color:#50575e}' +
			'.pv-price ins{text-decoration:none;font-weight:600;color:#1d2327}' +
			'.pv-cart{display:flex;gap:8px;margin:0 0 22px}.pv-qty{width:54px;height:44px;border:1px solid #dcdcde;border-radius:4px}' +
			'.pv-atc{flex:1;max-width:220px;height:44px;border-radius:4px;background:#333;opacity:.35}' +
			'.pv-line{height:10px;margin:0 0 12px;border-radius:5px;background:#eceef1}' +
			'.pv-off{position:fixed;inset:auto 0 0 0;padding:14px;background:#fff8e5;color:#7a5200;font-size:14px;text-align:center;border-top:1px solid #f0d58a}' +
			'.satcbar.satcbar--theme-button .satcbar__button{padding:0 22px;border:0;border-radius:3px;background:#333;color:#fff}' +
			'</style></head><body>' +
			'<div class="pv-head">' + esc( p.i18n && p.i18n.shop ) + '</div>' +
			'<div class="pv-main"><div class="pv-img" style="background-image:url(\'' + esc( p.image ) + '\')"></div>' +
			'<div><div class="pv-name">' + esc( p.name ) + '</div><div class="pv-price">' + ( p.price || '' ) + '</div>' +
			'<div class="pv-cart"><div class="pv-qty"></div><div class="pv-atc"></div></div>' + lines + '</div></div>' +
			'<div class="satcbar is-visible" id="satcbar"><div class="satcbar__inner"><div class="satcbar__product">' +
			'<img class="satcbar__image" alt="" src="' + esc( p.thumb ) + '">' +
			'<div class="satcbar__info"><div class="satcbar__name">' + esc( p.name ) + '</div><div class="satcbar__price">' + ( p.price || '' ) + '</div></div></div>' +
			'<div class="satcbar__actions"><div class="satcbar__qty"><button type="button" class="satcbar__step">&minus;</button>' +
			'<input type="number" class="satcbar__qty-input" value="1" aria-label="' + esc( p.i18n && p.i18n.quantity ) + '"><button type="button" class="satcbar__step">+</button></div>' +
			'<button type="button" class="satcbar__button"></button></div></div></div>' +
			'<div class="pv-off" hidden></div>' +
			'</body></html>';
	}

	function mode() {
		return frame ? frame.getAttribute( 'data-mode' ) : 'phone';
	}

	function preview() {
		if ( ! doc ) {
			return;
		}
		var bar = doc.getElementById( 'satcbar' );
		if ( ! bar ) {
			return;
		}
		var color = value( 'button_color' );
		bar.className = [
			'satcbar',
			'is-visible',
			'satcbar--' + ( value( 'position' ) || 'bottom' ),
			'satcbar--' + ( value( 'style' ) || 'light' ),
			color ? 'satcbar--own-button' : 'satcbar--theme-button'
		].join( ' ' );
		bar.style.setProperty( '--satcbar-btn', color || '' );
		bar.style.setProperty( '--satcbar-btn-text', color ? textColor( color ) : '' );
		bar.querySelector( '.satcbar__image' ).style.display = value( 'show_image' ) ? '' : 'none';
		bar.querySelector( '.satcbar__price' ).style.display = value( 'show_price' ) ? '' : 'none';
		bar.querySelector( '.satcbar__qty' ).style.display = value( 'show_qty' ) ? '' : 'none';
		bar.querySelector( '.satcbar__button' ).textContent = value( 'button_text' ) || p.addToCart || '';

		var off = doc.querySelector( '.pv-off' );
		var on = value( 'enabled' ) && ( 'phone' === mode() ? value( 'mobile' ) : value( 'desktop' ) );
		bar.hidden = ! on;
		off.hidden = on;
		off.textContent = ! value( 'enabled' ) ? ( p.i18n.offAll || 'The bar is switched off.' ) : ( 'phone' === mode() ? ( p.i18n.offPhone || 'The bar is off on phones.' ) : ( p.i18n.offComputer || 'The bar is off on computers.' ) );

		document.dispatchEvent( new window.CustomEvent( 'satcbar:preview', { detail: { doc: doc, bar: bar, value: value, mode: mode() } } ) );
	}

	if ( frame && iframe ) {
		iframe.addEventListener( 'load', function () {
			doc = iframe.contentDocument;
			preview();
		} );
		iframe.srcdoc = page();
		document.querySelectorAll( '[data-satcbar-preview-mode]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				frame.setAttribute( 'data-mode', btn.getAttribute( 'data-satcbar-preview-mode' ) );
				document.querySelectorAll( '[data-satcbar-preview-mode]' ).forEach( function ( other ) {
					other.setAttribute( 'aria-pressed', other === btn ? 'true' : 'false' );
				} );
				preview();
			} );
		} );
	}

	applyConditions();
	window.satcbarPreview = { update: preview, value: value };
}( window.jQuery ) );
