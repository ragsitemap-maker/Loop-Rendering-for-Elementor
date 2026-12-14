/* Local settings editing. Only an explicit core form save persists these changes. */
( function () {
	'use strict';
	const config = window.lreTemplateDetection;
	if ( ! config || ! config.labels ) { return; }
	const labels = config.labels;
	const panels = Array.from( document.querySelectorAll( '.lre-template-detection' ) );
	const editors = new Map();
	let active = null;

	function element( tag, text ) {
		const node = document.createElement( tag );
		if ( text !== undefined ) { node.textContent = String( text ); }
		return node;
	}

	function lock( state, busy ) {
		panels.forEach( panel => { panel.querySelector( '[data-lre-start]' ).disabled = busy; } );
		state.panel.querySelector( '[data-lre-stop]' ).hidden = ! busy;
		state.panel.querySelector( '[data-lre-stop]' ).style.display = busy ? 'inline-block' : 'none';
		state.panel.querySelector( '[data-lre-stop]' ).disabled = false;
		state.panel.setAttribute( 'aria-busy', String( busy ) );
		const editor = editors.get( state.panel );
		if ( busy ) {
			editor.locked = Array.from( editor.form.querySelectorAll( 'button[type="submit"], input[type="submit"], input[type="checkbox"]' ), control => [ control, control.disabled ] );
			editor.locked.forEach( ( [ control ] ) => { control.disabled = true; } );
		} else {
			editor.locked.forEach( ( [ control, disabled ] ) => { control.disabled = disabled; } );
			checklist( editor );
		}
	}

	function checklist( editor ) {
		const output = editor.panel.querySelector( '[data-lre-list]' );
		const node = element( 'table' ); node.className = 'widefat striped';
		const head = element( 'thead' ); const header = element( 'tr' );
		[ labels.apply, labels.id, labels.title, labels.suitableCount, labels.excludedCount, labels.reason ].forEach( title => {
			const th = element( 'th', title ); th.setAttribute( 'scope', 'col' ); header.appendChild( th );
		} ); head.appendChild( header ); node.appendChild( head );
		const body = element( 'tbody' );
		Array.from( editor.rows.values() ).sort( ( a, b ) => a.id.length - b.id.length || a.id.localeCompare( b.id ) ).forEach( row => {
			const tr = element( 'tr' ); const cell = element( 'td' ); const box = element( 'input' );
			box.type = 'checkbox'; box.name = editor.panel.dataset.lreOption + '[templates][]'; box.value = row.id;
			box.setAttribute( 'data-lre-select', '' ); box.setAttribute( 'aria-label', labels.applyTemplate + ' ' + row.id );
			box.checked = editor.selected.has( row.id );
			box.disabled = !! row.missing || ( ! row.eligible && ! row.unverified && ! editor.retained.has( row.id ) );
			box.addEventListener( 'change', () => {
				if ( box.checked ) { editor.selected.add( row.id ); } else { editor.selected.delete( row.id ); }
			} );
			cell.appendChild( box ); tr.appendChild( cell );
			if ( row.missing ) { tr.style.opacity = '0.5'; }
			const modes = Array.from( new Set( ( row.sources || [] ).map( source => ( { 'framework-html': labels.frameworkHtml, 'framework-only': labels.frameworkOnly, 'layout-only': labels.layoutOnly } )[ source.mode ] ).filter( Boolean ) ) );
			const reason = row.missing ? labels.missing : ( row.unverified ? labels.unverified : [ ...Array.from( row.reasons ), ...modes ].join( '; ' ) );
			[ row.id, row.title, row.eligible, row.excluded, reason ].forEach( value => tr.appendChild( element( 'td', value ) ) );
			if ( row.sources && row.sources.length ) {
				const details = element( 'details' ); details.appendChild( element( 'summary', labels.sources ) );
				row.sources.forEach( source => {
					const item = element( 'p' );
					const link = element( 'a', source.document + ' — ' + source.title );
					link.setAttribute( 'href', config.editBase + encodeURIComponent( source.document ) + '&action=edit' );
					item.appendChild( link ); item.appendChild( element( 'span', ' · ' + source.widget + ' · ' + source.skin + ' · ' + source.role + ' · ' + ( source.mode || '' ) + ( source.reason ? ' · ' + source.reason : '' ) ) );
					const button = element( 'button', labels.verify ); button.type = 'button'; button.disabled = !! row.missing;
					button.addEventListener( 'click', () => verify( editor, row, source ) ); item.appendChild( button ); details.appendChild( item );
				} );
				if ( row.sources_truncated ) { details.appendChild( element( 'p', labels.sourceLimit ) ); }
				tr.children[5].appendChild( details );
			}
			body.appendChild( tr );
		} );
		node.appendChild( body ); output.replaceChildren();
		output.appendChild( editor.rows.size ? node : element( 'p', labels.none ) );
	}

	function applyComplete( state ) {
		const editor = editors.get( state.panel );
		const found = Array.from( state.rows.values(), row => ( { ...row, reasons: Array.from( row.reasons ), unverified: false } ) );
		const payload = JSON.stringify( found );
		if ( new TextEncoder().encode( payload ).length > 1048576 ) { throw new Error( 'Inventory payload limit' ); }
		const next = new Map( found.map( row => [ row.id, row ] ) );
		editor.rows.forEach( ( row, id ) => { if ( ! next.has( id ) ) { next.set( id, { ...row, missing: true } ); } } );
		if ( next.size > 4000 ) { throw new Error( 'Editable inventory limit' ); }
		// Missing rows stay visible until save; disabled checkboxes omit their selections.
		editor.rows = next; editor.input.value = payload;
		if ( editor.scanInput ) { editor.scanInput.value = JSON.stringify( { at: state.at, fingerprint: state.fingerprint } ); }
		const freshness = editor.panel.querySelector( '[data-lre-freshness]' );
		if ( freshness ) { freshness.textContent = new Date( state.at * 1000 ).toISOString() + ' · ' + labels.save; }
		checklist( editor );
	}

	function table( rows, excluded ) {
		const node = element( 'table' );
		node.className = 'widefat striped';
		const thead = element( 'thead' );
		const header = element( 'tr' );
		const headings = [ labels.id, labels.title, labels.count ];
		if ( excluded ) { headings.push( labels.reason ); }
		headings.forEach( title => {
			const th = element( 'th', title ); th.setAttribute( 'scope', 'col' ); header.appendChild( th );
		} );
		thead.appendChild( header ); node.appendChild( thead );
		const body = element( 'tbody' );
		rows.forEach( row => {
			const tr = element( 'tr' );
			[ row.id, row.title, excluded ? row.excluded : row.eligible ].forEach( value => { tr.appendChild( element( 'td', value ) ); } );
			if ( excluded ) { tr.appendChild( element( 'td', Array.from( row.reasons ).join( '; ' ) ) ); }
			body.appendChild( tr );
		} );
		node.appendChild( body ); return node;
	}

	function render( state, phase ) {
		const status = state.panel.querySelector( '[data-lre-status]' );
		const label = phase === 'complete' && state.skipped ? labels.incomplete : labels[ phase ];
		status.textContent = label + ( phase === 'failed' ? ( state.message ? ' ' + state.message : '' ) : ' ' + state.processed );
		const output = state.panel.querySelector( '[data-lre-results]' );
		output.replaceChildren();
		if ( ! state.compatible ) { output.appendChild( element( 'p', labels.unsupported ) ); }
		if ( state.skipped ) { output.appendChild( element( 'p', labels.skipped + ' ' + state.skipped ) ); }
		if ( state.unknown ) { output.appendChild( element( 'p', labels.unknown + ' ' + state.unknown ) ); }
		if ( phase === 'complete' && ! state.skipped ) { output.appendChild( element( 'p', labels.save ) ); return; }
		output.appendChild( element( 'p', labels.preview ) );
		const rows = Array.from( state.rows.values() ).sort( ( a, b ) => a.id.length - b.id.length || a.id.localeCompare( b.id ) );
		const suitable = rows.filter( row => row.eligible > 0 );
		const excluded = rows.filter( row => row.excluded > 0 );
		output.appendChild( element( 'h4', labels.suitable ) );
		output.appendChild( suitable.length ? table( suitable, false ) : element( 'p', labels.none ) );
		if ( excluded.length ) {
			const details = element( 'details' );
			details.appendChild( element( 'summary', labels.excluded + ' (' + excluded.length + ')' ) );
			details.appendChild( table( excluded, true ) ); output.appendChild( details );
		}
	}

	function count( value, limit = 1000000000 ) {
		return Number.isSafeInteger( value ) && value >= 0 && value <= limit;
	}

	function validBatch( data, state, cursor, upper ) {
		const position = value => typeof value === 'string' && /^(0|[1-9][0-9]{0,19})$/.test( value );
		if ( ! data || data.kind !== state.kind || typeof data.done !== 'boolean' || typeof data.compatible !== 'boolean'
			|| ! position( data.cursor ) || ! position( data.upper ) || ( upper !== '0' && data.upper !== upper )
			|| ( ! data.done && data.cursor === cursor ) || ! count( data.processed, 10 ) || ! count( data.skipped, data.processed )
			|| typeof data.fingerprint !== 'string' || ! /^[a-f0-9]{64}$/.test( data.fingerprint ) || ! count( data.at, 4102444800 ) || data.at < 1
			|| ! count( data.unknown, 30000 ) || ! Array.isArray( data.rows ) || data.rows.length > 1000 ) { return false; }
		return data.rows.every( row => row && typeof row.id === 'string' && /^[1-9][0-9]{0,19}$/.test( row.id )
			&& typeof row.title === 'string' && row.title.length <= 1200 && count( row.eligible, 30000 ) && count( row.excluded, 30000 )
			&& ( data.compatible || row.eligible === 0 )
			&& ( row.sources === undefined || ( Array.isArray( row.sources ) && row.sources.length <= 100 && row.sources.every( validSource ) ) )
			&& ( row.sources_truncated === undefined || typeof row.sources_truncated === 'boolean' )
			&& Array.isArray( row.reasons ) && row.reasons.length <= 50 && row.reasons.every( reason => typeof reason === 'string' && reason.length <= 2000 ) );
	}

	function validSource( source ) {
		return source && typeof source.document === 'string' && /^[1-9][0-9]{0,18}$/.test( source.document )
			&& typeof source.title === 'string' && source.title.length <= 1200 && typeof source.widget === 'string' && /^[a-zA-Z0-9_-]{0,64}$/.test( source.widget )
			&& typeof source.skin === 'string' && /^[a-zA-Z0-9_-]{1,64}$/.test( source.skin ) && [ 'main', 'alternate' ].includes( source.role )
			&& ( source.mode === undefined || [ 'excluded', 'layout-only', 'framework-only', 'framework-html' ].includes( source.mode ) )
			&& typeof source.reason === 'string' && source.reason.length <= 2000 && typeof source.suitable === 'boolean';
	}

	async function verify( editor, row, source ) {
		if ( active ) { return; }
		const state = { panel: editor.panel }; active = state; lock( state, true );
		editor.panel.querySelector( '[data-lre-stop]' ).hidden = true; editor.panel.querySelector( '[data-lre-stop]' ).style.display = 'none';
		const output = editor.panel.querySelector( '[data-lre-results]' ); output.replaceChildren( element( 'p', labels.verifying ) );
		const controller = new AbortController(); const timeout = setTimeout( () => controller.abort(), 25000 );
		try {
			const response = await fetch( config.url, { method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
				body: new URLSearchParams( { action: 'lre_verify_template', _ajax_nonce: config.nonce, kind: editor.panel.dataset.lreKind, id: row.id, document: source.document, widget: source.widget } ) } );
			const result = await response.json();
			if ( ! response.ok || ! result || ! result.data || typeof result.data.message !== 'string' || result.data.message.length > 4000 ) { throw new Error( 'Invalid verification response' ); }
			output.replaceChildren( element( 'p', result.data.message ) );
		} catch ( error ) { output.replaceChildren( element( 'p', labels.failed ) ); }
		finally { clearTimeout( timeout ); active = null; lock( state, false ); }
	}

	async function start( panel ) {
		if ( active ) { return; }
		const state = { panel, kind: panel.dataset.lreKind, processed: 0, skipped: 0, unknown: 0, compatible: true, rows: new Map(), stopped: false };
		active = state; lock( state, true ); render( state, 'scanning' );
		let cursor = '0'; let upper = '0';
		try {
			while ( active === state && ! state.stopped ) {
				const controller = new AbortController();
				const timeout = setTimeout( () => controller.abort(), 30000 );
				let response; let result;
				try {
					response = await fetch( config.url, {
						method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
						body: new URLSearchParams( { action: config.action, _ajax_nonce: config.nonce, kind: state.kind, cursor, upper } )
					} );
					result = await response.json();
				} finally { clearTimeout( timeout ); }
				if ( active !== state || state.stopped ) { break; }
				if ( ! response.ok || ! result || result.success !== true ) {
					if ( result && result.data && typeof result.data.message === 'string' && result.data.message.length <= 2000 ) { state.message = result.data.message; }
					throw new Error( 'Detection request failed' );
				}
				if ( ! validBatch( result.data, state, cursor, upper ) ) { throw new Error( 'Invalid detection batch' ); }
				const data = result.data;
				if ( state.fingerprint && state.fingerprint !== data.fingerprint ) { state.message = labels.changed; throw new Error( 'Scan changed' ); }
				state.fingerprint = data.fingerprint; state.at = data.at;
				if ( upper !== '0' && state.compatible !== data.compatible ) {
					state.rows.clear(); state.compatible = data.compatible;
					throw new Error( 'Dependencies changed during detection' );
				}
				// Commit a whole validated batch; a result limit must not publish half its rows.
				const staged = new Map( Array.from( state.rows, ( [ id, row ] ) => [ id, { ...row, reasons: new Set( row.reasons ), sources: [ ...( row.sources || [] ) ] } ] ) );
				data.rows.forEach( row => {
					if ( ! staged.has( row.id ) ) { staged.set( row.id, { id: row.id, title: row.title, eligible: 0, excluded: 0, reasons: new Set(), sources: [], sources_truncated: false } ); }
					const current = staged.get( row.id );
					current.eligible += row.eligible; current.excluded += row.excluded;
					row.reasons.forEach( reason => current.reasons.add( reason ) );
					const sources = [ ...current.sources, ...( row.sources || [] ) ]; current.sources = sources.slice( 0, 100 );
					current.sources_truncated = current.sources_truncated || !! row.sources_truncated || sources.length > 100;
					if ( ! count( current.eligible ) || ! count( current.excluded ) || staged.size > 2000 ) { throw new Error( 'Detection result limit' ); }
				} );
				state.rows = staged;
				state.processed += data.processed; state.skipped += data.skipped; state.unknown += data.unknown;
				state.compatible = state.compatible && data.compatible;
				cursor = data.cursor; upper = data.upper;
				if ( data.done && ! state.skipped ) { applyComplete( state ); }
				render( state, data.done ? 'complete' : 'scanning' );
				if ( data.done ) { return; }
			}
			if ( active === state ) { render( state, 'partial' ); }
		} catch ( error ) {
			if ( active === state ) { render( state, state.stopped ? 'partial' : 'failed' ); }
		} finally {
			if ( active === state ) { active = null; lock( state, false ); }
		}
	}

	panels.forEach( panel => {
		const input = panel.querySelector( '[data-lre-inventory]' );
		const selected = new Set( Array.from( panel.querySelectorAll( '[data-lre-select]' ) ).filter( box => box.checked ).map( box => box.value ) );
		const editor = { panel, input, scanInput: panel.querySelector( '[data-lre-scan]' ), form: panel.closest( 'form' ), selected, retained: new Set( selected ),
			rows: new Map( JSON.parse( input.value ).map( row => [ row.id, row ] ) ), locked: [] };
		editors.set( panel, editor ); checklist( editor );
		editor.form.addEventListener( 'submit', event => {
			const applied = Array.from( editor.rows.values() ).filter( row => ! row.missing && editor.selected.has( row.id ) );
			if ( active || applied.length > 50 ) {
				event.preventDefault(); panel.querySelector( '[data-lre-status]' ).textContent = active ? labels.scanning : labels.limit;
			}
		} );
		panel.querySelector( '[data-lre-start]' ).addEventListener( 'click', () => { start( panel ); } );
		panel.querySelector( '[data-lre-stop]' ).addEventListener( 'click', () => {
			if ( active && active.panel === panel ) {
				active.stopped = true;
				panel.querySelector( '[data-lre-stop]' ).disabled = true;
				panel.querySelector( '[data-lre-status]' ).textContent = labels.stopping;
			}
		} );
	} );
}() );
