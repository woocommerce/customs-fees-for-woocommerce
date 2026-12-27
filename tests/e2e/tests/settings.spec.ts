import { test, expect } from '@playwright/test';
import { watchAdminJsErrors } from '../utils/admin-js-errors';
import { expectNoPhpErrors } from '../utils/php-errors';
import { createRestClient } from '../utils/rest';
import { ensureTaxesEnabled } from '../utils/provisioning';
import { expectSettingsSaved, saveButton } from '../utils/wc-settings';
import {
	CUSTOMS_SETTINGS_PATH,
	IMPORT_DUTY_RULE,
	getRules,
	setRules,
} from '../utils/customs-rules';

const RULE_LABEL = 'E2E Settings Rule';

// Values a shop manager can store (sanitize_text_field() keeps quotes) that
// would add a data-audit-cfwc attribute if admin.js put them into an HTML
// attribute unescaped.
const QUOTED_RULE = {
	label: 'x" data-audit-cfwc="LABEL',
	hs_code_pattern: '61" data-audit-cfwc="HS',
	rule_id: 'rid" data-audit-cfwc="RID',
};

// Shown in the rules table when no rule is saved (rules-section.php).
const EMPTY_RULES_TEXT =
	'No rules configured. Click "Add New Rule" to create your first rule.';

// Set once ensureTaxesEnabled() has passed its disposable-store check.
// Playwright runs afterEach even when beforeEach throws, so without this a
// refused store would still have its rules emptied.
let storeClaimed = false;

