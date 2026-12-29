/**
 * VuloCart storefront - progressive enhancement for the shop blocks.
 *
 * The blocks work without this file (filters submit with Enter, product links are plain links); it adds
 * auto-submitting filters and the in-place "Add to cart" button. Plain JavaScript on purpose: no build step, no
 * framework, a few hundred bytes of work on a page that is otherwise server-rendered.
 */
( function () {
	'use strict';

	var TOKEN_KEY = 'vulocart_cart_token'; // Shared with the checkout block, so both see the same cart.

	function cartToken() {
		try {
			var existing = window.localStorage.getItem( TOKEN_KEY );

			if ( existing ) {
				return existing;
			}

			var token =
				window.crypto && window.crypto.randomUUID
					? window.crypto.randomUUID()
					: 'vulocart-' + Date.now() + '-' + Math.random().toString( 16 ).slice( 2 );

			window.localStorage.setItem( TOKEN_KEY, token );

			return token;
		} catch {
			return 'vulocart-' + Date.now();
		}
	}

	function config() {
		return window.vulocartFrontendData || {};
	}

	function addToCart( button, afterAdd ) {
		var label = button.textContent;

		button.classList.add( 'is-loading' );
		button.setAttribute( 'aria-busy', 'true' );

		var body = { product_id: Number( button.dataset.productId ), quantity: 1 };
		var purchase = button.closest( '.vulocart-purchase' );

		if ( button.dataset.priceId ) {
			body.price_id = button.dataset.priceId;
		}

		// On a product page the shopper's price option and quantity win.
		if ( purchase ) {
			var chosen = purchase.querySelector( 'input[name="vc_price"]:checked' );
			var qty = purchase.querySelector( 'input[name="vc_qty"]' );

			if ( chosen ) {
				body.price_id = chosen.value;
			}

			if ( qty ) {
				body.quantity = Math.max( 1, Math.min( 99, parseInt( qty.value, 10 ) || 1 ) );
			}

			// A module's picker inside the purchase block (a booking's date and time) adds its choices as item_data.
			var missing = null;

			Array.prototype.forEach.call( purchase.querySelectorAll( '[data-vulocart-item-field]' ), function ( field ) {
				// A box or option has its value whether or not it is ticked.
				if ( ( 'checkbox' === field.type || 'radio' === field.type ) && ! field.checked ) {
					return;
				}

				if ( ! field.value && field.hasAttribute( 'data-vulocart-item-required' ) ) {
					missing = missing || field;
				}

				if ( field.value ) {
					body.item_data = body.item_data || {};
					body.item_data[ field.name ] = field.value;
				}
			} );

			if ( missing ) {
				button.classList.remove( 'is-loading' );
				button.removeAttribute( 'aria-busy' );
				showPurchaseMessage( purchase, missing.getAttribute( 'data-vulocart-item-required' ) );

				return;
			}

			showPurchaseMessage( purchase, '' );
		}

		window.vulocartRequest( '/cart/items', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json', 'X-Cart-Token': cartToken() },
			body: JSON.stringify( body ),
		} )
			.then( function ( response ) {
				if ( ! response.ok ) {
					return response.json().catch( function () {
						return {};
					} ).then( function ( error ) {
						var failure = new Error( 'cart' );
						failure.refusal = 409 === response.status && error && error.message ? error.message : '';

						throw failure;
					} );
				}

				return response.json();
			} )
			.then( function ( cart ) {
				button.classList.remove( 'is-loading' );
				window.dispatchEvent( new CustomEvent( 'vulocart:cart-updated', { detail: cart } ) );

				// "Buy now": straight on to checkout, in whichever style the store uses.
				if ( afterAdd ) {
					afterAdd();

					return;
				}

				button.classList.add( 'is-added' );
				button.textContent = '✓ ' + button.dataset.addedLabel;
				showCheckoutLink( button );

				window.setTimeout( function () {
					button.classList.remove( 'is-added' );
					button.textContent = label;
				}, 2200 );
			} )
			.catch( function ( failure ) {
				button.classList.remove( 'is-loading' );
				button.textContent = label;

				// A refusal with a reason (slot just taken, plan already owned) is shown where the shopper is.
				if ( purchase && failure && failure.refusal ) {
					showPurchaseMessage( purchase, failure.refusal );
					window.dispatchEvent( new CustomEvent( 'vulocart:add-refused', { detail: { purchase: purchase, message: failure.refusal } } ) );

					return;
				}

				var card = button.closest( '.vulocart-product' );

				if ( card ) {
					window.location.href = card.querySelector( 'a[href]' ).href;
				}
			} )
			.then( function () {
				button.removeAttribute( 'aria-busy' );
			} );
	}

	/** One status line per purchase block for "pick a time first" and refusals; an empty message clears it. */
	function showPurchaseMessage( purchase, message ) {
		var line = purchase.querySelector( '.vulocart-purchase__message' );

		if ( ! line ) {
			if ( ! message ) {
				return;
			}

			line = document.createElement( 'p' );
			line.className = 'vulocart-notice vulocart-purchase__message';
			line.setAttribute( 'role', 'alert' );
			purchase.appendChild( line );
		}

		line.textContent = message;
		line.hidden = ! message;
	}

	/** A "Checkout" link under the button once something is in the cart (announced politely). */
	function showCheckoutLink( button ) {
		var data = config();
		var holder = button.closest( '.vulocart-add' );

		var target = data.cartPageUrl || data.checkoutPageUrl;

		if ( ! target || ! holder || holder.querySelector( '.vulocart-add__next' ) ) {
			return;
		}

		var note = document.createElement( 'span' );
		var link = document.createElement( 'a' );

		note.className = 'vulocart-add__next';
		note.setAttribute( 'role', 'status' );
		link.href = target;
		link.textContent = ( window.wp && window.wp.i18n ? window.wp.i18n.__( 'View cart →', 'vulocart' ) : 'View cart →' );
		note.appendChild( link );
		holder.appendChild( note );
	}

	document.addEventListener( 'click', function ( event ) {
		var buyNow = event.target.closest && event.target.closest( '[data-vulocart-buy-now]' );

		if ( buyNow ) {
			event.preventDefault();
			addToCart( buyNow, function () {
				buyNow.textContent = buyNow.dataset.label || buyNow.textContent;
				window.vulocartStorefront.launch( config().checkoutPageUrl );
			} );

			return;
		}

		var button = event.target.closest && event.target.closest( '[data-vulocart-add]' );

		if ( button ) {
			event.preventDefault();
			addToCart( button );
		}
	} );

	document.addEventListener( 'change', function ( event ) {
		var select = event.target;

		if ( select.matches && select.matches( '[data-vulocart-autosubmit]' ) && select.form ) {
			// A new filter starts again from page one; empty values are dropped so the URL stays clean.
			Array.prototype.forEach.call( select.form.elements, function ( field ) {
				if ( field.name && '' === field.value ) {
					field.disabled = true;
				}
			} );
			select.form.submit();
		}
	} );
}() );

