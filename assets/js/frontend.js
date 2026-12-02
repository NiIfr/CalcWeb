( function () {
	'use strict';

	if ( ! window.UltraFactForm ) {
		return;
	}

	var config = window.UltraFactForm;
	var root = document.querySelector( '.uf' );
	if ( ! root ) {
		return;
	}

	var token = '';
	var pricing = config.pricing || {};
	var snappEligible = false;
	var timer = 0;

	function fieldNodes() {
		return Array.prototype.slice.call( root.querySelectorAll( '.uf-field' ) );
	}

	function fieldMap() {
		var map = {};
		( config.schema.sections || [] ).forEach( function ( section ) {
			( section.fields || [] ).forEach( function ( field ) {
				map[ field.id ] = field;
			} );
		} );
		return map;
	}

	function answers() {
		var values = {};
		fieldNodes().forEach( function ( node ) {
			var id = node.getAttribute( 'data-id' );
			var type = node.getAttribute( 'data-type' );
			if ( 'checkbox' === type ) {
				values[ id ] = Array.prototype.map.call( node.querySelectorAll( 'input:checked' ), function ( input ) {
					return input.value;
				} );
			} else if ( 'radio' === type ) {
				var checked = node.querySelector( 'input:checked' );
				values[ id ] = checked ? checked.value : '';
			} else if ( 'file' === type ) {
				var hidden = node.querySelector( 'input[type="hidden"]' );
				values[ id ] = hidden ? hidden.value : '';
			} else if ( 'note' === type ) {
				values[ id ] = '';
			} else {
				var input = node.querySelector( 'input, textarea, select' );
				values[ id ] = input ? input.value : '';
			}
		} );
		return values;
	}

	function matches( block, values ) {
		var groups = block.groups || [];
		if ( ! groups.length ) {
			return false;
		}
		var results = groups.map( function ( group ) {
			var rules = group.rules || [];
			if ( ! rules.length ) {
				return true;
			}
			var ruleResults = rules.map( function ( rule ) {
				return compare( values[ rule.field ], rule.operator || 'eq', rule.value || '' );
			} );
			return 'any' === group.match ? ruleResults.indexOf( true ) !== -1 : ruleResults.indexOf( false ) === -1;
		} );
		return 'any' === block.match ? results.indexOf( true ) !== -1 : results.indexOf( false ) === -1;
	}

	function compare( actual, operator, expected ) {
		var list = Array.isArray( actual ) ? actual.map( String ) : null;
		var actualString = list ? actual.join( ',' ) : String( actual || '' ).trim();
		var expectedString = String( expected || '' ).trim();
		if ( 'empty' === operator ) {
			return list ? list.length === 0 : actualString === '';
		}
		if ( 'not_empty' === operator ) {
			return list ? list.length > 0 : actualString !== '';
		}
		if ( 'neq' === operator ) {
			return list ? list.indexOf( expectedString ) === -1 : actualString !== expectedString;
		}
		if ( 'in' === operator ) {
			var options = expectedString.split( ',' ).map( function ( item ) { return item.trim(); } ).filter( Boolean );
			if ( list ) {
				return list.some( function ( item ) { return options.indexOf( item ) !== -1; } );
			}
			return options.indexOf( actualString ) !== -1;
		}
		if ( 'gt' === operator ) {
			return Number( actualString ) > Number( expectedString );
		}
		if ( 'lt' === operator ) {
			return Number( actualString ) < Number( expectedString );
		}
		return list ? list.indexOf( expectedString ) !== -1 : actualString === expectedString;
	}

	function visible( field, values ) {
		var block = field.conditions;
		if ( ! block || ! block.groups || ! block.groups.length ) {
			return true;
		}
		var matched = matches( block, values );
		if ( 'hide' === block.action ) {
			return ! matched;
		}
		if ( 'require' === block.action ) {
			return true;
		}
		return matched;
	}

	function applyVisibility() {
		var values = answers();
		var fields = fieldMap();
		fieldNodes().forEach( function ( node ) {
			var field = fields[ node.getAttribute( 'data-id' ) ];
			if ( ! field ) {
				return;
			}
			node.hidden = ! visible( field, values );
		} );
	}

	function money( value ) {
		return new Intl.NumberFormat( 'fa-IR' ).format( Math.round( value || 0 ) );
	}

	function paint() {
		var lines = document.getElementById( 'uf-lines' );
		var total = document.getElementById( 'uf-total' );
		var deposit = document.getElementById( 'uf-deposit' );
		lines.innerHTML = '';
		( pricing.lines || [] ).forEach( function ( line ) {
			var item = document.createElement( 'li' );
			item.innerHTML = '<span></span><strong></strong>';
			item.children[ 0 ].textContent = line.label;
			item.children[ 1 ].textContent = money( line.toman ) + ' تومان';
			lines.appendChild( item );
		} );
		total.textContent = money( pricing.total_toman ) + ' تومان';
		deposit.textContent = 'بیعانه رزرو: ' + money( pricing.deposit_toman ) + ' تومان، مانده: ' + money( pricing.balance_after_deposit ) + ' تومان';
		root.querySelector( '[data-mode="full"]' ).hidden = ! config.gateways.zarinpal;
		root.querySelector( '[data-mode="deposit"]' ).hidden = ! config.gateways.zarinpal;
		root.querySelector( '[data-mode="digipay"]' ).hidden = ! config.gateways.digipay;
		root.querySelector( '[data-mode="snapp"]' ).hidden = ! snappEligible;
		var consult = root.querySelector( '[data-action="consult"]' );
		consult.hidden = ! config.consultation;
	}

	function refreshNonce() {
		return fetch( config.rest + 'nonce', { method: 'GET', credentials: 'same-origin', cache: 'no-store' } ).then( function ( response ) {
			return response.json().then( function ( data ) {
				if ( ! response.ok || ! data.nonce ) {
					throw new Error( 'نشست تازه گرفته نشد.' );
				}
				config.nonce = data.nonce;
			} );
		} );
	}

	function post( path, body, formData, retried ) {
		var headers = { 'X-WP-Nonce': config.nonce };
		var payload;
		if ( formData ) {
			payload = formData;
		} else {
			headers[ 'Content-Type' ] = 'application/json';
			payload = JSON.stringify( body );
		}
		return fetch( config.rest + path, { method: 'POST', credentials: 'same-origin', headers: headers, body: payload } ).then( function ( response ) {
			return response.json().then( function ( data ) {
				if ( ! response.ok ) {
					if ( ! retried && data && data.code === 'ultrafact_nonce' ) {
						return refreshNonce().then( function () {
							return post( path, body, formData, true );
						} );
					}
					throw new Error( data.message || 'خطا' );
				}
				return data;
			} );
		} );
	}

	function refresh( checkSnapp ) {
		return post( 'price', {
			form_id: config.formId,
			answers: answers(),
			token: token,
			check_snapp: !! checkSnapp
		} ).then( function ( data ) {
			pricing = data.pricing;
			if ( checkSnapp ) {
				snappEligible = !! ( data.gateways && data.gateways.snapp );
				document.getElementById( 'uf-snapp' ).textContent = data.snapp_message || '';
			}
			paint();
		} ).catch( function ( error ) {
			document.getElementById( 'uf-message' ).textContent = error.message;
		} );
	}

	function say( text ) {
		document.getElementById( 'uf-message' ).textContent = text;
	}

	root.addEventListener( 'input', function ( event ) {
		applyVisibility();
		window.clearTimeout( timer );
		timer = window.setTimeout( function () {
			refresh( false );
		}, 300 );
		if ( event.target && event.target.type === 'file' ) {
			upload( event.target );
		}
	} );

	function closeModal() {
		var modal = document.getElementById( 'uf-modal' );
		if ( modal ) {
			modal.hidden = true;
		}
	}

	function openModal( html ) {
		var modal = document.getElementById( 'uf-modal' );
		var body = document.getElementById( 'uf-modal-body' );
		body.innerHTML = html || '';
		modal.hidden = false;
	}

	root.addEventListener( 'click', function ( event ) {
		if ( event.target === document.getElementById( 'uf-modal' ) ) {
			closeModal();
			return;
		}
		var button = event.target.closest( '[data-action]' );
		if ( ! button ) {
			return;
		}
		var action = button.getAttribute( 'data-action' );
		if ( 'close-modal' === action ) {
			closeModal();
			return;
		}
		button.disabled = true;
		var mode = ( root.querySelector( 'input[name="uf_mode"]:checked' ) || {} ).value || 'full';
		var body = {
			form_id: config.formId,
			answers: answers(),
			token: token,
			mode: mode,
			contract_accepted: document.getElementById( 'uf-accept' ).checked
		};
		var path = 'quote' === action ? 'quote' : ( 'pay' === action ? 'checkout' : ( 'consult' === action ? 'consult' : 'preview' ) );
		post( path, body ).then( function ( data ) {
			if ( 'preview' === action ) {
				openModal( data.html || '' );
			} else if ( 'consult' === action ) {
				say( data.sms_sent ? 'درخواست مشاوره ثبت شد.' : ( data.sms_error || 'درخواست ثبت شد.' ) );
			} else if ( data.token ) {
				token = data.token;
				if ( data.redirect ) {
					window.location.href = data.redirect;
					return;
				}
				if ( data.invoice_url ) {
					window.open( data.invoice_url, '_blank' );
				}
				say( 'پیش‌فاکتور ' + data.number + ' آماده است.' );
			}
		} ).catch( function ( error ) {
			say( error.message );
		} ).finally( function () {
			button.disabled = false;
		} );
	} );

	function upload( input ) {
		if ( ! input.files || ! input.files[ 0 ] ) {
			return;
		}
		var data = new FormData();
		data.append( 'logo', input.files[ 0 ] );
		post( 'upload', null, data ).then( function ( result ) {
			var hidden = input.parentNode.querySelector( 'input[type="hidden"]' );
			if ( hidden ) {
				hidden.value = result.path;
			}
			say( 'لوگو ذخیره شد.' );
			refresh( false );
		} ).catch( function ( error ) {
			say( error.message );
		} );
	}

	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' === event.key ) {
			closeModal();
		}
	} );

	refreshNonce().catch( function () {} ).finally( function () {
		applyVisibility();
		paint();
		refresh( true );
	} );
}() );
