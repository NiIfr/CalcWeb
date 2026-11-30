( function () {
	'use strict';

	var dataNode = document.getElementById( 'uf-builder-data' );
	var mount = document.getElementById( 'uf-builder' );
	if ( ! dataNode || ! mount ) {
		return;
	}

	var data = JSON.parse( dataNode.textContent );
	var selected = '';
	var message = '';

	var types = [
		[ 'text', 'متن کوتاه' ],
		[ 'textarea', 'متن بلند' ],
		[ 'tel', 'موبایل' ],
		[ 'url', 'لینک' ],
		[ 'file', 'آپلود لوگو' ],
		[ 'color', 'رنگ' ],
		[ 'checkbox', 'چک‌باکس' ],
		[ 'radio', 'رادیو' ],
		[ 'select', 'دراپ‌داون' ],
		[ 'note', 'توضیح ثابت' ]
	];

	var roles = [
		[ '', 'بدون نقش' ],
		[ 'first_name', 'نام' ],
		[ 'last_name', 'نام خانوادگی' ],
		[ 'phone', 'موبایل' ],
		[ 'business', 'حوزه کاری' ],
		[ 'sample_url', 'لینک نمونه' ],
		[ 'logo', 'لوگو' ],
		[ 'brand_color', 'رنگ سازمانی' ]
	];

	var operators = [
		[ 'eq', 'برابر باشد با' ],
		[ 'neq', 'برابر نباشد با' ],
		[ 'in', 'یکی از این‌ها باشد' ],
		[ 'empty', 'خالی باشد' ],
		[ 'not_empty', 'پر باشد' ],
		[ 'gt', 'بزرگ‌تر باشد از' ],
		[ 'lt', 'کوچک‌تر باشد از' ]
	];

	function uid( prefix ) {
		return prefix + Math.random().toString( 36 ).slice( 2, 8 );
	}

	function blankField( type ) {
		return {
			id: uid( 'f_' ),
			type: type,
			label: 'فیلد تازه',
			placeholder: '',
			help: '',
			required: false,
			role: '',
			price_usd: 0,
			options: [ 'checkbox', 'radio', 'select' ].indexOf( type ) !== -1 ? [ { id: uid( 'opt_' ), label: 'گزینه', price_usd: 0 } ] : [],
			conditions: { action: 'show', match: 'all', groups: [] }
		};
	}

	function findField( id ) {
		var found = null;
		data.schema.sections.forEach( function ( section ) {
			( section.fields || [] ).forEach( function ( field ) {
				if ( field.id === id ) {
					found = field;
				}
			} );
		} );
		return found;
	}

	function el( tag, className, text ) {
		var node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( text ) {
			node.textContent = text;
		}
		return node;
	}

	function labeled( title, node ) {
		var label = el( 'label' );
		label.appendChild( document.createTextNode( title ) );
		label.appendChild( node );
		return label;
	}

	function input( value, onChange, type ) {
		var node = document.createElement( 'number' === type ? 'input' : 'input' );
		node.type = type || 'text';
		node.value = value == null ? '' : value;
		node.addEventListener( 'input', function () {
			onChange( 'number' === node.type ? Number( node.value || 0 ) : node.value );
		} );
		return node;
	}

	function select( value, choices, onChange ) {
		var node = document.createElement( 'select' );
		choices.forEach( function ( choice ) {
			var option = document.createElement( 'option' );
			option.value = choice[ 0 ];
			option.textContent = choice[ 1 ];
			node.appendChild( option );
		} );
		node.value = value || '';
		node.addEventListener( 'change', function () {
			onChange( node.value );
		} );
		return node;
	}

	function render() {
		mount.innerHTML = '';
		var save = el( 'div', 'uf-save uf-inline' );
		var title = input( data.title, function ( value ) { data.title = value; } );
		var status = select( data.status, [ [ 'publish', 'منتشر شده' ], [ 'draft', 'پیش‌نویس' ] ], function ( value ) { data.status = value; } );
		var button = el( 'button', 'uf-button', 'ذخیره فرم' );
		button.type = 'button';
		button.addEventListener( 'click', saveForm );
		save.appendChild( title );
		save.appendChild( status );
		save.appendChild( button );
		var note = el( 'p', 'uf-message', message );
		mount.appendChild( save );
		mount.appendChild( note );

		var grid = el( 'div', 'uf-builder' );
		grid.appendChild( palette() );
		grid.appendChild( canvas() );
		grid.appendChild( inspector() );
		mount.appendChild( grid );
	}

	function palette() {
		var col = el( 'div', 'uf-col uf-palette' );
		col.appendChild( el( 'h2', '', 'افزودن' ) );
		var sectionButton = el( 'button', 'uf-mini', 'بخش تازه' );
		sectionButton.type = 'button';
		sectionButton.addEventListener( 'click', function () {
			data.schema.sections.push( { id: uid( 'sec_' ), title: 'بخش تازه', fields: [] } );
			render();
		} );
		col.appendChild( sectionButton );
		types.forEach( function ( type ) {
			var button = el( 'button', 'uf-mini', type[ 1 ] );
			button.type = 'button';
			button.addEventListener( 'click', function () {
				if ( ! data.schema.sections.length ) {
					data.schema.sections.push( { id: uid( 'sec_' ), title: 'بخش تازه', fields: [] } );
				}
				var section = data.schema.sections[ data.schema.sections.length - 1 ];
				section.fields.push( blankField( type[ 0 ] ) );
				selected = section.fields[ section.fields.length - 1 ].id;
				render();
			} );
			col.appendChild( button );
		} );
		return col;
	}

	function canvas() {
		var col = el( 'div', 'uf-col' );
		col.appendChild( el( 'h2', '', 'فرم' ) );
		data.schema.sections.forEach( function ( section, sectionIndex ) {
			var card = el( 'article', 'uf-card' );
			var header = el( 'header' );
			header.appendChild( el( 'strong', 'uf-card-title', section.title ) );
			var remove = el( 'button', 'uf-mini', 'حذف بخش' );
			remove.type = 'button';
			remove.addEventListener( 'click', function () {
				data.schema.sections.splice( sectionIndex, 1 );
				render();
			} );
			header.appendChild( remove );
			card.appendChild( header );
			( section.fields || [] ).forEach( function ( field, fieldIndex ) {
				var row = el( 'div', 'uf-card' + ( selected === field.id ? ' is-selected' : '' ) );
				row.appendChild( el( 'strong', '', field.label + ' — ' + field.type ) );
				var controls = el( 'div', 'uf-row' );
				var edit = el( 'button', 'uf-mini', 'ویرایش' );
				edit.type = 'button';
				edit.addEventListener( 'click', function () {
					selected = field.id;
					render();
				} );
				var del = el( 'button', 'uf-mini', 'حذف' );
				del.type = 'button';
				del.addEventListener( 'click', function () {
					section.fields.splice( fieldIndex, 1 );
					render();
				} );
				controls.appendChild( edit );
				controls.appendChild( del );
				row.appendChild( controls );
				card.appendChild( row );
			} );
			col.appendChild( card );
		} );
		return col;
	}

	function inspector() {
		var col = el( 'div', 'uf-col uf-inspector' );
		col.appendChild( el( 'h2', '', 'تنظیم' ) );
		col.appendChild( el( 'p', 'uf-help', 'قیمت‌ها را به دلار وارد کن. فقط تو در پیشخوان دلار را می‌بینی. مشتری جمع را به تومان می‌بیند.' ) );
		col.appendChild( labeled( 'مبلغ پایه، دلار', input( data.settings.base_price_usd, function ( value ) { data.settings.base_price_usd = value; }, 'number' ) ) );
		col.appendChild( labeled( 'بیعانه', select( data.settings.deposit_type, [ [ 'percent', 'درصد' ], [ 'fixed_usd', 'مبلغ ثابت دلار' ] ], function ( value ) { data.settings.deposit_type = value; } ) ) );
		col.appendChild( labeled( 'مقدار بیعانه', input( data.settings.deposit_value, function ( value ) { data.settings.deposit_value = value; }, 'number' ) ) );
		var consult = document.createElement( 'input' );
		consult.type = 'checkbox';
		consult.checked = !! data.settings.consultation;
		consult.addEventListener( 'change', function () { data.settings.consultation = consult.checked; } );
		col.appendChild( labeled( 'درخواست مشاوره', consult ) );

		var field = findField( selected );
		if ( ! field ) {
			col.appendChild( el( 'p', 'uf-help', 'یک فیلد را برای شرط و قیمت انتخاب کن.' ) );
			return col;
		}

		col.appendChild( el( 'h2', '', 'فیلد' ) );
		col.appendChild( labeled( 'برچسب', input( field.label, function ( value ) { field.label = value; } ) ) );
		col.appendChild( labeled( 'راهنما', input( field.placeholder, function ( value ) { field.placeholder = value; } ) ) );
		col.appendChild( labeled( 'توضیح', input( field.help, function ( value ) { field.help = value; } ) ) );
		col.appendChild( labeled( 'نقش', select( field.role, roles, function ( value ) { field.role = value; } ) ) );
		var required = document.createElement( 'input' );
		required.type = 'checkbox';
		required.checked = !! field.required;
		required.addEventListener( 'change', function () { field.required = required.checked; } );
		col.appendChild( labeled( 'اجباری', required ) );

		if ( [ 'checkbox', 'radio', 'select' ].indexOf( field.type ) === -1 ) {
			col.appendChild( labeled( 'قیمت اگر پر شود، دلار', input( field.price_usd, function ( value ) { field.price_usd = value; }, 'number' ) ) );
		} else {
			col.appendChild( el( 'h2', '', 'گزینه‌ها' ) );
			field.options.forEach( function ( option, index ) {
				var box = el( 'div', 'uf-card' );
				box.appendChild( labeled( 'عنوان', input( option.label, function ( value ) { option.label = value; } ) ) );
				box.appendChild( labeled( 'دلار', input( option.price_usd, function ( value ) { option.price_usd = value; }, 'number' ) ) );
				var del = el( 'button', 'uf-mini', 'حذف گزینه' );
				del.type = 'button';
				del.addEventListener( 'click', function () {
					field.options.splice( index, 1 );
					render();
				} );
				box.appendChild( del );
				col.appendChild( box );
			} );
			var add = el( 'button', 'uf-mini', 'گزینه تازه' );
			add.type = 'button';
			add.addEventListener( 'click', function () {
				field.options.push( { id: uid( 'opt_' ), label: 'گزینه', price_usd: 0 } );
				render();
			} );
			col.appendChild( add );
		}

		col.appendChild( el( 'h2', '', 'شرط' ) );
		var conditions = field.conditions || { action: 'show', match: 'all', groups: [] };
		field.conditions = conditions;
		col.appendChild( labeled( 'عمل', select( conditions.action, [ [ 'show', 'نمایش بده' ], [ 'hide', 'پنهان کن' ], [ 'require', 'اجباری کن' ] ], function ( value ) { conditions.action = value; } ) ) );
		col.appendChild( labeled( 'بین گروه‌ها', select( conditions.match, [ [ 'all', 'همه گروه‌ها' ], [ 'any', 'یکی از گروه‌ها' ] ], function ( value ) { conditions.match = value; } ) ) );
		( conditions.groups || [] ).forEach( function ( group, groupIndex ) {
			var box = el( 'div', 'uf-card' );
			box.appendChild( labeled( 'داخل گروه', select( group.match, [ [ 'all', 'همه قانون‌ها' ], [ 'any', 'یکی از قانون‌ها' ] ], function ( value ) { group.match = value; } ) ) );
			( group.rules || [] ).forEach( function ( rule, ruleIndex ) {
				var choices = [];
				data.schema.sections.forEach( function ( section ) {
					( section.fields || [] ).forEach( function ( item ) {
						if ( item.id !== field.id ) {
							choices.push( [ item.id, item.label ] );
						}
					} );
				} );
				box.appendChild( labeled( 'فیلد', select( rule.field, choices, function ( value ) { rule.field = value; } ) ) );
				box.appendChild( labeled( 'مقایسه', select( rule.operator, operators, function ( value ) { rule.operator = value; } ) ) );
				box.appendChild( labeled( 'مقدار', input( rule.value, function ( value ) { rule.value = value; } ) ) );
				var del = el( 'button', 'uf-mini', 'حذف قانون' );
				del.type = 'button';
				del.addEventListener( 'click', function () {
					group.rules.splice( ruleIndex, 1 );
					render();
				} );
				box.appendChild( del );
			} );
			var addRule = el( 'button', 'uf-mini', 'قانون' );
			addRule.type = 'button';
			addRule.addEventListener( 'click', function () {
				group.rules.push( { field: '', operator: 'eq', value: '' } );
				render();
			} );
			var delGroup = el( 'button', 'uf-mini', 'حذف گروه' );
			delGroup.type = 'button';
			delGroup.addEventListener( 'click', function () {
				conditions.groups.splice( groupIndex, 1 );
				render();
			} );
			box.appendChild( addRule );
			box.appendChild( delGroup );
			col.appendChild( box );
		} );
		var addGroup = el( 'button', 'uf-mini', 'گروه شرط' );
		addGroup.type = 'button';
		addGroup.addEventListener( 'click', function () {
			conditions.groups.push( { match: 'all', rules: [ { field: '', operator: 'eq', value: '' } ] } );
			render();
		} );
		col.appendChild( addGroup );
		return col;
	}

	function saveForm() {
		message = 'در حال ذخیره...';
		render();
		fetch( data.rest + 'forms/' + data.formId, {
			method: 'PUT',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': data.nonce
			},
			body: JSON.stringify( {
				title: data.title,
				status: data.status,
				schema: data.schema,
				settings: data.settings
			} )
		} ).then( function ( response ) {
			return response.json().then( function ( body ) {
				if ( ! response.ok ) {
					throw new Error( body.message || 'ذخیره نشد' );
				}
				data.schema = body.schema;
				data.settings = body.settings;
				data.title = body.title;
				message = 'ذخیره شد.';
				render();
			} );
		} ).catch( function ( error ) {
			message = error.message;
			render();
		} );
	}

	if ( ! data.schema.sections ) {
		data.schema.sections = [];
	}
	render();
}() );