/**
 * Copies the active theme's own button colours onto each storefront block as `--vc-accent` / `--vc-on-accent`, the
 * way the cart, checkout and account pages already do - without this the same store showed two different primary
 * buttons, the theme's on those three pages and the stylesheet's neutral on the shop and the product page (Neve's
 * blue against a near-black, for one).
 *
 * Probes a bare, classless <button>, not a `.wp-element-button`-classed one: core ships its own
 * `:where(.wp-element-button)` default, which can outrank a theme's real (but unlayered) `button` rule once that
 * class is present, so a classed probe reads core's generic grey instead of the theme's colour.
 *
 * Enhancement only - the stylesheet's own fallback already paints a button without this.
 */
( function () {
	'use strict';

	var roots = document.querySelectorAll( '.vulocart-collection, .vulocart-product-details' );

	if ( ! roots.length ) {
		return;
	}

	/*
	 * `vulocart-theme-buttons` says the theme declares a button design of its own, which it paints through
	 * `.wp-element-button` - so the probe wears that class there, and a theme with no `contrast` preset (Kadence,
	 * Blocksy) still hands over its real button colour instead of the stylesheet's neutral, which is what the price
	 * takes. Where the theme declares no button the probe stays bare: core's own `:root :where(.wp-element-button)`
	 * default would then be the only rule matching the class, and its grey would read as "the theme's colour" on a
	 * theme like Astra that styles `button` instead.
	 */
	var themeButtons = document.body.classList.contains( 'vulocart-theme-buttons' );

	function channels( value ) {
		var match = String( value ).match( /^rgba?\(\s*([\d.]+)[,\s]+([\d.]+)[,\s]+([\d.]+)\s*(?:[,/]\s*([\d.]+)\s*)?\)$/ );

		return match ? { r: +match[ 1 ], g: +match[ 2 ], b: +match[ 3 ], a: undefined === match[ 4 ] ? 1 : +match[ 4 ] } : null;
	}

	function luminance( colour ) {
		var parts = [ colour.r, colour.g, colour.b ].map( function ( value ) {
			var channel = value / 255;

			return channel <= 0.03928 ? channel / 12.92 : Math.pow( ( channel + 0.055 ) / 1.055, 2.4 );
		} );

		return 0.2126 * parts[ 0 ] + 0.7152 * parts[ 1 ] + 0.0722 * parts[ 2 ];
	}

	function ratio( one, two ) {
		var a = luminance( one );
		var b = luminance( two );

		return ( Math.max( a, b ) + 0.05 ) / ( Math.min( a, b ) + 0.05 );
	}

	/** What the block is painted on: the nearest opaque background above it, white when every one is transparent. */
	function pageColour( element ) {
		for ( var node = element; node; node = node.parentElement ) {
			var colour = channels( window.getComputedStyle( node ).backgroundColor );

			if ( colour && 1 === colour.a ) {
				return colour;
			}
		}

		return { r: 255, g: 255, b: 255, a: 1 };
	}

	/**
	 * Reads the theme's bare button inside one block and copies it onto that block. Returns whether it took.
	 *
	 * @param {HTMLElement} root A storefront block.
	 * @return {boolean} Whether the theme's colours were taken.
	 */
	function applyTo( root ) {
		var probe = document.createElement( 'button' );

		probe.setAttribute( 'aria-hidden', 'true' );
		probe.style.cssText = 'position:absolute;visibility:hidden;pointer-events:none;';

		if ( themeButtons ) {
			probe.className = 'wp-element-button';
		}

		root.appendChild( probe );

		var styles = window.getComputedStyle( probe );
		var fill = channels( styles.backgroundColor );
		var label = channels( styles.color );
		var background = styles.backgroundColor;
		var colour = styles.color;

		root.removeChild( probe );

		/*
		 * A fill is the theme's button design only if it reads as one. Storefront, Botiga, Sinatra and OceanWP paint
		 * a bare button the same near-white as the page, which as a call to action is no button at all, so those keep
		 * the stylesheet's own accent - which is also what their cart and checkout now use, so one store has one
		 * primary button.
		 */
		if ( ! fill || ! label || 1 !== fill.a || ratio( fill, label ) < 3 || ratio( fill, pageColour( root ) ) < 1.5 ) {
			return false;
		}

		root.style.setProperty( '--vc-accent', background );
		root.style.setProperty( '--vc-on-accent', colour );

		return true;
	}

	var pending = Array.prototype.filter.call( roots, function ( root ) {
		return ! applyTo( root );
	} );

	/*
	 * A theme's stylesheet is not always in force when a deferred script runs: on Neve the probe read an unstyled
	 * button and rejected it, so the shop kept the neutral accent while the cart - which renders after its own
	 * request, long enough for the stylesheet to land - took Neve's blue, and one store had two primary buttons.
	 * Only the blocks that found nothing are read again, so a theme that answered the first time never changes
	 * colour under the shopper.
	 */
	if ( pending.length ) {
		window.addEventListener( 'load', function () {
			pending.forEach( applyTo );
		} );
	}
}() );

