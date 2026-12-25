/**
 * Option dropdowns on a Variable product's page (markup from ProductVariants/Storefront.php). When every option has
 * a value it finds that variant, shows its price (or that it is sold out) and writes its id into the hidden field
 * Free's add-to-cart script sends as item_data.variant_id. The server checks the variant and its stock again.
 */
( function () {
	function setup( root ) {
		var variants = JSON.parse( root.dataset.vulocartVariants || '[]' );
		var labels = JSON.parse( root.dataset.labels || '{}' );
		var selects = Array.prototype.slice.call( root.querySelectorAll( '[data-variant-option]' ) );
		var field = root.querySelector( 'input[name="variant_id"]' );
		var status = root.querySelector( '.vulocart-variant-picker__status' );
		var note = root.querySelector( '.vulocart-variant-picker__note' );
		var purchase = root.closest( '.vulocart-purchase' );
		var button = purchase ? purchase.querySelector( '[data-vulocart-add]' ) : null;
		var buttonText = button ? button.textContent : '';

		// Some variants have a button text of their own (`vulocart_variant_choice`).
		var hasOwnText = variants.some( function ( variant ) {
			return !! variant.cta;
		} );

		function chosen() {
			var values = {};

			selects.forEach( function ( select ) {
				values[ select.dataset.variantOption ] = select.value;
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
			selects.forEach( function ( select ) {
				var name = select.dataset.variantOption;

				Array.prototype.forEach.call( select.options, function ( option ) {
					if ( '' === option.value ) {
						return;
					}

					var possible = variants.some( function ( variant ) {
						return variant.available && variant.values[ name ] === option.value && matches( variant, values, name );
					} );

					option.textContent = option.value + ( possible ? '' : ' (' + labels.soldOut + ')' );
				} );
			} );
		}

		function update() {
			var values = chosen();
			var complete = selects.every( function ( select ) {
				return '' !== select.value;
			} );
			var variant = complete
				? variants.filter( function ( candidate ) {
						return matches( candidate, values, null );
				  } )[ 0 ]
				: null;

			markOptions( values );
			field.value = variant && variant.available ? String( variant.id ) : '';

			if ( button ) {
				button.disabled = !! ( complete && ( ! variant || ! variant.available ) );

				if ( hasOwnText ) {
					button.textContent = ( variant && variant.available && variant.cta ) || buttonText;
				}
			}

			if ( note ) {
				note.textContent = ( variant && variant.available && variant.note ) || '';
				note.hidden = ! note.textContent;
			}

			if ( ! complete ) {
				status.textContent = '';
			} else if ( ! variant ) {
				status.textContent = labels.none;
			} else if ( ! variant.available ) {
				status.textContent = variant.price + ' · ' + labels.soldOut;
			} else if ( null !== variant.left && variant.left <= 5 ) {
				status.textContent = variant.price + ' · ' + labels.left.replace( '%d', variant.left );
			} else {
				status.textContent = variant.price;
			}

			// For scripts that follow the choice: null while nothing complete is chosen.
			root.vulocartVariant = variant || null;
			root.dispatchEvent( new CustomEvent( 'vulocart:variant', { bubbles: true, detail: root.vulocartVariant } ) );
		}

		selects.forEach( function ( select ) {
			select.addEventListener( 'change', update );
		} );

		update();
	}

	Array.prototype.forEach.call( document.querySelectorAll( '[data-vulocart-variants]' ), setup );
} )();
