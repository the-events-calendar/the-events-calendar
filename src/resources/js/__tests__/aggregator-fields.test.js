const fs = require( 'fs' );
const path = require( 'path' );
const lodash = require( 'lodash' );

/*
 * DataTables and its tribe wrapper ship as vendored browser scripts in common, not as npm packages.
 * Evaluating them with `module` and `define` undefined takes their browser branch, which attaches
 * them to the jQuery passed in.
 */
const loadVendoredScript = ( relativePath ) => {
	const script = fs.readFileSync( path.resolve( __dirname, relativePath ), 'utf8' );
	new Function( 'module', 'exports', 'define', 'jQuery', script )( undefined, undefined, undefined, jQuery ); // eslint-disable-line no-new-func
};

describe( 'Event Aggregator import preview', () => {
	const markup = '<img src="x" class="feed-markup">';

	const buildPreview = ( origin ) => {
		document.body.innerHTML = `
			<form class="tribe-ea-form">
				<input type="hidden" id="tribe-action" value="new">
				<input type="hidden" id="tribe-ea-field-origin" value="${ origin }">
				<input type="hidden" id="tribe-ea-field-csv_content_type" value="tribe_events">
				<span id="tribe-ea-field-csv_file_name"></span>
				<script type="text/html" id="tribe-csv-column-map-events"><select name="column_map[]"></select></script>
				<div class="tribe-preview-container">
					<div class="tribe-fetch-error-message"></div>
					<div class="tribe-fetch-warning-message"></div>
					<div class="data-container">
						<div class="tribe-preview-message"><span class="tribe-csv-filename"></span></div>
						<table>
							<thead><tr><th class="check-column"></th><th>Start</th><th>Time</th><th>End</th><th>Title</th></tr></thead>
							<tfoot><tr><th class="check-column"></th><th>Start</th><th>Time</th><th>End</th><th>Title</th></tr></tfoot>
							<tbody></tbody>
						</table>
					</div>
				</div>
				<button class="tribe-finalize"></button>
			</form>
		`;

		const ea = window.tribe_aggregator;
		ea.fields.$.form = jQuery( '.tribe-ea-form' );
		ea.fields.$.action = jQuery( '#tribe-action' );
		ea.fields.$.preview_container = jQuery( '.tribe-preview-container' );

		return ea;
	};

	beforeAll( () => {
		global._ = lodash;
		global.tribe_ev = { state: {} };
		global.tribe_l10n_datatables = {
			aria: {},
			pagination: { all: 'All' },
			select: { rows: { 0: '', 1: '', _: '' } },
		};
		window.tribe_aggregator_data = {
			csv_column_mapping: { events: {} },
			default_settings: {},
			l10n: {
				all_day: 'All day',
				am: 'am',
				import_all: 'Import all (%d)',
				import_all_no_number: 'Import all',
				pm: 'pm',
			},
		};
		loadVendoredScript( '../../../../common/vendor/datatables/DataTables-1.13.8/js/jquery.dataTables.js' );
		loadVendoredScript( '../../../../common/src/resources/js/tribe-datatables.js' );
		require( '../aggregator-fields' );
	} );

	it( 'shows an event title from the feed as text', () => {
		const ea = buildPreview( 'ical' );
		const title = `Feed event ${ markup }`;

		ea.fields.init_datatable( {
			items: [
				{
					all_day: true,
					end_date: '2026-12-08',
					start_date: '2026-12-08',
					title,
				},
			],
		} );

		const $tbody = jQuery( '.data-container tbody' );
		expect( $tbody.find( '.feed-markup' ) ).toHaveLength( 0 );
		expect( $tbody.text() ).toContain( title );
	} );

	it( 'shows CSV column names and their values as text', () => {
		const ea = buildPreview( 'csv' );
		const column = `Event Name ${ markup }`;
		const value = `Feed event ${ markup }`;

		ea.fields.init_datatable( {
			columns: [ column ],
			items: [ { [ column ]: value } ],
		} );

		const $container = jQuery( '.data-container' );
		expect( $container.find( '.feed-markup' ) ).toHaveLength( 0 );
		// With `scrollX` on, DataTables shows the header from a copy of the table inside `.dataTables_scrollHead`.
		expect( $container.find( '.dataTables_scrollHead thead tr:last th:last' ).text() ).toBe( column );
		expect( $container.find( 'tbody' ).text() ).toContain( value );
	} );
} );