/** A product photo that fails to load (deleted file, bad URL) falls back to the placeholder instead of a broken icon. */
( function () {
	'use strict';

	var placeholder =
		'<span class="vulocart-product-image__placeholder" aria-hidden="true"><svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="9" cy="9" r="1.6"/><path d="m21 15-4.5-4.5L8 19"/></svg></span>';

	function swap( img ) {
		var link = img.parentNode;

		if ( link && img.closest && img.closest( '.vulocart-product-image' ) ) {
			link.innerHTML = placeholder;
		}
	}

	document.addEventListener( 'error', function ( event ) {
		if ( event.target && 'IMG' === event.target.tagName ) {
			swap( event.target );
		}
	}, true );

	Array.prototype.forEach.call( document.querySelectorAll( '.vulocart-product-image img' ), function ( img ) {
		if ( img.complete && 0 === img.naturalWidth ) {
			swap( img );
		}
	} );
}() );

/** Product page: quantity stepper and gallery thumbnails. */
( function () {
	'use strict';

	document.addEventListener( 'click', function ( event ) {
		var step = event.target.closest && event.target.closest( '[data-vulocart-qty]' );

		if ( step ) {
			var input = step.parentNode.querySelector( 'input[name="vc_qty"]' );
			var next = ( parseInt( input.value, 10 ) || 1 ) + Number( step.dataset.vulocartQty );

			input.value = Math.max( parseInt( input.min, 10 ) || 1, Math.min( parseInt( input.max, 10 ) || 99, next ) );

			return;
		}

		var thumb = event.target.closest && event.target.closest( '[data-vulocart-thumb]' );

		if ( thumb ) {
			var gallery = thumb.closest( '.vulocart-gallery' );
			var main = gallery.querySelector( '[data-vulocart-gallery-main]' );

			event.preventDefault();
			main.removeAttribute( 'srcset' );
			main.removeAttribute( 'sizes' );
			main.src = thumb.dataset.src;
			Array.prototype.forEach.call( gallery.querySelectorAll( '[data-vulocart-thumb]' ), function ( other ) {
				other.classList.toggle( 'is-active', other === thumb );
				other.toggleAttribute( 'aria-current', other === thumb );
			} );
		}
	} );
}() );

