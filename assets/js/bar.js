/**
 * CartPin — shows the bar while the real Add to cart button is out of sight,
 * and presses the real button when the bar's button is used, so the product form works exactly as usual.
 *
 * Events on the bar element (add-ons use them; the bar element also carries `satcbarApi`):
 * - satcbar:ready   once the bar is set up.
 * - satcbar:choose  (cancelable) options must be chosen first; by default the page scrolls to them.
 * - satcbar:press   (cancelable) before the real button is pressed. detail: { form, real, bar, options }.
 * - satcbar:pressed after the real button was pressed.
 * - satcbar:refresh after the bar updated its button (variation chosen, quantity changed…).
 * While the bar has the class "is-busy", it leaves the button text to the add-on.
 */
( function () {
	'use strict';

	var bar = document.getElementById( 'satcbar' );
	if ( ! bar ) {
		return;
	}
	var cfg;
	try {
		cfg = JSON.parse( bar.getAttribute( 'data-satcbar' ) || '{}' );
	} catch ( e ) {
		return;
	}
	cfg.text = cfg.text || {};

	var form = findForm();
	if ( ! form ) {
		bar.parentNode.removeChild( bar );
		return;
	}
	var real = form.querySelector( '.single_add_to_cart_button' ) || form.querySelector( 'button[type="submit"], input[type="submit"], button:not([type])' );
	if ( ! real ) {
		bar.parentNode.removeChild( bar );
		return;
	}

	var button = bar.querySelector( '[data-satcbar-button]' );
	var qty = bar.querySelector( '[data-satcbar-qty]' );
	var qtyWrap = bar.querySelector( '[data-satcbar-qty-wrap]' );
	var priceEl = bar.querySelector( '[data-satcbar-price]' );
	var imageEl = bar.querySelector( '[data-satcbar-image]' );
	var realQty = form.querySelector( 'input.qty, input[name="quantity"]' );
	var reduced = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	var start = {
		price: priceEl ? priceEl.innerHTML : '',
		src: imageEl ? imageEl.getAttribute( 'src' ) : '',
		srcset: imageEl ? imageEl.getAttribute( 'srcset' ) : ''
	};
	var variation = null;
	var shown = false;
	var inView = true;
	var above = false;
	var ticking = false;

	/**
	 * The product form on the page for this product (classic themes and block themes).
	 *
	 * @return {HTMLFormElement|null}
	 */
	function findForm() {
		var id = String( cfg.id );
		var forms = document.querySelectorAll( 'form.cart, form.variations_form, form.wp-block-woocommerce-add-to-cart-with-options' );
		var i;
		for ( i = 0; i < forms.length; i++ ) {
			if ( bar.contains( forms[ i ] ) ) {
				continue;
			}
			if ( forms[ i ].getAttribute( 'data-product_id' ) === id || forms[ i ].querySelector( '[name="add-to-cart"][value="' + id + '"], [name="product_id"][value="' + id + '"]' ) ) {
				return forms[ i ];
			}
		}
		// Partner (external) products: the form only points to the partner link.
		if ( 'external' === cfg.type ) {
			for ( i = 0; i < forms.length; i++ ) {
				if ( ! bar.contains( forms[ i ] ) && forms[ i ].querySelector( '.single_add_to_cart_button' ) ) {
					return forms[ i ];
				}
			}
		}
		return null;
	}

	function emit( name, cancelable, extra ) {
		var event;
		var detail = { form: form, real: real, bar: bar, options: extra || {} };
		if ( typeof window.CustomEvent === 'function' ) {
			event = new window.CustomEvent( name, { bubbles: true, cancelable: !! cancelable, detail: detail } );
		} else {
			event = document.createEvent( 'CustomEvent' );
			event.initCustomEvent( name, true, !! cancelable, detail );
		}
		return bar.dispatchEvent( event );
	}

	function displayed( el ) {
		return window.getComputedStyle( el ).display !== 'none';
	}

	// Showing and hiding.

	function setShown( on ) {
		shown = on;
		bar.classList.toggle( 'is-visible', on );
		if ( on ) {
			bar.removeAttribute( 'inert' );
			bar.removeAttribute( 'aria-hidden' );
		} else {
			if ( bar.contains( document.activeElement ) ) {
				document.activeElement.blur();
			}
			bar.setAttribute( 'inert', '' );
			bar.setAttribute( 'aria-hidden', 'true' );
		}
		layout();
	}

	function update() {
		var want = 'always' === cfg.trigger ? ! inView : ( ! inView && above );
		if ( want !== shown ) {
			setShown( want );
		}
	}

	// Keeps the page end visible and sits above fixed phone footers (Storefront).
	function layout() {
		var offset = 0;
		if ( 'top' !== cfg.position ) {
			( cfg.avoid || [] ).forEach( function ( selector ) {
				var el;
				try {
					el = document.querySelector( selector );
				} catch ( e ) {
					return;
				}
				if ( el && displayed( el ) && window.getComputedStyle( el ).position === 'fixed' ) {
					var rect = el.getBoundingClientRect();
					if ( rect.height && rect.bottom >= window.innerHeight - 2 ) {
						offset = Math.max( offset, rect.height );
					}
				}
			} );
			bar.style.bottom = offset ? offset + 'px' : '';
		}
		var space = shown && 'top' !== cfg.position && displayed( bar ) ? bar.offsetHeight : 0;
		document.documentElement.style.setProperty( '--satcbar-space', space + 'px' );
		document.body.classList.toggle( 'satcbar-space', space > 0 );
	}

	// Where the real button is. Checked once per frame while scrolling (a fast scroll can jump right over the
	// button, which an IntersectionObserver would not report). The part of the screen under the bar counts as hidden.
	function measure() {
		ticking = false;
		var rect = real.getBoundingClientRect();
		var style = window.getComputedStyle( bar );
		var height = style.display !== 'none' ? bar.offsetHeight : 0;
		var top = 0;
		var bottom = window.innerHeight;
		var gone = ! rect.width && ! rect.height;
		if ( 'top' === cfg.position ) {
			top = ( parseFloat( style.top ) || 0 ) + height;
		} else {
			bottom -= ( parseFloat( style.bottom ) || 0 ) + height;
		}
		inView = ! gone && rect.bottom > top && rect.top < bottom;
		above = gone || rect.bottom <= top;
		update();
	}

	function schedule() {
		if ( ! ticking ) {
			ticking = true;
			window.requestAnimationFrame( measure );
		}
	}

	function watch() {
		window.addEventListener( 'scroll', schedule, { passive: true } );
		window.addEventListener( 'resize', schedule );
		measure();
	}

	// Quantity: the bar's box and the page's box always show the same number.

	function bounds() {
		var src = realQty || qty;
		return {
			min: parseFloat( src.getAttribute( 'min' ) ) || 1,
			max: parseFloat( src.getAttribute( 'max' ) ) || 0,
			step: parseFloat( src.getAttribute( 'step' ) ) || 1
		};
	}

	function clamp( value ) {
		var b = bounds();
		value = parseFloat( value );
		if ( isNaN( value ) ) {
			value = b.min;
		}
		value = Math.max( b.min, value );
		if ( b.max > 0 ) {
			value = Math.min( b.max, value );
		}
		return value;
	}

	function setRealQty( value ) {
		if ( ! realQty || String( realQty.value ) === String( value ) ) {
			return;
		}
		realQty.value = value;
		realQty.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		realQty.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	}

	function setupQty() {
		if ( ! qty ) {
			return;
		}
		if ( ! realQty || realQty.type === 'hidden' ) {
			// The product only sells one at a time (or the theme hides the box): no quantity in the bar either.
			qtyWrap.hidden = true;
			qty = null;
			return;
		}
		[ 'min', 'max', 'step' ].forEach( function ( name ) {
			if ( realQty.hasAttribute( name ) && realQty.getAttribute( name ) !== '' ) {
				qty.setAttribute( name, realQty.getAttribute( name ) );
			} else if ( 'max' === name ) {
				qty.removeAttribute( 'max' );
			}
		} );
		qty.value = realQty.value || qty.value;
		realQty.addEventListener( 'change', function () {
			qty.value = realQty.value;
		} );
		realQty.addEventListener( 'input', function () {
			qty.value = realQty.value;
		} );
		qty.addEventListener( 'change', function () {
			qty.value = clamp( qty.value );
			setRealQty( qty.value );
		} );
		bar.querySelectorAll( '[data-satcbar-step]' ).forEach( function ( step ) {
			step.addEventListener( 'click', function () {
				var b = bounds();
				qty.value = clamp( ( parseFloat( qty.value ) || b.min ) + b.step * parseFloat( step.getAttribute( 'data-satcbar-step' ) ) );
				setRealQty( qty.value );
			} );
		} );
	}

	// What the bar's button says and does.

	function variationChosen() {
		var field = form.querySelector( 'input[name="variation_id"], input.variation_id' );
		return !! ( field && parseInt( field.value, 10 ) > 0 );
	}

	function groupedChosen() {
		var chosen = false;
		form.querySelectorAll( 'input[name^="quantity["]' ).forEach( function ( input ) {
			if ( ( input.type === 'checkbox' && input.checked ) || ( input.type !== 'checkbox' && parseFloat( input.value ) > 0 ) ) {
				chosen = true;
			}
		} );
		return chosen;
	}

	function needsChoice() {
		return ( 'variable' === cfg.type && ! variationChosen() ) || ( 'grouped' === cfg.type && ! groupedChosen() );
	}

	function realDisabled() {
		return real.disabled || real.classList.contains( 'disabled' ) || real.getAttribute( 'aria-disabled' ) === 'true';
	}

	function refresh() {
		// An add-on is showing its own state on the button ("Adding…", "Added").
		if ( bar.classList.contains( 'is-busy' ) ) {
			return;
		}
		var text = cfg.text.add;
		var disabled = false;
		if ( 'variable' === cfg.type ) {
			if ( ! variationChosen() ) {
				text = cfg.text.choose;
			} else if ( variation && ! variation.is_in_stock ) {
				text = cfg.text.outOfStock;
				disabled = true;
			} else if ( realDisabled() ) {
				text = cfg.text.unavailable;
				disabled = true;
			}
		} else if ( 'grouped' === cfg.type && ! groupedChosen() ) {
			text = cfg.text.chooseItems;
		}
		button.textContent = text;
		button.disabled = disabled;
		bar.classList.toggle( 'satcbar--choose', needsChoice() );
		emit( 'satcbar:refresh' );
	}

	function showVariation( found ) {
		variation = found;
		if ( priceEl ) {
			priceEl.innerHTML = found && found.price_html ? found.price_html : start.price;
		}
		if ( imageEl ) {
			var image = found && found.image ? found.image : null;
			var src = image && ( image.gallery_thumbnail_src || image.thumb_src );
			imageEl.setAttribute( 'src', src || start.src );
			if ( src || ! start.srcset ) {
				imageEl.removeAttribute( 'srcset' );
			} else {
				imageEl.setAttribute( 'srcset', start.srcset );
			}
		}
		window.setTimeout( refresh, 0 );
	}

	function goToOptions() {
		var target = form.querySelector( 'table.variations, .variations, table.group_table, .woocommerce-grouped-product-list, .wp-block-woocommerce-add-to-cart-with-options-variation-selector, .wp-block-woocommerce-add-to-cart-with-options-grouped-product-selector' ) || form;
		var rect = target.getBoundingClientRect();
		var top = rect.top + window.pageYOffset - Math.max( 80, ( window.innerHeight - rect.height ) / 3 );
		window.scrollTo( { top: Math.max( 0, top ), behavior: reduced ? 'auto' : 'smooth' } );
		target.classList.add( 'satcbar-highlight' );
		window.setTimeout( function () {
			target.classList.remove( 'satcbar-highlight' );
		}, 1800 );
		var first = null;
		target.querySelectorAll( 'select, input[name^="quantity["]' ).forEach( function ( field ) {
			if ( ! first && ( field.tagName !== 'SELECT' || ! field.value ) ) {
				first = field;
			}
		} );
		if ( first ) {
			window.setTimeout( function () {
				first.focus( { preventScroll: true } );
			}, reduced ? 0 : 450 );
		}
	}

	/**
	 * Adds the product the same way the real button does. Add-ons pass options (e.g. { buyNow: true }).
	 *
	 * @param {Object} extra Options passed on in the events.
	 */
	function press( extra ) {
		if ( button.disabled ) {
			return;
		}
		if ( needsChoice() ) {
			// Add-ons with their own option pickers cancel this to point at those instead.
			if ( emit( 'satcbar:choose', true, extra ) ) {
				goToOptions();
			}
			return;
		}
		if ( qty ) {
			qty.value = clamp( qty.value );
			setRealQty( qty.value );
		}
		if ( ! emit( 'satcbar:press', true, extra ) ) {
			return;
		}
		real.click();
		emit( 'satcbar:pressed', false, extra );
	}

	button.addEventListener( 'click', function ( event ) {
		event.preventDefault();
		press( {} );
	} );

	// Keep the bar in step with the page form.
	if ( window.jQuery ) {
		window.jQuery( form )
			.on( 'found_variation', function ( event, found ) {
				showVariation( found );
			} )
			.on( 'reset_data hide_variation', function () {
				showVariation( null );
			} );
	}
	[ 'change', 'input', 'click' ].forEach( function ( type ) {
		form.addEventListener( type, function () {
			window.setTimeout( refresh, 60 );
		} );
	} );
	if ( 'MutationObserver' in window ) {
		new window.MutationObserver( function () {
			refresh();
		} ).observe( real, { attributes: true, attributeFilter: [ 'class', 'disabled', 'aria-disabled' ] } );
	}
	window.addEventListener( 'resize', layout );

	setupQty();
	refresh();
	watch();

	// For add-ons (CartPin Pro).
	bar.satcbarApi = {
		cfg: cfg,
		form: form,
		real: real,
		button: button,
		press: press,
		refresh: refresh,
		needsChoice: needsChoice,
		goToOptions: goToOptions,
		layout: layout
	};
	bar.classList.add( 'is-ready' );
	emit( 'satcbar:ready' );
}() );