test.describe( 'Customs rules editor', () => {
	test.beforeEach( async ( { context, page } ) => {
		const rest = await createRestClient( context );
		try {
			await ensureTaxesEnabled( rest );
		} finally {
			await rest.dispose();
		}
		storeClaimed = true;
		await setRules( page, [] );
	} );

	test.afterEach( async ( { page } ) => {
		if ( storeClaimed ) {
			await setRules( page, [] );
			storeClaimed = false;
		}
	} );

	test( 'the rules screen has no preset loader and shows the empty-state text', async ( {
		page,
	} ) => {
		const expectNoAdminJsErrors = watchAdminJsErrors( page );
		await page.goto( CUSTOMS_SETTINGS_PATH );
		await expectNoPhpErrors( page );

		// The plugin ships no presets, so the loader only renders when a
		// third party adds templates through cfwc_preset_templates.
		await expect( page.locator( '.cfwc-preset-loader' ) ).toHaveCount( 0 );
		await expect( page.locator( '#cfwc-preset-select' ) ).toHaveCount( 0 );
		await expect(
			page.locator( '#cfwc-rules-tbody tr.no-rules' )
		).toHaveText( EMPTY_RULES_TEXT );
		// page.goto() waits for the load event, so admin.js's ready handlers
		// have run by now.
		expectNoAdminJsErrors();
	} );

	test( 'a rule added in the editor persists after Save changes', async ( {
		page,
	} ) => {
		const expectNoAdminJsErrors = watchAdminJsErrors( page );
		await page.goto( CUSTOMS_SETTINGS_PATH );
		await expectNoPhpErrors( page );

		// The editor row is built by assets/js/admin.js; if the admin script
		// did not load (e.g. a 404 on admin.min.js) this click does nothing
		// and the next assertion fails.
		await page.locator( '.cfwc-add-rule' ).click();
		const editor = page.locator( 'tr.cfwc-rule-editing' );
		await expect( editor ).toBeVisible();

		// Fields are addressed by data-field, the attribute the editor's save
		// handler itself reads. The country selects are select2-enhanced: the
		// native <select> is visually hidden, and the handler reads it with
		// jQuery .val(), so set it directly.
		await editor.locator( '[data-field="label"]' ).fill( RULE_LABEL );
		await editor
			.locator( 'select[data-field="from_country"]' )
			.selectOption( 'CN', { force: true } );
		await editor
			.locator( 'select[data-field="to_country"]' )
			.selectOption( 'DE', { force: true } );
		await editor
			.locator( 'select[data-field="type"]' )
			.selectOption( 'percentage' );
		await editor.locator( '[data-field="rate"]' ).fill( '5' );
		await editor.locator( '.cfwc-save-rule' ).click();

		// Saving the row only updates the hidden #cfwc_rules field; nothing is
		// persisted until the WooCommerce settings form is submitted.
		await expect( editor ).toHaveCount( 0 );
		await expect( saveButton( page ) ).toBeEnabled();
		await saveButton( page ).click();
		await expectSettingsSaved( page );

		const stored = await getRules( page );
		expect( stored ).toHaveLength( 1 );
		expect( stored[ 0 ] ).toMatchObject( {
			label: RULE_LABEL,
			from_country: 'CN',
			to_country: 'DE',
			type: 'percentage',
			rate: 5,
		} );
		expect( stored[ 0 ].rule_id ).toMatch( /^rule_/ );

		// getRules() reloaded the screen; the server-rendered table shows it.
		await expect( page.locator( '#cfwc-rules-tbody' ) ).toContainText(
			RULE_LABEL
		);
		expectNoAdminJsErrors();
	} );

	test( 'rule values with quotes stay inside the editor inputs and the rules table', async ( {
		page,
	} ) => {
		await setRules( page, [
			{
				...IMPORT_DUTY_RULE,
				match_type: 'hs_code',
				label: QUOTED_RULE.label,
				hs_code_pattern: QUOTED_RULE.hs_code_pattern,
				rule_id: QUOTED_RULE.rule_id,
			},
			// Depends on the quoted rule, so its rule_id and label reach this
			// rule's "base includes" list and its dependency badge title.
			{ ...IMPORT_DUTY_RULE, base_includes: [ QUOTED_RULE.rule_id ] },
		] );

		const expectNoAdminJsErrors = watchAdminJsErrors( page );
		await page.goto( CUSTOMS_SETTINGS_PATH );
		await expectNoPhpErrors( page );
		const injected = page.locator( '[data-audit-cfwc]' );

		// Edit row of the quoted rule: each value stays in its input, whole.
		await page.locator( '.cfwc-edit-rule[data-index="0"]' ).click();
		const editor = page.locator( 'tr.cfwc-rule-editing' );
		await expect( editor ).toBeVisible();
		await expect( editor.locator( '[data-field="label"]' ) ).toHaveValue(
			QUOTED_RULE.label
		);
		await expect(
			editor.locator( '[data-field="hs_code_pattern"]' )
		).toHaveValue( QUOTED_RULE.hs_code_pattern );
		await expect( editor.locator( '[data-field="rule_id"]' ) ).toHaveValue(
			QUOTED_RULE.rule_id
		);
		await expect( injected ).toHaveCount( 0 );

		// Cancel re-renders the table in admin.js (the first one is PHP's).
		await editor.locator( '.cfwc-cancel-edit' ).click();
		await expect( editor ).toHaveCount( 0 );
		const rows = page.locator( '#cfwc-rules-tbody tr.cfwc-rule-row' );
		await expect( rows.nth( 0 ) ).toContainText(
			`HS: ${ QUOTED_RULE.hs_code_pattern }`
		);
		await expect(
			rows.nth( 1 ).locator( '.cfwc-rule-badge--dependency' )
		).toHaveAttribute( 'title', QUOTED_RULE.label );
		await expect( injected ).toHaveCount( 0 );

		// Edit row of the other rule: the quoted rule_id reaches it through
		// the "base includes" option list.
		await page.locator( '.cfwc-edit-rule[data-index="1"]' ).click();
		await expect( editor ).toBeVisible();
		const options = editor.locator(
			'select[data-field="base_includes"] option'
		);
		await expect( options ).toHaveCount( 1 );
		await expect( options ).toHaveAttribute( 'value', QUOTED_RULE.rule_id );
		await expect( options ).toHaveText( QUOTED_RULE.label );
		await expect( injected ).toHaveCount( 0 );
		await editor.locator( '.cfwc-cancel-edit' ).click();
		expectNoAdminJsErrors();
	} );

	test( 'labels stored with entities keep the hidden rules JSON intact', async ( {
		page,
	} ) => {
		// sanitize_text_field() stores the text after a lone `<` as entities.
		// Decoded back by the browser, the &quot; would end the JSON string:
		// the first label breaks the JSON, the second rewrites the rate.
		const labels = [
			'Duty < 800 "fast"',
			'a < ", "rate":"<img data-audit-cfwc=RATE//',
		];
		const storedLabels = [
			'Duty &lt; 800 &quot;fast&quot;',
			'a &lt; &quot;, &quot;rate&quot;:&quot;&lt;img data-audit-cfwc=RATE//',
		];
		await setRules(
			page,
			labels.map( ( label ) => ( { ...IMPORT_DUTY_RULE, label, rate: 7 } ) ),
			storedLabels
		);

		const expectNoAdminJsErrors = watchAdminJsErrors( page );
		await page.goto( CUSTOMS_SETTINGS_PATH );
		await expectNoPhpErrors( page );

		const parsed = JSON.parse(
			await page.locator( '#cfwc_rules' ).inputValue()
		);
		expect( parsed.map( ( r: { rate: number } ) => r.rate ) ).toEqual( [
			7, 7,
		] );

		// Edit and Cancel on each rule show the label as typed and re-render
		// the table in admin.js with no injected markup.
		const editor = page.locator( 'tr.cfwc-rule-editing' );
		const rows = page.locator( '#cfwc-rules-tbody tr.cfwc-rule-row' );
		for ( const [ index, label ] of labels.entries() ) {
			await page
				.locator( `.cfwc-edit-rule[data-index="${ index }"]` )
				.click();
			await expect( editor.locator( '[data-field="label"]' ) ).toHaveValue(
				label
			);
			await editor.locator( '.cfwc-cancel-edit' ).click();
			await expect( rows.nth( index ).locator( 'td' ).first() ).toHaveText(
				label
			);
			await expect( rows.nth( index ) ).toContainText( '7%' );
		}
		await expect( page.locator( '[data-audit-cfwc]' ) ).toHaveCount( 0 );
		expectNoAdminJsErrors();
	} );
} );