/**
 * Product page: the reading sections become one tab strip, the way a shop page usually reads - Description,
 * Specifications, Questions & answers, Customer reviews.
 *
 * Enhancement only. Without this script the sections stay stacked down the page, which is what the server renders
 * and what a theme override or a page built in the editor keeps working with; nothing here changes markup the
 * server produced beyond moving whole sections, so an overridden `section.php` is carried across as it is. Related
 * and recently-viewed stay outside the strip: they are a product grid, not something to read.
 */
( function () {
	'use strict';

	var page = document.querySelector( '.vulocart-product-details' );

	if ( ! page ) {
		return;
	}

	var sections = Array.prototype.filter.call( page.querySelectorAll( '.vulocart-section' ), function ( section ) {
		return section.querySelector( 'h2' ) && ! section.matches( '.vulocart-related, .vulocart-recent' );
	} );

	if ( sections.length < 2 ) {
		return;
	}

	var tabs = document.createElement( 'div' );
	var list = document.createElement( 'div' );
	var panels = document.createElement( 'div' );
	var buttons = [];

	tabs.className = 'vulocart-tabs';
	list.className = 'vulocart-tabs__list';
	list.setAttribute( 'role', 'tablist' );
	panels.className = 'vulocart-tabs__panels';
	tabs.appendChild( list );
	tabs.appendChild( panels );

	// The strip takes the place of whatever block the first section sits in (the two-column reading area).
	var place = sections[ 0 ];

	while ( place.parentNode && place.parentNode !== page ) {
		place = place.parentNode;
	}

	page.insertBefore( tabs, place );

	sections.forEach( function ( section, index ) {
		var name = 'vulocart-tab-' + ( section.id || index );
		var button = document.createElement( 'button' );
		var panel = document.createElement( 'div' );

		button.type = 'button';
		button.className = 'vulocart-tabs__tab';
		button.id = name + '-tab';
		button.setAttribute( 'role', 'tab' );
		button.setAttribute( 'aria-controls', name + '-panel' );
		button.textContent = section.querySelector( 'h2' ).textContent;
		list.appendChild( button );
		buttons.push( button );

		panel.className = 'vulocart-tabs__panel';
		panel.id = name + '-panel';
		panel.setAttribute( 'role', 'tabpanel' );
		panel.setAttribute( 'aria-labelledby', button.id );
		panel.appendChild( section ); // Moves it, id and all, so `#vulocart-reviews` still resolves.
		panels.appendChild( panel );
	} );

	// Whatever held the sections is empty now (the reading columns); it would otherwise leave a gap.
	if ( place !== tabs && ! place.textContent.trim() ) {
		place.parentNode.removeChild( place );
	}

	page.classList.add( 'has-tabs' );

	function select( index, focus ) {
		buttons.forEach( function ( button, i ) {
			var on = i === index;

			button.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			button.setAttribute( 'tabindex', on ? '0' : '-1' );
			button.classList.toggle( 'is-active', on );
			panels.children[ i ].hidden = ! on;
		} );

		if ( focus ) {
			buttons[ index ].focus();
		}
	}

	/** Opens the tab holding an element, so a link to a section inside one still lands (the rating's "#vulocart-reviews"). */
	function openFor( id ) {
		var node = id ? document.getElementById( id ) : null;
		var panel = node ? node.closest( '.vulocart-tabs__panel' ) : null;

		if ( ! panel ) {
			return;
		}

		select( Array.prototype.indexOf.call( panels.children, panel ) );
		node.scrollIntoView( { block: 'start', behavior: 'smooth' } );
	}

	list.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '.vulocart-tabs__tab' );

		if ( button ) {
			select( buttons.indexOf( button ) );
		}
	} );

	list.addEventListener( 'keydown', function ( event ) {
		var current = buttons.indexOf( document.activeElement );
		var next = {
			ArrowRight: current + 1,
			ArrowLeft: current - 1,
			Home: 0,
			End: buttons.length - 1,
		}[ event.key ];

		if ( current < 0 || undefined === next ) {
			return;
		}

		event.preventDefault();
		select( ( next + buttons.length ) % buttons.length, true );
	} );

	document.addEventListener( 'click', function ( event ) {
		var link = event.target.closest && event.target.closest( 'a[href^="#"]' );
		var hash = link ? link.getAttribute( 'href' ) : '';

		if ( hash.length > 1 ) {
			openFor( hash.slice( 1 ) );
		}
	} );

	window.addEventListener( 'hashchange', function () {
		openFor( window.location.hash.slice( 1 ) );
	} );

	select( 0 );

	if ( window.location.hash.length > 1 ) {
		openFor( window.location.hash.slice( 1 ) );
	}
}() );

