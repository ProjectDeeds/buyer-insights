( () => {
	'use strict';

	const root = document.getElementById( 'buyer-insights' );
	if ( ! root ) return;

	function append( parent, tag, text = '' ) {
		const node = document.createElement( tag );
		node.textContent = text;
		parent.append( node );
		return node;
	}

	root.querySelectorAll( '.buyer-insights-toggle' ).forEach( ( button ) => {
		const row = document.getElementById( button.getAttribute( 'aria-controls' ) );
		const panel = row.cells[ 0 ];

		async function load( number ) {
			panel.textContent = 'Loading orders…';
			panel.setAttribute( 'aria-busy', 'true' );
			try {
				const response = await fetch( window.ajaxurl, {
					method: 'POST',
					body: new URLSearchParams( {
						...JSON.parse( root.dataset.filters ),
						action: 'buyer_insights_orders',
						nonce: root.dataset.nonce,
						buyer: button.dataset.id,
						number,
					} ),
				} );
				const result = await response.json();
				if ( ! response.ok || ! result.success ) throw new Error();
				panel.textContent = '';
				const table = append( panel, 'table' );
				table.className = 'widefat striped';
				append( table, 'caption', 'Completed orders · Page ' + number );
				const heading = table.createTHead().insertRow();
				for ( const label of [ 'Order ID', 'Order date', 'Order total', 'SKU × quantity' ] ) {
					append( heading, 'th', label ).scope = 'col';
				}
				const body = table.createTBody();
				for ( const order of result.data.rows ) {
					const line = body.insertRow();
					append( line.insertCell(), 'a', '#' + order.id ).href = order.url;
					for ( const value of [ order.date, order.total, order.items ] ) {
						line.insertCell().textContent = value;
					}
				}
				if ( ! result.data.rows.length ) append( panel, 'p', 'No matching orders.' );
				if ( number > 1 ) control( 'Previous orders', number - 1 );
				if ( result.data.more ) control( 'Next orders', number + 1 );
			} catch {
				panel.textContent = 'Orders unavailable. Retry or refresh this report. ';
				control( 'Retry', number );
			} finally {
				panel.removeAttribute( 'aria-busy' );
			}
		}

		function control( label, number ) {
			const link = append( panel, 'button', label );
			link.type = 'button';
			link.className = 'button';
			link.addEventListener( 'click', () => {
				panel.tabIndex = -1;
				panel.focus();
				load( number );
			} );
		}

		button.addEventListener( 'click', () => {
			row.hidden = ! row.hidden;
			button.setAttribute( 'aria-expanded', String( ! row.hidden ) );
			button.textContent = row.hidden ? 'Show orders' : 'Hide orders';
			if ( ! row.hidden && ! panel.hasChildNodes() ) load( 1 );
		} );
	} );
} )();
