/**
 * The option picker on a Variable product's page (markup from ProductVariants/Frontend.php): a dropdown, or swatches
 * and buttons, per option. It starts on the product's default variant. When every option has a value it finds that
 * variant, shows its price (struck-through regular price on sale), note and photo, or that it is sold out, and writes
 * its id into the hidden field Free's add-to-cart script sends as item_data.variant_id. The server checks it again.
 */
( function () {
	function setup( root ) {
		var variants = JSON.parse( root.dataset.vulocartVariants || '[]' );
		var labels = JSON.parse( root.dataset.labels || '{}' );
		var fields = Array.prototype.slice.call( root.querySelectorAll( '[data-variant-option]' ) );
		var field = root.querySelector( 'input[name="variant_id"]' );
		var status = root.querySelector( '.vulocart-variant-picker__status' );
		var note = root.querySelector( '.vulocart-variant-picker__note' );
		var purchase = root.closest( '.vulocart-purchase' );
		var button = purchase ? purchase.querySelector( '[data-vulocart-add]' ) : null;
		var buttonText = button ? button.textContent : '';
		var page = root.closest( '.vulocart-product, main, body' ) || document;
		var stage = page.querySelector( '.vulocart-gallery__stage' );
		var photo = page.querySelector( '[data-vulocart-gallery-main]' );
		var photoSrc = photo ? photo.getAttribute( 'src' ) : '';
		var placeholder = stage ? stage.querySelector( '.vulocart-product-image__placeholder' ) : null;

		// Some variants have a button text of their own (`vulocart_variant_choice`).
		var hasOwnText = variants.some( function ( variant ) {
			return !! variant.cta;
		} );

		function radios( option ) {
			return Array.prototype.slice.call( option.querySelectorAll( 'input[type="radio"]' ) );
		}

		function valueOf( option ) {
			if ( 'SELECT' === option.tagName ) {
				return option.value;
			}

			var checked = radios( option ).filter( function ( radio ) {
				return radio.checked;
			} )[ 0 ];

			return checked ? checked.value : '';
		}

		function setValue( option, value ) {
			if ( 'SELECT' === option.tagName ) {
				option.value = value;
				return;
			}

			radios( option ).forEach( function ( radio ) {
				radio.checked = radio.value === value;
			} );
		}

		function chosen() {
			var values = {};

			fields.forEach( function ( option ) {
				values[ option.dataset.variantOption ] = valueOf( option );
			} );

			return values;
		}

		function matches( variant, values, ignore ) {
			return Object.keys( values ).every( function ( name ) {
				return name === ignore || '' === values[ name ] || variant.values[ name ] === values[ name ];
			} );
		}

		/** Marks values that cannot lead to an available variant given the other choices. */
		function markOptions( values ) {
			fields.forEach( function ( option ) {
				var name = option.dataset.variantOption;
				var possible = function ( value ) {
					return variants.some( function ( variant ) {
						return variant.available && variant.values[ name ] === value && matches( variant, values, name );
					} );
				};

				if ( 'SELECT' === option.tagName ) {
					Array.prototype.forEach.call( option.options, function ( item ) {
						if ( '' !== item.value ) {
							item.textContent = item.value + ( possible( item.value ) ? '' : ' (' + labels.soldOut + ')' );
						}
					} );

					return;
				}

				radios( option ).forEach( function ( radio ) {
					var ok = possible( radio.value );

					radio.parentNode.classList.toggle( 'is-unavailable', ! ok );
					radio.setAttribute( 'aria-label', radio.value + ( ok ? '' : ' (' + labels.soldOut + ')' ) );
				} );

				var shown = option.querySelector( '.vulocart-variant-picker__chosen' );

				if ( shown ) {
					shown.textContent = values[ name ] ? ': ' + values[ name ] : '';
				}
			} );
		}

		/** The chosen variant's photo in the gallery, or the product's own again. */
		function showPhoto( src ) {
			if ( ! photo && src && placeholder ) {
				photo = document.createElement( 'img' );
				photo.setAttribute( 'data-vulocart-gallery-main', '' );
				photo.alt = ( page.querySelector( 'h1' ) || { textContent: '' } ).textContent.trim();
				stage.insertBefore( photo, placeholder );
			}

			if ( ! photo ) {
				return;
			}

			if ( ! src && ! photoSrc && placeholder ) {
				photo.hidden = true;
				placeholder.hidden = false;
				return;
			}

			photo.hidden = false;
			photo.setAttribute( 'src', src || photoSrc );

			if ( placeholder ) {
				placeholder.hidden = true;
			}
		}

		function showPrice( variant, extra ) {
			status.textContent = '';

			if ( variant.regular ) {
				var regular = document.createElement( 's' );

				regular.textContent = variant.regular;
				regular.setAttribute( 'aria-label', labels.regular + ' ' + variant.regular );
				status.appendChild( regular );
				status.appendChild( document.createTextNode( ' ' ) );
			}

			status.appendChild( document.createTextNode( variant.price + ( extra ? ' · ' + extra : '' ) ) );
		}

		function update() {
			var values = chosen();
			var complete = fields.every( function ( option ) {
				return '' !== valueOf( option );
			} );
			var variant = complete
				? variants.filter( function ( candidate ) {
						return matches( candidate, values, null );
				  } )[ 0 ]
				: null;
			var usable = variant && variant.available;

			markOptions( values );
			field.value = usable ? String( variant.id ) : '';

			if ( button ) {
				button.disabled = !! ( complete && ! usable );

				if ( hasOwnText ) {
					button.textContent = ( usable && variant.cta ) || buttonText;
				}
			}

			if ( note ) {
				note.textContent = ( usable && variant.note ) || '';
				note.hidden = ! note.textContent;
			}

			showPhoto( variant && variant.image );

			if ( ! complete ) {
				status.textContent = '';
			} else if ( ! variant ) {
				status.textContent = labels.none;
			} else if ( ! variant.available ) {
				showPrice( variant, labels.soldOut );
			} else if ( null !== variant.left && variant.left <= 5 ) {
				showPrice( variant, labels.left.replace( '%d', variant.left ) );
			} else {
				showPrice( variant, '' );
			}

			// For scripts that follow the choice: null while nothing complete is chosen.
			root.vulocartVariant = variant || null;
			root.dispatchEvent( new CustomEvent( 'vulocart:variant', { bubbles: true, detail: root.vulocartVariant } ) );
		}

		// The page starts on the default variant (Frontend.php sends it only while it can be bought).
		var start = root.dataset.default ? JSON.parse( root.dataset.default ) : {};

		fields.forEach( function ( option ) {
			if ( undefined !== start[ option.dataset.variantOption ] ) {
				setValue( option, start[ option.dataset.variantOption ] );
			}
		} );

		fields.forEach( function ( option ) {
			option.addEventListener( 'change', update );
		} );

		update();
	}

	Array.prototype.forEach.call( document.querySelectorAll( '[data-vulocart-variants]' ), setup );
} )();