/** Product page: send a signed-in shopper's review, with any photos and videos; it appears once approved. */
( function () {
	'use strict';

	function mediaError( form ) {
		var input = form.querySelector( 'input[type="file"]' );
		var status = form.querySelector( '.vulocart-review-form__status' );
		var files = input ? Array.prototype.slice.call( input.files ) : [];

		if ( files.length > Number( input && input.dataset.maxFiles ) ) {
			return status.dataset.tooMany;
		}

		return files.some( function ( file ) {
			return file.size > Number( input.dataset.maxBytes );
		} ) ? status.dataset.tooBig : '';
	}

	// Thumbnails of the chosen photos, and the names of the videos.
	document.addEventListener( 'change', function ( event ) {
		var input = event.target;
		var form = input.closest && input.closest( '[data-vulocart-review]' );

		if ( ! form || 'file' !== input.type ) {
			return;
		}

		var list = form.querySelector( '.vulocart-review-form__previews' );
		var status = form.querySelector( '.vulocart-review-form__status' );

		list.querySelectorAll( 'img' ).forEach( function ( img ) {
			URL.revokeObjectURL( img.src );
		} );
		list.innerHTML = '';
		Array.prototype.forEach.call( input.files, function ( file ) {
			var item = document.createElement( 'li' );

			if ( 0 === file.type.indexOf( 'image/' ) ) {
				var img = document.createElement( 'img' );
				img.src = URL.createObjectURL( file );
				img.alt = file.name;
				item.appendChild( img );
			} else {
				item.textContent = file.name;
			}

			list.appendChild( item );
		} );
		list.hidden = ! input.files.length;
		status.classList.remove( 'is-success' );
		status.textContent = mediaError( form );
	} );

	document.addEventListener( 'submit', function ( event ) {
		var form = event.target.closest && event.target.closest( '[data-vulocart-review]' );

		if ( ! form ) {
			return;
		}

		event.preventDefault();

		var status = form.querySelector( '.vulocart-review-form__status' );
		var button = form.querySelector( 'button[type="submit"]' );
		var previews = form.querySelector( '.vulocart-review-form__previews' );
		var problem = mediaError( form );

		status.classList.remove( 'is-success' );
		status.textContent = problem;

		if ( problem ) {
			return;
		}

		// Multipart, so the files go along; vulocartRequest() adds the nonce that says who is signed in.
		var body = new FormData( form );
		body.append( 'product_id', form.dataset.productId );

		button.disabled = true;

		window.vulocartRequest( '/reviews', { method: 'POST', body: body } )
			.then( function ( response ) {
				if ( ! response.ok ) {
					return response.json().then( function ( error ) {
						throw new Error( error && error.message ? error.message : '' );
					} );
				}

				form.reset();

				if ( previews ) {
					previews.innerHTML = '';
					previews.hidden = true;
				}

				status.textContent = status.dataset.sent;
				status.classList.add( 'is-success' );
			} )
			.catch( function ( error ) {
				status.classList.remove( 'is-success' );
				status.textContent = error.message || status.dataset.error;
			} )
			.then( function () {
				button.disabled = false;
			} );
	} );
}() );

/** Shopper tools: recently viewed, share and compare. */
( function () {
	'use strict';

	var data = window.vulocartFrontendData || {};
	var RECENT = 'vulocart_recent';
	var COMPARE = 'vulocart_compare';

	function api( path, options ) {
		return window.vulocartRequest( path, options ).then( function ( response ) {
			if ( ! response.ok ) {
				return response.json().then( function ( error ) {
					throw new Error( error && error.message ? error.message : '' );
				} );
			}

			return response.json();
		} );
	}

	function list( key ) {
		try {
			var value = JSON.parse( window.localStorage.getItem( key ) || '[]' );

			return Array.isArray( value ) ? value.map( Number ).filter( Boolean ) : [];
		} catch {
			return [];
		}
	}

	function save( key, value ) {
		try {
			window.localStorage.setItem( key, JSON.stringify( value ) );
		} catch {}
	}

	// Recently viewed: remember this product, then show the others.
	var page = document.querySelector( '.vulocart-product-details[data-product-id]' );

	if ( page ) {
		var id = Number( page.dataset.productId );

		save( RECENT, [ id ].concat( list( RECENT ).filter( function ( other ) { return other !== id; } ) ).slice( 0, 12 ) );
	}

	Array.prototype.forEach.call( document.querySelectorAll( '[data-vulocart-recent]' ), function ( block ) {
		var skip = Number( block.dataset.exclude );
		var ids = list( RECENT ).filter( function ( other ) { return other !== skip; } ).slice( 0, Number( block.dataset.count ) );

		if ( ! ids.length ) {
			return;
		}

		api( '/storefront/cards?ids=' + ids.join( ',' ) + '&columns=' + block.dataset.columns ).then( function ( result ) {
			if ( result.html ) {
				block.querySelector( '[data-cards]' ).innerHTML = result.html;
				block.hidden = false;
			}
		} ).catch( function () {} );
	} );

	document.addEventListener( 'click', function ( event ) {
		var target = event.target;

		// Share: copy the link, or open the device's share sheet.
		var share = target.closest && target.closest( '[data-vulocart-share]' );

		if ( share && target.closest( '[data-copy]' ) ) {
			var button = target.closest( '[data-copy]' );
			var text = button.textContent;

			( navigator.clipboard ? navigator.clipboard.writeText( share.dataset.url ) : Promise.reject() )
				.then( function () {
					button.textContent = button.dataset.done;
					window.setTimeout( function () { button.textContent = text; }, 2000 );
				} )
				.catch( function () {} );
		}

		if ( share && target.closest( '[data-native]' ) ) {
			navigator.share( { title: share.dataset.title, url: share.dataset.url } ).catch( function () {} );
		}
	} );

	Array.prototype.forEach.call( document.querySelectorAll( '[data-vulocart-share] [data-native]' ), function ( button ) {
		button.hidden = ! navigator.share;
	} );

	// Compare: up to four products, kept in the browser; a bar links to the Compare page.
	function bar() {
		var ids = list( COMPARE );
		var existing = document.querySelector( '.vulocart-compare-bar' );

		if ( ! data.compareUrl || ! ids.length || document.querySelector( '[data-vulocart-compare-page]' ) ) {
			if ( existing ) {
				existing.remove();
			}

			return;
		}

		if ( ! existing ) {
			existing = document.createElement( 'a' );
			existing.className = 'vulocart-compare-bar wp-element-button';
			document.body.appendChild( existing );
		}

		existing.href = data.compareUrl;
		existing.textContent = ( data.compareLabel || 'Compare' ) + ' (' + ids.length + ')';
	}

	function paint() {
		var ids = list( COMPARE );

		Array.prototype.forEach.call( document.querySelectorAll( '[data-vulocart-compare]' ), function ( box ) {
			box.checked = ids.indexOf( Number( box.dataset.vulocartCompare ) ) !== -1;
		} );
		bar();
	}

	document.addEventListener( 'change', function ( event ) {
		var box = event.target.closest && event.target.closest( '[data-vulocart-compare]' );

		if ( ! box ) {
			return;
		}

		var id = Number( box.dataset.vulocartCompare );
		var ids = list( COMPARE ).filter( function ( other ) { return other !== id; } );

		if ( box.checked ) {
			ids.push( id );
		}

		save( COMPARE, ids.slice( -4 ) );
		paint();
	} );

	function comparePage() {
		var root = document.querySelector( '[data-vulocart-compare-page]' );

		if ( ! root ) {
			return;
		}

		var ids = list( COMPARE );
		var empty = root.querySelector( '[data-empty]' );
		var table = root.querySelector( '[data-table]' );

		if ( ! ids.length ) {
			table.innerHTML = '';
			empty.hidden = false;

			return;
		}

		api( '/storefront/compare?ids=' + ids.join( ',' ) ).then( function ( result ) {
			table.innerHTML = result.html;
			empty.hidden = !! result.html;
		} ).catch( function () {} );
	}

	document.addEventListener( 'click', function ( event ) {
		var remove = event.target.closest && event.target.closest( '.vulocart-compare__remove' );

		if ( remove ) {
			var id = Number( remove.dataset.remove );

			save( COMPARE, list( COMPARE ).filter( function ( other ) { return other !== id; } ) );
			comparePage();
		}
	} );

	paint();
	comparePage();
}() );
